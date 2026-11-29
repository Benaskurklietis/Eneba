<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../database/initialize.php';
require_once __DIR__ . '/../src/purchases/api.php';
require_once __DIR__ . '/http-client.php';

$checks = 0;
function purchaseCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    $GLOBALS['checks']++;
    echo 'PASS: ' . $message . "\n";
}
function purchaseReject(callable $operation, int $status, string $message): void
{
    try { $operation(); }
    catch (ApiException $error) { purchaseCheck($error->status === $status, $message); return; }
    throw new RuntimeException('FAIL: accepted ' . $message);
}
function purchaseDatabase(string $path = ':memory:'): PDO
{
    $database = getDatabase($path);
    initializeDatabase($database);
    $hash = password_hash('checkout test password', PASSWORD_BCRYPT, ['cost' => 4]);
    $query = $database->prepare('INSERT INTO users (id, email, display_name, password_hash) VALUES (?, ?, ?, ?)');
    foreach ([1, 2] as $id) $query->execute([$id, 'buyer' . $id . '@example.test', 'Buyer ' . $id, $hash]);
    return $database;
}
function purchaseSnapshot(PDO $database): array
{
    $snapshot = [];
    foreach (['products', 'offers', 'digital_keys', 'users', 'orders', 'order_items', 'sellers', 'banners', 'checkout_requests'] as $table) {
        $snapshot[$table] = $database->query('SELECT * FROM ' . $table . ' ORDER BY ' . ($table === 'checkout_requests' ? 'token_hash' : 'id'))->fetchAll();
    }
    return $snapshot;
}
function concurrentPurchases(string $root, string $path, array $attempts): array
{
    $tag = bin2hex(random_bytes(4));
    $barrier = $root . '/' . $tag . '.go';
    $processes = [];
    $results = [];
    $lock = getDatabase($path);
    $lock->exec('BEGIN IMMEDIATE');
    try {
        foreach ($attempts as $index => [$user, $token]) {
            $output = $root . '/' . $tag . '-' . $index . '.json';
            $process = proc_open([PHP_BINARY, __DIR__ . '/checkout-worker.php', $path, (string) $user, $token, $barrier, $output],
                [0 => ['pipe', 'r'], 1 => ['file', $root . '/workers.log', 'a'], 2 => ['file', $root . '/workers.log', 'a']], $pipes);
            if (!is_resource($process)) throw new RuntimeException('Cannot start concurrency worker.');
            fclose($pipes[0]);
            $processes[] = $process; $results[] = $output;
        }
        foreach (['.ready', '.started'] as $stage) {
            if ($stage === '.started') file_put_contents($barrier, '1');
            $deadline = microtime(true) + 5;
            do {
                clearstatcache();
                $ready = count(array_filter($results, fn ($file) => is_file($file . $stage))) === count($results);
                if (!$ready) usleep(10000);
            } while (!$ready && microtime(true) < $deadline);
            if (!$ready) throw new RuntimeException('Concurrency workers did not reach barrier.');
        }
        usleep(150000); // Both processes now contend for the held SQLite lock.
        $lock->exec('COMMIT'); $lock = null;
        $responses = [];
        foreach ($processes as $index => $process) {
            if (proc_close($process) !== 0 || !is_file($results[$index])) throw new RuntimeException('Concurrency worker failed.');
            $responses[] = json_decode(file_get_contents($results[$index]), true, 32, JSON_THROW_ON_ERROR);
        }
        $processes = [];
        return $responses;
    } finally {
        if ($lock !== null) $lock->exec('ROLLBACK');
        foreach ($processes as $process) if (is_resource($process)) { proc_terminate($process); proc_close($process); }
    }
}

