<?php

declare(strict_types=1);

require_once __DIR__ . '/../queries.php';

function getFilterOptions(PDO $database): array
{
    $options = [];
    foreach (['platforms' => 'platform', 'regions' => 'region', 'types' => 'type', 'genres' => 'genre'] as $key => $column) {
        $options[$key] = preparedQuery($database,
            "SELECT DISTINCT $column FROM products WHERE $column IS NOT NULL ORDER BY $column COLLATE NOCASE"
        )->fetchAll(PDO::FETCH_COLUMN);
    }
    $range = preparedQuery($database, productPricesCte()
        . ' SELECT MIN(lowest_price_cents) AS min_price_cents, MAX(lowest_price_cents) AS max_price_cents FROM public_products')->fetch();
    $options['price_range'] = [
        'min_price_cents' => $range['min_price_cents'] === null ? null : (int) $range['min_price_cents'],
        'max_price_cents' => $range['max_price_cents'] === null ? null : (int) $range['max_price_cents'],
        'currency' => 'EUR',
    ];
    return $options;
}
