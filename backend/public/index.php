<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/database.php';
require_once __DIR__ . '/../src/api.php';
require_once __DIR__ . '/../src/auth/api.php';

try {
    $query = parseApiQuery($_SERVER['QUERY_STRING'] ?? '');
    $database = getDatabase();
    $path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $auth = str_starts_with($path, '/api/auth/');
    // Browsing remains read-only; only authentication routes can write users
    // and attempt counters. No sessions are started for public catalog reads.
    if (!$auth) $database->exec('PRAGMA query_only = ON');
    $handler = $auth ? 'handleAuthRequest' : 'handleApiRequest';
    sendApiResponse($handler(
        $database,
        $_SERVER['REQUEST_METHOD'],
        $path,
        $query,
    ));
} catch (Throwable $error) {
    sendApiResponse(apiExceptionResponse($error));
}