$root = sys_get_temp_dir() . '/eneba-checkout-' . bin2hex(random_bytes(8));
$server = null;
$database = null;
try {
    mkdir($root, 0700);
    $selection = checkoutItems(['items' => [['offer_id' => 12, 'quantity' => 1], ['offer_id' => 11, 'quantity' => 2], ['offer_id' => 161, 'quantity' => 1]]]);
    purchaseCheck(array_column($selection, 'offer_id') === [11, 12, 161], 'offer selections are canonical and keep different sellers distinct');
    foreach ([[], ['items' => []], ['items' => [['offer_id' => '11', 'quantity' => 1]]], ['items' => [['offer_id' => 11, 'quantity' => 0]]],
        ['items' => [['offer_id' => 11, 'quantity' => 1.5]]], ['items' => [['offer_id' => 11, 'quantity' => 100]]],
        ['items' => [['offer_id' => 11, 'quantity' => 1], ['offer_id' => 11, 'quantity' => 2]]],
        ['items' => [['offer_id' => 11, 'quantity' => 1, 'price_cents' => 1]]], ['items' => $selection, 'total_cents' => 1],
        ['items' => array_fill(0, 51, ['offer_id' => 11, 'quantity' => 1])]] as $invalid) {
        purchaseReject(fn () => checkoutItems($invalid), 422, 'invalid/duplicate/oversized selections or client prices are rejected');
    }
    $database = purchaseDatabase();
    $quote = createCheckoutQuote($database, 1, $selection);
    purchaseCheck($quote['total_cents'] === 15472 && $quote['can_purchase'] && !str_contains(json_encode($quote), 'DEMO-'), 'server quote derives exact integer prices without delivering any keys');
    purchaseCheck($database->query('SELECT token_hash FROM checkout_requests')->fetchColumn() === hash('sha256', $quote['token']), 'quote stores a hash and is bound to its owner');
    purchaseReject(fn () => getCheckoutQuote($database, 2, $quote['token']), 404, 'another user cannot read the quote');
    purchaseReject(fn () => confirmCheckout($database, 2, $quote['token']), 404, 'another user cannot confirm the quote');
    $beforeSales = (int) $database->query('SELECT sales_count FROM products WHERE id=1')->fetchColumn();
    $result = confirmCheckout($database, 1, $quote['token']);
    $order = $result['order'];
    purchaseCheck(!$result['replayed'] && $order['item_count'] === 4 && $order['total_cents'] === 15472 && count($order['items']) === 3, 'one transaction purchases quantities across sellers and gift cards');
    $keys = array_merge(...array_column($order['items'], 'keys'));
    purchaseCheck(count($keys) === 4 && count(array_unique($keys)) === 4 && (int) $database->query('SELECT COUNT(DISTINCT digital_key_id) FROM order_items')->fetchColumn() === 4, 'each purchased unit receives exactly one unique unsold key');
    purchaseCheck((int) $database->query('SELECT sales_count FROM products WHERE id=1')->fetchColumn() === $beforeSales + 3, 'sales counts increase by units across the same product sellers');
    $replayed = confirmCheckout($database, 1, $quote['token']);
    purchaseCheck($replayed['replayed'] && $replayed['order'] === $order && (int) $database->query('SELECT COUNT(*) FROM orders')->fetchColumn() === 1, 'repeated confirmation returns the original order without allocating again');
    $database->exec('UPDATE checkout_requests SET expires_at=0');
    purchaseCheck(confirmCheckout($database, 1, $quote['token'])['order']['id'] === $order['id'], 'completed confirmations remain recoverable after quote expiry');
    purchaseReject(fn () => getOrder($database, 2, $order['id']), 404, 'another user cannot retrieve the order or delivered keys');
    purchaseCheck(getOrderHistory($database, 2, [])['body']['data'] === [], 'another user has an empty history');
    $history = getOrderHistory($database, 1, [])['body'];
    purchaseCheck($history['meta']['total'] === 1 && $history['data'][0]['total_cents'] === 15472 && !str_contains(json_encode($history), 'DEMO-'), 'history contains only owned orders and summaries, never key codes');
    purchaseCheck(getOrderHistory($database, 1, ['page' => '2'])['body']['data'] === [], 'history pagination beyond the end is empty');
    $database->exec("UPDATE products SET name='Edited catalog name' WHERE id=1; UPDATE sellers SET name='Edited seller' WHERE id=1; UPDATE offers SET price_cents=9999 WHERE id=11");
    $snapshot = getOrder($database, 1, $order['id']);
    purchaseCheck($snapshot['items'][0]['product_name'] === 'Cyberpunk 2077' && $snapshot['items'][0]['seller_name'] === 'Pixel Harbor' && $snapshot['items'][0]['unit_price_cents'] === 4499, 'history retains purchase names and prices after catalog edits');
    $before = purchaseSnapshot($database); initializeDatabase($database);
    purchaseCheck(purchaseSnapshot($database) === $before, 'initialization preserves completed orders, keys, users and idempotency records');

    $pages = purchaseDatabase();
    for ($unit = 1; $unit <= 11; $unit++) {
        $review = createCheckoutQuote($pages, 1, [['offer_id' => $unit <= 10 ? 11 : 12, 'quantity' => 1]]);
        confirmCheckout($pages, 1, $review['token']);
    }
    $ids = [];
    for ($page = 1; $page <= 4; $page++) {
        $historyPage = getOrderHistory($pages, 1, ['page' => (string) $page, 'per_page' => '3'])['body'];
        $ids = [...$ids, ...array_column($historyPage['data'], 'id')];
    }
    purchaseCheck($ids === array_reverse(range(1, 11)) && $historyPage['meta']['total'] === 11 && $historyPage['meta']['total_pages'] === 4,
        'history pagination has stable newest-first ordering without gaps or duplicates');
    $pages = null;

    $database = purchaseDatabase();
    $single = [['offer_id' => 11, 'quantity' => 2]];
    foreach ([999999, 13] as $id) {
        if ($id === 13) $database->exec('UPDATE offers SET is_active=0 WHERE id=13');
        purchaseReject(fn () => createCheckoutQuote($database, 1, [['offer_id' => $id, 'quantity' => 1]]), 409, 'missing/inactive offers cannot be quoted');
    }
    purchaseReject(fn () => createCheckoutQuote($database, 1, [['offer_id' => 11, 'quantity' => 11]]), 409, 'insufficient stock cannot be quoted');
    $expired = createCheckoutQuote($database, 1, $single);
    $database->exec('UPDATE checkout_requests SET expires_at=0');
    purchaseReject(fn () => confirmCheckout($database, 1, $expired['token']), 410, 'expired pending quote cannot purchase');
    $changed = createCheckoutQuote($database, 1, $single);
    $database->exec('UPDATE offers SET price_cents=4999 WHERE id=11');
    purchaseReject(fn () => confirmCheckout($database, 1, $changed['token']), 409, 'changed price requires explicit cart review');
    $database->exec('UPDATE offers SET price_cents=4499 WHERE id=11');
    purchaseReject(fn () => confirmCheckout($database, 1, $changed['token']), 410, 'rejected quote cannot become valid again if the price is restored');
    $stock = createCheckoutQuote($database, 1, $single);
    $database->exec('DELETE FROM digital_keys WHERE id=1110');
    purchaseReject(fn () => confirmCheckout($database, 1, $stock['token']), 409, 'stock changes require review even when quantity still fits');
    $short = createCheckoutQuote($database, 1, $single);
    $database->exec('DELETE FROM digital_keys WHERE offer_id=11 AND id<>1101');
    purchaseReject(fn () => confirmCheckout($database, 1, $short['token']), 409, 'stock lost after quote cannot oversell');
    purchaseCheck((int) $database->query('SELECT COUNT(*) FROM orders')->fetchColumn() === 0 && (int) $database->query('SELECT COUNT(*) FROM order_items')->fetchColumn() === 0, 'all rejected confirmations leave orders and items untouched');

    foreach (['items', 'receipt'] as $failure) {
        $database = purchaseDatabase();
        $quote = createCheckoutQuote($database, 1, $selection);
        $before = purchaseSnapshot($database);
        $sql = $failure === 'items'
            ? "CREATE TRIGGER test_failure BEFORE INSERT ON order_items WHEN NEW.offer_id=12 BEGIN SELECT RAISE(ABORT,'isolated test failure'); END"
            : "CREATE TRIGGER test_failure BEFORE UPDATE OF order_id ON checkout_requests BEGIN SELECT RAISE(ABORT,'isolated test failure'); END";
        $database->exec($sql);
        try { confirmCheckout($database, 1, $quote['token']); throw new RuntimeException('Rollback fixture unexpectedly succeeded'); }
        catch (PDOException) { purchaseCheck(purchaseSnapshot($database) === $before, 'failure during ' . $failure . ' rolls back every order, item, sales and receipt write'); }
        $database->exec('DROP TRIGGER test_failure');
        purchaseCheck(confirmCheckout($database, 1, $quote['token'])['order']['item_count'] === 4, 'same confirmation can safely retry after rollback');
    }

    foreach (['same', 'last-stock', 'separate'] as $race) {
        $path = $root . '/' . $race . '.sqlite';
        $database = purchaseDatabase($path);
        if ($race === 'last-stock') $database->exec('DELETE FROM digital_keys WHERE offer_id=11 AND id NOT IN (1101,1102)');
        $first = createCheckoutQuote($database, 1, $single);
        $second = $race === 'same' ? $first : createCheckoutQuote($database, 2, $race === 'separate' ? [['offer_id' => 12, 'quantity' => 1]] : $single);
        $responses = concurrentPurchases($root, $path, [[1, $first['token']], [$race === 'same' ? 1 : 2, $second['token']]]);
        $statuses = array_column($responses, 'status'); sort($statuses);
        purchaseCheck($statuses === ($race === 'last-stock' ? [200, 409] : [200, 200]), 'real concurrent processes: ' . $race . ' confirmations produce correct results');
        $expectedOrders = $race === 'separate' ? 2 : 1;
        $expectedItems = $race === 'separate' ? 3 : 2;
        purchaseCheck((int) $database->query('SELECT COUNT(*) FROM orders')->fetchColumn() === $expectedOrders
            && (int) $database->query('SELECT COUNT(*) FROM order_items')->fetchColumn() === $expectedItems
            && (int) $database->query('SELECT COUNT(DISTINCT digital_key_id) FROM order_items')->fetchColumn() === $expectedItems,
            'concurrent ' . $race . ' creates complete orders without duplicate keys or overselling');
        purchaseCheck($database->query('PRAGMA foreign_key_check')->fetchAll() === [], 'concurrent ' . $race . ' preserves relationships');
    }

    $database = purchaseDatabase($root . '/app.sqlite');
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if (!$socket) throw new RuntimeException('Cannot allocate isolated HTTP port.');
    $address = stream_socket_get_name($socket, false); fclose($socket);
    $environment = getenv(); $environment['ENEBA_AUTH_TEST_ROOT'] = $root;
    $server = proc_open([PHP_BINARY, '-S', $address, '-t', dirname(__DIR__) . '/public', __DIR__ . '/auth-router.php'],
        [0 => ['pipe', 'r'], 1 => ['file', $root . '/http.log', 'a'], 2 => ['file', $root . '/http.log', 'a']], $pipes, null, $environment);
    if (!is_resource($server)) throw new RuntimeException('Cannot start isolated HTTP server.');
    fclose($pipes[0]);
    for ($wait = 0; $wait < 50; $wait++) {
        $ready = @fsockopen('tcp://' . $address, timeout: 0.1);
        if ($ready) { fclose($ready); break; } usleep(100000);
    }
    $guest = new AuthTestClient('http://' . $address);
    purchaseCheck(($guest->request()['headers']['x-auth-test-fixture'] ?? '') === '1', 'HTTP requests reach the isolated fixture before any mutations');
    foreach ([['/api/checkout/quote', 'POST', ['items' => $selection]], ['/api/checkout', 'POST', ['quote_token' => str_repeat('a', 64)]],
        ['/api/orders', 'GET', null], ['/api/orders/1', 'GET', null], ['/api/checkout/quote/' . str_repeat('a', 64), 'GET', null]] as [$path, $method, $body]) {
        purchaseCheck($guest->request($path, $method, $body)['status'] === 401, 'unauthenticated request rejected: ' . $path);
    }
    $buyer = new AuthTestClient($guest->base); $buyer->request();
    purchaseCheck($buyer->request('login', 'POST', ['email' => 'buyer1@example.test', 'password' => 'checkout test password'])['status'] === 200, 'buyer authenticates with the existing session API');
    foreach (['/api/checkout', '/api/checkout/quote'] as $path) {
        purchaseCheck($buyer->request($path, 'POST', (object) [], csrf: false)['status'] === 403, 'checkout state changes require CSRF: ' . $path);
        purchaseCheck($buyer->request($path)['headers']['allow'] === 'POST', 'checkout rejects write-through-GET');
    }
    purchaseCheck($buyer->request('/api/checkout/quote', 'POST', ['items' => $selection], ['Origin' => 'https://evil.example'])['status'] === 403, 'checkout rejects a mismatched origin');
    purchaseCheck($buyer->request('/api/checkout/quote', 'POST', ['items' => $selection, 'total_cents' => 1])['status'] === 422, 'HTTP quote rejects client totals');
    purchaseCheck($buyer->request('/api/checkout/quote', 'POST', '{bad')['status'] === 400, 'checkout rejects malformed JSON');
    purchaseCheck($buyer->request('/api/checkout/quote', 'POST', ['items' => $selection], ['Content-Type' => 'text/plain'])['status'] === 415, 'checkout accepts JSON only');
    $quoteReply = $buyer->request('/api/checkout/quote', 'POST', ['items' => $selection]);
    $token = $quoteReply['body']['data']['quote']['token'];
    purchaseCheck($quoteReply['status'] === 200 && !str_contains($quoteReply['raw'], 'DEMO-'), 'HTTP quote returns public review data only');
    purchaseCheck($buyer->request('/api/checkout/quote/' . $token)['body']['data']['quote']['token'] === $token, 'pending quote is restored after a new request');
    purchaseCheck($buyer->request('/api/checkout', 'POST', ['quote_token' => $token, 'items' => $selection])['status'] === 422, 'confirmation cannot swap selections or submit extra payment fields');
    $purchased = $buyer->request('/api/checkout', 'POST', ['quote_token' => $token]);
    $id = $purchased['body']['data']['order']['id'];
    purchaseCheck($purchased['status'] === 201 && $purchased['body']['data']['order']['item_count'] === 4, 'HTTP confirmation creates and delivers a complete order');
    purchaseCheck(($purchased['headers']['cache-control'] ?? '') === 'no-store', 'key responses cannot be cached');
    purchaseCheck($buyer->request('/api/checkout', 'POST', ['quote_token' => $token])['status'] === 200 && (int) $database->query('SELECT COUNT(*) FROM orders')->fetchColumn() === 1, 'HTTP repeated submit is idempotent');
    purchaseCheck($buyer->request('/api/checkout/quote/' . $token)['body']['data']['quote']['order_id'] === $id, 'completed quote recovers order after a lost response');
    $details = $buyer->request('/api/orders/' . $id);
    purchaseCheck($details['status'] === 200 && $details['body']['data']['order'] === $purchased['body']['data']['order'], 'owner retrieves the same purchased keys after refresh');
    $history = $buyer->request('/api/orders');
    purchaseCheck($history['status'] === 200 && count($history['body']['data']) === 1 && !str_contains($history['raw'], 'DEMO-'), 'HTTP history exposes owned purchase summaries without keys');
    foreach (['/api/orders?page=0', '/api/orders?per_page=51', '/api/orders/abc', '/api/orders/01'] as $path) purchaseCheck($buyer->request($path)['status'] === 400, 'invalid private pagination/ID is rejected');
    $other = new AuthTestClient($guest->base); $other->request();
    $other->request('login', 'POST', ['email' => 'buyer2@example.test', 'password' => 'checkout test password']);
    foreach (['/api/orders/' . $id, '/api/checkout/quote/' . $token] as $path) {
        $reply = $other->request($path);
        purchaseCheck($reply['status'] === 404 && !str_contains($reply['raw'], 'DEMO-'), 'another user receives no order/quote/key information');
    }
    purchaseCheck($other->request('/api/checkout', 'POST', ['quote_token' => $token])['status'] === 404, 'another user cannot replay a purchase token');
    purchaseCheck($other->request('/api/orders')['body']['data'] === [], 'HTTP empty order history is handled');
    $buyer->request('logout', 'POST', (object) []);
    purchaseCheck($buyer->request('/api/orders/' . $id)['status'] === 401, 'logged-out sessions cannot retrieve delivered keys');
    purchaseCheck($guest->request('/api/products')['status'] === 200 && !str_contains($guest->request('/api/products/1/offers')['raw'], 'DEMO-'), 'public catalog remains available and never exposes delivered codes');
    purchaseCheck(!preg_match('/PHP (Warning|Deprecated|Fatal|Parse)/', file_get_contents($root . '/http.log')), 'purchase HTTP requests emit no PHP diagnostics');
    echo "All $checks checkout checks passed using isolated databases, including real concurrent PHP processes.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n"); $failed = true;
} finally {
    $database = null;
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    if (is_dir($root) && realpath(dirname($root)) === realpath(sys_get_temp_dir()) && str_starts_with(basename($root), 'eneba-checkout-')) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        rmdir($root);
    }
}
exit(isset($failed) ? 1 : 0);
