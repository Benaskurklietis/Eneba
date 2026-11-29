-- All prices, sales, sellers, descriptions and activation restrictions below
-- are fictional demo data, not current retail listings or genuine entitlements.
-- Fixed IDs + targeted DO NOTHING preserve existing rows on every rerun.
-- Do not use REPLACE, DELETE, or a stock-replenishment query here.

INSERT INTO products
    (id, slug, name, description, type, platform, region, genre, image_path, original_price_cents, sales_count)
VALUES
    (1, 'cyberpunk-2077', 'Cyberpunk 2077', 'Explore a futuristic city in this single-player action RPG. Demo Steam listing.', 'game', 'Steam', 'Global', 'Action RPG', '/images/products/cyberpunk-2077.svg', 5999, 8400),
    (2, 'red-dead-redemption-2', 'Red Dead Redemption 2', 'A story-driven western adventure. Demo Rockstar Games Launcher listing.', 'game', 'Rockstar Games Launcher', 'Europe', 'Action Adventure', '/images/products/red-dead-redemption-2.svg', 5999, 9200),
    (3, 'grand-theft-auto-v', 'Grand Theft Auto V', 'An open-world action game set in Los Santos. Demo PC listing.', 'game', 'Rockstar Games Launcher', 'Global', 'Action Adventure', '/images/products/grand-theft-auto-v.svg', 2999, 15000),
    (4, 'elden-ring', 'Elden Ring', 'Explore the Lands Between in a challenging action RPG. Demo Steam listing.', 'game', 'Steam', 'Europe', 'Action RPG', '/images/products/elden-ring.svg', 5999, 11000),
    (5, 'hogwarts-legacy', 'Hogwarts Legacy', 'Discover a magical world in a single-player adventure. Demo PlayStation 5 listing.', 'game', 'PlayStation 5', 'North America', 'Action RPG', '/images/products/hogwarts-legacy.svg', 6999, 6300),
    (6, 'the-witcher-3', 'The Witcher 3', 'Follow a monster hunter through a fantasy world. Demo GOG listing.', 'game', 'GOG', 'Global', 'Action RPG', '/images/products/the-witcher-3.svg', 3999, 12300),
    (7, 'baldurs-gate-3', 'Baldur''s Gate 3', 'Build a party and shape a fantasy story through tactical decisions. Demo Steam listing.', 'game', 'Steam', 'Global', 'RPG', '/images/products/baldurs-gate-3.svg', 5999, 10500),
    (8, 'terraria', 'Terraria', 'Dig, build and explore a two-dimensional sandbox world. Demo Steam listing.', 'game', 'Steam', 'Europe', 'Sandbox', '/images/products/terraria.svg', 999, 7800),
    (9, 'stardew-valley', 'Stardew Valley', 'Grow crops, meet neighbours and build a farm. Demo Nintendo Switch listing.', 'game', 'Nintendo Switch', 'Europe', 'Simulation', '/images/products/stardew-valley.svg', 1399, 6900),
    (10, 'forza-horizon-5', 'Forza Horizon 5', 'Drive through an open-world racing festival. Demo Xbox Series X|S listing.', 'game', 'Xbox Series X|S', 'Global', 'Racing', '/images/products/forza-horizon-5.svg', 5999, 5700),
    (11, 'halo-infinite', 'Halo Infinite', 'A science-fiction shooter campaign. This fictional listing represents the paid campaign, not free multiplayer.', 'game', 'Microsoft Store', 'North America', 'Shooter', '/images/products/halo-infinite.svg', 5999, 3200),
    (12, 'minecraft', 'Minecraft', 'Create and explore a block-based sandbox world. Demo Minecraft Launcher listing.', 'game', 'Minecraft Launcher', 'Global', 'Sandbox', '/images/products/minecraft.svg', 2999, 18000),
    (13, 'god-of-war-ragnarok', 'God of War Ragnarök', 'A story-driven journey through Norse mythology. Demo PlayStation 5 listing.', 'game', 'PlayStation 5', 'Europe', 'Action Adventure', '/images/products/god-of-war-ragnarok.svg', 7999, 4800),
    (14, 'gran-turismo-7', 'Gran Turismo 7', 'Collect cars and compete in circuit races. Fictional PlayStation 5 key listing for the demo.', 'game', 'PlayStation 5', 'Europe', 'Racing', '/images/products/gran-turismo-7.svg', 7999, 2800),
    (15, 'super-mario-odyssey', 'Super Mario Odyssey', 'Explore colourful worlds in a three-dimensional platform adventure. Demo Nintendo Switch listing.', 'game', 'Nintendo Switch', 'North America', 'Platformer', '/images/products/super-mario-odyssey.svg', 5999, 7200),
    (16, 'steam-gift-card-20-eur', 'Steam Gift Card 20 EUR', 'Fictional EUR 20 Steam wallet credit. Demo only; cannot be redeemed.', 'gift_card', 'Steam', 'Europe', NULL, '/images/products/steam-gift-card-20-eur.svg', 2000, 9500),
    (17, 'steam-gift-card-50-eur', 'Steam Gift Card 50 EUR', 'Fictional EUR 50 Steam wallet credit. Demo only; cannot be redeemed.', 'gift_card', 'Steam', 'Europe', NULL, '/images/products/steam-gift-card-50-eur.svg', 5000, 6100),
    (18, 'xbox-gift-card-25-eur', 'Xbox Gift Card 25 EUR', 'Fictional EUR 25 Xbox account credit. Demo only; cannot be redeemed.', 'gift_card', 'Xbox', 'Europe', NULL, '/images/products/xbox-gift-card-25-eur.svg', 2500, 4300),
    (19, 'playstation-gift-card-20-eur', 'PlayStation Gift Card 20 EUR', 'Fictional EUR 20 PlayStation account credit. Demo only; cannot be redeemed.', 'gift_card', 'PlayStation', 'Europe', NULL, '/images/products/playstation-gift-card-20-eur.svg', 2000, 3900),
    (20, 'nintendo-eshop-gift-card-50-eur', 'Nintendo eShop Gift Card 50 EUR', 'Fictional EUR 50 Nintendo eShop credit. Demo only; cannot be redeemed.', 'gift_card', 'Nintendo eShop', 'Europe', NULL, '/images/products/nintendo-eshop-gift-card-50-eur.svg', 5000, 2500)
