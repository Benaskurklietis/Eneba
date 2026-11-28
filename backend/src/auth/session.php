<?php

declare(strict_types=1);

function authCookieSecure(array $server): bool
{
    $https = in_array(strtolower((string) ($server['HTTPS'] ?? '')), ['on', '1'], true);
    $host = parse_url('http://' . ($server['HTTP_HOST'] ?? ''), PHP_URL_HOST);
    $local = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)
        && in_array($server['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    // Production is Secure even behind a TLS-terminating proxy. Only genuine
    // loopback HTTP development is exempt; forwarded headers are not trusted.
    return $https || !$local;
}

function startAuthSession(?string $directory = null): void
{
    $directory ??= dirname(__DIR__, 2) . '/storage/sessions';
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Cannot create private session directory.');
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.gc_maxlifetime', '1800');
    // Host cleanup jobs may only know PHP's default session directory.
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');
    session_save_path($directory);
    session_name('BMSESSID');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'secure' => authCookieSecure($_SERVER),
        'httponly' => true, 'samesite' => 'Lax',
    ]);
    if (!session_start()) {
        throw new RuntimeException('Cannot start session.');
    }
    if (isset($_SESSION['user_id']) && time() - ($_SESSION['last_seen'] ?? 0) >= 1800) {
        resetAuthSession();
    }
    $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
}

function resetAuthSession(?int $userId = null): void
{
    $_SESSION = [];
    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Cannot rotate session.');
    }
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    if ($userId !== null) {
        $_SESSION['user_id'] = $userId;
        $_SESSION['last_seen'] = time();
    }
}

function validateAuthCsrf(): void
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        throw new ApiException(403, 'csrf_invalid', 'Your session changed. Please try again.');
    }
    if (isset($_SERVER['HTTP_ORIGIN'])) {
        $expected = (authCookieSecure($_SERVER) ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '');
        if (strtolower($_SERVER['HTTP_ORIGIN']) !== strtolower($expected)) {
            throw new ApiException(403, 'origin_invalid', 'This request is not allowed.');
        }
    }
}
