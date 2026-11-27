<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/database.php';
require_once __DIR__ . '/../src/api.php';

try {
    $query = parseApiQuery($_SERVER['QUERY_STRING'] ?? '');
    $database = getDatabase();
    // Defense against accidental writes: this connection serves GET requests only.
    $database->exec('PRAGMA query_only = ON');
    sendApiResponse(handleApiRequest(
        $database,
        $_SERVER['REQUEST_METHOD'],
        (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH),
        $query,
    ));
} catch (Throwable $error) {
    sendApiResponse(apiExceptionResponse($error));
}
