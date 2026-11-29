# Checkout, demo key delivery and order history

Signed-in users can review server prices, confirm simulated payment, receive one demo key per unit, copy keys and retrieve them later. No card/bank fields, real payment or payment provider is involved. Seeded keys are invalid demo codes.

## Files

| File | Purpose |
| --- | --- |
| `backend/src/router.php` | Public/auth/private dispatch shared by production and isolated HTTP fixtures |
| `backend/src/purchases/api.php` | Private routes, sessions/CSRF, methods, safe JSON/status responses |
| `backend/src/purchases/validation.php` | Strict offer/quantity lists and quote tokens |
| `backend/src/purchases/checkout.php` | Server quotes, idempotency, inventory checks and atomic purchases |
| `backend/src/purchases/orders.php` | Owned history/details, purchase snapshots and private key retrieval |
| `backend/src/http.php` | Existing response helpers and shared bounded JSON body reader |
| `frontend/src/pages/CheckoutPage.jsx` | Server summary, explicit confirmation, validation/error/recovery states |
| `frontend/src/pages/OrdersPage.jsx` / `OrderPage.jsx` | Paginated history, confirmation and delivered keys |
| `frontend/src/components/orders/PurchaseItems.jsx` | Shared purchase rows and key-copy controls |
| `frontend/src/checkout/model.js` | Validates response totals/shapes and canonicalizes selections |
| `frontend/src/hooks/useProtectedResource.js` | Private reads tied to the active route and account |
| `frontend/src/auth/AuthProvider.jsx` | Shared private requests using the existing cookie/CSRF queue |
| `frontend/src/cart/CartProvider.jsx` | Pending confirmation recovery and purchased-quantity deduction |
| `backend/tests/checkout.php` / `checkout-worker.php` | Isolated business/HTTP tests and real concurrent PHP processes |
| `backend/tests/http-client.php` | Shared test-only cookie/CSRF client |
| `frontend/tests/checkout.test.js` | Pending markers, selection/response validation, cleanup and return URLs |

No package was added. Purchases still use existing `orders`, `order_items` and `digital_keys`. One additive `checkout_requests` table stores the quote token's SHA-256 hash, owner, server quote JSON, creation/expiry times and unique optional completed order ID. This is quote/idempotency metadata, not a cart or duplicate inventory table. Existing columns/rows are preserved by repeat initialization.

## API

All endpoints require the PHP session cookie. POST routes additionally require `X-CSRF-Token`, matching Origin when supplied, JSON content type and an object of at most 4096 bytes. Bootstrap CSRF with `/api/auth/me` as in [auth.md](auth.md). No client user ID, price, total, payment information or chosen key is accepted.

| Method / route | Result |
| --- | --- |
| `POST /api/checkout/quote` | 200, `data.quote`: current server-priced review snapshot |
| `GET /api/checkout/quote/{token}` | 200, `data.quote`: restore owned pending quote or recover completed `order_id` |
| `POST /api/checkout` | 201, `data.order`, `data.replayed: false`; same-token retry returns 200 / `replayed: true` |
| `GET /api/orders` | 200, owned summary array under `data` plus pagination `meta`; no codes |
| `GET /api/orders/{id}` | 200, `data.order` with purchased keys, owner only |

Create a quote with:

```json
{
  "items": [
    { "offer_id": 11, "quantity": 2 },
    { "offer_id": 12, "quantity": 1 },
    { "offer_id": 161, "quantity": 1 }
  ]
}
```

Accepts 1–50 distinct offers, quantities 1–99, positive integer offer IDs up to 2147483647. Strings, booleans, fractions, duplicates and extra fields are rejected. The server canonicalizes by offer ID and retrieves prices/unsold stock from SQLite. Totals stay integer EUR cents, using the cart's supported unit-price bounds.

