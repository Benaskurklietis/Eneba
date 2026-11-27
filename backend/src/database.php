<?php

declare(strict_types=1);

function getDatabase(?string $databasePath = null): PDO
{
    // Keep the database outside public/ so HTTP requests cannot download it.
    $databasePath ??= __DIR__ . '/../storage/app.sqlite';
    $database = new PDO('sqlite:' . $databasePath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $database->exec('PRAGMA foreign_keys = ON');
    $database->exec('PRAGMA busy_timeout = 5000');

    return $database;
}
