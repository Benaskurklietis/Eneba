<?php

declare(strict_types=1);

require_once __DIR__ . '/../queries.php';

function getProductCatalog(PDO $database, array $parameters): array
{
    $conditions = [];
    $bindings = [];
    foreach (['platform', 'region', 'type', 'genre'] as $name) {
        if (isset($parameters[$name])) {
            // Column names come from this fixed list, never from request text.
            $conditions[] = "$name = :$name COLLATE NOCASE";
            $bindings[$name] = $parameters[$name];
        }
    }
    if (($parameters['q'] ?? '') !== '') {
        $conditions[] = 'product_name_contains(name, :q) = 1';
        $bindings['q'] = $parameters['q'];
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
    ][$parameters['sort']];

    $cte = productPricesCte();
    $total = (int) preparedQuery($database, $cte . ' SELECT COUNT(*) FROM public_products' . $where, $bindings)->fetchColumn();
    $bindings['limit'] = $parameters['per_page'];
    $bindings['offset'] = ($parameters['page'] - 1) * $parameters['per_page'];
    $rows = preparedQuery($database, $cte . ' SELECT * FROM public_products' . $where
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
        'seller' => [
            'id' => (int) $row['seller_id'],
            'name' => $row['seller_name'],
            'rating' => (float) $row['seller_rating'],
        ],
    ], $rows);
}
