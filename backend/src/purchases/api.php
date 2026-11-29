<?php

declare(strict_types=1);

require_once __DIR__ . '/../auth/api.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/orders.php';
require_once __DIR__ . '/checkout.php';

function handlePurchaseRequest(PDO $database, string $method, string $path, array $query = [], ?string $sessionDirectory = null): array
{
    $expected = 'GET';
    $csrf = null;
    try {
        $quotePath = preg_match('~^/api/checkout/quote/([^/]+)$~D', $path, $quoteMatch);
        $orderPath = preg_match('~^/api/orders/([^/]+)$~D', $path, $orderMatch);
        if (!in_array($path, ['/api/checkout', '/api/checkout/quote', '/api/orders'], true) && !$quotePath && !$orderPath) {
            throw new ApiException(404, 'endpoint_not_found', 'Endpoint not found.');
        }
        $expected = in_array($path, ['/api/checkout', '/api/checkout/quote'], true) ? 'POST' : 'GET';
        startAuthSession($sessionDirectory);
        $csrf = $_SESSION['csrf_token'];
        if ($method !== $expected) throw new ApiException(405, 'method_not_allowed', 'Method not allowed.');
        $user = requireAuthenticatedUser($database);
        if ($method === 'POST') validateAuthCsrf();
        // Session files must not serialize purchases: SQLite protects inventory.
        session_write_close();
        if ($path !== '/api/orders') validateQueryKeys($query, []);
        if ($method === 'POST') {
            $input = readJsonBody();
            if ($path === '/api/checkout/quote') {
                $response = apiSuccess(['quote' => createCheckoutQuote($database, $user['id'], checkoutItems($input))]);
            } else {
                if (array_keys($input) !== ['quote_token']) throw new ApiException(422, 'invalid_checkout', 'Confirm the server quote; do not submit prices, totals or payment details.');
                $result = confirmCheckout($database, $user['id'], checkoutToken($input['quote_token']));
                $response = apiSuccess($result);
                $response['status'] = $result['replayed'] ? 200 : 201;
            }
        } else {
            $database->beginTransaction();
            try {
                if ($path === '/api/orders') $response = getOrderHistory($database, $user['id'], $query);
                elseif ($orderPath) $response = apiSuccess(['order' => getOrder($database, $user['id'], integerParameter($orderMatch[1], 'id', 1, 2147483647))]);
                else $response = apiSuccess(['quote' => getCheckoutQuote($database, $user['id'], checkoutToken($quoteMatch[1]))]);
                $database->commit();
            } catch (Throwable $error) { $database->rollBack(); throw $error; }
        }
    } catch (Throwable $error) {
        if ($error instanceof PDOException && in_array($error->errorInfo[1] ?? null, [5, 6], true)) {
            $response = apiError(503, 'checkout_busy', 'Another update is in progress. Retry the same confirmation in a moment.');
            $response['headers']['Retry-After'] = '1';
        } elseif ($error instanceof PDOException) {
            error_log((string) $error);
            $response = apiError(503, 'purchase_unavailable', $method === 'POST'
                ? 'The purchase service is unavailable. Retry the same confirmation in a moment.'
                : 'Your orders are temporarily unavailable. Please try again.');
        } else $response = apiExceptionResponse($error);
        if ($response['status'] === 405) $response['headers']['Allow'] = $expected;
    }
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    if ($csrf !== null) $response['headers']['X-CSRF-Token'] = $csrf;
    return $response;
}
