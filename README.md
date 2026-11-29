# Eneba internship assignment

A marketplace project using React, JavaScript, CSS, PHP, SQLite and a REST API. Deadline: December 1, 2026.

The current milestone completes **checkout, simulated payment, demo key delivery and order history**. Guests build a cart; signed-in users review server prices and confirm a simulated purchase. Orders deliver one unique demo key per unit and remain in private order history. No real money or payment details are involved. See [the checkout guide](docs/checkout.md) for API examples, transactions, duplicate-submit protection, recovery and tests; [cart](docs/cart.md) and [authentication](docs/auth.md) cover shared browser/session state.

The November 29 visual update applies the requested purple/yellow palette across the shared layout and pages, improves banner typography/spacing and aligns product-card metadata and prices. Final adjustments use `#4618AC` for both page and main header, `#341281` for navigation and `#FAD318` for yellow accents. Banners are slightly shorter and use more natural database-supplied copy; the footer and checkout keep their demo notices. **Official cover replacement remains incomplete:** the earlier source review did not verify suitable permissions, so existing placeholders remain. See [image-sources.md](docs/image-sources.md) and the styling decisions in [frontend.md](docs/frontend.md). Feature behavior and image paths are unchanged; only original default banner copy is refreshed in SQLite.

The assignment prioritizes a few well-implemented features. Each homepage section independently fetches its own backend service; product, price and promotional content is not hardcoded into React. See [the frontend guide](docs/frontend.md) for components and interaction states, and [the database design](docs/database.md) for the section sources.

The [final project review](docs/final-review.md) records the requirement assessment, code/security findings, fixes, tests and remaining limits. **Before submission:** publish the reviewed changes, enable alwaysdata's **Force HTTPS usage** setting, and verify HTTPS redirects and the new framing-protection headers. The November 29 read-only deployment check found that plain HTTP was still served without redirection. HTTPS availability and Secure cookies alone do not protect a login form opened over HTTP.

Final submission must include:

