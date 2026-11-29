<?php

declare(strict_types=1);

// Independent PHP processes exercise real SQLite locking, including Windows
// where the development HTTP server has no multi-worker mode.
if (PHP_SAPI !== 'cli' || count($argv) !== 6) exit(1);
[$script, $path, $user, $token, $barrier, $resultPath] = $argv;
$root = realpath(dirname($path));
if (!$root || !str_starts_with(basename($root), 'eneba-checkout-') || realpath(dirname($root)) !== realpath(sys_get_temp_dir())
    || realpath(dirname($barrier)) !== $root || realpath(dirname($resultPath)) !== $root) exit(1);
require_once __DIR__ . '/../src/database.php';
require_once __DIR__ . '/../src/purchases/api.php';
file_put_contents($resultPath . '.ready', '1');
$deadline = microtime(true) + 10;
while (!is_file($barrier) && microtime(true) < $deadline) usleep(10000);
if (!is_file($barrier)) exit(1);
file_put_contents($resultPath . '.started', '1');
try {
    $response = confirmCheckout(getDatabase($path), (int) $user, checkoutToken($token));
    $result = ['status' => 200, 'order_id' => $response['order']['id'], 'replayed' => $response['replayed']];
} catch (ApiException $error) {
    $result = ['status' => $error->status, 'code' => $error->errorCode];
} catch (Throwable) {
    $result = ['status' => 500];
}
file_put_contents($resultPath, json_encode($result, JSON_THROW_ON_ERROR));
