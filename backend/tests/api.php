<?php

declare(strict_types=1);

require_once __DIR__ . '/../database/initialize.php';
require_once __DIR__ . '/../src/api.php';

$checks = 0;

function apiCheck(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    $checks++;
    echo 'PASS: ' . $message . "\n";
}

function requestApi(PDO $database, string $path, array $query = [], string $method = 'GET', int $expected = 200): array
{
    $response = handleApiRequest($database, $method, $path, $query);
    if ($response['status'] !== $expected) {
        throw new RuntimeException($path . ': expected ' . $expected . ', got ' . json_encode($response));
    }
    $json = json_encode($response['body'], JSON_THROW_ON_ERROR);
    if (str_contains($json, 'key_code') || str_contains($json, 'digital_key_id') || str_contains($json, 'DEMO-')
        || str_contains($json, 'password_hash')) {
        throw new RuntimeException('Private data leaked by ' . $path);
    }
    if (!array_key_exists($expected === 200 ? 'data' : 'error', $response['body'])) {
        throw new RuntimeException('Inconsistent response envelope: ' . $path);
    }
    if ($expected === 405 && ($response['headers']['Allow'] ?? null) !== 'GET') {
        throw new RuntimeException('Missing Allow header.');
    }
    return $response['body'];
}

function catalog(PDO $database, array $query = []): array
{
    return requestApi($database, '/api/products', $query);
}

function productIds(array $products): array
{
    return array_column($products, 'id');
}

function sellOfferKeys(PDO $database, int $offerId): void
{
    $database->prepare(<<<'SQL'
        INSERT INTO order_items
            (order_id, offer_id, digital_key_id, purchase_price_cents, product_name_snapshot, seller_name_snapshot)
        SELECT 1, o.id, k.id, o.price_cents, p.name, s.name
        FROM digital_keys k JOIN offers o ON o.id = k.offer_id
        JOIN products p ON p.id = o.product_id JOIN sellers s ON s.id = o.seller_id
        WHERE o.id = ? AND NOT EXISTS (SELECT 1 FROM order_items i WHERE i.digital_key_id = k.id)
        SQL)->execute([$offerId]);
}

