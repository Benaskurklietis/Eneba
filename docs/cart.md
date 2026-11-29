# Shopping cart

The cart is available to guests at `/cart`. Add to cart selects one seller offer; repeating increases quantity. Buy now leads through a fresh check to protected [checkout](checkout.md). Login/registration preserve selections. Checkout now performs a server-validated simulated purchase and delivers demo keys; no real payment is involved.

## Files

| File | Purpose |
| --- | --- |
| `frontend/src/cart/CartProvider.jsx` | Shared selections, persistence, API refresh, quantity/add/remove/clear actions and checkout preflight |
| `frontend/src/cart/context.js` | React context and `useCart` hook |
| `frontend/src/cart/model.js` | Storage validation, cart limits, offer-based rows and integer-cent totals |
| `frontend/src/cart/api.js` | Fetches and validates product details and current available offers |
| `frontend/src/pages/CartPage.jsx` | Product/seller rows, quantities, availability messages, summary and navigation |
| `frontend/src/components/product/SellerOffer.jsx` | Working seller-specific Add to cart / Buy now controls and feedback |
| `frontend/src/components/Header.jsx` | Shared cart quantity badge and storage warning |
| `frontend/tests/cart.test.js` | Dependency-free Node tests for untrusted storage, money, offer identity and availability |

`CartProvider` wraps the app beside the existing `AuthProvider`; cart state is independent of the authenticated account. No database table, schema migration, cart API, package or external service was added. The deployment script now runs `npm test` alongside lint/build.

## Offer identity and stored data

The localStorage key is `benas-market-cart-v1`:

```json
{
  "version": 1,
  "items": [
    { "offer_id": 11, "product_id": 1, "quantity": 2, "unit_price_cents": 4499 },
    { "offer_id": 12, "product_id": 1, "quantity": 1, "unit_price_cents": 4549 }
  ]
}
```

`offer_id` identifies a line. Two sellers for the same product produce two lines with their own prices and stock. `product_id` is a lookup hint for the existing product/offers routes, and must be verified against the returned offer. `unit_price_cents` is an optional comparison reference for price-change notices; **totals never use a stored price**. Names, seller information, image URLs and totals are not restored from storage.

Storage is untrusted. Parsing requires version 1 and an items array. IDs must be positive integers up to 2147483647, quantities integers from 1 to 99, and price references positive integer cents within the same bound. Invalid rows are discarded, duplicate offer IDs keep only their first valid row, and unrecognized fields are ignored. At most 50 offer lines and 25000 stored characters are accepted. These bounds also limit API requests and arithmetic. Invalid formats show a notice and recover safely.

Selections are saved after each mutation. A refresh reads them again and fetches current information before enabling checkout. Storage failure shows a warning while retaining a working in-memory cart; it cannot promise persistence across a full reload. Browser tabs share updates through the `storage` event, and returning focus refreshes API data. This cart belongs to the browser, persists across logout and is not synchronized between devices or accounts.

## Data refresh and stock

The cart groups rows by product and calls these existing endpoints once per distinct product on refresh:

```text
GET /api/products/{product_id}
GET /api/products/{product_id}/offers
```

The offers response now adds `available_stock`: a count of keys without an order item. Inactive and zero-stock offers remain excluded. Only the count is public; key codes and individual key identifiers remain private. This is a read-only query addition, not a stored stock counter or reservation.

Refresh runs on initialization, cart entry, focus, the **Refresh cart** button and before continuing to checkout. Adding also fetches the selected product/offers again. Concurrent refreshes for the same set of products share a request; obsolete requests are aborted. Each batch times out after 15 seconds. Rapid additions are serialized to keep quantities correct. Removing, clearing, changing quantities or replacing selections from another tab cancels pending add intent so an old response cannot restore removed items.

