# Public read-only REST API

These catalog/homepage routes remain public and never expose codes. [auth.md](auth.md) covers sessions/CSRF; [checkout.md](checkout.md) documents private quotes, confirmation, history and owned key retrieval.

Start the PHP server from the repository root after database initialization:

```powershell
php backend/database/initialize.php
php -S 127.0.0.1:8000 -t backend/public backend/public/index.php
```

The examples below use `http://127.0.0.1:8000`. With Vite running, the same requests work at `http://127.0.0.1:5173` through its `/api` proxy. The homepage uses relative `/api/...` URLs; alwaysdata serves those on the same origin through Apache.

## Response contract

Every successful endpoint returns HTTP **200** with a `data` property. Lists use arrays, and individual resources use objects. Only the catalog adds pagination `meta`:

```json
{
  "data": [],
  "meta": { "page": 1, "per_page": 12, "total": 0, "total_pages": 0 }
}
```

Errors have a consistent envelope; validation errors identify the parameter:

```json
{
  "error": {
    "code": "invalid_parameter",
    "message": "page must be an integer between 1 and 1000000.",
    "details": { "parameter": "page" }
  }
}
```

`details` is omitted when not relevant. Responses use `Content-Type: application/json; charset=utf-8`, `Cache-Control: no-store` and `X-Content-Type-Options: nosniff`.

| Status | Meaning |
| --- | --- |
| 200 | Resource/list returned; valid empty results are also 200 |
| 400 | Invalid ID, unsupported parameter, invalid value, duplicate parameter or query array |
| 404 | Product or endpoint does not exist |
| 405 | A known endpoint was called with a method other than GET; includes `Allow: GET` |
| 503 | Database connection/query unavailable, including missing database initialization |
| 500 | Unexpected server error |

Database errors and unexpected exception details are logged server-side. The JSON response does not expose SQL, database paths, key codes, password hashes or stack traces. Authentication is not required for these read-only endpoints. They implement no account or checkout operations.

## Endpoints

| GET endpoint | Result | Supported query parameters |
| --- | --- | --- |
| `/api/products` | Catalog with pricing, availability and pagination | See catalog table below |
| `/api/products/{id}` | One product | None |
| `/api/products/{id}/offers` | Available active offers with seller information | None |
| `/api/filters` | Catalog filter options and available price bounds | None |
| `/api/homepage/banners` | Active database banners in display order | `limit` |
| `/api/homepage/best-sellers` | Available products ranked by sales count descending | `limit` |
| `/api/homepage/deals` | Available discounted products ranked by discount percentage descending | `limit` |
| `/api/health` | Diagnostic connection check, wrapped in `data`; not fetched by the homepage | None |

IDs must be positive decimal integers from 1 to 2147483647, without leading zeros. An invalid ID returns 400; a valid but absent ID returns 404. Paths are exact: trailing slashes or extra path segments are not aliases. A product that exists but has no purchasable offers still returns 200; its offers list is empty.

## Catalog filters, search, sorting and pagination

All filters combine with **AND**. One value is accepted for each filter. Unknown parameters, repeated keys and array-style query parameters are rejected rather than silently ignored.

| Parameter | Meaning / accepted values | Default |
| --- | --- | --- |
| `platform` | Exact platform label from `/api/filters`, ASCII case-insensitive | No filter |
| `region` | Exact region label, ASCII case-insensitive | No filter |
| `type` | `game` or `gift_card` | No filter |
| `genre` | Exact primary genre label, ASCII case-insensitive | No filter |
| `min_price_cents` | Inclusive minimum lowest available price; integer 0–2147483647 | No lower bound |
| `max_price_cents` | Inclusive maximum lowest available price; integer 0–2147483647 | No upper bound |
| `q` | Exact/partial name or conservative fuzzy query; relevance described below | No search |
| `sort` | `price_asc`, `price_desc`, `popularity_asc`, `popularity_desc`, `name_asc`, `name_desc`, `discount` | `popularity_desc` |
| `page` | Integer 1–1000000 | `1` |
| `per_page` | Integer 1–100 | `12` |

Text parameters are trimmed, limited to 200 UTF-8 bytes and must not contain control characters. An empty/whitespace-only `q` clears search; empty platform/region/type/genre values are invalid. Well-formed platform, region or genre labels with no matches return an empty list, not a validation error. Type and sort values are allowlisted exactly as listed.

Price values are **cents**, not euros: `max_price_cents=2500` means EUR 25.00. Fractions, signs, exponents and leading zeros are invalid integer syntax. A minimum greater than the maximum is invalid. Price filters apply to the product's lowest purchasable offer, not its original price or an arbitrary more expensive seller offer. Products with no current price cannot match a price range.

Search first matches exact full names and literal substrings case-insensitively, including Unicode. For example, `q=cyber`, `q=PUNK%2020` and `q=Cyberpunk%202077` match Cyberpunk 2077; `q=RAGNAR%C3%96K` matches God of War Ragnarök. `%`, `_`, regular-expression characters and SQL text are not interpreted as patterns or commands.

