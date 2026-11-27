# Eneba internship assignment

A marketplace project using React, JavaScript, CSS, PHP, SQLite and a REST API. Deadline: December 1, 2026.

The current milestone is the **public read-only REST API**. Catalog, product details, offers, filters and three independent homepage data endpoints are implemented. The React UI still shows the setup health check; marketplace pages, authentication and checkout come later.

The assignment prioritizes a few well-implemented features. Each future homepage section must fetch its content from its own backend service or data source; product and banner content must not be hardcoded into React. See [the database design](docs/database.md) for the proposed section sources.

Final submission must include:

- GitHub repository: [Benaskurklietis/Eneba](https://github.com/Benaskurklietis/Eneba) (configured remote; local changes still need to be committed and pushed).
- A publicly accessible application on free-tier hosting (planned: alwaysdata); deployment URL pending.
- The [full AI conversation history](docs/ai-conversation.md), refreshed before submission.

Hosting will be configured in a later step.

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

Open **http://127.0.0.1:5173**. The page should say **React and PHP are connected.** and **SQLite: connected**. Use **Check again** to repeat the request. Stop either server with `Ctrl+C` in its terminal.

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
    main.jsx                   Mounts React, StrictMode and BrowserRouter
    App.jsx                    Routes / to the setup page; other paths show 404
    index.css                  Shared styles for the setup screen
    api/health.js              Calls the API and checks the response
    pages/SetupPage.jsx        Loading, success, failure and retry interface
backend/
  public/index.php             HTTP entry point; opens a read-only API connection
  src/
    database.php               PDO connection, foreign keys and literal Unicode search
    api.php                    Route matching and service dispatch
    http.php                   JSON responses and error handling
    validation.php             Query parsing and parameter validation
    queries.php                Prepared queries and shared availability/pricing SQL
    services/
      products.php             Catalog, product details and available offers
      filters.php              Database-derived filter options
      homepage/
        banners.php            Independent active-banner retrieval
        best-sellers.php       Independent available-product sales ranking
        deals.php              Independent available-product discount ranking
  database/
    schema.sql                 Eight tables, constraints and indexes
    seed.sql                   Repeatable catalog, offers, keys and banner data
    initialize.php             Runs both SQL files in one transaction
    generate-placeholders.php  Recreates missing original SVG placeholders
  tests/database.php           Isolated relationship and initialization tests
  tests/api.php                Isolated endpoint tests and optional HTTP checks
  storage/.gitkeep             Keeps the storage folder in Git
  storage/app.sqlite           Local database; ignored by Git and outside public/
frontend/public/images/        Committed local product and banner placeholders
scripts/
  dev-env.ps1                  Makes local tools available in PowerShell
  export-conversation.ps1      Exports full user/assistant message text
docs/
  ai-conversation.md           Submission conversation history
  database.md                  Schema, relationships, choices and verification
  image-sources.md             Asset manifest and source/permission notes
  api.md                       Endpoint contract, examples and API decisions
AGENTS.md                      Instructions for incremental work and history upkeep
.gitignore                     Excludes dependencies, builds, tools and local data
.gitattributes                 Existing Git line-ending normalization
```

`frontend/.gitignore` contains the starter's frontend exclusions. The root ignore file also excludes local tools, temporary verification artifacts and SQLite files. Local product/banner assets are committed and will be copied into the frontend build; the current setup page does not render them.

## How the connection works

1. React calls `fetch('/api/health')` when the setup page mounts, and again when you click **Check again**.
2. Vite forwards `/api` requests from port **5173** to PHP on port **8000**. The request path stays the same, so no CORS configuration is needed locally.
3. PHP matches the route and HTTP method, opens `backend/storage/app.sqlite` and runs `SELECT 1`.
4. PHP responds with JSON; React displays the result.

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

The health response uses the same `data` envelope as the new endpoints; the existing frontend health helper unwraps it. The UI remains a small purple setup screen. Marketplace pages, typo-tolerant search, cart, checkout, accounts and order history are deferred until requested.

## Initialize and test the database

From the repository root after loading the development environment:

```powershell
php backend/database/initialize.php
php backend/tests/database.php
```

Initialization creates `backend/storage/app.sqlite` and seeds **20 products (15 games, 5 gift cards), 5 fictional sellers, 61 offers (2–4 per product), 610 unique invalid demo keys (10 per offer), and 3 banners**. SQLite 3.37+ with PDO SQLite is required; this computer uses SQLite 3.54.1. All monetary values are integer EUR cents, not decimal currency values. Prices, sales, platform/region restrictions, sellers and keys are fictional demo data.

You can run initialization repeatedly. It inserts only missing seed IDs, leaves existing data unchanged and rolls back on unexpected conflicts. It does not delete users/orders, reset edited prices or sales, or replenish sold inventory. A key is sold when referenced by an order item; unique and composite foreign-key constraints prevent assigning it twice or to the wrong offer. Existing rows retain their original IDs, even if `seed.sql` is edited. Schema changes will need migrations; `CREATE TABLE IF NOT EXISTS` does not upgrade existing tables.

The test command uses separate **in-memory databases**, leaving your development file untouched. It checks seeded data, relationships, invalid values, sold keys, repeated initialization with users/orders, historical purchase snapshots and transaction rollback. See [docs/database.md](docs/database.md) for the relationship diagram, table explanations and important limits.

All **20 product images are temporary original SVG placeholders**, stored locally in `frontend/public/images/products/`. No suitable permission to redistribute official artwork in this marketplace demo was verified during sourcing. The source investigation and asset manifest are in [docs/image-sources.md](docs/image-sources.md). The banner uses original geometric artwork. To recreate missing placeholder files without overwriting existing images:

```powershell
php backend/database/generate-placeholders.php
```

The files are already generated and included as source assets. No image download or generation step is required after cloning a commit containing them. The read-only endpoints now use the database; marketplace frontend pages remain deferred.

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

Catalog filters combine with AND. Search matches full/partial names case-insensitively, including Unicode; typos are not corrected yet. Sort values are `price_asc`, `price_desc`, `popularity_asc`, `popularity_desc`, `name_asc` and `name_desc`; default is `popularity_desc`. Pagination defaults to page 1 and 12 products per page. Homepage limits default to 8, with a maximum of 20.

Only active offers with an unsold key are purchasable or used for prices. Sold-out products remain readable with `is_available: false` and null current prices; their offers list is empty and homepage product sections exclude them. Digital key codes and IDs are never returned. Each homepage section has its own retrieval function, sharing only the availability/pricing helper.

Run the isolated API tests; optionally add the live server URL for HTTP checks:

```powershell
php backend/tests/api.php
php backend/tests/api.php http://127.0.0.1:8000
```

See [docs/api.md](docs/api.md) for all parameters, response examples, error status codes, availability rules and implementation decisions. These endpoints add no authentication, checkout or marketplace frontend pages.

## Development checks

From the repository root, after loading the development environment:

```powershell
php -l backend/public/index.php
php -l backend/src/database.php
php backend/tests/database.php
php backend/tests/api.php
Invoke-RestMethod http://127.0.0.1:8000/api/health
Invoke-RestMethod http://127.0.0.1:5173/api/health
cd frontend
npm.cmd run lint
npm.cmd run build
```

Both API calls need the PHP server running; the second also needs Vite. They should return the same JSON. `lint` checks JavaScript/JSX for problems. `build` creates the deployable frontend in `frontend/dist/`, which is ignored by Git. `npm ci` restores the versions from the lockfile when needed.

For a manual failure/recovery check, stop PHP, click **Check again**, confirm the error message, restart PHP and click **Check again** again.

## Conversation history for submission

The full prompts and visible assistant responses, including progress messages, are preserved in [docs/ai-conversation.md](docs/ai-conversation.md). This is a transcript, not a summary. System/developer instructions, hidden reasoning and tool events are excluded. It captures this local conversation, not unrelated or unavailable conversations.

To refresh this conversation's transcript after a response finishes, run from the repository root:

```powershell
.\scripts\export-conversation.ps1 -ThreadId 01a21d5e-bff9-7450-b02b-f3c39569a4d9
```

The exporter reads the original local session file and regenerates the transcript. It also supports `-SessionPath` when a log is stored elsewhere. During work, `-FinalResponse` can include the exact response being prepared before it appears in the live log. Re-export before submission to include all later messages. If you start another conversation, use `-OutputPath docs/ai-conversation-02.md` to preserve this transcript as well. `AGENTS.md` records this requirement for future work.

## Decisions for later deployment

The frontend and backend have independent directories; no backend framework, ORM, global state library or root npm workspace is needed yet. React Router is installed in its [declarative mode](https://reactrouter.com/start/declarative/installation), keeping navigation separate from PHP's REST endpoints. The app was initialized with the official [Vite React JavaScript template](https://vite.dev/guide/).

The Vite proxy is development configuration. Before deploying to alwaysdata, we will configure its web server to serve the built React files, send `/api` to PHP, support React Router page refreshes, and keep SQLite outside the public web root. The PHP built-in server is for local development only. Hosting has not been configured or published in this milestone.
