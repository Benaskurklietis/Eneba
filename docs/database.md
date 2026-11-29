# Database design

This guide covers schema and repeatable data. See [api.md](api.md), [frontend.md](frontend.md), [store.md](store.md), [product.md](product.md), [auth.md](auth.md) and [checkout.md](checkout.md) for browsing, sessions, atomic purchases and private orders.

## Relationships

```mermaid
erDiagram
    products ||--o{ offers : has
    sellers ||--o{ offers : lists
    offers ||--o{ digital_keys : stocks
    users ||--o{ orders : places
    users ||--o{ checkout_requests : reviews
    orders |o--o| checkout_requests : receipt
    orders ||--o{ order_items : contains
    offers ||--o{ order_items : purchased_as
    digital_keys ||--o| order_items : delivered_once
    banners {
        INTEGER id PK
        TEXT slug UK
        TEXT title
        TEXT image_path
    }
```

`banners` is independent of the purchase relationships. A banner can link to a collection or filter rather than just one product.

| Table | Purpose and important rules |
| --- | --- |
| `products` | Name, unique URL slug, description, type, platform, region, primary genre, local image path, original price and sales count. Types are `game` and `gift_card`. Games require a genre; gift cards have none. |
| `sellers` | Five fictional seller names and ratings from 0 to 5. Ratings can have decimals; monetary values cannot. |
| `offers` | A product/seller pair and price in cents. One offer per seller per product. `is_active` supports hiding offers without removing purchased history. |
| `digital_keys` | Unique key codes tied to offers. Each seeded code starts with `DEMO-` and ends with `-NOT-VALID`. |
| `users` | Case-insensitive unique email, display name, password hash and creation time. No accounts are seeded. Authentication uses PHP `password_hash()` / `password_verify()`; display name is the email local part. |
| `orders` | User and UTC creation time for a completed simulated purchase. Currency is EUR. No orders are seeded. |
| `order_items` | One purchased offer, one unique key, purchase price and product/seller name snapshots. Two copies of a game are two rows, with different keys. |
| `banners` | Title, subtitle, local image path, internal link, button text, sort order and active flag. Homepage promotional content comes from these stored values. |
| `auth_rate_limits` | Added with authentication: hashed email/IP key, positive attempt count and integer Unix window start. A 15-minute counter persists across new sessions. No passwords or session IDs. |
| `checkout_requests` | Hashed quote token, owner, server quote JSON, creation/expiry times and unique completed order link. Durable retries recover the same order. No cart or duplicate key inventory. |

The schema uses integer primary keys and stable seed IDs. Slugs, seller names, emails, product/seller offer pairs and digital key codes have additional uniqueness constraints where appropriate. All foreign keys use `ON DELETE RESTRICT` to prevent deleting referenced records. Indexes cover the main foreign-key lookups, order history, sales ordering and banner ordering.

## Changes to the proposed structure

- Keep the eight proposed tables; a small catalog does not yet need separate platform, region and genre lookup tables. Every product represents one platform/region variant with one primary genre. Adding more variants or multiple genres later would require additional rows or a join table.
- Product slugs and descriptions support the catalog and product pages.
- Store **all money as integer EUR cents**. For example, `5999` represents EUR 59.99. Gift card original prices represent their face values. Orders enforce the single supported currency, EUR; no conversion is performed.
- Use SQLite `STRICT` tables plus positive-value checks so a fractional value such as `12.34` cannot be stored in a cents column. Whole numeric values can still be coerced to integers by SQLite. SQLite 3.37+ is required.
- Preserve purchase prices and product/seller names on `order_items`, rather than reconstructing receipts from mutable catalog values.
- Derive an order total with `SUM(order_items.purchase_price_cents)`. There is no duplicate stored total that could disagree with the line items.
- Use one order item as the source of truth for key delivery. There is no separate `is_sold`, stock counter or availability flag on keys.

The `password_hash` length check is only a guard against obvious mistakes. SQL cannot establish that a string is a valid password hash or fully validate an email address. Those checks belong in the authentication service. The rate-limit table is an additive `CREATE TABLE IF NOT EXISTS` change; initialization preserves its counters and all existing marketplace rows. No existing table was replaced or altered.

## Key allocation and availability