The quote contains `token`, `expires_at` (Unix seconds), `order_id: null`, `currency`, `total_cents`, `can_purchase` and `items`. Items include product/offer IDs, quantity, product/seller names, image/platform/region, unit/line prices and available stock. Quotes expire after **10 minutes** and do not reserve keys. An unavailable selection returns 409 with current public data in `error.details.quote`, without a purchase token. Quotes never contain key codes or key IDs.

Confirm exactly that server snapshot with:

```json
{ "quote_token": "the-64-character-lowercase-hex-token-from-the-quote" }
```

The stored quote supplies all selections/prices. Tokens belong to users, not session IDs, so a new login can recover the same intent. The browser's `?quote=...` URL is a workflow reference, not an authentication credential. Every API request independently checks ownership/CSRF. Completed receipt links remain valid after expiry, allowing safe recovery/replay without buying again.

Orders contain ID, UTC creation date, currency, `payment_status: "simulated_success"`, total cents, unit count and grouped items. Each group contains purchased product/seller names, offer/product IDs, quantity, purchased unit/line prices, current image/platform/region and (details only) a `keys` array with one code per unit. Price/name snapshots survive catalog edits. Image/platform/region remain current catalog metadata because those fields are not snapshots in the existing schema. History omits codes.

History accepts `page` (1–1000000, default 1) and `per_page` (1–50, default 10), ordered by newest date then ID. Other purchase endpoints reject query parameters. IDs use existing canonical positive-ID rules.

| Status | Meaning |
| --- | --- |
| 400 / 422 | Invalid JSON/ID/token/query or invalid selection/extra client fields |
| 401 | Missing/expired login; authenticate and resume the same quote |
| 403 | Invalid CSRF/Origin; current CSRF token is returned in the header for explicit retry |
| 404 | Unknown or another user's quote/order; no owner/key information disclosed |
| 405 | Wrong method, with the appropriate `Allow` header |
| 409 `cart_unavailable` | Selection cannot currently be quoted; review cart |
| 409 `quote_changed` | Price, stock, availability or displayed metadata changed; obtain a new quote after review |
| 410 `quote_expired` | Pending quote expired or was invalidated |
| 413 / 415 | Body too large / JSON content type required |
| 503 / 500 | Temporary contention/service failure or unexpected error; preserve/retry the same confirmation |

Responses reuse `data` / `error`, `Cache-Control: no-store` and `nosniff`. Database errors/stacks are logged privately, with safe client messages. Public endpoints remain read-only and never return codes; only authenticated owned purchase responses/details deliver purchased codes.

## Atomicity, stock and duplicate submissions

The handler authenticates/checks CSRF and closes the PHP session before database work. Inventory protection therefore works across separate sessions/users/processes rather than relying on a session-file lock.

