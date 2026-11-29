<?php

declare(strict_types=1);

// Run over SSH after git pull: php scripts/deploy.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../backend/src/database.php';

function deploymentCommand(string $command): void
{
    echo "\n> $command\n";
    passthru($command, $exitCode);
    if ($exitCode !== 0) {
        throw new RuntimeException('Command failed with exit code ' . $exitCode);
    }
}

function copyFrontendBuild(string $buildDirectory, string $publicDirectory): void
{
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($buildDirectory, FilesystemIterator::SKIP_DOTS),
    );
    foreach ($files as $file) {
        $relative = substr($file->getPathname(), strlen($buildDirectory) + 1);
        if ($relative === 'index.html') {
            continue; // Publish the HTML only after all its assets are in place.
        }
        if (in_array($file->getBasename(), ['index.php', '.htaccess'], true)) {
            throw new RuntimeException('Frontend build must not contain backend control files.');
        }
        $destination = $publicDirectory . '/' . $relative;
        if (!is_dir(dirname($destination)) && !mkdir(dirname($destination), 0755, true) && !is_dir(dirname($destination))) {
            throw new RuntimeException('Cannot create public asset directory.');
        }
        if (!copy($file->getPathname(), $destination)) {
            throw new RuntimeException('Cannot copy frontend asset: ' . $relative);
        }
    }

    $temporaryIndex = $publicDirectory . '/.index.html.deploy';
    if (!copy($buildDirectory . '/index.html', $temporaryIndex)
        || !rename($temporaryIndex, $publicDirectory . '/index.html')) {
        throw new RuntimeException('Cannot publish frontend index.html.');
    }
}

try {
    $projectRoot = dirname(__DIR__);
    $php = escapeshellarg(PHP_BINARY);
    chdir($projectRoot . '/frontend');
    deploymentCommand('npm ci');
    deploymentCommand('npm run lint');
    deploymentCommand('npm test');
    deploymentCommand('npm run build');

    chdir($projectRoot);
    if (!is_file('frontend/dist/index.html') || !is_file('backend/public/.htaccess')) {
        throw new RuntimeException('Missing frontend build or tracked Apache configuration.');
    }
    deploymentCommand($php . ' backend/tests/database.php');
    deploymentCommand($php . ' backend/tests/api.php');
    deploymentCommand($php . ' backend/tests/auth.php');
    deploymentCommand($php . ' backend/tests/checkout.php');

    if (is_file('backend/storage/app.sqlite')) {
        if (!is_dir('backend/backups') && !mkdir('backend/backups', 0700, true) && !is_dir('backend/backups')) {
            throw new RuntimeException('Cannot create private backup directory.');
        }
        $backup = 'backend/backups/app-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.sqlite';
        // VACUUM INTO makes a consistent live snapshot using PDO SQLite only.
        $database = getDatabase();
        $database->prepare('VACUUM INTO :backup')->execute(['backup' => $projectRoot . '/' . $backup]);
        chmod($backup, 0600);
        $database = null;
        echo "\nDatabase backup: $backup\n";
    }

    // Preserve live data; also refresh any banner copy still matching the original defaults.
    deploymentCommand($php . ' backend/database/initialize.php');
    copyFrontendBuild($projectRoot . '/frontend/dist', $projectRoot . '/backend/public');
    echo "\nDeployment complete. Check the public page, /api/health and a React route refresh.\n";
} catch (Throwable $error) {
    fwrite(STDERR, "Deployment stopped: " . $error->getMessage() . "\n");
    exit(1);
}
