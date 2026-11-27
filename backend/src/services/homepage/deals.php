<?php

declare(strict_types=1);

require_once __DIR__ . '/../../queries.php';

function getHomepageDeals(PDO $database, int $limit): array
{
    $rows = preparedQuery($database, productPricesCte() . <<<'SQL'
         SELECT * FROM public_products
        WHERE lowest_price_cents IS NOT NULL AND discount_cents > 0
        ORDER BY (1.0 * discount_cents / original_price_cents) DESC, sales_count DESC, id ASC
        LIMIT :limit
        SQL, ['limit' => $limit])->fetchAll();
    return array_map('publicProduct', $rows);
}
