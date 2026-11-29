<?php

declare(strict_types=1);

function orderItems(PDO $database, int $userId, int $orderId, bool $includeKeys): array
{
    // Scope the item query too: no path can select another user's key codes.
    $keyColumn = $includeKeys ? ', k.key_code' : '';
    $keyJoin = $includeKeys ? ' JOIN digital_keys k ON k.id = i.digital_key_id' : '';
    $rows = preparedQuery($database, 'SELECT i.offer_id, i.purchase_price_cents, i.product_name_snapshot, i.seller_name_snapshot, '
        . 'p.id AS product_id, p.platform, p.region, p.image_path' . $keyColumn
        . ' FROM order_items i JOIN orders ord ON ord.id = i.order_id'
        . ' JOIN offers o ON o.id = i.offer_id JOIN products p ON p.id = o.product_id' . $keyJoin
        . ' WHERE ord.user_id = :user AND ord.id = :order ORDER BY i.id', ['user' => $userId, 'order' => $orderId])->fetchAll();
    $items = [];
    foreach ($rows as $row) {
        $group = json_encode([$row['offer_id'], $row['purchase_price_cents'], $row['product_name_snapshot'], $row['seller_name_snapshot']], JSON_THROW_ON_ERROR);
        if (!isset($items[$group])) {
            $items[$group] = ['offer_id' => (int) $row['offer_id'], 'product_id' => (int) $row['product_id'],
                'product_name' => $row['product_name_snapshot'], 'seller_name' => $row['seller_name_snapshot'],
                'platform' => $row['platform'], 'region' => $row['region'], 'image_path' => $row['image_path'],
                'unit_price_cents' => (int) $row['purchase_price_cents'], 'quantity' => 0, 'line_total_cents' => 0];
            if ($includeKeys) $items[$group]['keys'] = [];
        }
        $items[$group]['quantity']++;
        $items[$group]['line_total_cents'] += (int) $row['purchase_price_cents'];
        if ($includeKeys) $items[$group]['keys'][] = $row['key_code'];
    }
    return array_values($items);
}

function getOrder(PDO $database, int $userId, int $id, bool $includeKeys = true): array
{
    $order = preparedQuery($database, 'SELECT id, created_at, currency FROM orders WHERE user_id = :user AND id = :id', ['user' => $userId, 'id' => $id])->fetch();
    if ($order === false) throw new ApiException(404, 'order_not_found', 'Order not found.');
    $items = orderItems($database, $userId, $id, $includeKeys);
    return ['id' => (int) $order['id'], 'created_at' => $order['created_at'], 'currency' => $order['currency'],
        'payment_status' => 'simulated_success', 'items' => $items,
        'total_cents' => array_sum(array_column($items, 'line_total_cents')),
        'item_count' => array_sum(array_column($items, 'quantity'))];
}

function getOrderHistory(PDO $database, int $userId, array $query): array
{
    validateQueryKeys($query, ['page', 'per_page']);
    $page = integerParameter($query['page'] ?? '1', 'page', 1, 1000000);
    $size = integerParameter($query['per_page'] ?? '10', 'per_page', 1, 50);
    $total = (int) preparedQuery($database, 'SELECT COUNT(*) FROM orders WHERE user_id = :user', ['user' => $userId])->fetchColumn();
    $ids = preparedQuery($database, 'SELECT id FROM orders WHERE user_id = :user ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset',
        ['user' => $userId, 'limit' => $size, 'offset' => ($page - 1) * $size])->fetchAll(PDO::FETCH_COLUMN);
    return apiSuccess(array_map(fn ($id) => getOrder($database, $userId, (int) $id, false), $ids),
        ['page' => $page, 'per_page' => $size, 'total' => $total, 'total_pages' => (int) ceil($total / $size)]);
}