Confirmation uses `BEGIN IMMEDIATE` before reading receipts, prices or unsold keys. SQLite permits one writer at a time, so competing confirmations wait before making inventory decisions. See [SQLite's transaction rules](https://www.sqlite.org/lang_transaction.html). Explicit SQL COMMIT/ROLLBACK matches the explicit immediate BEGIN; prepared statements and the existing five-second busy timeout remain in use.

Within that transaction:

1. Return the original owned order if the token already completed; allocate nothing again.
2. Check expiry and compare current offer data with the quote, including stock counts. Even a stock change that still leaves enough units requires review. Mismatches invalidate only the pending quote and return 409 before purchase writes.
3. Simulate successful payment, insert the order and select the required unsold key IDs.
4. Insert one order item per unit with purchase price/product/seller snapshots; increment sales by units.
5. Link the receipt to the completed order, build its owned result and commit before sending success/keys.

Failures during order/item/sales/receipt writes roll back the entire purchase. The existing unique key assignment and composite key/offer foreign key remain final safeguards. No partial orders or stock counters need repair. Completed idempotency links are retained; expired unconfirmed quotes cannot purchase.

## React behavior and recovery

Checkout displays server prices/quantities/total, a prominent simulated-payment notice and one explicit confirmation button. Cart/price/stock changes require review. A ref guard plus disabled loading button prevents repeated clicks. Mount/refresh never auto-confirms payment.

Before submitting, the cart saves only `pending_checkout: { token, user_id }` alongside selections. Unknown outcomes keep that marker and quote URL. Refresh reads the server receipt: a completed quote opens its original order; a pending quote can be retried explicitly with the same token. Definitively rejected/expired attempts release the marker. An unfinished confirmation from another account must be resolved under that account.

Success subtracts purchased quantities from matching offer lines, preserving other offers/additional units, and clears the marker in the same localStorage write. Reopening an old completed URL cannot deduct a later cart again. Codes, passwords, order responses and session/CSRF tokens are never stored in localStorage/sessionStorage. Storage denial retains the existing in-memory cart warning; the quote URL/server receipt still prevent duplicate orders after refresh.

The header's **My orders** and account/footer links open protected history/details. Lists show dates, totals and products; details retrieve the owner's codes again. Copy uses the browser Clipboard API, with selectable text and a fallback message if unavailable. Use HTTPS on hosting. Private requests clear shared login state on 401; login restores the quote or order URL. Protected content remounts on account changes, and private results are bound to account/route identity, so another account does not inherit old displayed keys.

## Verification and deployment

Rechecked **November 29, 2026**, after resuming the interrupted session. The previous session had completed the implementation and tests, then prepared/exported a handoff that was not delivered. Reviewing the source and uncommitted changes found no unfinished purchase feature; application code was preserved. Today's fresh checks passed: 84 checkout checks, 107 public API checks and 61 authentication checks on each PHP version, database regressions, 16 frontend tests, syntax/lint/build, existing production browser regressions and full purchase flows in development/PHP 8.4 and production preview/PHP 8.5. The original database's 10 tables, foreign keys and integrity were verified unchanged. No known blocking functional issue was found; committing/pushing and updating hosting remain separate from this local verification.

```powershell
php backend/tests/checkout.php
php backend/tests/database.php
php backend/tests/api.php
php backend/tests/auth.php
npm.cmd --prefix frontend test
npm.cmd --prefix frontend run lint
npm.cmd --prefix frontend run build
```

Use `npm` on Linux. PHP tests need CLI PHP, PDO SQLite, sessions, `proc_open` and free loopback ports. Checkout uses fresh in-memory/temporary databases and verifies the fixture marker before HTTP mutations. Independent PHP workers compete for a held SQLite lock, testing same-token retries, the final stock and separate offers. This also tests real concurrency on Windows, where the built-in server lacks multi-worker mode. Processes/temporary files are cleaned up; actual `app.sqlite` is never used for test purchases.

Coverage includes server validation/pricing, quantities/sellers/gift cards, unique keys, sales counts, repeated confirmations, expiry/recovery, stock/price changes, explicit review, rollback during item/receipt writes, concurrent workers, repeat initialization, sessions/CSRF/Origin, ownership, caching and history/details. Suites pass on PHP 8.4 and 8.5.

Browser checks cover full purchases, double clicks, empty states, actual expired PHP sessions, dropped responses after commit, refresh recovery, rollback/retry, quote expiry, changed prices/offers, snapshots after edits, another account's access, key copy/history/links and widths 320–1440px. Clipboard writes are stubbed so QA does not replace the person's system clipboard. Existing homepage/Store/product/auth/cart regressions run in development and production builds. Browser tooling/screenshots remain ignored local artifacts.

Deployment now runs the checkout suite before backup/initialization/publication. Initialization adds only the missing receipt table/index and preserves existing users/orders/sold keys. No Apache, credential or payment configuration change is required. Commit/push, then:

```bash
cd ~/marketplace
git pull --ff-only && php scripts/deploy.php
```

For a manual check, authenticate, add two sellers/multiple quantities, review checkout and explicitly confirm **simulated payment**. Inspect distinct demo keys, copy, refresh and reopen the order from history. A successful demo purchase consumes demo inventory; use isolated suites for shortage/failure/concurrency cases instead of editing existing data.
