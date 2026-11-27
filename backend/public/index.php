<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($path !== '/api/health') {
    http_response_code(404);
    echo json_encode(['error' => 'Endpoint not found.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

try {
    require_once __DIR__ . '/../src/database.php';

    $database = getDatabase();
    $database->query('SELECT 1')->fetchColumn();

    echo json_encode([
        'status' => 'ok',
        'message' => 'React and PHP are connected.',
        'database' => ['driver' => 'sqlite', 'status' => 'connected'],
    ]);
} catch (Throwable $error) {
    error_log((string) $error);
    http_response_code(503);
    echo json_encode(['error' => 'Database unavailable. Check the PHP server terminal.']);
}
