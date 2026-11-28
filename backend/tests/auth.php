<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit;
// Session expiry fixture below uses PHP's session serializer in this CLI process.
ob_start();
require_once __DIR__ . '/../database/initialize.php';
require_once __DIR__ . '/../src/auth/session.php';

function authCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    echo 'PASS: ' . $message . "\n";
}

class AuthTestClient
{
    public string $cookie = '';
    public string $token = '';
    public function __construct(public string $base) {}

    public function request(string $path = 'me', string $method = 'GET', mixed $body = null, array $extra = [], bool $csrf = true): array
    {
        $headers = ['Content-Type' => 'application/json'];
        if ($this->cookie !== '') $headers['Cookie'] = $this->cookie;
        if ($csrf && $this->token !== '') $headers['X-CSRF-Token'] = $this->token;
        $headers = array_merge($headers, $extra);
        $context = stream_context_create(['http' => ['method' => $method, 'ignore_errors' => true, 'timeout' => 15,
            'header' => implode("\r\n", array_map(fn ($key, $value) => "$key: $value", array_keys($headers), $headers)),
            'content' => $body === null ? '' : (is_string($body) ? $body : json_encode($body, JSON_THROW_ON_ERROR))]]);
        $raw = @file_get_contents($this->base . (str_starts_with($path, '/') ? $path : '/api/auth/' . $path), false, $context);
        $lines = http_get_last_response_headers() ?? [];
        if ($raw === false || !isset($lines[0])) throw new RuntimeException('Test HTTP request failed.');
        preg_match('/\s(\d{3})\s/', $lines[0], $match);
        $responseHeaders = [];
        foreach (array_slice($lines, 1) as $line) {
            if (!str_contains($line, ':')) continue;
            [$name, $value] = explode(':', $line, 2);
            $responseHeaders[strtolower($name)] = trim($value);
        }
        if (isset($responseHeaders['set-cookie'])) $this->cookie = explode(';', $responseHeaders['set-cookie'])[0];
        if (isset($responseHeaders['x-csrf-token'])) $this->token = $responseHeaders['x-csrf-token'];
        return ['status' => (int) $match[1], 'headers' => $responseHeaders, 'body' => json_decode($raw, true, 32, JSON_THROW_ON_ERROR), 'raw' => $raw];
    }
}

