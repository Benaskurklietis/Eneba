-- SQLite 3.37+; STRICT tables reject fractional prices in INTEGER columns.
-- Enable foreign keys on every connection (see src/database.php).
-- Run schema.sql and seed.sql together through initialize.php.

CREATE TABLE IF NOT EXISTS products (
    id INTEGER PRIMARY KEY,
    slug TEXT NOT NULL UNIQUE CHECK (length(trim(slug)) > 0),
    name TEXT NOT NULL CHECK (length(trim(name)) > 0),
    description TEXT NOT NULL CHECK (length(trim(description)) > 0),
    type TEXT NOT NULL CHECK (type IN ('game', 'gift_card')),
    platform TEXT NOT NULL CHECK (length(trim(platform)) > 0),
    region TEXT NOT NULL CHECK (length(trim(region)) > 0),
    genre TEXT,
    image_path TEXT NOT NULL CHECK (image_path LIKE '/images/products/%'),
    original_price_cents INTEGER NOT NULL CHECK (original_price_cents > 0),
    sales_count INTEGER NOT NULL DEFAULT 0 CHECK (sales_count >= 0),
    CHECK (
        (type = 'game' AND genre IS NOT NULL AND length(trim(genre)) > 0)
        OR (type = 'gift_card' AND genre IS NULL)
    )
) STRICT;

CREATE TABLE IF NOT EXISTS sellers (
    id INTEGER PRIMARY KEY,
    name TEXT NOT NULL UNIQUE CHECK (length(trim(name)) > 0),
    rating REAL NOT NULL CHECK (rating BETWEEN 0 AND 5)
) STRICT;

CREATE TABLE IF NOT EXISTS offers (
    id INTEGER PRIMARY KEY,
    product_id INTEGER NOT NULL REFERENCES products(id) ON DELETE RESTRICT,
    seller_id INTEGER NOT NULL REFERENCES sellers(id) ON DELETE RESTRICT,
    price_cents INTEGER NOT NULL CHECK (price_cents > 0),
    is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
    UNIQUE (product_id, seller_id)
) STRICT;

CREATE TABLE IF NOT EXISTS digital_keys (
    id INTEGER PRIMARY KEY,
    offer_id INTEGER NOT NULL REFERENCES offers(id) ON DELETE RESTRICT,
    key_code TEXT NOT NULL UNIQUE CHECK (length(trim(key_code)) > 0),
    -- Required parent key for the composite foreign key in order_items.
    UNIQUE (id, offer_id)
) STRICT;

CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY,
    email TEXT NOT NULL COLLATE NOCASE UNIQUE
        CHECK (email = trim(email) AND instr(email, '@') > 1 AND instr(email, ' ') = 0),
    display_name TEXT NOT NULL CHECK (length(trim(display_name)) > 0),
    -- PHP password_hash() produces a hash, never store a plaintext password.
    -- This is a basic length guard; PHP must create/verify the actual hash.
    password_hash TEXT NOT NULL CHECK (length(password_hash) >= 60),
    created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
) STRICT;

-- Only completed demo purchases belong here. Insert the order and its items
-- in one checkout transaction later. The total is SUM(item purchase prices).
CREATE TABLE IF NOT EXISTS orders (
    id INTEGER PRIMARY KEY,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    currency TEXT NOT NULL DEFAULT 'EUR' CHECK (currency = 'EUR'),
    created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
) STRICT;

-- Each row represents ONE purchased copy and ONE delivered digital key.
CREATE TABLE IF NOT EXISTS order_items (
    id INTEGER PRIMARY KEY,
    order_id INTEGER NOT NULL REFERENCES orders(id) ON DELETE RESTRICT,
    offer_id INTEGER NOT NULL REFERENCES offers(id) ON DELETE RESTRICT,
    digital_key_id INTEGER NOT NULL UNIQUE,
    purchase_price_cents INTEGER NOT NULL CHECK (purchase_price_cents > 0),
    product_name_snapshot TEXT NOT NULL CHECK (length(trim(product_name_snapshot)) > 0),
    seller_name_snapshot TEXT NOT NULL CHECK (length(trim(seller_name_snapshot)) > 0),
    FOREIGN KEY (digital_key_id, offer_id)
        REFERENCES digital_keys(id, offer_id) ON DELETE RESTRICT
) STRICT;

CREATE TABLE IF NOT EXISTS banners (
    id INTEGER PRIMARY KEY,
    slug TEXT NOT NULL UNIQUE CHECK (length(trim(slug)) > 0),
    title TEXT NOT NULL CHECK (length(trim(title)) > 0),
    subtitle TEXT NOT NULL CHECK (length(trim(subtitle)) > 0),
    image_path TEXT NOT NULL CHECK (image_path LIKE '/images/banners/%'),
    link_path TEXT NOT NULL CHECK (substr(link_path, 1, 1) = '/' AND substr(link_path, 1, 2) != '//'),
    button_text TEXT NOT NULL CHECK (length(trim(button_text)) > 0),
    sort_order INTEGER NOT NULL DEFAULT 0 CHECK (sort_order >= 0),
    is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1))
) STRICT;

-- Index foreign-key lookups and likely homepage queries. The unique index
-- on offers(product_id, seller_id) already covers product_id lookups.
CREATE INDEX IF NOT EXISTS idx_offers_seller ON offers(seller_id);
CREATE INDEX IF NOT EXISTS idx_digital_keys_offer ON digital_keys(offer_id);
CREATE INDEX IF NOT EXISTS idx_orders_user_date ON orders(user_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_order_items_order ON order_items(order_id);
CREATE INDEX IF NOT EXISTS idx_order_items_offer ON order_items(offer_id);
CREATE INDEX IF NOT EXISTS idx_products_sales ON products(sales_count DESC, id);
CREATE INDEX IF NOT EXISTS idx_banners_display ON banners(is_active, sort_order, id);

-- Additive authentication metadata; never resets existing users or purchases.
CREATE TABLE IF NOT EXISTS auth_rate_limits (
    key_hash TEXT PRIMARY KEY CHECK (length(key_hash) = 64),
    attempts INTEGER NOT NULL CHECK (attempts > 0),
    window_started INTEGER NOT NULL CHECK (window_started >= 0)
) STRICT;
CREATE INDEX IF NOT EXISTS idx_auth_limits_window ON auth_rate_limits(window_started);

-- Server quotes and durable idempotency receipts. Purchases themselves remain
-- in orders/order_items. Existing tables and rows are never replaced.
CREATE TABLE IF NOT EXISTS checkout_requests (
    token_hash TEXT PRIMARY KEY CHECK (length(token_hash) = 64),
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    quote_json TEXT NOT NULL CHECK (length(quote_json) > 0),
    created_at INTEGER NOT NULL CHECK (created_at >= 0),
    expires_at INTEGER NOT NULL CHECK (expires_at >= 0),
    order_id INTEGER UNIQUE REFERENCES orders(id) ON DELETE RESTRICT
) STRICT;
CREATE INDEX IF NOT EXISTS idx_checkout_requests_user ON checkout_requests(user_id, created_at DESC);