try {
    $database = getDatabase(':memory:');
    initializeDatabase($database);
    $before = $database->query("SELECT group_concat(name || ':' || sales_count, '|') FROM products")->fetchColumn();
    $all = catalog($database, ['per_page' => '100']);
    apiCheck(count($all['data']) === 20 && $all['meta']['total'] === 20, 'catalog returns all seeded products with pagination metadata');
    apiCheck($all['data'][0]['id'] === 12, 'default popularity sort ranks Minecraft first');
    apiCheck(count(catalog($database)['data']) === 12, 'default page size is twelve');
    $first = catalog($database, ['page' => '1', 'per_page' => '7']);
    $second = catalog($database, ['page' => '2', 'per_page' => '7']);
    $third = catalog($database, ['page' => '3', 'per_page' => '7']);
    apiCheck(count($first['data']) === 7 && count($second['data']) === 7 && count($third['data']) === 6
        && array_merge(productIds($first['data']), productIds($second['data']), productIds($third['data'])) === productIds($all['data'])
        && $third['meta']['total_pages'] === 3, 'pagination has no gaps, overlaps or unstable ordering');
    $beyond = catalog($database, ['page' => '99']);
    apiCheck($beyond['data'] === [] && $beyond['meta']['total'] === 20, 'out-of-range pages return an empty list with the correct total');

    $product = requestApi($database, '/api/products/1')['data'];
    apiCheck($product['name'] === 'Cyberpunk 2077' && $product['lowest_price_cents'] === 4499
        && $product['original_price_cents'] === 5999 && $product['discount_cents'] === 1500
        && $product['discount_percent'] === 25.0 && $product['is_available'] === true
        && $product['available_offer_count'] === 3 && $product['image_path'] === '/images/products/cyberpunk-2077.svg',
        'product detail includes accurate price, discount, availability and image fields');
    apiCheck($product === array_values(array_filter($all['data'], static fn ($row) => $row['id'] === 1))[0], 'catalog and detail use the same public product representation');
    $offers = requestApi($database, '/api/products/1/offers')['data'];
    apiCheck(array_column($offers, 'price_cents') === [4499, 4549, 4599]
        && $offers[0]['seller']['name'] === 'Pixel Harbor' && $offers[0]['seller']['rating'] === 4.9,
        'offers return sorted prices and seller information, without keys');
    apiCheck(array_column($offers, 'available_stock') === [10, 10, 10], 'offers expose only unsold stock counts, never key identifiers or codes');

    apiCheck(catalog($database, ['type' => 'game'])['meta']['total'] === 15
        && catalog($database, ['type' => 'gift_card'])['meta']['total'] === 5, 'type filtering');
    apiCheck(productIds(catalog($database, ['platform' => 'gog'])['data']) === [6], 'platform filtering ignores ASCII case');
    apiCheck(productIds(catalog($database, ['region' => 'North America', 'sort' => 'name_asc'])['data']) === [11, 5, 15], 'region filtering');
    apiCheck(productIds(catalog($database, ['genre' => 'Racing', 'sort' => 'name_asc'])['data']) === [10, 14], 'genre filtering');
    $combined = catalog($database, ['platform' => 'Steam', 'region' => 'Global', 'type' => 'game', 'genre' => 'Action RPG',
        'min_price_cents' => '4499', 'max_price_cents' => '4499', 'q' => 'PUNK', 'sort' => 'price_desc']);
    apiCheck(productIds($combined['data']) === [1] && $combined['meta']['total'] === 1, 'all filters, search, sorting and inclusive price boundaries combine correctly');
    apiCheck(catalog($database, ['min_price_cents' => '0', 'max_price_cents' => '0'])['data'] === [], 'zero price bounds return no paid products');
    apiCheck(productIds(catalog($database, ['max_price_cents' => '699'])['data']) === [8], 'price filters use the lowest available price, not the original price');
    foreach (['Cyberpunk 2077', 'cyber', 'PUNK 20', '  Cyberpunk  ', '2077'] as $search) {
        apiCheck(productIds(catalog($database, ['q' => $search])['data']) === [1], 'literal full/partial search: ' . $search);
    }
    apiCheck(productIds(catalog($database, ['q' => 'RAGNARÖK'])['data']) === [13], 'Unicode case-insensitive product search');
    apiCheck(productIds(catalog($database, ['q' => "Baldur's Gate"])['data']) === [7], 'apostrophes in names are safely bound');
    foreach (['%', '_', '.*', "' OR 1=1 --", 'no-such-title', 'cyber%'] as $search) {
        apiCheck(catalog($database, ['q' => $search])['data'] === [], 'wildcards and SQL text remain literal: ' . $search);
    }
    foreach (['cyberpnk' => 1, 'cyberpnuk' => 1, 'minecrft' => 12, 'stardw' => 9, 'cyberpnk 2077' => 1, 'cyberpunk2077' => 1, 'elden rng' => 4] as $search => $id) {
        apiCheck(productIds(catalog($database, ['q' => $search])['data']) === [$id], 'bounded typo tolerance: ' . $search);
    }
    apiCheck(catalog($database, ['q' => 'cyberpnk 2078'])['data'] === [], 'numeric terms are not fuzzy matched to a different edition/year');
    apiCheck(catalog($database, ['q' => 'minecrft', 'platform' => 'Steam'])['data'] === [], 'fuzzy matches still obey other filters');
    apiCheck(productIds(catalog($database, ['q' => 'cyberpnk', 'platform' => 'Steam', 'min_price_cents' => '4499', 'max_price_cents' => '4499'])['data']) === [1], 'fuzzy search combines with platform and inclusive prices');

    $rankDatabase = getDatabase(':memory:');
    initializeDatabase($rankDatabase);
    $rankDatabase->exec("INSERT INTO products SELECT 201, 'minecraft-collection', 'Minecraft Collection', description, type, platform, region, genre, image_path, original_price_cents, 999998 FROM products WHERE id = 12");
    $rankDatabase->exec("INSERT INTO products SELECT 202, 'minecrft-fixture', 'Minecrft', description, type, platform, region, genre, image_path, original_price_cents, 999999 FROM products WHERE id = 12");
    $rankDatabase->exec('INSERT INTO offers (id, product_id, seller_id, price_cents) VALUES (2011, 201, 1, 2), (2021, 202, 1, 1)');
    $rankDatabase->exec("INSERT INTO digital_keys (id, offer_id, key_code) VALUES (201101, 2011, 'DEMO-RANK-1-NOT-VALID'), (202101, 2021, 'DEMO-RANK-2-NOT-VALID')");
    foreach (['popularity_desc', 'price_asc', 'name_desc'] as $sort) {
        apiCheck(productIds(catalog($rankDatabase, ['q' => 'Minecraft', 'sort' => $sort])['data']) === [12, 201, 202], 'exact then partial then fuzzy relevance precedes ' . $sort);
    }
    $rankPage = catalog($rankDatabase, ['q' => 'Minecraft', 'per_page' => '1', 'page' => '2']);
    apiCheck(productIds($rankPage['data']) === [201] && $rankPage['meta']['total'] === 3 && $rankPage['meta']['total_pages'] === 3, 'search relevance and pagination share correct counts');
    apiCheck(catalog($database, ['q' => '   '])['meta']['total'] === 20, 'a cleared search query restores the catalog');
    $empty = catalog($database, ['platform' => 'Unknown platform']);
    apiCheck($empty['data'] === [] && $empty['meta']['total'] === 0 && $empty['meta']['total_pages'] === 0, 'well-formed unmatched filters return empty results');

    foreach (['price', 'popularity', 'name'] as $sortField) {
        foreach (['asc', 'desc'] as $direction) {
            $rows = catalog($database, ['sort' => $sortField . '_' . $direction, 'per_page' => '100'])['data'];
            $values = array_column($rows, ['price' => 'lowest_price_cents', 'popularity' => 'sales_count', 'name' => 'name'][$sortField]);
            $ordered = true;
            for ($index = 1; $index < count($values); $index++) {
                $comparison = $sortField === 'name' ? strcasecmp($values[$index - 1], $values[$index]) : $values[$index - 1] <=> $values[$index];
                $ordered = $ordered && ($direction === 'asc' ? $comparison <= 0 : $comparison >= 0);
            }
            apiCheck($ordered && count($rows) === 20, 'sorting: ' . $sortField . '_' . $direction);
        }
    }
    $filters = requestApi($database, '/api/filters')['data'];
    apiCheck($filters['types'] === ['game', 'gift_card'] && count($filters['regions']) === 3
        && in_array('Steam', $filters['platforms'], true) && !in_array(null, $filters['genres'], true)
        && $filters['price_range'] === ['min_price_cents' => 699, 'max_price_cents' => 6399, 'currency' => 'EUR'],
        'filter options and available price bounds are retrieved from database data');

    $banners = requestApi($database, '/api/homepage/banners')['data'];
    apiCheck(array_column($banners, 'id') === [1, 2, 3] && $banners[0]['title'] === 'Find your next adventure', 'banners come from the database in display order');
    $best = requestApi($database, '/api/homepage/best-sellers', ['limit' => '20'])['data'];
    apiCheck(productIds($best) === productIds($all['data']), 'best sellers rank purchasable products by sales');
    $deals = requestApi($database, '/api/homepage/deals', ['limit' => '20'])['data'];
    apiCheck(count($deals) === 19 && !in_array(12, productIds($deals), true) && $deals[0]['id'] === 8,
        'deals exclude zero discounts and rank the largest percentage first');
    apiCheck(productIds(catalog($database, ['sort' => 'discount', 'per_page' => '100'])['data']) === productIds($deals), 'Store discount navigation matches homepage deal eligibility and ranking');
    $previousRatio = INF;
    foreach ($deals as $deal) {
        $ratio = $deal['discount_cents'] / $deal['original_price_cents'];
        if ($ratio > $previousRatio) {
            throw new RuntimeException('Deals are incorrectly ranked.');
        }
        $previousRatio = $ratio;
    }
    foreach (['banners', 'best-sellers', 'deals'] as $section) {
        apiCheck(count(requestApi($database, '/api/homepage/' . $section, ['limit' => '1'])['data']) === 1, 'homepage limit: ' . $section);
    }

    $invalid = [
        ['page' => '0'], ['page' => '-1'], ['page' => '1.5'], ['page' => '1000001'], ['page' => '01'],
        ['per_page' => '0'], ['per_page' => '101'], ['per_page' => 'abc'], ['per_page' => '1e2'],
        ['min_price_cents' => '-1'], ['max_price_cents' => '12.34'], ['max_price_cents' => '2147483648'],
        ['min_price_cents' => '100', 'max_price_cents' => '99'], ['min_price_cents' => str_repeat('9', 100)],
        ['sort' => 'price'], ['sort' => 'price_asc; DROP TABLE products'], ['type' => 'physical'],
        ['platform' => ''], ['region' => '  '], ['genre' => str_repeat('x', 201)],
        ['q' => str_repeat('x', 201)], ['q' => "bad\ntext"], ['q' => "\xFF"],
        ['q' => ['array']], ['page' => ['1']], ['unknown' => 'value'], ["\xFF" => 'value'],
    ];
    foreach ($invalid as $query) {
        requestApi($database, '/api/products', $query, 'GET', 400);
    }
    apiCheck(true, 'invalid catalog parameters, SQL sort text, arrays, invalid UTF-8 and unknown parameters return JSON 400');
    foreach (['0', '-1', 'abc', '1.5', '01', '2147483648'] as $id) {
        requestApi($database, '/api/products/' . $id, [], 'GET', 400);
        requestApi($database, '/api/products/' . $id . '/offers', [], 'GET', 400);
    }
    requestApi($database, '/api/products/999', [], 'GET', 404);
    requestApi($database, '/api/products/999/offers', [], 'GET', 404);
    requestApi($database, '/api/missing', [], 'GET', 404);
    apiCheck(true, 'malformed IDs return 400; absent products and routes return 404');
    $paths = ['/api/products', '/api/products/1', '/api/products/1/offers', '/api/filters',
        '/api/homepage/banners', '/api/homepage/best-sellers', '/api/homepage/deals', '/api/health'];
    foreach ($paths as $path) {
        foreach (['POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'] as $method) {
            requestApi($database, $path, [], $method, 405);
        }
    }
    apiCheck(true, 'every endpoint rejects write methods with 405 and Allow: GET');
    foreach (['banners', 'best-sellers', 'deals'] as $section) {
        foreach ([['limit' => '0'], ['limit' => '21'], ['limit' => 'abc'], ['q' => 'cyber'], ['limit' => ['1']]] as $query) {
            requestApi($database, '/api/homepage/' . $section, $query, 'GET', 400);
        }
    }
    foreach (['/api/filters', '/api/products/1', '/api/products/1/offers', '/api/health'] as $path) {
        requestApi($database, $path, ['q' => 'unexpected'], 'GET', 400);
    }
    apiCheck(true, 'each endpoint validates only its own supported parameters');
    apiCheck(parseApiQuery('q=Baldur%27s+Gate&platform=Steam') === ['q' => "Baldur's Gate", 'platform' => 'Steam'], 'raw query decoding handles percent escapes and plus signs');
    foreach (['q=one&q=two', 'q[]=one', 'q%5Bx%5D=one', 'q=%ZZ'] as $rawQuery) {
        try {
            parseApiQuery($rawQuery);
            throw new RuntimeException('Invalid raw query was accepted.');
        } catch (ApiException $error) {
            if ($error->status !== 400) { throw $error; }
        }
    }
    apiCheck(true, 'duplicate keys, query arrays and malformed percent escapes are rejected');
    apiCheck($database->query("SELECT group_concat(name || ':' || sales_count, '|') FROM products")->fetchColumn() === $before
        && (int) $database->query('SELECT COUNT(*) FROM order_items')->fetchColumn() === 0,
        'public reads leave catalog and purchase state untouched');

    // Only the isolated database is changed to exercise stock and dynamic data.
    $database->prepare('INSERT INTO users (id, email, display_name, password_hash) VALUES (1, ?, ?, ?)')
        ->execute(['api-test@example.test', 'API test', password_hash('test-password', PASSWORD_DEFAULT)]);
    $database->exec('INSERT INTO orders (id, user_id) VALUES (1, 1)');
    $database->exec("INSERT INTO order_items (order_id, offer_id, digital_key_id, purchase_price_cents, product_name_snapshot, seller_name_snapshot) VALUES (1, 11, 1101, 4499, 'Cyberpunk 2077', 'Pixel Harbor')");
    apiCheck(requestApi($database, '/api/products/1/offers')['data'][0]['available_stock'] === 9, 'offer stock decreases when an individual key is sold');
    apiCheck(requestApi($database, '/api/products/1')['data']['lowest_price_cents'] === 4499
        && count(requestApi($database, '/api/products/1/offers')['data']) === 3, 'partly sold offers remain purchasable while at least one key is unsold');
    sellOfferKeys($database, 11);
    apiCheck(requestApi($database, '/api/products/1')['data']['lowest_price_cents'] === 4549
        && array_column(requestApi($database, '/api/products/1/offers')['data'], 'id') === [12, 13],
        'selling all keys in the cheapest offer changes both displayed price and offers');
    $database->exec('UPDATE offers SET is_active = 0 WHERE id = 12');
    apiCheck(requestApi($database, '/api/products/1')['data']['lowest_price_cents'] === 4599, 'an inactive offer with stock cannot set the lowest price');
    sellOfferKeys($database, 13);
    $soldOut = requestApi($database, '/api/products/1')['data'];
    apiCheck($soldOut['is_available'] === false && $soldOut['available_offer_count'] === 0
        && $soldOut['lowest_price_cents'] === null && $soldOut['discount_cents'] === null && $soldOut['discount_percent'] === null
        && requestApi($database, '/api/products/1/offers')['data'] === [], 'sold-out details return null prices and an empty available-offer list');
    apiCheck(productIds(catalog($database, ['q' => 'cyber'])['data']) === [1]
        && catalog($database, ['q' => 'cyber', 'min_price_cents' => '0'])['data'] === [], 'sold-out products remain searchable but do not match a price range');
    foreach (['price_asc', 'price_desc'] as $sort) {
        $rows = catalog($database, ['sort' => $sort, 'per_page' => '100'])['data'];
        apiCheck($rows[count($rows) - 1]['id'] === 1, 'sold-out products sort last: ' . $sort);
    }
    foreach (['best-sellers', 'deals'] as $section) {
        apiCheck(!in_array(1, productIds(requestApi($database, '/api/homepage/' . $section, ['limit' => '20'])['data']), true), 'sold-out products are excluded from ' . $section);
    }
    $database->exec('UPDATE offers SET is_active = 1 WHERE id = 12');
    apiCheck(requestApi($database, '/api/products/1')['data']['is_available'] === true, 'restoring an active in-stock offer makes the product available');
    $database->exec('UPDATE offers SET price_cents = 7000 WHERE product_id = 1');
    apiCheck(requestApi($database, '/api/products/1')['data']['discount_cents'] === 0
        && !in_array(1, productIds(requestApi($database, '/api/homepage/deals', ['limit' => '20'])['data']), true), 'prices above original clamp discounts to zero and are not deals');
    $database->exec("UPDATE banners SET title = 'Live database title', sort_order = 0 WHERE id = 3");
    $database->exec('UPDATE banners SET is_active = 0 WHERE id = 1');
    $liveBanners = requestApi($database, '/api/homepage/banners')['data'];
    apiCheck(array_column($liveBanners, 'id') === [3, 2] && $liveBanners[0]['title'] === 'Live database title', 'banner service reflects content, ordering and active flags from SQLite');
    $database->exec('UPDATE products SET sales_count = 999999 WHERE id = 2');
    apiCheck(requestApi($database, '/api/homepage/best-sellers', ['limit' => '1'])['data'][0]['id'] === 2, 'best-seller service reflects updated database sales counts');
    $database->exec('UPDATE offers SET price_cents = 1 WHERE product_id = 2');
    apiCheck(requestApi($database, '/api/homepage/deals', ['limit' => '1'])['data'][0]['id'] === 2, 'deals service reflects updated available offer prices');
    $database->exec('UPDATE products SET sales_count = 999999 WHERE id = 3');
    apiCheck(productIds(requestApi($database, '/api/homepage/best-sellers', ['limit' => '2'])['data']) === [2, 3], 'equal popularity uses product ID as a stable tie-breaker');
    $database->exec("INSERT INTO products SELECT 99, 'no-offers', 'No offers', description, type, 'Test platform', region, genre, image_path, original_price_cents, 0 FROM products WHERE id = 1");
    apiCheck(requestApi($database, '/api/products/99')['data']['is_available'] === false
        && requestApi($database, '/api/products/99/offers')['data'] === []
        && in_array('Test platform', requestApi($database, '/api/filters')['data']['platforms'], true), 'products without offers remain readable and dynamically supply filter options');

    $database->exec('UPDATE offers SET is_active = 0');
    $noStock = requestApi($database, '/api/filters')['data'];
    apiCheck($noStock['price_range']['min_price_cents'] === null && $noStock['price_range']['max_price_cents'] === null
        && count($noStock['platforms']) > 0 && requestApi($database, '/api/homepage/best-sellers')['data'] === []
        && requestApi($database, '/api/homepage/deals')['data'] === [], 'no-stock catalog retains facets but has null price bounds and empty homepage product sections');
    $emptyDatabase = getDatabase(':memory:');
    $emptyDatabase->exec(file_get_contents(__DIR__ . '/../database/schema.sql'));
    apiCheck(catalog($emptyDatabase)['data'] === [] && requestApi($emptyDatabase, '/api/filters')['data']['platforms'] === []
        && requestApi($emptyDatabase, '/api/homepage/banners')['data'] === [], 'empty initialized databases return valid empty results');

    $testLog = tempnam(sys_get_temp_dir(), 'eneba-api-');
    if ($testLog === false) { throw new RuntimeException('Cannot create temporary test log.'); }
    $previousLog = ini_get('error_log');
    ini_set('error_log', $testLog);
    try {
        $uninitialized = requestApi(getDatabase(':memory:'), '/api/products', [], 'GET', 503);
        $unexpected = apiExceptionResponse(new RuntimeException('PRIVATE EXCEPTION DETAILS'));
        apiCheck($uninitialized['error']['code'] === 'database_unavailable'
            && $unexpected['status'] === 500
            && !str_contains(json_encode([$uninitialized, $unexpected]), 'PRIVATE EXCEPTION DETAILS')
            && !str_contains(json_encode($uninitialized), 'no such table'), 'database and unexpected failures use safe JSON 503/500 responses');
    } finally {
        ini_set('error_log', $previousLog);
        unlink($testLog);
    }

    // Optional real HTTP checks run against an already-started development server.
    if (isset($argv[1])) {
        $baseUrl = rtrim($argv[1], '/');
        foreach (array_merge($paths, ['/api/products?platform=Steam&region=Global&type=game&genre=Action%20RPG&min_price_cents=0&max_price_cents=6000&q=cyber&sort=price_asc&page=1&per_page=3']) as $path) {
            $context = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 5]]);
            $json = file_get_contents($baseUrl . $path, false, $context);
            $responseHeaders = http_get_last_response_headers() ?? [];
            $body = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            apiCheck(str_contains($responseHeaders[0] ?? '', '200') && array_key_exists('data', $body)
                && in_array('content-type: application/json; charset=utf-8', array_map('strtolower', $responseHeaders), true)
                && !str_contains($json, 'key_code') && !str_contains($json, 'DEMO-'), 'HTTP GET ' . $path);
        }
        foreach (['cyberpnk' => 1, 'minecrft' => 12] as $search => $id) {
            $body = json_decode(file_get_contents($baseUrl . '/api/products?q=' . $search), true, 512, JSON_THROW_ON_ERROR);
            apiCheck(productIds($body['data']) === [$id], 'HTTP fuzzy search returns the expected product: ' . $search);
        }
        $dealResponse = json_decode(file_get_contents($baseUrl . '/api/products?sort=discount'), true, 512, JSON_THROW_ON_ERROR);
        apiCheck(isset($dealResponse['data']) && count(array_filter($dealResponse['data'], static fn ($product) => !$product['is_available'] || $product['discount_cents'] <= 0)) === 0,
            'HTTP discount catalog includes only available positive-discount products');
        foreach ([['/api/products?page=0', 'GET', 400], ['/api/products?q=a&q=b', 'GET', 400], ['/api/products?q[]=a', 'GET', 400],
            ['/api/products/%30', 'GET', 400], ['/api/products/2147483647', 'GET', 404], ['/api/unknown', 'GET', 404],
            ['/api/products', 'POST', 405], ['/api/products?q=%FF', 'GET', 400], ['/api/products?%FF=value', 'GET', 400]] as [$path, $method, $status]) {
            $context = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 5, 'method' => $method]]);
            $body = json_decode(file_get_contents($baseUrl . $path, false, $context), true, 512, JSON_THROW_ON_ERROR);
            $responseHeaders = http_get_last_response_headers() ?? [];
            apiCheck(str_contains($responseHeaders[0] ?? '', (string) $status) && isset($body['error']['code']), 'HTTP ' . $method . ' ' . $path . ' returns ' . $status);
            if ($status === 405 && !in_array('allow: get', array_map('strtolower', $responseHeaders), true)) {
                throw new RuntimeException('HTTP 405 is missing Allow: GET.');
            }
        }
    }

    echo "\nAll $checks API checks passed. Development data was not modified.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