- GitHub repository: [Benaskurklietis/Eneba](https://github.com/Benaskurklietis/Eneba) (configured remote; local changes still need to be committed and pushed).
- Public application on alwaysdata's free plan: [benasmarketplace.alwaysdata.net](https://benasmarketplace.alwaysdata.net).
- The [full AI conversation history](docs/ai-conversation.md), refreshed before submission.

The existing application and update script were successfully tested on alwaysdata on November 28, 2026. After committing/pushing new changes, use the normal server update below to publish the visual update.

## Tools checked on November 27, 2026

| Tool | Local setup |
| --- | --- |
| Node.js | 24.22.3 LTS, portable copy in `.tools/node` |
| npm | 11.19.1, included with Node.js |
| PHP | 8.4.28, portable copy in `.tools/php` |
| SQLite | Available through PHP's `pdo_sqlite` and `sqlite3` extensions |
| Git | 2.56.1, already bundled with GitHub Desktop |
| SQLite CLI / Composer | Not installed; neither is needed for this milestone |

The portable downloads were checked against the publishers' SHA-256 checksums. They are ignored by Git. No system-wide installation or permanent PATH change was made.

## Run locally on this computer

Open **two PowerShell terminals in the repository root**. In each terminal, run:

```powershell
Set-ExecutionPolicy -Scope Process -ExecutionPolicy RemoteSigned
. .\scripts\dev-env.ps1
```

The first command allows local scripts for that terminal session; its effect ends when you close the terminal. The second command adds the project's portable tools and GitHub Desktop's Git to that terminal's PATH. The dot followed by a space is intentional: it loads the script into the current shell. Use `npm.cmd` to run npm's Windows command file.

Initialize SQLite once before starting the servers (safe to run again):

```powershell
php backend/database/initialize.php
```

In terminal 1, start PHP:

```powershell
php -S 127.0.0.1:8000 -t backend/public backend/public/index.php
```

In terminal 2, start React:

```powershell
cd frontend
npm.cmd run dev
```

Open **http://127.0.0.1:5173**. The homepage should display database banner content and two product sections. Each section has an independent **Try again** button if its request fails. Stop either server with `Ctrl+C` in its terminal. The diagnostic endpoint remains at **http://127.0.0.1:8000/api/health**.

Dependencies are already installed on this computer. After cloning elsewhere, run `npm ci` from `frontend/` before starting it. Use `npm.cmd ci` in Windows PowerShell.

## Set up another computer

Install [Node.js 24 LTS](https://nodejs.org/en/download/), [PHP 8.4 or newer](https://www.php.net/downloads.php) and [Git](https://git-scm.com/downloads), then make their commands available on PATH. PHP 8.4+ is required for the built-in SQLite PDO subclass used by the connection. The helper script also works with tools already on PATH. The ignored `.tools` directory is specific to this computer and will not be included in a clone.

On Windows, create a `php.ini` in your PHP directory with these settings, using the actual absolute path to its `ext` directory:

```ini
extension_dir = "C:/path/to/php/ext"
extension = pdo_sqlite
extension = sqlite3
date.timezone = Europe/Vilnius
display_errors = Off
log_errors = On
error_reporting = E_ALL
```

On other systems, enable PDO SQLite using the PHP packages for that system. Check `php --ini` and `php -m`; the application uses the `pdo_sqlite` extension. A separate SQLite server is unnecessary. See the [PHP PDO SQLite documentation](https://www.php.net/manual/en/ref.pdo-sqlite.php).

## Structure and file purposes

```text
frontend/                      React application and its npm dependencies
  index.html                   HTML shell; React mounts inside #root
  package.json                 Dependencies and dev/build/lint/preview commands
  package-lock.json            Exact dependency versions; commit this file
  vite.config.js               React plugin, fixed dev port, and API proxy
  .oxlintrc.json                Linter settings supplied by the Vite template
  src/
    main.jsx                   Mounts React, Router and shared auth/cart providers
    App.jsx                    Shared layout, public routes and protected checkout/orders
    index.css                  Colors, spacing, typography and responsive styles
    api/client.js              Fetches collection data from the API envelope
    api/auth.js                Session/bootstrap and CSRF-protected JSON account requests
    auth/                      Shared session state, protected routes and safe return paths
    cart/                      Offer-based context, storage validation, API refresh and totals
    hooks/useCollection.js     Independent homepage loading/error/retry lifecycle
    hooks/useApiResource.js    URL-specific API requests, cancellation and retry
    hooks/useProtectedResource.js Private reads bound to the active account/route
    components/                Header, footer, logo, icons, cards and section states
      homepage/                Banner and reusable product sections
      store/                   Sidebar filters, price form and pagination
    pages/HomePage.jsx         Composes the three independent homepage requests
    pages/StorePage.jsx        URL-driven backend catalog and filter controls
    pages/ProductPage.jsx      Product details, prices and independent seller offers
    pages/AuthPage.jsx         Shared login/registration form and validation
    pages/CartPage.jsx         Live cart rows, quantities, totals and checkout navigation
    pages/CheckoutPage.jsx     Server quote, simulated confirmation and recovery
    pages/OrdersPage.jsx       Owned purchase history and pagination
    pages/OrderPage.jsx        Confirmation and retrievable delivered keys
    components/orders/        Shared purchase rows and key-copy controls
    checkout/model.js         Validates quotes/orders and canonical selections
    components/product/        Reusable seller offer and product error states
    utils/format.js            Shared EUR price, whole discount and rating formatting
    pages/PlaceholderPage.jsx  Future-feature and missing-route views
  tests/cart.test.js           Node tests for cart storage, identity, prices and stock
  tests/checkout.test.js       Confirmation markers, cleanup and response/redirect tests
backend/
  public/index.php             HTTP entry point; dispatches public/auth/purchase requests
  public/.htaccess             Apache API routing and React Router fallback
  src/
    database.php               PDO connection, foreign keys and registered search scoring
    search.php                 Exact, partial and bounded fuzzy name matching
    api.php                    Route matching and service dispatch
    router.php                 Public/auth/private dispatch shared with HTTP fixtures
    http.php                   JSON responses and error handling
    validation.php             Query parsing and parameter validation
    queries.php                Prepared queries and shared availability/pricing SQL
    auth/                      Auth routing, sessions/CSRF, account validation and services
    purchases/                 Quotes, atomic confirmation and owned history/details
    services/
      products.php             Catalog, product details and available offers
      filters.php              Database-derived filter options
      homepage/
        banners.php            Independent active-banner retrieval
        best-sellers.php       Independent available-product sales ranking
        deals.php              Independent available-product discount ranking
  database/
    schema.sql                 Eight marketplace tables plus auth/checkout metadata
    seed.sql                   Repeatable catalog, offers, keys and banner data
    initialize.php             Runs both SQL files in one transaction
    generate-placeholders.php  Recreates missing original SVG placeholders
  tests/database.php           Isolated relationship and initialization tests
  tests/api.php                Isolated endpoint tests and optional HTTP checks
  tests/auth.php               Isolated HTTP/session/CSRF/login-limit tests
  tests/checkout.php           Purchase, ownership, rollback and concurrency tests
  tests/checkout-worker.php    Independent PHP processes competing for inventory
  tests/http-client.php        Shared test-only cookie/CSRF HTTP client
  tests/auth-router.php        Private CLI-server routing for test fixtures
  storage/.gitkeep             Keeps the storage folder in Git
  storage/app.sqlite           Local database; ignored by Git and outside public/
  storage/sessions/            Private PHP session files; ignored by Git
  backups/                     Private deployment database snapshots; ignored by Git
frontend/public/images/        Committed local product and banner placeholders
scripts/
  dev-env.ps1                  Makes local tools available in PowerShell
  export-conversation.ps1      Exports full user/assistant message text
  deploy.php                   Server build, tests, database backup/init and publication
docs/
  ai-conversation.md           Submission conversation history
  database.md                  Schema, relationships, choices and verification
  image-sources.md             Asset manifest and source/permission notes
  api.md                       Endpoint contract, examples and API decisions
  frontend.md                  Layout, components, routes and frontend verification
  store.md                     URL state, filters, search ranking and Store verification
  product.md                   Product details, offer states and future purchase controls
  auth.md                      Auth API, forms, session security, limits and verification
  cart.md                      Offer identity, persistence, stock/price handling and tests
  checkout.md                  Purchase API, quotes/idempotency, key delivery and history
AGENTS.md                      Instructions for incremental work and history upkeep
.gitignore                     Excludes dependencies, builds, tools and local data
.gitattributes                 Existing Git line-ending normalization
```

`frontend/.gitignore` contains the starter's frontend exclusions. The root ignore file also excludes local tools, temporary verification artifacts and SQLite files. The homepage renders the existing local product/banner assets, which are included in the frontend build.

## How the connection works

1. The banner, Best Sellers and Deals components each request their own `/api/homepage/...` endpoint when mounted. Product sections request six entries each.
2. Vite forwards `/api` requests from port **5173** to PHP on port **8000**. The request path stays the same, so no CORS configuration is needed locally.
3. PHP routes each request to its independent retrieval service, opens `backend/storage/app.sqlite` and reads the section's data.
4. PHP responds with JSON under `data`; React renders each section when it is ready, without waiting for the others. Each section independently handles loading, an empty collection and an error with retry.

The temporary setup page and its frontend health reader were removed. The health endpoint is still available directly for diagnostics:

```json
{
  "data": {
    "status": "ok",
    "message": "React and PHP are connected.",
    "database": { "driver": "sqlite", "status": "connected" }
  }
}
```

`GET /api/health` returns **200** on success and **503** if SQLite cannot be opened. Unknown endpoints return **404**; other methods on the health endpoint return **405** with `Allow: GET`. Details of database failures go to the PHP terminal rather than the JSON response.

Only `backend/public/` is web-accessible on the PHP server. Database files, SQL, CLI scripts and private PHP source live outside it. The initialized SQLite database contains the catalog described below; users and orders start empty.

React Router shares the header/footer and purple/yellow styles. Product cards open `/products/{id}`; Store search preserves URL filters/sort. Context supplies account controls and cart count. Checkout/history/details restore their destinations after login. Server quotes and transactional confirmation complete the simulated purchase; owned order details deliver the demo keys.

## Store and search

Open `/store` or use the header, platform navigation, gift-card links or homepage **View all** links. The Store uses `/api/products` for results and `/api/filters` for its sidebar options. All filtering, search ranking, sorting and pagination run on the backend. See [docs/store.md](docs/store.md) for the full behavior and implementation decisions.

- Select platform, region, product type and genre in the left sidebar; mobile screens have a **Show filters** toggle.
- Enter a price range in euros and click **Apply price**. Values convert exactly to integer cents in the URL/API, accepting a decimal point or comma. Invalid ranges leave the applied URL/results unchanged.
- Applied search, filters, sort, page and optional page size live in the URL. Refresh and browser back/forward restore them. Filter/sort/search changes reset to page one.
- **Clear filters** resets the catalog URL, including the query and sort. **Clear search** removes only the search term while retaining other filters.
- Backend search prioritizes exact names, then literal partial names, then conservative one/two-edit fuzzy matches. `cyberpnk` finds Cyberpunk 2077; `minecrft` finds Minecraft. Search relevance precedes the selected sort, and numeric terms are not corrected to a different game edition.
- **Deals** links use `sort=discount`, which returns purchasable products with positive discounts in percentage-discount order. Other sorts cover ascending/descending price, popularity and name.
- Loading, empty, invalid-URL and network-error states provide recovery controls. Filter options and catalog requests fail/retry independently; outdated requests cannot replace results for a newer URL.

Discount badges now round to **whole percentages for display only**. API discount values, money in cents and discount ordering are unchanged.

## Product Details

Open a homepage/Store card or a direct URL such as `/products/1` (game) or `/products/16` (gift card). The page fetches `/api/products/{id}` and `/api/products/{id}/offers` independently through the existing API client/request hook.

- Large local product image, title, description, platform, region and product type; games also show their genre.
- Original/lowest available price and whole-number discount badge, using the shared formatting helpers. There is no frontend discount calculation.
- Highlighted cheapest seller and the complete available offer list, in the backend's ascending price order, with seller names, ratings and prices.
- **Add to cart** selects that individual seller offer and checks current stock. **Buy now** adds it and continues to protected checkout, through login when needed. Seller offers show current available quantities. No purchase is processed yet.
- Independent loading/error/retry behavior for product details and offers; invalid product links, absent products and sold-out states have clear navigation/recovery actions.

An offer-loading failure does not hide product metadata or imply sold out. A successful empty offers list suppresses current pricing and purchase controls. If separate responses disagree about the current cheapest price, the page requests a refresh rather than combining stale prices/discounts. See [docs/product.md](docs/product.md) for the component responsibilities and verification.

## Shopping cart

Add an offer from a product page, then open `/cart` using the header quantity badge. Different sellers for the same product remain separate lines. Change quantities, remove a line, clear the cart or continue shopping. The cart restores after refresh and survives login, registration and logout.

Current product/seller information, prices and stock come from the API. Stored prices are comparison references only; totals use API prices in integer cents. Unavailable offers/excess quantities block continuing. **Proceed to checkout** and **Buy now** use login when required. See [cart.md](docs/cart.md) for selections and [checkout.md](docs/checkout.md) for the authoritative purchase check.

## Checkout and order history

Review `/checkout`, then choose **Confirm simulated payment**. The server validates a ten-minute quote under a SQLite writer lock, creates order/items, assigns one unsold key per unit and updates sales in one transaction. Changes require cart review; failures roll back the purchase. Same-token retries return the original order after a lost response or refresh.

Confirmation deducts only purchased cart quantities and shows copyable demo keys. **My orders** opens `/orders`; `/orders/{id}` retrieves owned keys again. No credit card fields or external payment provider are used. One additive `checkout_requests` table stores quotes/completed receipt links; existing user/order/key rows are preserved.

## Initialize and test the database

From the repository root after loading the development environment:

```powershell
php backend/database/initialize.php
php backend/tests/database.php
```

Initialization creates `backend/storage/app.sqlite` and seeds **20 products (15 games, 5 gift cards), 5 fictional sellers, 61 offers (2–4 per product), 610 unique invalid demo keys (10 per offer), and 3 banners**. SQLite 3.37+ with PDO SQLite is required; this computer uses SQLite 3.54.1. All monetary values are integer EUR cents, not decimal currency values. Prices, sales, platform/region restrictions, sellers and keys are fictional demo data.

You can run initialization repeatedly. It inserts missing seed IDs and rolls back on unexpected conflicts. The final styling update also refreshes the three banners only when their title/subtitle still exactly match the original defaults; custom copy and other banner fields are preserved. It does not delete users/orders, reset edited prices or sales, or replenish sold inventory. A key is sold when referenced by an order item; unique and composite foreign-key constraints prevent assigning it twice or to the wrong offer. Existing rows retain their original IDs. Schema changes will need migrations; `CREATE TABLE IF NOT EXISTS` does not upgrade existing tables. Run `php backend/database/initialize.php` once locally to refresh the banner copy; the normal server deployment runs it automatically after making a backup.

The test command uses separate **in-memory databases**, leaving your development file untouched. It checks seeded data, relationships, invalid values, sold keys, repeated initialization with users/orders, historical purchase snapshots and transaction rollback. See [docs/database.md](docs/database.md) for the relationship diagram, table explanations and important limits.

All **20 product images are temporary original SVG placeholders**, stored locally in `frontend/public/images/products/`. The November 29 review of Cyberpunk 2077, The Witcher 3, Minecraft, Elden Ring, Red Dead Redemption 2 and Stardew Valley did not verify suitable permission to redistribute their official covers in this public marketplace demo. The detailed source/permission decisions and unchanged asset manifest are in [docs/image-sources.md](docs/image-sources.md). No external or AI-generated artwork was added. Existing and freshly seeded databases use the same local image paths; this styling update requires no image-path migration. The banner uses original geometric artwork. To recreate missing placeholder files without overwriting existing images:

```powershell
php backend/database/generate-placeholders.php
```

The files are already generated and included as source assets. No image download or generation step is required after cloning a commit containing them. The homepage, Store and Product Details use these existing data/images.

## Public REST API

All endpoints are **GET only**. Successful responses use `data`; catalog pagination uses `meta`; failures use `error` with a code and message. Prices and price-range parameters are integer EUR cents.

| Endpoint | Data |
| --- | --- |
| `/api/products` | Filterable, searchable, sortable and paginated catalog |
| `/api/products/{id}` | Product details, lowest available price and discount |
| `/api/products/{id}/offers` | Active in-stock offers with seller names and ratings |
| `/api/filters` | Database-derived platform, region, type, genre and price options |
| `/api/homepage/banners` | Active database banner content and display order |
| `/api/homepage/best-sellers` | Purchasable products ranked by sales count |
| `/api/homepage/deals` | Purchasable products ranked by percentage discount |

Examples with PHP running:

```powershell
Invoke-RestMethod 'http://127.0.0.1:8000/api/products?sort=price_asc&page=1&per_page=6'
Invoke-RestMethod 'http://127.0.0.1:8000/api/products?platform=Steam&region=Global&type=game&genre=Action%20RPG&min_price_cents=4000&max_price_cents=5000&q=cyber'
Invoke-RestMethod 'http://127.0.0.1:8000/api/products/1/offers'
Invoke-RestMethod 'http://127.0.0.1:8000/api/homepage/deals?limit=4'
```

Catalog filters combine with AND. Search supports case-insensitive literal full/partial names plus bounded typo tolerance. Sort values are `price_asc`, `price_desc`, `popularity_asc`, `popularity_desc`, `name_asc`, `name_desc` and `discount`; default is `popularity_desc`. With search, relevance precedes the chosen sort. Pagination defaults to page 1 and 12 products per page. Homepage limits default to 8, with a maximum of 20.

Only active offers with unsold keys set current prices. Sold-out products remain readable with null current prices and empty offers; homepage product sections exclude them. Public endpoints never return key codes/IDs; owned private details deliver only purchased codes. Homepage sections retain independent retrieval functions.

Run the isolated API tests; optionally add the live server URL for HTTP checks:

```powershell
php backend/tests/api.php
php backend/tests/api.php http://127.0.0.1:8000
```

See [api.md](docs/api.md) for public catalog examples/availability, [auth.md](docs/auth.md) for sessions/CSRF, [cart.md](docs/cart.md) for browser selections and [checkout.md](docs/checkout.md) for private purchases/orders.

## Development checks

From the repository root, after loading the development environment:

```powershell
php -l backend/public/index.php
php -l backend/src/database.php
php backend/tests/database.php
php backend/tests/api.php
php backend/tests/auth.php
php backend/tests/checkout.php
Invoke-RestMethod http://127.0.0.1:8000/api/health
Invoke-RestMethod http://127.0.0.1:5173/api/health
cd frontend
npm.cmd run lint
npm.cmd test
npm.cmd run build
```

Both API calls need the PHP server running; the second also needs Vite. They should return the same JSON. `lint` checks JavaScript/JSX for problems. `build` creates the deployable frontend in `frontend/dist/`, which is ignored by Git. `npm ci` restores the versions from the lockfile when needed.

For a manual failure/recovery check, stop PHP and reload the homepage. Confirm each section shows an error, restart PHP and use each section's **Try again** button. For empty states, temporarily mock an individual section's response as `{"data": []}` in browser tooling rather than deleting database rows. Browser checks exercised each section's loading/empty/error/retry states independently, desktop/mobile layouts, navigation, search URLs and the production build.

The API HTTP tests use `http_get_last_response_headers()` instead of the variable deprecated in PHP 8.5. This function is available in PHP 8.4+, so both supported environments work. The API checks passed under PHP 8.4.28 and PHP 8.5.13 without diagnostics, including current stock counts. See [PHP's function documentation](https://www.php.net/manual/en/function.http-get-last-response-headers.php). Store browser checks cover combined filters, all sorts, pagination, partial/fuzzy search, URL navigation, independent request failures, stale-response cancellation and layouts from 320px to 1440px, in development and production builds.

Product browser checks cover all 20 products, games/gift cards, sorted offers/stock, cheapest seller selection, cart controls, homepage/Store links, direct URLs/reload, invalid IDs, not-found responses, loading/retry, malformed data and sold-out/changed-availability states. Cart tests cover untrusted storage, seller identity, totals, stock/price changes, persistence, quantities/removal/clear and authentication returns. Homepage/Store/product/auth/cart browser checks include development, production builds and widths 320–1440px. Inventory fixtures are mocked; actual database contents remain unchanged.

Authentication tests pass on PHP 8.4 and 8.5 and use a fresh temporary database/session directory. They cover registration, duplicates, invalid input, hashing, login, session rotation/persistence/expiry, logout/replay, CSRF, cookie policy and email/IP throttling. Browser checks cover account forms, header/logout, protected returns, reload, shared-tab sessions, failures/retry and responsive layouts in development and the production build. See [docs/auth.md](docs/auth.md) for the complete flow and manual test steps.

Checkout adds 84 isolated backend checks, including real concurrent PHP workers, whole-transaction rollback, price/stock changes, duplicate submissions, ownership and recovery. The frontend has 16 cart/checkout tests. Full browser purchase checks pass against development/PHP 8.4 and the production build/PHP 8.5, including lost responses, actual expired sessions, key copy, history and mobile layouts. Existing database contents remain unchanged; only the missing receipt table/index is initialized locally after a private backup. See [docs/checkout.md](docs/checkout.md).

The interrupted checkout work was reviewed again on **November 29, 2026**. Implementation, documentation and deployment-test integration had finished on November 28; interruption occurred after preparing the final handoff. No missing purchase functionality was found and application code was retained. Fresh PHP 8.4/8.5 suites, all 16 frontend tests, lint/build, production browser regressions and full development/production purchase checks passed again. All 10 original database tables were compared with a new read-only baseline and remained unchanged. This verification did not commit, push or deploy the uncommitted changes.

## Conversation history for submission

The full prompts and visible assistant responses, including progress messages, are preserved in [docs/ai-conversation.md](docs/ai-conversation.md). This is a transcript, not a summary. System/developer instructions, hidden reasoning and tool events are excluded. It captures this local conversation, not unrelated or unavailable conversations.

To refresh this conversation's transcript after a response finishes, run from the repository root:

```powershell
.\scripts\export-conversation.ps1 -ThreadId 01a21d5e-bff9-7450-b02b-f3c39569a4d9
```

The exporter reads the original local session file and regenerates the transcript. It also supports `-SessionPath` when a log is stored elsewhere. During work, `-FinalResponse` can include the exact response being prepared before it appears in the live log. Re-export before submission to include all later messages. If you start another conversation, use `-OutputPath docs/ai-conversation-02.md` to preserve this transcript as well. `AGENTS.md` records this requirement for future work.

## Deploy and update on alwaysdata

The public URL is **https://benasmarketplace.alwaysdata.net**. The working server environment has PHP 8.5 with PDO SQLite, Node.js 24.22.3, npm 11.19.1 and Git. PHP 8.4+ and SQLite 3.37+ remain the application minimums. Node.js is needed to build the frontend, not to serve the published application.

The repository is cloned at `~/marketplace`. Keep the alwaysdata site type as **PHP**, its PHP version as **8.5**, and its root directory as **`marketplace/backend/public/`** (equivalently `~/marketplace/backend/public` in the SSH filesystem). Do not change the web root to the repository root. See [alwaysdata's site configuration](https://help.alwaysdata.com/en/docs/web-hosting/sites/add-a-site/) and [.htaccess documentation](https://help.alwaysdata.com/en/docs/web-hosting/sites/http-servers/htaccess-file/).

### What is published

`backend/public/.htaccess` contains the same Apache rules used in the successful manual deployment:

```apache
DirectoryIndex index.html

<IfModule mod_headers.c>
    Header always set X-Frame-Options "DENY"
    Header always set Content-Security-Policy "frame-ancestors 'none'; base-uri 'self'; object-src 'none'"
    Header always set X-Content-Type-Options "nosniff"
    Header always set Referrer-Policy "same-origin"
    <Files "index.html">
        Header always set Cache-Control "no-cache"
    </Files>
</IfModule>

RewriteEngine On

RewriteRule ^api(/.*)?$ index.php [L,QSA]

RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^ index.html [L]
```

Apache serves `index.html` at the homepage. `/api` requests go to PHP before the React fallback, with the query string preserved. Existing JS, CSS and image files are served normally. Other missing paths load `index.html` so React Router handles direct links and refreshes. Missing API routes remain JSON 404 responses from PHP.

Only `.htaccess` and `index.php` in `backend/public/` are tracked source files. The frontend build in `frontend/dist/`, its published copies in `backend/public/`, installed dependencies, SQLite data and backups are ignored by Git. Source images under `frontend/public/images/` stay tracked. Private PHP source, SQL, tests, scripts, `backend/storage/app.sqlite` and `backend/backups/` stay outside the public directory.

No SSH password, private key, token or hosting credential is needed in the script or repository. Use your existing SSH connection and server Git authentication. The Vite proxy remains development-only; in production React calls the same-origin `/api` paths through Apache. No frontend API URL or secret configuration needs to be embedded in the build.

The response headers prevent framing, restrict embedded objects/base URLs, avoid cross-origin referrers and require HTML revalidation after updates. Apache's `mod_headers` configuration is guarded by `IfModule`; verify the headers on the actual server after pulling. Vite preview does not execute `.htaccess`. See [Apache's Header directive](https://httpd.apache.org/docs/2.4/mod/mod_headers.html#header) and [MDN's frame-ancestors documentation](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Content-Security-Policy/frame-ancestors).

In alwaysdata, open **Web → Sites → your site → SSL**, enable **Force HTTPS usage**, and save. This is a hosting-panel setting; the deployment script does not change the account configuration. It avoids making assumptions about TLS termination in Apache rewrite rules. alwaysdata documents this setting in its [HTTPS redirect documentation](https://help.alwaysdata.com/en/docs/web-hosting/sites/ssl-tls/redirect-http-to-https/). Then check from a terminal:

```bash
curl -I http://benasmarketplace.alwaysdata.net/login
curl -I https://benasmarketplace.alwaysdata.net/
```

The HTTP request must redirect to HTTPS. The HTTPS document must include `X-Frame-Options: DENY` and the configured `Content-Security-Policy`. Recheck a direct React URL, the health endpoint and a simulated purchase after deployment. Do not enter a password on the HTTP URL while redirect enforcement remains pending.

### Legacy manual deployments: adopt the tracked .htaccess once

The existing alwaysdata deployment has already tested the deployment script. Use **Normal updates** below for that server. This subsection is retained only for an older checkout that still has a manually created, **untracked** `backend/public/.htaccess`: Git may refuse to pull a commit introducing the tracked file at that same path. For such an older checkout, run this one-time sequence over SSH while the file is still untracked:

```bash
cd ~/marketplace
git status --short --untracked-files=all
mkdir -p backend/backups
chmod 700 backend/backups
manual_htaccess_backup="backend/backups/htaccess-manual-$(date -u +%Y%m%d-%H%M%S)"
mv backend/public/.htaccess "$manual_htaccess_backup"

if git pull --ff-only; then
    php scripts/deploy.php
else
    cp "$manual_htaccess_backup" backend/public/.htaccess
    echo "Pull failed; the manual .htaccess was restored." >&2
    false
fi
```

This moves only the manual configuration, not database files or published assets. Routing is briefly unavailable between the move and the pull installing the tracked file, so perform the sequence together. If the pull fails, the example restores the manual file. If Git already tracks `.htaccess`, use the normal update below instead; review local edits rather than discarding them. The backed-up manual file stays outside the public directory. After adoption, make routing changes in the repository instead of editing the server copy separately.

### Normal updates

Commit and push the intended changes from your development computer first. Then, over SSH:

```bash
cd ~/marketplace
git pull --ff-only && php scripts/deploy.php
```

The script does not pull Git itself. `--ff-only` stops if the server branch has diverged. If there are local source changes, review them before updating.

`scripts/deploy.php` locates the project from its own path and performs these steps:

1. Runs `npm ci`, frontend lint, dependency-free cart/checkout tests (`npm test`) and `npm run build`.
2. Runs isolated database, API, authentication and checkout tests. Auth/checkout use temporary loopback servers and require PHP CLI `proc_open`; checkout also runs independent concurrent PHP workers. Tests do not modify the live database.
3. If `app.sqlite` exists, creates a uniquely named snapshot in `backend/backups/` using SQLite [`VACUUM INTO`](https://www.sqlite.org/lang_vacuum.html), which creates a consistent backup without replacing the live file. Backup files are private and ignored by Git. Only PDO SQLite is required.
4. Runs repeatable initialization, preserving existing accounts/orders/edits/sold keys. It refreshes only banner copy still matching the original defaults. The purchase-flow milestone adds `checkout_requests` and its index. Future schema changes need explicit migrations.
5. Copies frontend build files into `backend/public/`, preserving `.htaccess` and `index.php`. Copies assets first, then publishes `index.html` with a rename so the new HTML appears only after its assets exist.

A failed command stops the script with a nonzero exit code. If build/tests fail, it does not copy a new frontend or initialize the live database. Published assets are not deleted: old hashed JS/CSS files remain available for already-open browser pages. Backups are not automatically restored, since that could discard subsequent purchases. Backups and old assets accumulate; review disk use on the free plan and remove obsolete files deliberately when no longer needed.

This is a simple in-place update, not a complete atomic release or automatic rollback system: Git updates PHP source before the script runs, and static files are copied individually. Run one deployment at a time. Database backups are stored outside the web root but are still on the same hosting account; they are not off-server backups.

### Fresh server clone

For a fresh setup with the required tools installed and the same alwaysdata site root:

```bash
git clone https://github.com/Benaskurklietis/Eneba.git ~/marketplace
cd ~/marketplace
php scripts/deploy.php
```

The tracked `.htaccess` is already present after cloning; no manual routing file or manual copy from `dist/` is needed. The script initializes the missing SQLite database. It requires enough free space for dependencies, the frontend build and a database backup on later updates.

### Check the result

- Open [the public application](https://benasmarketplace.alwaysdata.net) and confirm the banners, Best Sellers and Deals load after updating.
- Open [/api/health](https://benasmarketplace.alwaysdata.net/api/health) and [/api/products?per_page=1](https://benasmarketplace.alwaysdata.net/api/products?per_page=1); both should return JSON.
- Open [/api/missing](https://benasmarketplace.alwaysdata.net/api/missing); it should return JSON with HTTP 404, rather than React HTML.
- Open and refresh [/store?q=cyberpnk](https://benasmarketplace.alwaysdata.net/store?q=cyberpnk); the Store should preserve the search text and return Cyberpunk 2077. Try a filter and browser back/forward navigation.
- Add offers to [/cart](https://benasmarketplace.alwaysdata.net/cart), refresh, continue through login to [/checkout](https://benasmarketplace.alwaysdata.net/checkout) and explicitly confirm a small **simulated** purchase. It consumes demo inventory. Check delivered keys, copy, refresh and [/orders](https://benasmarketplace.alwaysdata.net/orders). Use isolated suites for failure/shortage scenarios.
- Use HTTPS and writable private session storage. No new credentials, payment configuration or Apache rules are needed.
- Open and refresh [/route-check](https://benasmarketplace.alwaysdata.net/route-check). React should display its own “Page not found” view; Apache should still serve the React HTML successfully.

For the existing API suite's optional HTTP checks against the public server:

```bash
php backend/tests/api.php https://benasmarketplace.alwaysdata.net
```

The frontend and backend stay separated in source. React Router uses [declarative mode](https://reactrouter.com/start/declarative/installation); the app uses the official [Vite React JavaScript template](https://vite.dev/guide/). The PHP built-in server remains for local development only.
