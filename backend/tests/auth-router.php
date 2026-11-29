<?php

declare(strict_types=1);

// CLI-server fixture only. It cannot be used by Apache or change app.sqlite.
$fixture = getenv('ENEBA_AUTH_TEST_ROOT');
if (PHP_SAPI !== 'cli-server' || !$fixture || !is_dir($fixture)) {
    http_response_code(404);
    exit;
}
header('X-Auth-Test-Fixture: 1');
require_once __DIR__ . '/../src/database.php';
require_once __DIR__ . '/../src/router.php';

try {
    $database = getDatabase($fixture . '/app.sqlite');
    $path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $query = parseApiQuery($_SERVER['QUERY_STRING'] ?? '');
    $response = dispatchApiRequest($database, $_SERVER['REQUEST_METHOD'], $path, $query, $fixture . '/sessions');
    sendApiResponse($response);
} catch (Throwable $error) {
    sendApiResponse(apiExceptionResponse($error));
}