`order_items.digital_key_id` is `NOT NULL UNIQUE`, so the database rejects any second assignment of the same key. The composite foreign key `(digital_key_id, offer_id)` also ensures that a key belongs to the exact offer purchased; checking the two IDs separately would not enforce that match. The parent `digital_keys` table declares the matching `UNIQUE(id, offer_id)` constraint. See [SQLite's composite foreign key documentation](https://www.sqlite.org/foreignkeys.html).

Available inventory is the set of keys that have no order item:

```sql
SELECT k.id, k.offer_id
FROM digital_keys AS k
WHERE NOT EXISTS (
    SELECT 1
    FROM order_items AS item
    WHERE item.digital_key_id = k.id
);
```

Catalog endpoints never expose codes. Checkout now authenticates, checks its server quote under `BEGIN IMMEDIATE`, allocates unsold keys, snapshots names/prices, updates sales and commits the order/receipt together. Existing unique/composite constraints prevent double/wrong-offer delivery. Only owned private details return purchased codes; see [checkout.md](checkout.md).

Orders are completed purchases only. Checkout requires a nonempty valid selection and inserts every unit before commit; the schema alone does not prohibit empty orders. Items are history, not rows to delete for restocking. Refunds would need an explicit design.

## Seeded data

| Data | Initial count |
| --- | ---: |
| Products | 20: 15 games and 5 gift cards |
| Sellers | 5 |
| Offers | 61, with 2–4 per product |
| Digital keys | 610, with exactly 10 per offer |
| Banners | 3 |
| Users / orders / order items | 0 |

The product list exactly follows the requested titles, including `Baldur's Gate 3` and `God of War Ragnarök`. Platforms include Steam, GOG, Rockstar Games Launcher, Microsoft Store, Minecraft Launcher, PlayStation 5, Xbox Series X|S and Nintendo Switch, plus gift card platforms. Regions are Global, Europe and North America. Genres include Action RPG, Action Adventure, RPG, Sandbox, Simulation, Racing, Shooter and Platformer.

All seed prices, sales counts, seller ratings, platform/region restrictions and key offers are fictional demonstration data. They are not sourced retail prices or a claim that genuine keys exist for each listed platform. Halo Infinite is described as its paid campaign rather than its free multiplayer component. EUR-denominated gift cards are seeded in Europe. Minecraft intentionally has no discounted offer, giving the deals service an exclusion case.

The five fictional sellers are Pixel Harbor, Quest Lantern, Nova Keyworks, Copper Controller and Moonlit Codes. Offer slots rotate through sellers and use different prices. SQL generates deterministic key codes rather than checking 610 hand-written values into the repository.

## Repeatable initialization

From the repository root with PHP available:

```powershell
php backend/database/initialize.php
```

`initialize.php` enables the application connection settings, verifies the SQLite version and foreign-key enforcement, then runs `schema.sql` and `seed.sql` in one transaction. `CREATE TABLE/INDEX IF NOT EXISTS` creates missing objects. Fixed IDs and targeted `ON CONFLICT(id) DO NOTHING` inserts preserve existing rows. The final styling update adds three guarded banner-copy updates: they match the original ID, slug, title and subtitle and change only the text. Existing custom copy, links, images and activation flags are preserved. Fresh installations receive the same new copy directly. Unexpected conflicts fail the initialization and roll back its changes, rather than hiding invalid data. See [SQLite UPSERT](https://www.sqlite.org/lang_upsert.html) and [STRICT tables](https://www.sqlite.org/stricttables.html).

Reinitialization does not:

- reset edited product details, sales counts, offer prices, active flags or custom banner text;
- remove or rewrite users, hashes, orders, order items or delivered key codes;
- create a new batch of ten available keys after a purchase;
- add demo keys to offers created outside the seed dataset.

A delivered key remains in `digital_keys` and its order item remains linked, so it stays unavailable. This is **ten initial keys per seed offer**, not a promise to maintain ten unsold keys forever.

The files rebuild an empty database or safely reapply missing seed rows. Editing seed insert values alone does not overwrite existing rows; the banner refresh is an explicit, repeatable data update guarded by the old text. These files are not a schema migration system: changing `schema.sql` will not alter columns in an existing table. Future schema changes need explicit migrations. Do not delete the development database to apply an update once it contains user/order data.

## Images

The seed stores local paths under `/images/products/` and `/images/banners/`. Files are included as source assets in `frontend/public/images/` for version control, so Vite copies them unchanged into the frontend build. There is no hotlinking or runtime external image dependency.

All current images are **temporary original SVG placeholders**, not official covers. See [image-sources.md](image-sources.md) for the asset manifest, sources investigated and permission status. The generator can restore missing placeholders:

```powershell
php backend/database/generate-placeholders.php
```

Existing files are preserved, including any future replacements. After adding licensed artwork with a different filename or format, update the product's `image_path` explicitly as well as the seed for fresh installations and the source manifest.

## Verification

```powershell
php backend/tests/database.php
```

The PHP test script uses isolated in-memory databases. It checks exact titles and row counts, seller/key counts per product/offer, unique demo codes, integer money, local images, all foreign keys and SQLite integrity. It also tests invalid values and relationships, key reuse, mismatched offers, case-insensitive email uniqueness and protected deletions.

A purchase fixture exercises password hashing, sold inventory and historical snapshots. Repeated initialization must leave a full snapshot of every row unchanged, including custom data and edited fields. A conflicting seed fixture proves that initialization rolls back earlier inserts and preserves pre-existing rows. None of these fixtures are added to `backend/storage/app.sqlite`.

## Homepage services

Every homepage section gets its content through its own retrieval service and endpoint:

| Service / endpoint | Database source |
| --- | --- |
| `/api/homepage/banners` | Active `banners`, ordered by `sort_order` and ID |
| `/api/homepage/best-sellers` | `products.sales_count`, joined to available active offers |
| `/api/homepage/deals` | Original product prices compared with minimum available active offer prices |

Homepage services still retrieve independently from the shared database. Store/product/cart use public catalog/offer reads; auth uses users/rate metadata; checkout writes atomic purchases and durable receipt links. Completed sales/key assignments immediately affect public rankings, prices and stock counts.
