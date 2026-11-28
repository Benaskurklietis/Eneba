<?php

declare(strict_types=1);

require_once __DIR__ . '/../queries.php';

function getProductCatalog(PDO $database, array $parameters): array
{
    $conditions = [];
    $bindings = [];
    $cte = productPricesCte();
    $source = 'public_products';
    foreach (['platform', 'region', 'type', 'genre'] as $name) {
        if (isset($parameters[$name])) {
            // Column names come from this fixed list, never from request text.
            $conditions[] = "$name = :$name COLLATE NOCASE";
            $bindings[$name] = $parameters[$name];
        }
    }
    if (($parameters['q'] ?? '') !== '') {
        $cte .= ', search_results AS (SELECT public_products.*, product_search_score(name, :q) AS search_score FROM public_products)';
        $source = 'search_results';
        $conditions[] = 'search_score > 0';
        $bindings['q'] = $parameters['q'];
    }
    if ($parameters['sort'] === 'discount') {
        $conditions[] = 'discount_cents > 0';
    }
    foreach (['min_price_cents' => '>=', 'max_price_cents' => '<='] as $name => $operator) {
        if (isset($parameters[$name])) {
            $conditions[] = "lowest_price_cents $operator :$name";
            $bindings[$name] = $parameters[$name];
        }
    }
    $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
    // SQL order fragments are fixed allowlisted values, not interpolated input.
    $sort = [
        'price_asc' => '(lowest_price_cents IS NULL) ASC, lowest_price_cents ASC, id ASC',
        'price_desc' => '(lowest_price_cents IS NULL) ASC, lowest_price_cents DESC, id ASC',
        'popularity_asc' => 'sales_count ASC, id ASC',
        'popularity_desc' => 'sales_count DESC, id ASC',
        'name_asc' => 'name COLLATE NOCASE ASC, id ASC',
        'name_desc' => 'name COLLATE NOCASE DESC, id ASC',
        'discount' => '(1.0 * discount_cents / original_price_cents) DESC, sales_count DESC, id ASC',
    ][$parameters['sort']];
    if ($source === 'search_results') {
        $sort = 'search_score DESC, ' . $sort;
    }
    $total = (int) preparedQuery($database, $cte . ' SELECT COUNT(*) FROM ' . $source . $where, $bindings)->fetchColumn();
    $bindings['limit'] = $parameters['per_page'];
    $bindings['offset'] = ($parameters['page'] - 1) * $parameters['per_page'];
    $rows = preparedQuery($database, $cte . ' SELECT * FROM ' . $source . $where
        . ' ORDER BY ' . $sort . ' LIMIT :limit OFFSET :offset', $bindings)->fetchAll();

    return apiSuccess(array_map('publicProduct', $rows), [
        'page' => $parameters['page'],
        'per_page' => $parameters['per_page'],
        'total' => $total,
        'total_pages' => (int) ceil($total / $parameters['per_page']),
    ]);
}

function getProductDetails(PDO $database, int $id): array
{
    $row = preparedQuery($database, productPricesCte() . ' SELECT * FROM public_products WHERE id = :id', ['id' => $id])->fetch();
    if ($row === false) {
        throw new ApiException(404, 'product_not_found', 'Product not found.');
    }
    return publicProduct($row);
}

function getProductOffers(PDO $database, int $id): array
{
    // A missing product is 404; an existing sold-out product has an empty list.
    $exists = preparedQuery($database, 'SELECT 1 FROM products WHERE id = :id', ['id' => $id])->fetchColumn();
    if ($exists === false) {
        throw new ApiException(404, 'product_not_found', 'Product not found.');
    }
    $available = availableOfferCondition();
    $rows = preparedQuery($database, <<<SQL
        SELECT o.id, o.product_id, o.price_cents,
            (SELECT COUNT(*) FROM digital_keys k WHERE k.offer_id = o.id
                AND NOT EXISTS (SELECT 1 FROM order_items item WHERE item.digital_key_id = k.id)) AS available_stock,
            s.id AS seller_id, s.name AS seller_name, s.rating AS seller_rating
        FROM offers o JOIN sellers s ON s.id = o.seller_id
        WHERE o.product_id = :id AND $available
        ORDER BY o.price_cents ASC, s.rating DESC, o.id ASC
        SQL, ['id' => $id])->fetchAll();

    return array_map(static fn (array $row): array => [
        'id' => (int) $row['id'],
        'product_id' => (int) $row['product_id'],
        'price_cents' => (int) $row['price_cents'],
        'currency' => 'EUR',
        'available_stock' => (int) $row['available_stock'],
        'seller' => [
            'id' => (int) $row['seller_id'],
            'name' => $row['seller_name'],
            'rating' => (float) $row['seller_rating'],
        ],
    ], $rows);
}
