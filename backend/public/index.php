<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/database.php';
require_once __DIR__ . '/../src/router.php';

try {
    $query = parseApiQuery($_SERVER['QUERY_STRING'] ?? '');
    $database = getDatabase();
    $path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    sendApiResponse(dispatchApiRequest(
        $database,
        $_SERVER['REQUEST_METHOD'],
        $path,
        $query,
    ));
} catch (Throwable $error) {
    sendApiResponse(apiExceptionResponse($error));
}
