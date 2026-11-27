<?php

declare(strict_types=1);

final class ApiException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }
}

function apiSuccess(array $data, ?array $meta = null): array
{
    $body = ['data' => $data];
    if ($meta !== null) {
        $body['meta'] = $meta;
    }
    return ['status' => 200, 'headers' => [], 'body' => $body];
}

function apiError(int $status, string $code, string $message, array $details = []): array
{
    $error = ['code' => $code, 'message' => $message];
    if ($details !== []) {
        $error['details'] = $details;
    }
    return [
        'status' => $status,
        'headers' => $status === 405 ? ['Allow' => 'GET'] : [],
        'body' => ['error' => $error],
    ];
}

function sendApiResponse(array $response): void
{
    $json = json_encode($response['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    http_response_code($response['status']);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    foreach ($response['headers'] as $name => $value) {
        header($name . ': ' . $value);
    }
    echo $json;
}

function apiExceptionResponse(Throwable $error): array
{
    if ($error instanceof ApiException) {
        return apiError($error->status, $error->errorCode, $error->getMessage(), $error->details);
    }
    error_log((string) $error);
    return $error instanceof PDOException
        ? apiError(503, 'database_unavailable', 'Database unavailable. Check the PHP server terminal.')
        : apiError(500, 'internal_error', 'An unexpected server error occurred.');
}