$root = sys_get_temp_dir() . '/eneba-auth-' . bin2hex(random_bytes(8));
$process = null;
$database = null;
try {
    mkdir($root, 0700);
    $database = getDatabase($root . '/app.sqlite');
    initializeDatabase($database);
    $catalogBefore = [];
    foreach (['products', 'offers', 'digital_keys', 'sellers', 'banners', 'orders', 'order_items'] as $table) {
        $catalogBefore[$table] = $database->query('SELECT * FROM ' . $table . ' ORDER BY id')->fetchAll();
    }
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if ($socket === false) throw new RuntimeException('Cannot allocate test port.');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $environment = getenv();
    $environment['ENEBA_AUTH_TEST_ROOT'] = $root;
    $process = proc_open([PHP_BINARY, '-S', $address, '-t', dirname(__DIR__) . '/public', __DIR__ . '/auth-router.php'],
        [0 => ['pipe', 'r'], 1 => ['file', $root . '/server.log', 'a'], 2 => ['file', $root . '/server.log', 'a']], $pipes, null, $environment);
    if (!is_resource($process)) throw new RuntimeException('Cannot start isolated authentication test server.');
    fclose($pipes[0]);
    $client = new AuthTestClient('http://' . $address);
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $ready = @fsockopen('tcp://' . $address, timeout: 0.1);
        if ($ready) { fclose($ready); break; }
        usleep(100000);
    }
    $reply = $client->request();
    authCheck(($reply['headers']['x-auth-test-fixture'] ?? '') === '1', 'HTTP tests reached their isolated fixture server');
    authCheck($reply['status'] === 401 && $reply['body']['error']['code'] === 'unauthenticated', 'guest /me is unauthorized');
    authCheck(strlen($client->token) === 64 && !str_contains($reply['raw'], $client->cookie), 'CSRF bootstrap header without session information in JSON');
    $cookieHeader = strtolower($reply['headers']['set-cookie'] ?? '');
    authCheck(str_contains($cookieHeader, 'httponly') && str_contains($cookieHeader, 'samesite=lax') && !str_contains($cookieHeader, '; secure'), 'HTTP-only SameSite cookie works on loopback HTTP');
    authCheck(authCookieSecure(['HTTP_HOST' => 'benasmarketplace.alwaysdata.net', 'REMOTE_ADDR' => '10.0.0.1'])
        && authCookieSecure(['HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => '1.2.3.4'])
        && authCookieSecure(['HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => '127.0.0.1', 'HTTPS' => 'on']), 'production, proxy and HTTPS cookies require Secure');
    $fixed = new AuthTestClient($client->base);
    $fixed->cookie = 'BMSESSID=chosen-fake-session-123';
    $fixed->request();
    authCheck($fixed->cookie !== 'BMSESSID=chosen-fake-session-123', 'strict mode replaces an attacker-chosen uninitialized session ID');
    authCheck($client->request('me?unexpected=1')['status'] === 400 && $client->request('missing')['status'] === 404, 'auth query parameters and unknown routes rejected');
    $credentials = ['email' => ' Buyer@Example.test ', 'password' => 'demo password 2026'];
    foreach (['register', 'login', 'logout'] as $path) {
        authCheck($client->request($path, 'POST', (object) [], csrf: false)['status'] === 403, "$path requires CSRF token, including guest requests");
        $wrongMethod = $client->request($path, 'GET');
        authCheck($wrongMethod['status'] === 405 && $wrongMethod['headers']['allow'] === 'POST', "$path rejects GET with Allow: POST");
    }
    authCheck($client->request('me', 'POST', (object) [])['status'] === 405, '/me rejects POST');
    authCheck($client->request('register', 'POST', $credentials, ['Origin' => 'https://evil.example'])['status'] === 403, 'cross-origin mutation is rejected even with a token');
    authCheck($client->request('register', 'POST', $credentials, ['X-CSRF-Token' => 'wrong'])['status'] === 403, 'incorrect CSRF token is rejected');
    authCheck($client->request('register', 'POST', $credentials, ['Content-Type' => 'text/plain'])['status'] === 415, 'non-JSON media type rejected');
    authCheck($client->request('register', 'POST', '{bad')['status'] === 400, 'malformed JSON rejected');
    authCheck($client->request('register', 'POST', '[]')['status'] === 400, 'JSON array rejected');
    authCheck($client->request('register', 'POST', str_repeat(' ', 4097))['status'] === 413, 'oversized body rejected');
    foreach ([[], ['email' => 'bad', 'password' => 'short'], ['email' => [], 'password' => []],
        ['email' => 'valid@example.test', 'password' => str_repeat('a', 73)],
        ['email' => 'valid@example.test', 'password' => str_repeat('🙂', 19)],
        ['email' => 'valid@example.test', 'password' => "long enough\0password"],
        $credentials + ['password_confirmation' => 'does not match']] as $input) {
        authCheck($client->request('register', 'POST', (object) $input)['status'] === 422, 'invalid account input rejected without creating a user');
    }
    authCheck($client->request('register', 'POST', $credentials + ['admin' => true])['status'] === 400, 'unexpected fields rejected');
    $anonymousCookie = $client->cookie;
    $anonymousToken = $client->token;
    $reply = $client->request('register', 'POST', $credentials, ['Origin' => 'http://' . $address]);
    authCheck($reply['status'] === 201 && $reply['body']['data']['user']['email'] === 'buyer@example.test', 'registration normalizes email and authenticates');
    authCheck($client->cookie !== $anonymousCookie && $client->token !== $anonymousToken, 'registration rotates session identifier and CSRF token');
    $row = $database->query('SELECT * FROM users')->fetch();
    authCheck(password_verify($credentials['password'], $row['password_hash']) && $row['password_hash'] !== $credentials['password'], 'only a built-in secure password hash is stored');
    authCheck(array_keys($reply['body']['data']['user']) === ['id', 'email', 'display_name', 'created_at']
        && !str_contains($reply['raw'], $row['password_hash']) && !str_contains($reply['raw'], $credentials['password']), 'user responses expose only public account fields');
    authCheck($client->request()['body']['data']['user']['id'] === (int) $row['id'], 'session persists across independent requests');
    authCheck($client->request('register', 'POST', $credentials)['status'] === 409 && (int) $database->query('SELECT COUNT(*) FROM users')->fetchColumn() === 1, 'duplicate mixed-case email cannot create another account');
    $authenticatedCookie = $client->cookie;
    $reply = $client->request('logout', 'POST', (object) []);
    authCheck($reply['status'] === 200 && $reply['body']['data']['user'] === null && $client->cookie !== $authenticatedCookie, 'logout removes authentication and rotates session');
    authCheck($client->request()['status'] === 401, 'logged out session is unauthorized');
    $replay = new AuthTestClient($client->base);
    $replay->cookie = $authenticatedCookie;
    authCheck($replay->request()['status'] === 401, 'old authenticated cookie cannot be replayed after logout');
    $wrong = ['email' => 'buyer@example.test', 'password' => 'incorrect password'];
    $bad = $client->request('login', 'POST', $wrong);
    $unknown = $client->request('login', 'POST', ['email' => 'unknown@example.test', 'password' => $wrong['password']]);
    authCheck($bad['status'] === 401 && $bad['body'] === $unknown['body'], 'wrong password and unknown email have the same generic response');
    $oldCookie = $client->cookie;
    authCheck($client->request('login', 'POST', $credentials)['status'] === 200 && $client->cookie !== $oldCookie, 'successful login verifies password and regenerates session ID');
    authCheck($client->request('logout', 'POST', ['email' => 'unexpected@example.test'])['status'] === 400
        && $client->request()['status'] === 200, 'invalid logout input does not log the user out');
    $legacyHash = password_hash('old-pass', PASSWORD_BCRYPT, ['cost' => 4]);
    $database->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$legacyHash, $row['id']]);
    authCheck($client->request('login', 'POST', ['email' => $row['email'], 'password' => 'old-pass'])['status'] === 200
        && !password_needs_rehash($database->query('SELECT password_hash FROM users')->fetchColumn(), PASSWORD_DEFAULT), 'existing shorter passwords still log in and old hashes are upgraded');
    $database->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$row['password_hash'], $row['id']]);
    // Expiry is tested by modifying only this fixture's private session file.
    session_save_path($root . '/sessions');
    session_name('BMSESSID');
    session_id(explode('=', $client->cookie, 2)[1]);
    session_start();
    $_SESSION['last_seen'] = time() - 1801;
    session_write_close();
    authCheck($client->request()['status'] === 401, 'idle session expires server-side');
    $database->exec('DELETE FROM auth_rate_limits');
    for ($attempt = 1; $attempt <= 5; $attempt++) {
        authCheck($client->request('login', 'POST', $wrong)['status'] === 401, "failed attempt $attempt is handled");
    }
    $blocked = $client->request('login', 'POST', $credentials);
    authCheck($blocked['status'] === 429 && (int) ($blocked['headers']['retry-after'] ?? 0) > 0, 'sixth account login attempt is throttled with Retry-After');
    $fresh = new AuthTestClient($client->base);
    $fresh->request();
    authCheck($fresh->request('login', 'POST', $credentials)['status'] === 429, 'new cookies do not bypass account throttling');
    $database->exec('UPDATE auth_rate_limits SET window_started = ' . (time() - 901));
    authCheck($fresh->request('login', 'POST', $credentials)['status'] === 200, 'login works again after throttle window expires');
    $database->prepare('INSERT INTO auth_rate_limits VALUES (?, 20, ?) ON CONFLICT(key_hash) DO UPDATE SET attempts=20, window_started=excluded.window_started')
        ->execute([hash('sha256', 'ip:127.0.0.1'), time()]);
    authCheck($client->request('login', 'POST', ['email' => 'other@example.test', 'password' => 'another password'])['status'] === 429, 'IP limit also protects attempts across different accounts');
    authCheck($client->request('/api/products')['status'] === 200 && $client->request('/api/homepage/deals')['status'] === 200, 'public catalog and homepage remain accessible without login');
    foreach ($catalogBefore as $table => $before) authCheck($database->query('SELECT * FROM ' . $table . ' ORDER BY id')->fetchAll() === $before, "authentication preserves $table");
    $usersBefore = $database->query('SELECT * FROM users')->fetchAll();
    $limitsBefore = $database->query('SELECT * FROM auth_rate_limits ORDER BY key_hash')->fetchAll();
    initializeDatabase($database);
    authCheck($database->query('SELECT * FROM users')->fetchAll() === $usersBefore && $database->query('SELECT * FROM auth_rate_limits ORDER BY key_hash')->fetchAll() === $limitsBefore, 'initialization preserves accounts and rate limits');
    $log = file_get_contents($root . '/server.log');
    authCheck(!preg_match('/PHP (Warning|Deprecated|Fatal|Parse)/', $log), 'no PHP warnings or deprecations in HTTP server log');
    echo "Authentication tests passed. All data was isolated from app.sqlite.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    $failed = true;
} finally {
    $database = null;
    if (is_resource($process)) { proc_terminate($process); proc_close($process); }
    // Only our fresh, random fixture directory is traversed and removed.
    if (is_dir($root) && str_starts_with($root, sys_get_temp_dir() . '/eneba-auth-')) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) { $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname()); }
        rmdir($root);
    }
}
exit(isset($failed) ? 1 : 0);
