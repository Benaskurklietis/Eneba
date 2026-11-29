# Testing and verified results

## Repeatable commands

From the repository root, with the [development requirements](development.md) available:

```bash
php backend/tests/database.php
php backend/tests/api.php
php backend/tests/auth.php
php backend/tests/checkout.php
npm --prefix frontend test
npm --prefix frontend run lint
npm --prefix frontend run build
```

Use `npm.cmd` in Windows PowerShell if needed. The PHP suites use in-memory/temporary databases; authentication and checkout start their own fixture servers and require PHP CLI `proc_open`, session support and free loopback ports. A fixture marker is verified before account mutations. Concurrent purchase workers use independent PHP processes, including on Windows. The tests never buy from or reset `backend/storage/app.sqlite`.

With a separately started PHP server, optionally exercise real HTTP routing:

```bash
php backend/tests/api.php http://127.0.0.1:8000
```

This runs the isolated API checks plus read/rejected-method HTTP checks. It does not register users or create orders on the target server. Private API failure scenarios belong in the isolated suites, not against live inventory.

## Verified results — November 29, 2026

These results came from the final implementation review, before this documentation-only submission preparation. No application code changed during submission preparation.

| Check | Result |
| --- | --- |
| Database | 80 checks passed on PHP 8.4.28 and 8.5.13. |
| Public API, isolated | 86 checks passed on each PHP version. |
| Authentication | 61 checks passed on each PHP version. |
| Checkout/history | 84 checks passed on each PHP version, including concurrent workers and rollback. |
| PHP total | 311 checks passed per version. |
| Public API with HTTP | 107 checks passed with real PHP routing. |
| Frontend logic | 16 cart/checkout tests passed. |
| JavaScript lint / production build | Passed. |
| Browser regressions | Homepage, Store, all 20 products, auth, cart, checkout, delivery, history and recovery passed, including layouts from 320–1440px. |
| Accessibility scan | Zero reported violations in 15 tested desktop/mobile states after fixes. Some artwork/gradient contrast checks required human review. |
| Dependencies | `npm audit --json` reported zero known vulnerabilities at review time. |
| Data preservation | Existing application SQLite matched its pre-review SHA-256; no test account/purchase/inventory mutations occurred there. |

The full deployed flow was subsequently manually verified by the author. Submission checks independently confirmed the public repository/application links, HTTPS redirection, expected security headers, direct React URLs and API health. No test purchase was made during documentation preparation.

Browser/accessibility tools, screenshots and temporary fixtures are ignored local QA artifacts, not committed runnable browser suites or application dependencies. A clean scan is not a penetration-test or full WCAG certification. The committed regression suites above can be run after cloning.

## Coverage and manual checks

- Homepage: independent loading, empty, error and retry states; no hardcoded promotional/product data.
- Store/search: combined filters, exact-cent ranges, sorts, pagination, typo/Unicode searches, invalid parameters, URL reload/back/forward and stale requests.
- Products/cart: games and gift cards, sorted seller offers, stock/prices, quantities, distinct sellers, untrusted storage, persistence and unavailable offers.
- Authentication: hashing, duplicate accounts, field/body validation, CSRF/Origin, session rotation/expiry, logout/replay, cookie policy, safe return URLs and login limits.
- Purchases: authoritative server pricing, explicit review on changes, unique keys, sales updates, idempotent retries, concurrent final-stock requests, transaction rollback, ownership, lost responses and key recovery.

For manual UI testing, browse without login, add offers from two sellers, refresh the cart, authenticate, review checkout and explicitly confirm simulated payment. Copy a delivered key, refresh the order and reopen it from history. Check narrow screens, keyboard access, visible focus and direct URLs. Use mocked responses or isolated fixtures for failures and empty stock instead of deleting application data.

Detailed contracts and test reasoning remain in [API](api.md), [database](database.md), [authentication](auth.md), [Store](store.md), [product](product.md), [cart](cart.md), [checkout](checkout.md) and [final review](final-review.md).
