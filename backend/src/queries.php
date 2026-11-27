<?php

declare(strict_types=1);

function preparedQuery(PDO $database, string $sql, array $parameters = []): PDOStatement
{
    $statement = $database->prepare($sql);
    foreach ($parameters as $name => $value) {
        $statement->bindValue(':' . $name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $statement->execute();
    return $statement;
}

// Both catalog pricing and the offers endpoint must use this exact stock rule.
// Never select key_code: availability only needs the existence of an unused ID.
function availableOfferCondition(): string
{
    return <<<'SQL'
        o.is_active = 1 AND EXISTS (
            SELECT 1 FROM digital_keys k
            WHERE k.offer_id = o.id AND NOT EXISTS (
                SELECT 1 FROM order_items item WHERE item.digital_key_id = k.id
            )
        )
    SQL;
}

function productPricesCte(): string
{
    $available = availableOfferCondition();
    return <<<SQL
        WITH offer_prices AS (
            SELECT o.product_id, MIN(o.price_cents) AS lowest_price_cents,
                COUNT(*) AS available_offer_count
            FROM offers o WHERE $available
            GROUP BY o.product_id
        ), product_prices AS (
            SELECT p.id, p.slug, p.name, p.description, p.type, p.platform, p.region,
                p.genre, p.image_path, p.original_price_cents, p.sales_count,
                prices.lowest_price_cents,
                COALESCE(prices.available_offer_count, 0) AS available_offer_count,
                CASE WHEN prices.lowest_price_cents IS NULL THEN NULL
                    ELSE MAX(p.original_price_cents - prices.lowest_price_cents, 0)
                END AS discount_cents
            FROM products p LEFT JOIN offer_prices prices ON prices.product_id = p.id
        ), public_products AS (
            SELECT product_prices.*,
                ROUND(100.0 * discount_cents / original_price_cents, 2) AS discount_percent
            FROM product_prices
        )
    SQL;
}

function publicProduct(array $row): array
{
    // Explicit public fields prevent a future schema addition leaking by accident.
    return [
        'id' => (int) $row['id'],
        'slug' => $row['slug'],
        'name' => $row['name'],
        'description' => $row['description'],
        'type' => $row['type'],
        'platform' => $row['platform'],
        'region' => $row['region'],
        'genre' => $row['genre'],
        'image_path' => $row['image_path'],
        'currency' => 'EUR',
        'original_price_cents' => (int) $row['original_price_cents'],
        'lowest_price_cents' => $row['lowest_price_cents'] === null ? null : (int) $row['lowest_price_cents'],
        'discount_cents' => $row['discount_cents'] === null ? null : (int) $row['discount_cents'],
        'discount_percent' => $row['discount_percent'] === null ? null : (float) $row['discount_percent'],
        'sales_count' => (int) $row['sales_count'],
        'available_offer_count' => (int) $row['available_offer_count'],
        'is_available' => $row['lowest_price_cents'] !== null,
    ];
}
