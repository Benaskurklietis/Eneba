<?php

declare(strict_types=1);

require_once __DIR__ . '/http.php';

function invalidParameter(string $name, string $message): never
{
    if (strlen($name) > 200 || preg_match('//u', $name) !== 1) {
        $name = 'query';
    }
    throw new ApiException(400, 'invalid_parameter', $message, ['parameter' => $name]);
}

function parseApiQuery(string $queryString): array
{
    // Parsing the flat query explicitly rejects duplicate keys and arrays,
    // rather than silently accepting PHP's last-value-wins normalization.
    $query = [];
    foreach (explode('&', $queryString) as $pair) {
        if ($pair === '') {
            continue;
        }
        if (preg_match('/%(?![0-9a-f]{2})/i', $pair)) {
            invalidParameter('query', 'Invalid percent encoding in query string.');
        }
        [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
        $name = urldecode($name);
        if (strpbrk($name, '[]') !== false || array_key_exists($name, $query)) {
            invalidParameter($name, 'Repeated query parameters and arrays are not supported.');
        }
        $query[$name] = urldecode($value);
    }
    return $query;
}

function validateQueryKeys(array $query, array $allowed): void
{
    foreach ($query as $name => $value) {
        if (!in_array($name, $allowed, true)) {
            invalidParameter((string) $name, 'Unknown query parameter.');
        }
        if (!is_string($value)) {
            invalidParameter($name, 'Query parameters must be single string values, not arrays.');
        }
    }
}

function integerParameter(string $value, string $name, int $minimum, int $maximum): int
{
    if (!preg_match('/^(0|[1-9][0-9]*)$/D', $value)
        || strlen($value) > strlen((string) $maximum)
        || (int) $value < $minimum || (int) $value > $maximum) {
        invalidParameter($name, "$name must be an integer between $minimum and $maximum.");
    }
    return (int) $value;
}

function textParameter(string $value, string $name, bool $allowEmpty = false): string
{
    if (strlen($value) > 200 || preg_match('//u', $value) !== 1
        || preg_match('/[\x00-\x1F\x7F]/u', $value)) {
        invalidParameter($name, "$name must be valid text of at most 200 UTF-8 bytes, without control characters.");
    }
    $value = trim($value);
    if (!$allowEmpty && $value === '') {
        invalidParameter($name, "$name must not be empty.");
    }
    return $value;
}

function catalogParameters(array $query): array
{
    validateQueryKeys($query, ['platform', 'region', 'type', 'genre', 'min_price_cents', 'max_price_cents', 'sort', 'q', 'page', 'per_page']);
    $parameters = [
        'page' => integerParameter($query['page'] ?? '1', 'page', 1, 1000000),
        'per_page' => integerParameter($query['per_page'] ?? '12', 'per_page', 1, 100),
        'sort' => $query['sort'] ?? 'popularity_desc',
    ];
    if (!in_array($parameters['sort'], ['price_asc', 'price_desc', 'popularity_asc', 'popularity_desc', 'name_asc', 'name_desc', 'discount'], true)) {
        invalidParameter('sort', 'sort must be price_asc, price_desc, popularity_asc, popularity_desc, name_asc, name_desc or discount.');
    }
    foreach (['platform', 'region', 'type', 'genre', 'q'] as $name) {
        if (isset($query[$name])) {
            $parameters[$name] = textParameter($query[$name], $name, $name === 'q');
        }
    }
    if (isset($parameters['type']) && !in_array($parameters['type'], ['game', 'gift_card'], true)) {
        invalidParameter('type', 'type must be game or gift_card.');
    }
    foreach (['min_price_cents', 'max_price_cents'] as $name) {
        if (isset($query[$name])) {
            $parameters[$name] = integerParameter($query[$name], $name, 0, 2147483647);
        }
    }
    if (isset($parameters['min_price_cents'], $parameters['max_price_cents'])
        && $parameters['min_price_cents'] > $parameters['max_price_cents']) {
        invalidParameter('min_price_cents', 'min_price_cents must not exceed max_price_cents.');
    }
    return $parameters;
}

function homepageLimit(array $query): int
{
    validateQueryKeys($query, ['limit']);
    return integerParameter($query['limit'] ?? '8', 'limit', 1, 20);
}