| Situation | Cart behavior |
| --- | --- |
| Available offer | Current API image/name/platform/region/seller/unit price and selected quantity |
| Price changed | Uses the new price immediately and shows old/new price notice |
| Insufficient stock | Keeps the desired quantity, shows available quantity, blocks proceeding until reduced/removed |
| Inactive, sold-out or removed offer | Keeps the row for removal; offers no invented price |
| Missing product or mismatched product/offer IDs | Unavailable row with safe ID labels and removal |
| Network/server/malformed-response failure | Shows that the offer could not be checked and provides Refresh cart |
| Unverified or unavailable price | Subtotal/total show `—`; checkout is disabled |
| Empty cart | Empty message and Continue shopping link |

Quantity controls enforce the latest known stock and the per-line limit. Decreasing an excessive saved quantity and removing/clearing items remain possible. The header badge counts total selected units, including rows needing attention, rather than distinct products or guaranteed available inventory. Its visible badge caps at `99+`, with the full count available to assistive technology.

## Money and checkout navigation

Line total is `current API price_cents × quantity`; subtotal sums those line totals. Total equals subtotal because this demo adds no other fees. Calculations stay in integer cents; `formatPrice` converts only for display. Prices/stock are snapshots and items are not reserved.

**Proceed to checkout** refreshes all lines before navigating. Unavailable items, failed checks and stock shortages block it. If a price changes during this final refresh, the cart shows the updated total and asks the user to review and proceed again. When already displayed prices remain unchanged, continuing records them as the latest comparison reference. Buy now performs the same check; if an offer price changes while being added, it opens the cart for review instead.

Guests reach `/login?redirect=%2Fcheckout`. Authentication preserves that destination and selections. Signed-in users review a server quote and explicitly confirm simulated payment. The backend independently validates IDs, quantities, prices and stock in an atomic transaction; localStorage cannot authorize a price or reserve inventory. See [checkout.md](checkout.md).

Before confirmation, a validated `pending_checkout` marker with only token/user ID is saved beside `items`. Unknown outcomes preserve it to recover the same purchase after refresh. Success deducts purchased quantities and clears the marker in one write, preserving other offers/additional units. An old completed quote cannot clear a later cart. Delivered codes are never stored locally.

## Verification

From the repository root with the development tools loaded:

```powershell
npm.cmd --prefix frontend test
npm.cmd --prefix frontend run lint
npm.cmd --prefix frontend run build
php backend/tests/database.php
php backend/tests/api.php
php backend/tests/auth.php
```

Use `npm` on Linux. Optional API HTTP checks: `php backend/tests/api.php http://127.0.0.1:8000`. The dependency-free cart tests cover corrupt/oversized storage, malformed IDs/quantities, duplicate offers, forged metadata/prices, seller identity, integer-cent totals, insufficient/unavailable stock and empty carts. Backend API tests verify initial stock counts, sold-key decrements and exclusion of exhausted/inactive offers; public responses still expose no keys. PHP 8.4/8.5 regressions, auth/database tests, lint and production build pass.

Browser checks in development and the production build cover guest additions, different sellers, repeated additions, games/gift cards, images/metadata, quantity validation, removal/clear, totals, reload persistence, header count, price/stock changes, unavailable/error states and retry, forged storage, login/registration/Buy now returns, cross-tab changes, rapid additions, clearing during an add, storage denial and responsive layouts from 320px to 1440px. Existing homepage, Store, Product Details and authentication regressions are retained. Browser tooling/screenshots are ignored local artifacts. Authentication browser tests verify the isolated test-server marker before account mutations. All original database tables are compared with a pre-test snapshot; actual users/orders/keys are untouched.

For a manual check, add two sellers and a gift card, inspect `/cart`, refresh/adjust and proceed as a guest. Authenticate, review and explicitly confirm simulated payment. Verify purchased-quantity deduction and keys in history. Use isolated/network fixtures for failures or shortages instead of editing actual inventory.

Commit and push before the usual SSH update:

```bash
cd ~/marketplace
git pull --ff-only && php scripts/deploy.php
```

No `.htaccess`, hosting credential, environment variable or database initialization change is needed for the cart. The existing deploy script still backs up and safely initializes SQLite, runs PHP tests and publishes the generated frontend.
