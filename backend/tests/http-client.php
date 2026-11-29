<?php

declare(strict_types=1);

// Isolated test clients only; never included from public/.
class AuthTestClient
{
    public string $cookie = '';
    public string $token = '';
    public function __construct(public string $base) {}

    public function request(string $path = 'me', string $method = 'GET', mixed $body = null, array $extra = [], bool $csrf = true): array
    {
        $headers = ['Content-Type' => 'application/json'];
        if ($this->cookie !== '') $headers['Cookie'] = $this->cookie;
        if ($csrf && $this->token !== '') $headers['X-CSRF-Token'] = $this->token;
        $headers = array_merge($headers, $extra);
        $context = stream_context_create(['http' => ['method' => $method, 'ignore_errors' => true, 'timeout' => 15, 'follow_location' => 0,
            'header' => implode("\r\n", array_map(fn ($key, $value) => "$key: $value", array_keys($headers), $headers)),
            'content' => $body === null ? '' : (is_string($body) ? $body : json_encode($body, JSON_THROW_ON_ERROR))]]);
        $raw = @file_get_contents($this->base . (str_starts_with($path, '/') ? $path : '/api/auth/' . $path), false, $context);
        $lines = http_get_last_response_headers() ?? [];
        if ($raw === false || !isset($lines[0])) throw new RuntimeException('Test HTTP request failed.');
        preg_match('/\s(\d{3})\s/', $lines[0], $match);
        $responseHeaders = [];
        foreach (array_slice($lines, 1) as $line) {
            if (!str_contains($line, ':')) continue;
            [$name, $value] = explode(':', $line, 2);
            $responseHeaders[strtolower($name)] = trim($value);
        }
        if (isset($responseHeaders['set-cookie'])) $this->cookie = explode(';', $responseHeaders['set-cookie'])[0];
        if (isset($responseHeaders['x-csrf-token'])) $this->token = $responseHeaders['x-csrf-token'];
        return ['status' => (int) $match[1], 'headers' => $responseHeaders, 'body' => json_decode($raw, true, 32, JSON_THROW_ON_ERROR), 'raw' => $raw];
    }
}
