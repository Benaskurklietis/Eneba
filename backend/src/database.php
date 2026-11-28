<?php

declare(strict_types=1);

require_once __DIR__ . '/search.php';

function getDatabase(?string $databasePath = null): PDO
{
    // Keep the database outside public/ so HTTP requests cannot download it.
    $databasePath ??= __DIR__ . '/../storage/app.sqlite';
    $database = new Pdo\Sqlite('sqlite:' . $databasePath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $database->exec('PRAGMA foreign_keys = ON');
    $database->exec('PRAGMA busy_timeout = 5000');
    $database->createFunction('product_search_score', 'productSearchScore', 2);

    return $database;
}
