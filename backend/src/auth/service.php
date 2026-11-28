<?php

declare(strict_types=1);

function authPublicUser(array $user): array
{
    return ['id' => (int) $user['id'], 'email' => $user['email'],
        'display_name' => $user['display_name'], 'created_at' => $user['created_at']];
}

function requireAuthenticatedUser(PDO $database): array
{
    $user = isset($_SESSION['user_id']) ? preparedQuery($database,
        'SELECT id, email, display_name, created_at FROM users WHERE id = :id',
        ['id' => (int) $_SESSION['user_id']])->fetch() : false;
    if ($user === false) {
        unset($_SESSION['user_id'], $_SESSION['last_seen']);
        throw new ApiException(401, 'unauthenticated', 'Please log in to continue.');
    }
    $_SESSION['last_seen'] = time();
    return authPublicUser($user);
}

function reserveLoginAttempt(PDO $database, string $email, string $ip): void
{
    $now = time();
    $keys = [hash('sha256', 'email:' . $email) => 5, hash('sha256', 'ip:' . $ip) => 20];
    $database->beginTransaction();
    try {
        // The first write serializes this short check/reservation transaction.
        preparedQuery($database, 'DELETE FROM auth_rate_limits WHERE window_started <= :expired', ['expired' => $now - 900]);
        foreach ($keys as $key => $limit) {
            $row = preparedQuery($database, 'SELECT attempts, window_started FROM auth_rate_limits WHERE key_hash = :key', ['key' => $key])->fetch();
            if ($row !== false && $row['attempts'] >= $limit) {
                throw new ApiException(429, 'too_many_attempts', 'Too many login attempts. Please try again later.', ['retry_after' => max(1, $row['window_started'] + 900 - $now)]);
            }
            preparedQuery($database, 'INSERT INTO auth_rate_limits (key_hash, attempts, window_started) VALUES (:key, 1, :now) '
                . 'ON CONFLICT(key_hash) DO UPDATE SET attempts = attempts + 1', ['key' => $key, 'now' => $now]);
        }
        $database->commit();
    } catch (Throwable $error) {
        $database->rollBack();
        throw $error;
    }
}

function registerAuthUser(PDO $database, array $input): array
{
    [$email, $password] = authCredentials($input, true);
    try {
        preparedQuery($database, 'INSERT INTO users (email, display_name, password_hash) VALUES (:email, :name, :hash)',
            ['email' => $email, 'name' => explode('@', $email)[0], 'hash' => password_hash($password, PASSWORD_DEFAULT)]);
    } catch (PDOException $error) {
        if ($error->getCode() !== '23000') throw $error;
        throw new ApiException(409, 'email_exists', 'An account with this email already exists.', ['fields' => ['email' => 'This email is already registered.']]);
    }
    resetAuthSession((int) $database->lastInsertId());
    return requireAuthenticatedUser($database);
}

function loginAuthUser(PDO $database, array $input): array
{
    [$email, $password] = authCredentials($input, false);
    reserveLoginAttempt($database, $email, $_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $user = preparedQuery($database, 'SELECT id, email, display_name, created_at, password_hash FROM users WHERE email = :email', ['email' => $email])->fetch();
    // Public non-account dummy bcrypt hash: equal-cost verification when the
    // email does not exist. It never authenticates or appears in responses.
    $dummy = '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
    $verified = password_verify($password, $user['password_hash'] ?? $dummy);
    if ($user === false || !$verified) {
        throw new ApiException(401, 'invalid_credentials', 'The email or password is incorrect.');
    }
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        preparedQuery($database, 'UPDATE users SET password_hash = :hash WHERE id = :id',
            ['hash' => password_hash($password, PASSWORD_DEFAULT), 'id' => (int) $user['id']]);
    }
    preparedQuery($database, 'DELETE FROM auth_rate_limits WHERE key_hash = :key', ['key' => hash('sha256', 'email:' . $email)]);
    resetAuthSession((int) $user['id']);
    return authPublicUser($user);
}