If no literal match applies to a product, the backend tries bounded Levenshtein matches against its full name or distinct name words. Terms with 4–7 bytes allow one edit and terms with 8+ bytes allow two; short words and numeric terms require exact word matches. Word matches allow at most two edits across the query, and a name word cannot satisfy repeated query terms. Numeric runs in a fuzzy query must occur unchanged in the name, so `cyberpnk 2078` cannot match Cyberpunk 2077. A full-name comparison also tolerates small spacing mistakes such as `cyberpunk2077`. Fuzzy matching only applies to letter/number/space/apostrophe/hyphen queries; wildcard/SQL-like input stays literal.

Results rank **exact full name → literal partial name → fuzzy match**, then by the selected sort and stable ID. Within fuzzy matches, a smaller edit distance ranks first. Filtering and pagination still happen on the backend against that ranked result set. Examples: `q=cyberpnk` finds Cyberpunk 2077, `q=minecrft` finds Minecraft, and `q=elden%20rng` finds Elden Ring. This is a small-catalog matcher, not semantic search or a language-aware search engine: literal matches use Unicode case folding, while the native fuzzy edit distance is byte-based and optimized for these mostly Latin titles.

`sort=discount` additionally restricts the catalog to positive-discount purchasable products, using the same unrounded percentage ratio and tie-breakers as the homepage Deals service. It is accepted by the API so existing frontend banner/View all links work without changing stored banners.

Every sort uses product ID ascending as its last tie-breaker, making pagination stable for an unchanged dataset. Sold-out products sort last for both price directions. Name sorting uses SQLite's `NOCASE` ordering; it is not locale-specific collation. A valid page beyond the last page returns `data: []` while preserving the true total. No results means `total_pages: 0`.

Examples:

```text
GET /api/products
GET /api/products?sort=price_asc&page=1&per_page=6
GET /api/products?type=gift_card&region=Europe&max_price_cents=2500
GET /api/products?platform=Steam&region=Global&type=game&genre=Action%20RPG&min_price_cents=4000&max_price_cents=5000&q=cyber&sort=price_asc
GET /api/products?q=RAGNAR%C3%96K
GET /api/products?q=cyberpnk
GET /api/products?q=minecrft&platform=Minecraft%20Launcher
GET /api/products?sort=discount
GET /api/products?q=no-such-title
```

PowerShell examples (keep URLs with `&` inside quotes):

```powershell
Invoke-RestMethod 'http://127.0.0.1:8000/api/products?platform=Steam&region=Global&sort=price_asc'
Invoke-RestMethod 'http://127.0.0.1:8000/api/products/1'
Invoke-RestMethod 'http://127.0.0.1:8000/api/products/1/offers'
```

## Product representation

The catalog, detail, best-seller and deal responses share this representation. Example for seeded product 1:

```json
{
  "data": {
    "id": 1,
    "slug": "cyberpunk-2077",
    "name": "Cyberpunk 2077",
    "description": "Explore a futuristic city in this single-player action RPG. Demo Steam listing.",
    "type": "game",
    "platform": "Steam",
    "region": "Global",
    "genre": "Action RPG",
    "image_path": "/images/products/cyberpunk-2077.svg",
    "currency": "EUR",
    "original_price_cents": 5999,
    "lowest_price_cents": 4499,
    "discount_cents": 1500,
    "discount_percent": 25,
    "sales_count": 8400,
    "available_offer_count": 3,
    "is_available": true
  }
}
```

`discount_cents` is the positive difference between original and lowest available price, clamped to zero when an offer costs more than the original. `discount_percent` is that difference divided by original price, multiplied by 100 and rounded to two decimal places. Percentage values may be fractional; monetary values remain integers. All prices are EUR.

An offer is purchasable only if `offers.is_active = 1` and at least one key has no reference in `order_items`. Counts refer to **available offers**, not available keys. Neither key IDs nor key codes appear in public representations.

When no offer qualifies, `is_available` is `false`, `available_offer_count` is `0`, and `lowest_price_cents`, `discount_cents` and `discount_percent` are `null`. The original price remains available for context. Sold-out products remain in catalog/search/details so their product pages can display a clear unavailable state. Homepage product sections exclude them.

Image paths point to committed local placeholders served by Vite in development and Apache from the frontend build in production. The API returns paths rather than image bytes. See [the image manifest](image-sources.md) for source and placeholder details.

## Offers

`GET /api/products/1/offers` returns an array of purchasable offers:

```json
{
  "data": [
    {
      "id": 11,
      "product_id": 1,
      "price_cents": 4499,
      "currency": "EUR",
      "available_stock": 10,
      "seller": { "id": 1, "name": "Pixel Harbor", "rating": 4.9 }
    }
  ]
}
```

This is an abbreviated example; product 1 initially has three offers. Offers sort by price ascending, seller rating descending, then offer ID ascending. Inactive offers and offers whose keys are all delivered are omitted. A nonexistent product returns 404; an existing product with no available offers returns `{"data": []}`.

`available_stock` is an integer count of keys not assigned to an order item. The [cart](cart.md) uses it for quantity feedback; stock is not reserved. No key codes or key IDs are selected or exposed. Checkout must still validate and allocate stock atomically on the backend later. No schema change was needed to add this count.

