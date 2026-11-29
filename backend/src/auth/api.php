<?php

declare(strict_types=1);

require_once __DIR__ . '/../http.php';
require_once __DIR__ . '/../validation.php';
require_once __DIR__ . '/../queries.php';
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/service.php';

function handleAuthRequest(PDO $database, string $method, string $path, array $query = [], ?string $sessionDirectory = null): array
{
    $expected = $path === '/api/auth/me' ? 'GET' : 'POST';
    try {
        if (!in_array($path, ['/api/auth/me', '/api/auth/register', '/api/auth/login', '/api/auth/logout'], true)) {
            throw new ApiException(404, 'endpoint_not_found', 'Endpoint not found.');
        }
        startAuthSession($sessionDirectory);
        validateQueryKeys($query, []);
        if ($method !== $expected) throw new ApiException(405, 'method_not_allowed', 'Method not allowed.');
        if ($method === 'GET') {
            $response = apiSuccess(['user' => requireAuthenticatedUser($database)]);
        } else {
            validateAuthCsrf();
            $input = readJsonBody();
            if ($path === '/api/auth/register') {
                $response = apiSuccess(['user' => registerAuthUser($database, $input)]);
                $response['status'] = 201;
            } elseif ($path === '/api/auth/login') {
                $response = apiSuccess(['user' => loginAuthUser($database, $input)]);
            } else {
                if ($input !== []) throw new ApiException(400, 'invalid_parameter', 'Logout does not accept account fields.');
                resetAuthSession();
                $response = apiSuccess(['user' => null]);
            }
        }
    } catch (Throwable $error) {
        $response = apiExceptionResponse($error);
        if ($response['status'] === 405) $response['headers']['Allow'] = $expected;
        if ($response['status'] === 429) $response['headers']['Retry-After'] = (string) $error->details['retry_after'];
    }
    if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['csrf_token'])) {
        $response['headers']['X-CSRF-Token'] = $_SESSION['csrf_token'];
        session_write_close();
    }
    return $response;
}
