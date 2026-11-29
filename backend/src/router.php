<?php

declare(strict_types=1);

require_once __DIR__ . '/api.php';
require_once __DIR__ . '/auth/api.php';
require_once __DIR__ . '/purchases/api.php';

function dispatchApiRequest(PDO $database, string $method, string $path, array $query = [], ?string $sessionDirectory = null): array
{
    if (str_starts_with($path, '/api/auth/')) {
        $database->exec('PRAGMA query_only = OFF');
        return handleAuthRequest($database, $method, $path, $query, $sessionDirectory);
    }
    if ($path === '/api/checkout' || str_starts_with($path, '/api/checkout/') || $path === '/api/orders' || str_starts_with($path, '/api/orders/')) {
        $database->exec('PRAGMA query_only = ' . ($method === 'GET' ? 'ON' : 'OFF'));
        return handlePurchaseRequest($database, $method, $path, $query, $sessionDirectory);
    }
    $database->exec('PRAGMA query_only = ON');
    return handleApiRequest($database, $method, $path, $query);
}
