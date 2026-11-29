<?php

declare(strict_types=1);

function currentCheckoutQuote(PDO $database, array $selection): array
{
    $items = [];
    $total = 0;
    $purchasable = true;
    foreach ($selection as $item) {
        $row = preparedQuery($database, <<<'SQL'
            SELECT o.product_id, o.price_cents, o.is_active, p.name AS product_name,
                p.platform, p.region, p.image_path, s.name AS seller_name,
                (SELECT COUNT(*) FROM digital_keys k WHERE k.offer_id = o.id
                    AND NOT EXISTS (SELECT 1 FROM order_items i WHERE i.digital_key_id = k.id)) AS available_stock
            FROM offers o JOIN products p ON p.id = o.product_id JOIN sellers s ON s.id = o.seller_id
            WHERE o.id = :id
            SQL, ['id' => $item['offer_id']])->fetch();
        $available = $row !== false && $row['is_active'] === 1 && $row['available_stock'] >= $item['quantity']
            && $row['price_cents'] <= 2147483647;
        $price = $row === false || $row['price_cents'] > 2147483647 ? null : (int) $row['price_cents'];
        $items[] = ['offer_id' => $item['offer_id'], 'quantity' => $item['quantity'],
            'product_id' => $row === false ? null : (int) $row['product_id'],
            'product_name' => $row === false ? 'Product unavailable' : $row['product_name'],
            'seller_name' => $row === false ? 'Seller unavailable' : $row['seller_name'],
            'platform' => $row === false ? null : $row['platform'], 'region' => $row === false ? null : $row['region'],
            'image_path' => $row === false ? null : $row['image_path'], 'unit_price_cents' => $price,
            'available_stock' => $row === false || $row['is_active'] !== 1 ? 0 : (int) $row['available_stock'],
            'is_available' => $available, 'line_total_cents' => $price === null ? null : $price * $item['quantity']];
        $purchasable = $purchasable && $available;
        if ($available) $total += $price * $item['quantity'];
    }
    return ['currency' => 'EUR', 'items' => $items, 'can_purchase' => $purchasable, 'total_cents' => $purchasable ? $total : null];
}

function createCheckoutQuote(PDO $database, int $userId, array $items): array
{
    // The read and stored snapshot belong to the same short write transaction.
    $database->exec('BEGIN IMMEDIATE');
    $active = true;
    try {
        $quote = currentCheckoutQuote($database, $items);
        if (!$quote['can_purchase']) throw new ApiException(409, 'cart_unavailable', 'Some offers or quantities are no longer available. Review your cart.', ['quote' => $quote]);
        $token = bin2hex(random_bytes(32));
        $expires = time() + 600;
        preparedQuery($database, 'INSERT INTO checkout_requests (token_hash, user_id, quote_json, created_at, expires_at) VALUES (:token, :user, :quote, :created, :expires)',
            ['token' => hash('sha256', $token), 'user' => $userId, 'quote' => json_encode($quote, JSON_THROW_ON_ERROR), 'created' => time(), 'expires' => $expires]);
        $database->exec('COMMIT'); $active = false;
        return [...$quote, 'token' => $token, 'expires_at' => $expires, 'order_id' => null];
    } catch (Throwable $error) {
        if ($active) $database->exec('ROLLBACK');
        throw $error;
    }
}

function checkoutRequest(PDO $database, int $userId, string $token): array
{
    $row = preparedQuery($database, 'SELECT quote_json, expires_at, order_id FROM checkout_requests WHERE user_id = :user AND token_hash = :token',
        ['user' => $userId, 'token' => hash('sha256', $token)])->fetch();
    if ($row === false) throw new ApiException(404, 'quote_not_found', 'Checkout quote not found.');
    // Completed requests can be recovered/replayed even after quote expiry.
    if ($row['order_id'] === null && $row['expires_at'] <= time()) throw new ApiException(410, 'quote_expired', 'This quote expired or changed. Review your cart before trying again.');
    return $row;
}

function getCheckoutQuote(PDO $database, int $userId, string $token): array
{
    $row = checkoutRequest($database, $userId, $token);
    return [...json_decode($row['quote_json'], true, 32, JSON_THROW_ON_ERROR), 'token' => $token,
        'expires_at' => (int) $row['expires_at'], 'order_id' => $row['order_id'] === null ? null : (int) $row['order_id']];
}

function confirmCheckout(PDO $database, int $userId, string $token): array
{
    // Acquire the writer lock BEFORE checking the quote, prices or unsold keys.
    // Separate PHP sessions/processes therefore cannot allocate the same stock.
    $database->exec('BEGIN IMMEDIATE');
    $active = true;
    try {
        $request = checkoutRequest($database, $userId, $token);
        if ($request['order_id'] !== null) {
            $result = ['order' => getOrder($database, $userId, (int) $request['order_id']), 'replayed' => true];
        } else {
            $quoted = json_decode($request['quote_json'], true, 32, JSON_THROW_ON_ERROR);
            $selection = array_map(fn ($line) => ['offer_id' => $line['offer_id'], 'quantity' => $line['quantity']], $quoted['items']);
            $current = currentCheckoutQuote($database, $selection);
            if (!$current['can_purchase'] || $current['items'] !== $quoted['items']) {
                // Only invalidate metadata: no order/key/sales writes have begun.
                preparedQuery($database, 'UPDATE checkout_requests SET expires_at = 0 WHERE token_hash = :token', ['token' => hash('sha256', $token)]);
                $database->exec('COMMIT'); $active = false;
                throw new ApiException(409, 'quote_changed', 'Prices or availability changed. Review the updated cart before purchasing.', ['quote' => $current]);
            }
            // Payment is deliberately simulated; no payment details are read.
            preparedQuery($database, 'INSERT INTO orders (user_id) VALUES (:user)', ['user' => $userId]);
            $orderId = (int) $database->lastInsertId();
            foreach ($current['items'] as $line) {
                $keys = preparedQuery($database, 'SELECT k.id FROM digital_keys k WHERE k.offer_id = :offer '
                    . 'AND NOT EXISTS (SELECT 1 FROM order_items i WHERE i.digital_key_id = k.id) ORDER BY k.id LIMIT :quantity',
                    ['offer' => $line['offer_id'], 'quantity' => $line['quantity']])->fetchAll(PDO::FETCH_COLUMN);
                if (count($keys) !== $line['quantity']) throw new RuntimeException('Inventory allocation failed.');
                foreach ($keys as $keyId) {
                    preparedQuery($database, 'INSERT INTO order_items (order_id, offer_id, digital_key_id, purchase_price_cents, product_name_snapshot, seller_name_snapshot) '
                        . 'VALUES (:order, :offer, :key, :price, :product, :seller)',
                        ['order' => $orderId, 'offer' => $line['offer_id'], 'key' => (int) $keyId, 'price' => $line['unit_price_cents'],
                            'product' => $line['product_name'], 'seller' => $line['seller_name']]);
                }
                preparedQuery($database, 'UPDATE products SET sales_count = sales_count + :quantity WHERE id = :product',
                    ['quantity' => $line['quantity'], 'product' => $line['product_id']]);
            }
            preparedQuery($database, 'UPDATE checkout_requests SET order_id = :order WHERE token_hash = :token',
                ['order' => $orderId, 'token' => hash('sha256', $token)]);
            $result = ['order' => getOrder($database, $userId, $orderId), 'replayed' => false];
        }
        $database->exec('COMMIT'); $active = false;
        return $result;
    } catch (Throwable $error) {
        if ($active) $database->exec('ROLLBACK');
        throw $error;
    }
}
