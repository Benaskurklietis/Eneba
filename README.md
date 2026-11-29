# Benas Market

An Eneba-inspired marketplace built for a Software Developer internship assignment. The project focuses on a complete, understandable browsing-to-purchase flow with a React frontend and a PHP/SQLite backend.

- **Live application:** [benasmarketplace.alwaysdata.net](https://benasmarketplace.alwaysdata.net)
- **GitHub repository:** [Benaskurklietis/Eneba](https://github.com/Benaskurklietis/Eneba)
- **Full AI conversation:** [docs/ai-conversation.md](docs/ai-conversation.md)

**This is a demonstration marketplace.** Sellers, prices, ratings and sales figures are fictional. Payments are simulated, delivered keys are invalid demo codes, and all product/banner artwork is locally stored placeholder artwork. No real payment information is collected. There are no seeded accounts; register to try checkout and order history. Browsing and the cart work without login.

## Implemented features

- Homepage banners, Best Sellers and Deals, each fetched independently from its own backend service.
- Catalog with combined platform, region, type, genre and price filters; sorting and pagination. State stays in the URL.
- Global full/partial-name search with conservative typo tolerance, such as `cyberpnk` and `minecrft`.
- Product pages with metadata, lowest prices, discounts and available offers from multiple sellers.
- Persistent, offer-based cart with quantity controls and refreshed prices/stock.
- Registration, login/logout, session persistence and protected checkout/history routes.
- Transactional simulated checkout, one unique key per unit, duplicate-confirmation protection and private order history with copyable keys.
- Responsive purple/yellow styling, reusable components, and loading, empty, unavailable and error states.

## Technology choices

| Technology | Why it fits this assignment |
| --- | --- |
| React | Reuses the header, cards and forms across pages. Context shares authentication and cart state without another state-management dependency. |
| JavaScript, JSX and plain CSS | Keeps the small frontend consistent and easy to review. JSX makes reusable views readable; plain CSS and shared variables keep styling explicit and consistent. |
| PHP 8.4+ | Provides PDO, secure password hashing and sessions directly. It runs on both the local environment and alwaysdata without an application framework or external auth service. |
| SQLite | A persistent file is sufficient for 20 products. Foreign keys, constraints and transactions protect purchases without a separate database server. |
| REST API with JSON | Separates presentation from data access. React uses the same endpoints in development and production; PHP owns validation, prices, stock and authorization. |
| Vite and React Router | Vite supplies fast local development and static builds; Router handles public pages, URL-based catalog state and protected destinations. |
| alwaysdata free hosting | Hosts PHP and persistent SQLite alongside the built frontend. SSH, Git and Node support the existing update script; Node is only needed during the build. |
| Git and GitHub | Preserve incremental changes and give the reviewer the source, documentation and conversation history together. |

## Architecture

```text
Browser / React
    └── same-origin /api requests → PHP → PDO SQLite

frontend/       React source, components, state, CSS and frontend tests
backend/src/    Routing, validation, services, authentication and purchases
backend/database/  SQL schema, repeatable seed and initializer
backend/public/    PHP entry point, Apache rules and deployed frontend build
backend/storage/   Private SQLite database and session files; ignored by Git
scripts/        Deployment, local tool setup and conversation export
docs/           Feature guides, API contracts, tests and review findings
```

Locally, Vite proxies `/api` to PHP. On alwaysdata, Apache serves the frontend and routes `/api` to PHP; React Router handles other application paths. Only `backend/public/` is the web root. Database files, sessions and backups remain outside it. See [frontend](docs/frontend.md), [public API](docs/api.md) and [checkout](docs/checkout.md) for implementation details.

## Database overview

The initial seed contains **20 products** (15 games, 5 gift cards), **5 sellers**, **61 offers** (2–4 per product), **610 invalid demo keys** (10 per offer) and **3 banners**.

| Tables | Responsibility |
| --- | --- |
| `products`, `sellers`, `offers` | Catalog metadata and seller-specific prices. |
| `digital_keys` | Unique inventory units associated with offers. |
| `users`, `orders`, `order_items` | Accounts and purchases, including prices, name snapshots and assigned keys. |
| `banners` | Homepage promotional content. |
| `auth_rate_limits`, `checkout_requests` | Login limits, server quotes and durable confirmation receipts. |

Money is stored as integer EUR cents. Foreign keys and unique constraints prevent invalid relationships and duplicate key assignment. Initialization is repeatable: it preserves users, orders, edited catalog data and sold inventory; it only refreshes banner copy still matching the original defaults. See [database design and relationship diagram](docs/database.md).

## Run locally

Install **Node.js 24**, npm, **PHP 8.4+** with PDO SQLite/session support, **SQLite 3.37+** in PHP, and Git. Composer, a SQLite CLI and a separate database server are not required. PHP CLI must allow `proc_open` for isolated HTTP/concurrency tests. Windows PHP configuration and optional local-tool setup are in [development.md](docs/development.md).

```bash
git clone https://github.com/Benaskurklietis/Eneba.git
cd Eneba
npm --prefix frontend ci
php backend/database/initialize.php
```

From the repository root, start PHP in one terminal:

```bash
php -S 127.0.0.1:8000 -t backend/public backend/public/index.php
```

In another terminal:

```bash
npm --prefix frontend run dev
```

Open **http://127.0.0.1:5173**. The API health check is **http://127.0.0.1:8000/api/health**. Stop the servers with `Ctrl+C`. In Windows PowerShell, use `npm.cmd` instead of `npm` if script execution policy blocks npm's PowerShell launcher.

## Testing

From the repository root, with Node and PHP on PATH:

```bash
php backend/tests/database.php
php backend/tests/api.php
php backend/tests/auth.php
php backend/tests/checkout.php
npm --prefix frontend test
npm --prefix frontend run lint
npm --prefix frontend run build
```

These suites use isolated databases; they do not purchase from or reset your application database. With PHP already running, add HTTP checks using `php backend/tests/api.php http://127.0.0.1:8000`.

Verified on **November 29, 2026**: 311 PHP checks on each of PHP 8.4.28 and 8.5.13, 107 API checks including HTTP, 16 frontend tests, lint and production build passed. Browser regressions covered the complete flow at 320–1440px. An accessibility scan found no automated violations across 15 tested desktop/mobile states, with some artwork/gradient checks requiring human review. The dependency audit reported no known vulnerabilities at review time. These results are not a security or accessibility certification.

See [testing instructions and coverage](docs/testing.md) and the [final project review](docs/final-review.md).

## Deployment

The application is deployed on alwaysdata with **Force HTTPS enabled**. The final public flow, including authentication, checkout, key delivery and history, was manually verified. Read-only checks also confirmed HTTPS redirection, deployed security headers, direct React URLs and API health.

After committing and pushing updates, run over SSH:

```bash
cd ~/marketplace
git pull --ff-only && php scripts/deploy.php
```

The script installs/builds the frontend, runs tests, backs up SQLite, safely initializes data and publishes the build to `backend/public/`. Generated assets, databases, sessions and backups are not committed. The site uses PHP 8.5 with `marketplace/backend/public/` as its root. See [deployment configuration, updates and verification](docs/deployment.md).

## Known limitations and future improvements

- This remains a demo: fictional sellers, simulated payments and invalid keys. Real commerce would require separate operational and payment work.
- Artwork is placeholder artwork; suitable reuse permission for official covers was not verified. See [image sources](docs/image-sources.md).
- Search and SQLite suit this small catalog. A larger multilingual catalog would need improved indexing/search and concurrency planning.
- Order prices and names are snapshots; platform, region and images reflect current catalog data. More complete historical snapshots would be useful.
- Login throttling is basic; email verification and password reset are not implemented. Browser cart storage is best effort, and backups/draft quotes have no automatic retention policy.

Potential follow-up work includes permitted cover artwork, broader browser/assistive-technology testing and storage-retention improvements. See the [review's documented boundaries](docs/final-review.md#remaining-limitations-and-known-boundaries).

## AI usage and conversation history

AI assistance was used throughout planning, implementation, debugging, test design, documentation and review. The project was developed incrementally, with local testing and manual verification of the deployed application.

The [full conversation transcript](docs/ai-conversation.md) preserves user prompts and visible assistant responses, including the final submission-preparation response. It is not a summary. Export details, scope and sensitivity checks are documented in [AI usage](docs/ai-usage.md). Feature-specific guides are linked throughout this README; [the final review](docs/final-review.md) records the requirement assessment and resolved findings.
