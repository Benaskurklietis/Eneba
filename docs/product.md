# Product Details

The route `/products/{id}` displays product details for games and gift cards, using real data from the existing PHP API. Browsing remains public. Seller controls now integrate with the [shopping cart](cart.md); authentication is required to continue to checkout. Purchase processing remains deferred.

## Files and responsibilities

| File | Purpose |
| --- | --- |
| `frontend/src/pages/ProductPage.jsx` | Validates the route ID, requests product/offer data and composes all page states |
| `frontend/src/components/product/SellerOffer.jsx` | Reusable seller/rating/price/stock presentation and individual Add to cart / Buy now actions |
| `frontend/src/components/product/ProductState.jsx` | Consistent invalid-link, not-found and request-error views with Store navigation |
| `frontend/src/utils/format.js` | Shared EUR price, whole-percentage discount and one-decimal rating formatters |
| `frontend/src/hooks/useApiResource.js` | Existing cancellation, timeout, retry and URL-specific response handling |

The header, footer, CSS variables and API client are reused. Product cards now use the shared formatting helpers too; their displayed prices/discounts retain the same formatting behavior.

## Data flow

For a valid product ID, the page independently requests:

```text
GET /api/products/{id}
GET /api/products/{id}/offers
```

The first supplies image, name, description, platform, region, product type, genre, original price, lowest available price and discount. The second supplies available active seller offers with seller names, ratings and prices. Only public fields are rendered. There is no hardcoded product/seller dataset, no key-code request and no frontend price or discount calculation.

The API already orders available offers by price ascending, rating descending, then offer ID. The page preserves that order. The first offer is highlighted as the cheapest and also appears in the complete list, marked **Lowest price**. Equal-price ties therefore follow the backend's stable tie-breakers.

Games show the genre provided by the backend. Gift cards show **Digital gift card** and omit the genre field. Product descriptions are rendered as escaped plain text, preserving line breaks. The existing local image is displayed at a larger aspect-preserving size with explicit dimensions and high fetch priority.

Original and current prices use the application's single currency, EUR, formatting integer cents for display. The backend's percentage is rounded to a whole number for its badge. The original price is struck through only for a positive current discount. Backend cents, discount values and ordering remain unchanged.

## States and recovery

| Situation | Page behavior |
| --- | --- |
| Product loading | Skeleton layout and accessible loading status, without placeholder product information |
| Offers loading | Product metadata/pricing remains readable; seller-loading states reserve space |
| Product error/invalid payload | Recoverable error with **Try again**, which refreshes product and offers |
| Offer error/invalid payload | Metadata stays visible; **Retry offers** refetches only offers; failure is not shown as sold out |
| Invalid route ID | **Invalid product link**, with Store navigation; no product requests are sent |
| Product API returns 404 | **Product not found**, with Store navigation |
| Successful empty offers list | **Currently sold out**, original price/context retained; no current price/discount or purchase buttons |
| Price/availability differs between successful responses | Refresh notice instead of a mixed-snapshot current price/discount; current returned offer prices remain visible |

IDs follow the API's canonical positive decimal integer format, maximum 2147483647, without leading zeros. The page additionally checks response shape and offer ordering, so malformed data produces an error state rather than broken pricing or a rendering crash.

Each request uses the existing 15-second timeout and unmount cancellation. Changing product routes clears the previous page state. Data for the previous product cannot replace the new route's results. Both requests start independently, so an offers request can complete before product details without rendering an unrelated seller.

The endpoints are separate database snapshots. A successful empty offers list is authoritative for current availability, even if a previous product response still had a price. If a nonempty offers response disagrees with the product's lowest price/availability flag, the UI asks for **Refresh availability** rather than calculating a new discount in JavaScript. Refreshing availability requests both endpoints again. This keeps display behavior clear when stock changes between reads; actual atomic checkout validation belongs to the future checkout service.

## Cart controls

Every available offer, including the highlight, has **Add to cart** and **Buy now** buttons tied to its offer ID. They refresh the selected offer before adding, report unavailable stock or changed prices, and disable while their request is pending. Add to cart shows a confirmation/link; Buy now continues through a fresh cart check to the protected checkout placeholder. Guests may add and are redirected through login before checkout. See [cart.md](cart.md) for quantities, persistence, totals and validation. No digital key IDs/codes or purchase mutations are involved.

Unavailable products do not show purchase controls. Error retry and availability refresh controls remain functional read-only actions.

## Navigation and responsive layout

Home and Store cards link to the existing product route. Breadcrumbs link to Home and the unfiltered Store, ending with the API product name. Browser Back restores the prior Store URL and its applied filters, while direct URLs and refreshes work with the existing Vite/Apache routing configuration.

Wide screens use an image, metadata/description and price/cheapest-offer layout. At narrower desktop/tablet widths the price panel moves below the image/details. On mobile the title/metadata, image and price/offer content stack, and offer actions fit within each row. The shared purple backgrounds, dark panels, yellow accents, focus styles and spacing variables remain in use.

## Verification

The existing regressions and production build remain:

```powershell
php backend/tests/api.php http://127.0.0.1:8000
php backend/tests/database.php
npm.cmd --prefix frontend run lint
npm.cmd --prefix frontend run build
```

The HTTP test needs the PHP server; omit its URL for in-memory API checks. Use `npm` on Linux. All 107 API checks passed on PHP 8.4.28 and PHP 8.5.13, and database tests passed with no change to the development database.

Product browser checks cover all 20 seeded products, real descriptions/metadata/prices/stock, gift-card genre omission, cheapest seller and complete sorted offers, direct URLs/reload, homepage/filtered Store navigation, invalid IDs, 404s, loading/errors/retry, sold-out/changed-availability fixtures, malformed responses and widths 320–1440px. Cart checks cover the now-enabled actions. Browsing alone does not mutate the cart. Sold-out/error fixtures are browser responses; no live keys or orders are changed. Existing browser regressions pass against the production build too.

For manual testing, open `/products/1`, `/products/16`, `/products/999` and `/products/abc`; try a homepage/Store card, add two sellers and inspect the cart, and resize the page. Network tooling can mock a successful empty offers list to inspect sold out without changing database rows.

After committing and pushing, deploy through the existing workflow:

```bash
cd ~/marketplace
git pull --ff-only && php scripts/deploy.php
```
