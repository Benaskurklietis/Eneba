<?php

declare(strict_types=1);

require_once __DIR__ . '/../database/initialize.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    echo 'PASS: ' . $message . "\n";
}

function reject(PDO $database, string $sql, array $parameters, string $message): void
{
    try {
        $database->prepare($sql)->execute($parameters);
    } catch (PDOException $error) {
        // Integrity failures only; a SQL syntax error must never count as a pass.
        if ($error->getCode() !== '23000') {
            throw $error;
        }
        check(true, $message);
        return;
    }
    throw new RuntimeException('FAIL: invalid data accepted: ' . $message);
}

function snapshot(PDO $database): array
{
    $rows = [];
    foreach (['products', 'sellers', 'offers', 'digital_keys', 'users', 'orders', 'order_items', 'banners'] as $table) {
        $rows[$table] = $database->query('SELECT * FROM ' . $table . ' ORDER BY id')->fetchAll();
    }
    return $rows;
}

function availableKeys(PDO $database): int
{
    return (int) $database->query(
        'SELECT COUNT(*) FROM digital_keys k WHERE NOT EXISTS '
        . '(SELECT 1 FROM order_items i WHERE i.digital_key_id = k.id)'
    )->fetchColumn();
}

try {
    // Completely isolated: tests never open, reset, or change app.sqlite.
    $database = getDatabase(':memory:');
    initializeDatabase($database);

    $expectedCounts = ['products' => 20, 'sellers' => 5, 'offers' => 61, 'digital_keys' => 610,
        'users' => 0, 'orders' => 0, 'order_items' => 0, 'banners' => 3];
    foreach ($expectedCounts as $table => $count) {
        check((int) $database->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn() === $count, $table . ': ' . $count . ' initial rows');
    }
    $expectedNames = [
        'Cyberpunk 2077', 'Red Dead Redemption 2', 'Grand Theft Auto V', 'Elden Ring',
        'Hogwarts Legacy', 'The Witcher 3', "Baldur's Gate 3", 'Terraria', 'Stardew Valley',
        'Forza Horizon 5', 'Halo Infinite', 'Minecraft', 'God of War Ragnarök', 'Gran Turismo 7',
        'Super Mario Odyssey', 'Steam Gift Card 20 EUR', 'Steam Gift Card 50 EUR',
        'Xbox Gift Card 25 EUR', 'PlayStation Gift Card 20 EUR', 'Nintendo eShop Gift Card 50 EUR',
    ];
    check($database->query('SELECT name FROM products ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) === $expectedNames, 'all twenty requested product names, including Unicode, are exact');
    check((int) $database->query("SELECT COUNT(*) FROM products WHERE type = 'game'")->fetchColumn() === 15, '15 video games');
    check((int) $database->query("SELECT COUNT(*) FROM products WHERE type = 'gift_card' AND genre IS NULL")->fetchColumn() === 5, '5 gift cards without a genre');
    check($database->query('SELECT product_id FROM offers GROUP BY product_id HAVING COUNT(*) NOT BETWEEN 2 AND 4')->fetchAll() === [], 'each product has 2-4 distinct seller offers');
    check($database->query('SELECT offer_id FROM digital_keys GROUP BY offer_id HAVING COUNT(*) != 10')->fetchAll() === [], 'each offer has exactly 10 keys');
    check((int) $database->query('SELECT COUNT(DISTINCT key_code) FROM digital_keys')->fetchColumn() === 610, 'all 610 demo key codes are unique');
    check((int) $database->query("SELECT COUNT(*) FROM digital_keys WHERE key_code NOT LIKE 'DEMO-%-NOT-VALID'")->fetchColumn() === 0, 'keys are explicitly labelled as invalid demo codes');
    check((int) $database->query('SELECT COUNT(DISTINCT platform) FROM products')->fetchColumn() >= 5
        && (int) $database->query('SELECT COUNT(DISTINCT region) FROM products')->fetchColumn() === 3
        && (int) $database->query('SELECT COUNT(DISTINCT genre) FROM products')->fetchColumn() >= 5, 'platform, region and genre diversity');
    check($database->query("SELECT id FROM products WHERE typeof(original_price_cents) != 'integer' UNION ALL SELECT id FROM offers WHERE typeof(price_cents) != 'integer'")->fetchAll() === [], 'all seeded monetary values are integer cents');

    $publicDirectory = dirname(__DIR__, 2) . '/frontend/public';
    foreach ($database->query('SELECT image_path FROM products UNION SELECT image_path FROM banners')->fetchAll(PDO::FETCH_COLUMN) as $path) {
        check(is_file($publicDirectory . $path), 'local asset exists: ' . $path);
    }
    check(realpath(__DIR__ . '/../storage') !== realpath(__DIR__ . '/../public'), 'database storage is outside backend/public');

    $firstSeed = snapshot($database);
    initializeDatabase($database);
    check(snapshot($database) === $firstSeed, 'second initialization leaves every seeded row unchanged');

    // Add a real password hash and an isolated completed purchase fixture.
    $hash = password_hash('database-test-password', PASSWORD_DEFAULT);
    $database->prepare('INSERT INTO users (id, email, display_name, password_hash) VALUES (1, ?, ?, ?)')
        ->execute(['buyer@example.test', 'Test buyer', $hash]);
    check(password_verify('database-test-password', $hash), 'PHP password hashing and verification');
    $database->exec('INSERT INTO orders (id, user_id) VALUES (1, 1), (2, 1)');
    $itemSql = 'INSERT INTO order_items (id, order_id, offer_id, digital_key_id, purchase_price_cents, product_name_snapshot, seller_name_snapshot) VALUES (?, ?, ?, ?, ?, ?, ?)';
    $database->prepare($itemSql)->execute([1, 1, 11, 1101, 4499, 'Cyberpunk 2077', 'Pixel Harbor']);
    check(availableKeys($database) === 609, 'one purchase removes exactly one key from available inventory');

    reject($database, $itemSql, [2, 2, 11, 1101, 4499, 'Cyberpunk 2077', 'Pixel Harbor'], 'a key cannot be assigned to two order items');
    reject($database, $itemSql, [2, 2, 12, 1102, 4499, 'Cyberpunk 2077', 'Quest Lantern'], 'a key from another offer cannot be delivered');
    reject($database, $itemSql, [2, 999, 11, 1102, 4499, 'Cyberpunk 2077', 'Pixel Harbor'], 'order items require an existing order');
    reject($database, $itemSql, [2, 2, 11, 999999, 4499, 'Cyberpunk 2077', 'Pixel Harbor'], 'order items require an existing digital key');
    reject($database, $itemSql, [2, 2, 11, 1102, -1, 'Cyberpunk 2077', 'Pixel Harbor'], 'negative purchase prices are rejected');
    reject($database, $itemSql, [2, 2, 11, 1102, 12.34, 'Cyberpunk 2077', 'Pixel Harbor'], 'fractional purchase cents are rejected');
    reject($database, 'INSERT INTO orders (user_id) VALUES (?)', [999], 'orders require an existing user');
    reject($database, 'UPDATE orders SET currency = ? WHERE id = 1', ['USD'], 'orders use the single supported currency EUR');
    reject($database, 'INSERT INTO offers (product_id, seller_id, price_cents) VALUES (?, ?, ?)', [999, 1, 100], 'offers require an existing product');
    reject($database, 'INSERT INTO offers (product_id, seller_id, price_cents) VALUES (?, ?, ?)', [1, 999, 100], 'offers require an existing seller');
    reject($database, 'INSERT INTO offers (product_id, seller_id, price_cents) VALUES (?, ?, ?)', [1, 1, 100], 'one offer per product and seller');
    reject($database, 'UPDATE offers SET price_cents = ? WHERE id = 11', [-100], 'negative offer prices are rejected');
    reject($database, 'UPDATE offers SET price_cents = ? WHERE id = 11', [12.34], 'fractional offer cents are rejected');
    reject($database, 'UPDATE products SET original_price_cents = ? WHERE id = 1', [12.34], 'fractional original cents are rejected');
    reject($database, 'UPDATE products SET sales_count = ? WHERE id = 1', [-1], 'negative sales counts are rejected');
    reject($database, 'UPDATE products SET type = ? WHERE id = 1', ['physical'], 'unsupported product types are rejected');
    reject($database, 'UPDATE products SET genre = ? WHERE id = 16', ['RPG'], 'gift cards cannot have a game genre');
    reject($database, 'UPDATE sellers SET rating = ? WHERE id = 1', [5.1], 'seller ratings cannot exceed five');
    reject($database, 'UPDATE banners SET is_active = ? WHERE id = 1', [2], 'banner active flags must be boolean integers');
    reject($database, 'INSERT INTO digital_keys (offer_id, key_code) VALUES (?, ?)', [999, 'DEMO-UNKNOWN-NOT-VALID'], 'keys require an existing offer');
    reject($database, 'INSERT INTO digital_keys (offer_id, key_code) VALUES (?, ?)', [11, 'DEMO-0011-01-NOT-VALID'], 'key codes cannot be duplicated');
    reject($database, 'INSERT INTO users (email, display_name, password_hash) VALUES (?, ?, ?)', ['BUYER@example.test', 'Duplicate', $hash], 'email uniqueness ignores ASCII case');
    reject($database, 'INSERT INTO users (email, display_name, password_hash) VALUES (?, ?, ?)', ['other@example.test', 'Other', 'plaintext'], 'obvious plaintext passwords fail the basic hash length guard');
    reject($database, 'DELETE FROM digital_keys WHERE id = ?', [1101], 'a delivered key cannot be deleted');
    reject($database, 'UPDATE digital_keys SET offer_id = ? WHERE id = 1101', [12], 'a delivered key cannot be moved to a different offer');
    reject($database, 'DELETE FROM offers WHERE id = ?', [11], 'an offer with keys cannot be deleted');
    reject($database, 'DELETE FROM orders WHERE id = ?', [1], 'an order with delivered items cannot be deleted');
    reject($database, 'DELETE FROM users WHERE id = ?', [1], 'a user with orders cannot be deleted');

    // Edit live data and add non-seed data, then verify an exact full snapshot.
    $database->exec("UPDATE products SET sales_count = sales_count + 1, name = 'Edited title' WHERE id = 1");
    $database->exec('UPDATE offers SET price_cents = 4321, is_active = 0 WHERE id = 11');
    $database->exec("UPDATE sellers SET name = 'Updated seller' WHERE id = 1");
    $database->exec("UPDATE banners SET title = 'Edited banner', is_active = 0 WHERE id = 1");
    $database->exec("UPDATE digital_keys SET key_code = 'DEMO-EDITED-SOLD-NOT-VALID' WHERE id = 1101");
    $database->exec("INSERT INTO products SELECT 99, 'custom-game', 'Custom game', description, type, platform, region, genre, image_path, original_price_cents, 0 FROM products WHERE id = 2");
    $database->exec('INSERT INTO offers (id, product_id, seller_id, price_cents) VALUES (999, 99, 1, 100)');
    $beforeRerun = snapshot($database);
    initializeDatabase($database);
    initializeDatabase($database);
    check(snapshot($database) === $beforeRerun, 'repeated initialization preserves every live value, user, order, item and sold key');
    check(availableKeys($database) === 609, 'initialization never restores sold inventory');
    check((int) $database->query('SELECT COUNT(*) FROM digital_keys WHERE offer_id = 999')->fetchColumn() === 0, 'initialization does not add demo keys to custom offers');
    check($database->query('SELECT product_name_snapshot FROM order_items WHERE id = 1')->fetchColumn() === 'Cyberpunk 2077'
        && (int) $database->query('SELECT purchase_price_cents FROM order_items WHERE id = 1')->fetchColumn() === 4499, 'purchase snapshots survive catalog and price edits');

    // Simulate the original banner copy in a populated installation. Only its
    // title/subtitle may change; inactive flags, links and purchase data must survive.
    $legacyCopy = [
        [1, 'Find your next adventure', 'Explore our demo game collection across PC and consoles.'],
        [2, 'Discover demo deals', 'Compare fictional seller offers and find a price that suits you.'],
        [3, 'A digital gift for every player', 'Browse demo EUR gift cards for popular gaming platforms.'],
    ];
    $setCopy = $database->prepare('UPDATE banners SET title = ?, subtitle = ? WHERE id = ?');
    foreach ($legacyCopy as [$id, $title, $subtitle]) {
        $setCopy->execute([$title, $subtitle, $id]);
    }
    $expectedRefresh = snapshot($database);
    foreach ($expectedRefresh['banners'] as $index => &$banner) {
        $banner['title'] = $firstSeed['banners'][$index]['title'];
        $banner['subtitle'] = $firstSeed['banners'][$index]['subtitle'];
    }
    unset($banner);
    initializeDatabase($database);
    check(snapshot($database) === $expectedRefresh, 'legacy banner refresh changes only promotional copy and preserves populated marketplace data');
    initializeDatabase($database);
    check(snapshot($database) === $expectedRefresh, 'banner refresh is repeatable without further changes');

    $setCopy->execute(['Custom headline', $legacyCopy[1][2], 2]);
    $setCopy->execute([$legacyCopy[2][1], 'Custom promotional subtitle', 3]);
    $customCopy = snapshot($database);
    initializeDatabase($database);
    check(snapshot($database) === $customCopy, 'banner refresh preserves custom titles and custom subtitles');

    // Make an independent fixture fail halfway through the seed. The earlier
    // product inserts must roll back, and the pre-existing data must survive.
    $broken = getDatabase(':memory:');
    $broken->exec(file_get_contents(__DIR__ . '/../database/schema.sql'));
    $broken->exec("INSERT INTO sellers (id, name, rating) VALUES (99, 'Pixel Harbor', 4.0)");
    try {
        initializeDatabase($broken);
        throw new RuntimeException('FAIL: conflicting seed did not fail');
    } catch (PDOException $error) {
        check($error->getCode() === '23000'
            && !$broken->inTransaction()
            && (int) $broken->query('SELECT COUNT(*) FROM products')->fetchColumn() === 0
            && (int) $broken->query('SELECT COUNT(*) FROM sellers WHERE id = 99')->fetchColumn() === 1,
            'initialization errors roll back the whole seed and preserve pre-existing rows');
    }

    check($database->query('PRAGMA foreign_key_check')->fetchAll() === [], 'all foreign key relationships remain valid');
    check($database->query('PRAGMA integrity_check')->fetchColumn() === 'ok', 'SQLite integrity check');
    echo "\nAll database tests passed. app.sqlite was not modified.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
