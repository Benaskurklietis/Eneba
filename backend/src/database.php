<?php

declare(strict_types=1);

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
    // SQLite LIKE only folds ASCII case. PCRE's Unicode matching also handles
    // names such as Ragnarök. preg_quote makes every query a literal fragment.
    $database->createFunction('product_name_contains', static fn (string $name, string $fragment): int =>
        preg_match('/' . preg_quote($fragment, '/') . '/iu', $name) === 1 ? 1 : 0, 2);

    return $database;
}