ON CONFLICT(id) DO NOTHING;

INSERT INTO sellers (id, name, rating) VALUES
    (1, 'Pixel Harbor', 4.9),
    (2, 'Quest Lantern', 4.7),
    (3, 'Nova Keyworks', 4.5),
    (4, 'Copper Controller', 4.8),
    (5, 'Moonlit Codes', 4.3)
ON CONFLICT(id) DO NOTHING;

-- Product IDs cycle through 3, 4 and 2 offers: 61 offers in total.
-- Restrict to the 20 seed products so reruns do not populate user-added products.
-- Seller rotation gives distinct sellers on each product and uses all five.
WITH slots(n) AS (VALUES (1), (2), (3), (4))
INSERT INTO offers (id, product_id, seller_id, price_cents)
SELECT
    p.id * 10 + slots.n,
    p.id,
    ((p.id + slots.n - 2) % 5) + 1,
    CASE
        WHEN p.type = 'gift_card' THEN p.original_price_cents - (4 - slots.n) * 25
        -- Minecraft intentionally has no discounted offers for deal filtering.
        WHEN p.id = 12 THEN p.original_price_cents + (slots.n - 1) * 50
        ELSE (p.original_price_cents * (70 + (p.id % 4) * 5)) / 100 + (slots.n - 1) * 50
    END
FROM products p CROSS JOIN slots
WHERE p.id BETWEEN 1 AND 20 AND slots.n <= 2 + (p.id % 3)
ON CONFLICT(id) DO NOTHING;

-- Exactly ten clearly invalid demo keys per seeded offer, not ten AVAILABLE
-- keys. A sold key still exists here and is excluded by order_items later.
WITH slots(n) AS (VALUES (1), (2), (3), (4)),
     copies(n) AS (VALUES (1), (2), (3), (4), (5), (6), (7), (8), (9), (10))
INSERT INTO digital_keys (id, offer_id, key_code)
SELECT o.id * 100 + copies.n, o.id, printf('DEMO-%04d-%02d-NOT-VALID', o.id, copies.n)
FROM products p
JOIN slots ON slots.n <= 2 + (p.id % 3)
JOIN offers o ON o.id = p.id * 10 + slots.n AND o.product_id = p.id
CROSS JOIN copies
WHERE p.id BETWEEN 1 AND 20
ON CONFLICT(id) DO NOTHING;

INSERT INTO banners
    (id, slug, title, subtitle, image_path, link_path, button_text, sort_order)
VALUES
    (1, 'explore-games', 'Find your next adventure', 'Discover great games for PC and console.', '/images/banners/catalog.svg', '/store?type=game', 'Explore games', 1),
    (2, 'discover-deals', 'Discover great deals', 'Compare offers and find your next game for less.', '/images/banners/catalog.svg', '/store?sort=discount', 'See deals', 2),
    (3, 'digital-gifts', 'Give the gift of choice', 'Gift cards for Steam, PlayStation, Xbox and Nintendo.', '/images/banners/catalog.svg', '/store?type=gift_card', 'Browse gift cards', 3)
ON CONFLICT(id) DO NOTHING;

-- Refresh only the original banner copy on existing installations. Matching both
-- old text fields preserves custom copy; links, artwork and all purchase data stay intact.
UPDATE banners
SET subtitle = 'Discover great games for PC and console.'
WHERE id = 1 AND slug = 'explore-games'
  AND title = 'Find your next adventure'
  AND subtitle = 'Explore our demo game collection across PC and consoles.';

UPDATE banners
SET title = 'Discover great deals', subtitle = 'Compare offers and find your next game for less.'
WHERE id = 2 AND slug = 'discover-deals'
  AND title = 'Discover demo deals'
  AND subtitle = 'Compare fictional seller offers and find a price that suits you.';

UPDATE banners
SET title = 'Give the gift of choice', subtitle = 'Gift cards for Steam, PlayStation, Xbox and Nintendo.'
WHERE id = 3 AND slug = 'digital-gifts'
  AND title = 'A digital gift for every player'
  AND subtitle = 'Browse demo EUR gift cards for popular gaming platforms.';

-- Intentionally no demo accounts or orders: registration must hash passwords
-- with PHP password_hash(), and orders will be created by simulated checkout.
