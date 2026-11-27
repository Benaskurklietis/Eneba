<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/database.php';

function initializeDatabase(PDO $database): void
{
    $version = (string) $database->query('SELECT sqlite_version()')->fetchColumn();
    if (version_compare($version, '3.37.0', '<')) {
        throw new RuntimeException('SQLite 3.37 or newer is required for STRICT tables.');
    }
    if ((int) $database->query('PRAGMA foreign_keys')->fetchColumn() !== 1) {
        throw new RuntimeException('Foreign key enforcement must be enabled before initialization.');
    }

    $database->beginTransaction();

    try {
        foreach (['schema.sql', 'seed.sql'] as $file) {
            $sql = file_get_contents(__DIR__ . '/' . $file);
            if ($sql === false) {
                throw new RuntimeException('Cannot read ' . $file);
            }
            $database->exec($sql);
        }

        if ($database->query('PRAGMA foreign_key_check')->fetchAll() !== []) {
            throw new RuntimeException('Database contains invalid foreign key relationships.');
        }

        $database->commit();
    } catch (Throwable $error) {
        if ($database->inTransaction()) {
            $database->rollBack();
        }
        throw $error;
    }
}

// Also usable by tests, without executing the CLI entry point when required.
if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    try {
        $database = getDatabase();
        initializeDatabase($database);
        echo "Database initialized safely at backend/storage/app.sqlite\n";
        foreach (['products', 'sellers', 'offers', 'digital_keys', 'users', 'orders', 'order_items', 'banners'] as $table) {
            echo $table . ': ' . $database->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn() . "\n";
        }
    } catch (Throwable $error) {
        fwrite(STDERR, 'Initialization failed: ' . $error->getMessage() . "\n");
        exit(1);
    }
}
