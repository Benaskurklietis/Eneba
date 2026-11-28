<?php

declare(strict_types=1);

function authJsonBody(): array
{
    if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
        throw new ApiException(415, 'unsupported_media_type', 'Send account details as JSON.');
    }
    $raw = file_get_contents('php://input', false, null, 0, 4097);
    if ($raw === false || strlen($raw) > 4096) {
        throw new ApiException(413, 'body_too_large', 'The request is too large.');
    }
    try {
        $value = json_decode($raw, false, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new ApiException(400, 'invalid_json', 'The request must contain valid JSON.');
    }
    if (!$value instanceof stdClass) {
        throw new ApiException(400, 'invalid_json', 'The request must be a JSON object.');
    }
    return (array) $value;
}

function authCredentials(array $input, bool $registration): array
{
    $allowed = $registration ? ['email', 'password', 'password_confirmation'] : ['email', 'password'];
    foreach ($input as $key => $value) {
        if (!in_array($key, $allowed, true)) {
            throw new ApiException(400, 'invalid_parameter', 'Unsupported account field.');
        }
    }
    $email = is_string($input['email'] ?? null) ? strtolower(trim($input['email'])) : '';
    $password = $input['password'] ?? null;
    $fields = [];
    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $fields['email'] = 'Enter a valid email address.';
    }
    if (!is_string($password) || $password === '') {
        $fields['password'] = 'Enter your password.';
    } elseif (strlen($password) > 72) {
        $fields['password'] = 'This password is too long. Try fewer characters.';
    } elseif (str_contains($password, "\0") || preg_match('//u', $password) !== 1) {
        $fields['password'] = 'This password contains an unsupported character.';
    } elseif ($registration && preg_match_all('/./us', $password) < 12) {
        $fields['password'] = 'Use at least 12 characters.';
    }
    if ($registration && array_key_exists('password_confirmation', $input)
        && (!is_string($input['password_confirmation']) || $input['password_confirmation'] !== $password)) {
        $fields['password_confirmation'] = 'The passwords do not match.';
    }
    if ($fields !== []) {
        throw new ApiException(422, 'validation_failed', 'Check your account details.', ['fields' => $fields]);
    }
    return [$email, $password];
}