## Filter options

`GET /api/filters` returns:

```json
{
  "data": {
    "platforms": ["GOG", "Microsoft Store", "Minecraft Launcher", "Nintendo eShop", "Nintendo Switch", "PlayStation", "PlayStation 5", "Rockstar Games Launcher", "Steam", "Xbox", "Xbox Series X|S"],
    "regions": ["Europe", "Global", "North America"],
    "types": ["game", "gift_card"],
    "genres": ["Action Adventure", "Action RPG", "Platformer", "Racing", "RPG", "Sandbox", "Shooter", "Simulation"],
    "price_range": { "min_price_cents": 699, "max_price_cents": 6399, "currency": "EUR" }
  }
}
```

These are initial seed values, not fixed response content. Options are distinct values from the **whole catalog**, including sold-out products; genre excludes `NULL`. They do not shrink according to the current frontend filter selection. Price bounds span the lowest purchasable price of each product, using the same pricing rule as the catalog. If all products are unavailable, both bounds are `null`. An empty catalog has empty option lists and null price bounds.

## Independent homepage sources

Every homepage section has its own retrieval function and SQL query:

- `services/homepage/banners.php`: active rows from `banners`, sorted by `sort_order`, then ID. Returns ID, slug, title, subtitle, image path, link path, button text and sort order.
- `services/homepage/best-sellers.php`: purchasable products ordered by database `sales_count` descending, then ID.
- `services/homepage/deals.php`: purchasable products with a positive discount, ordered by exact percentage discount descending, then sales count descending, then ID. Sorting uses the unrounded ratio so display rounding does not affect the ranking.

These services share the availability/pricing SQL helper to keep calculations consistent. They do not call the catalog endpoint or return hardcoded product arrays. Banner copy, images, links and display order all come from SQLite. The React homepage now requests each service independently; see [frontend.md](frontend.md).

All three accept `limit`, an integer from 1 to 20, default 8. An empty section returns `data: []`. Examples:

```powershell
Invoke-RestMethod 'http://127.0.0.1:8000/api/homepage/banners'
Invoke-RestMethod 'http://127.0.0.1:8000/api/homepage/best-sellers?limit=4'
Invoke-RestMethod 'http://127.0.0.1:8000/api/homepage/deals?limit=4'
```

## Implementation decisions

`public/index.php` is the HTTP entry point. `src/api.php` matches routes and dispatches to plain PHP functions. `src/validation.php` parses/validates parameters; `src/http.php` creates consistent responses. Service files contain retrieval logic. No router framework, ORM, Composer package or schema change is needed.

Request values are bound through PDO prepared statements, including integer limits and offsets. SQL columns, comparison operators and sort expressions come only from fixed backend lists. Each request uses one read transaction so pagination counts, product rows and filter options reflect a consistent database snapshot. The public connection also enables `PRAGMA query_only = ON` as protection against accidental writes.

The existing `getDatabase()` is reused, using PHP 8.4+'s built-in `Pdo\Sqlite` subclass. It registers `product_search_score()` from `src/search.php`. PHP's Unicode-aware literal matching handles exact/partial names; native [`levenshtein()`](https://www.php.net/manual/en/function.levenshtein.php) supplies the bounded fuzzy comparison. [PDO supports registering SQLite functions](https://www.php.net/manual/en/pdo-sqlite.createfunction.php), so search scores can be used by prepared SQL for filtering, ranking, totals and pagination. No external search service, new PHP extension or database migration is required. A name scan suits twenty products; larger catalogs need a more scalable search design.

The health response uses the same `data` envelope and remains available for diagnostics. The temporary frontend health helper was removed when the homepage replaced the setup screen. Banner `link_path` values now navigate to the functional Store. The existing `sort=discount` navigation hint is also accepted by the catalog API.

## Tests

From the repository root:

```powershell
php backend/tests/api.php
php backend/tests/database.php
```

API fixtures live in isolated in-memory databases. Tests cover all routes, combined filters, inclusive price limits, all sorts, page boundaries, Unicode/partial/literal search, empty results, invalid parameters/IDs, missing resources, allowed methods, stock changes, inactive offers, sold-out products, separate homepage sources and safe server errors. Public response checks reject exposed key IDs, key codes and password hashes.

Optional real HTTP checks run against a server you already started and make only read requests (plus rejected method tests):

```powershell
php backend/tests/api.php http://127.0.0.1:8000
```

The suite never writes to the development database. Optional HTTP checks verify response envelopes, content type, status codes and method headers in addition to the isolated tests.

HTTP header inspection uses [`http_get_last_response_headers()`](https://www.php.net/manual/en/function.http-get-last-response-headers.php), available from PHP 8.4, rather than the predefined variable deprecated in PHP 8.5. Both PHP 8.4.28 and PHP 8.5.13 passed all 107 API checks without warnings or deprecations. Additional fixtures now check typo examples, numeric precision, combined fuzzy filters, exact/partial/fuzzy priority under different sorts, search pagination and Store/homepage deal consistency.
