# Store and search

The Store at `/store` uses the existing `/api/products` and `/api/filters` endpoints. Product cards, header, footer and visual variables are shared with the homepage. Cards open the functional [Product Details page](product.md); browser Back restores the previous filtered Store URL. Store browsing remains public. Seller offers can now be added from Product Details to the [cart](cart.md); checkout processing remains deferred.

## Files

| File | Purpose |
| --- | --- |
| `frontend/src/pages/StorePage.jsx` | Reads URL state, requests catalog/options and renders controls/results/states |
| `frontend/src/components/store/FilterSidebar.jsx` | Single-value filters and the euro price-range form |
| `frontend/src/components/store/Pagination.jsx` | URL links preserving current catalog parameters |
| `frontend/src/hooks/useApiResource.js` | API response/meta lifecycle tied to URL and retry attempt |
| `frontend/src/api/client.js` | Shared envelope reader; preserves HTTP status for invalid-query feedback |
| `backend/src/search.php` | Exact/partial/fuzzy search scoring |
| `backend/src/database.php` | Registers search scoring as a SQLite function |
| `backend/src/services/products.php` | Applies filters, search scores, sorting, totals and pagination in SQL |

## URL as the source of applied state

The Store reads `q`, `platform`, `region`, `type`, `genre`, `min_price_cents`, `max_price_cents`, `sort`, `page` and `per_page` directly from `useSearchParams`. It does not maintain a second applied-filter object in component state. Refresh, shared links and browser back/forward restore the same controls and backend request.

Examples:

```text
/store
/store?q=cyberpnk
/store?type=gift_card&region=Europe&max_price_cents=2500
/store?platform=Steam&region=Europe&type=game&genre=Action+RPG&min_price_cents=4199&max_price_cents=4199
/store?sort=price_asc&page=2
/store?sort=discount
```

Missing parameters mean the API defaults: all products, popularity descending, page one and twelve products per page. The UI has no page-size selector yet, but preserves a valid `per_page` supplied in a link. Unknown/invalid URL parameters are passed to API validation and display a recoverable error rather than silently selecting different results.

Categorical filters and sorting update the URL immediately. They reset `page` to its default by removing it, while retaining the query and other filters. Pagination changes only `page`. Header search, when submitted from the Store, changes/removes `q`, preserves filters/sort/page size and resets the page; from other pages it starts a fresh search.

**Clear filters** resets the whole catalog URL, including search, sorting and page size. **Clear search** removes only `q` and resets pagination. Empty results offer **Reset search and filters**. A valid page beyond the last page offers **Go to first page**, retaining the other applied options.

## Filters and prices

Sidebar options come from `/api/filters`, not frontend catalog arrays. Platform, region, product type and genre are single selects, matching the API's one-value-per-filter contract. All selected filters combine with AND. The endpoint supplies options for the whole catalog; they are not dependent facets that shrink after another filter is selected. A valid unknown URL value remains visible as the selected value and produces the backend's empty result.

Price fields use euros for readability but store cents in the URL/API. They are editable drafts until **Apply price** is pressed. For example, `41.99` or `41,99` becomes `4199`. Conversion splits the whole/fraction strings into cents; it does not multiply a decimal floating-point price and round it. Blank fields remove that bound. Invalid text, more than two decimal places, overly large values and reversed bounds display a form error and leave the applied URL/results unchanged. The fields resynchronize from URL values on refresh or navigation.

The catalog is never filtered, sorted or sliced in the browser. The UI renders the returned rows and pagination metadata. Price ranges compare the lowest active offer with unsold keys, using the same backend availability rule as the homepage. Sold-out products remain readable unless a price/deal condition excludes them.

## Sorting and Deals navigation

The sort selector offers ascending/descending price, popularity and name, plus highest discount. When `q` is present, search relevance takes priority and the selected sort orders products within each relevance score. Stable ID tie-breakers remain in place.

`sort=discount` is now an accepted catalog API value. It selects purchasable products with positive discounts and ranks by the **unrounded** percentage ratio, then sales count and ID, matching homepage Deals. This lets the existing banner and View all links work without rewriting SQLite banner rows. Best Sellers links use `sort=popularity_desc`; platform and gift-card links apply their existing URL values directly.

## Small-catalog fuzzy search

The PDO connection registers `product_search_score(name, query)`. Prepared SQL uses the score for matching/ranking before counting or paginating. No external index/service or client-side search is involved.

Scores are deliberately easy to inspect:

1. **300:** exact full name, case-insensitive.
2. **200:** literal substring, case-insensitive.
3. **100 minus edit distance:** bounded fuzzy full-name or word match.
4. **0:** not a match.

Literal comparisons use Unicode-aware PCRE matching. Fuzzy comparisons use native PHP [`levenshtein()`](https://www.php.net/manual/en/function.levenshtein.php): one edit for 4–7-byte terms, two for 8+ bytes, with at most two edits total for a word-based query. Short/numeric word terms require an exact match. Words are not reused for repeated query terms. A full-name comparison also handles small space omissions or short-word mistakes in a longer title.

Numeric runs are not corrected to a different edition/year. Examples verified by tests:

| Query | Result |
| --- | --- |
| `cyber`, `PUNK 20` | Cyberpunk 2077, literal partial match |
| `cyberpnk`, `cyberpnuk` | Cyberpunk 2077, fuzzy match |
| `minecrft` | Minecraft, fuzzy match |
| `cyberpunk2077` | Cyberpunk 2077, missing space |
| `elden rng` | Elden Ring, full-name typo |
| `RAGNARÖK` | God of War Ragnarök, Unicode literal match |
| `cyberpnk 2078` | No match; numeric term differs |

Punctuation/wildcard/SQL-like queries are not interpreted as commands or patterns, and wildcard-like input is not fed into fuzzy matching. The fuzzy distance is byte-based rather than a general multilingual or semantic matcher; literal Unicode case-insensitive matching remains available. These limits are suitable for twenty mostly Latin product names and prevent overly broad guesses for tiny queries. Fuzzy matches still obey all other filters.

## Discounts and reusable cards

`ProductCard` is reused unchanged in structure. Its percentage formatter now uses zero fractional digits, so an API discount of `30.03` displays as `30%`. Monetary values, underlying discounts and backend discount sorting remain unchanged. API tests still verify Terraria costs 699 cents with its original `30.03` percentage calculation.

## Loading, errors and mobile behavior

Catalog and filter options have independent requests and retry controls. A failed filter request does not hide loaded products; retrying the catalog does not fetch filter options again. Loading skeletons contain no fake product data. Invalid API parameters, malformed payloads, network failures and a 15-second timeout have recovery states.

`useApiResource` associates each response with its endpoint and retry attempt. When the URL changes it immediately shows loading instead of old rows under new controls, aborts the earlier request and ignores stale responses. A delayed Steam response cannot overwrite a newer GOG result.

Desktop shows a left sidebar and a four-column product grid, reducing to three columns on narrower screens. At 800px and below, **Show filters / Hide filters** toggles the sidebar above results; it remains open while filters are edited. At 540px and below, cards use two columns and pagination wraps. Existing purple/dark/yellow styling, accessible labels, focus styles and reduced-motion behavior are preserved.

## Verification

```powershell
php backend/tests/api.php http://127.0.0.1:8000
php backend/tests/database.php
npm.cmd --prefix frontend run lint
npm.cmd --prefix frontend run build
```

The first command requires the PHP server. Omit the URL for isolated API tests without a server; use `npm` on Linux. All 107 API checks passed on PHP 8.4.28 and PHP 8.5.13 without warnings/deprecations; the database fixture tests passed and the development SQLite file stayed unchanged.

Browser tests passed against development and production builds for all filter combinations, exact euro-to-cent bounds, invalid price drafts, seven sorts, normal/empty/out-of-range pagination, typo examples, URL refresh/back/forward, shared navigation, gift-card and View all links, independent errors/retries, loading, stale requests, and widths from 320px to 1440px. Homepage regression checks also passed. Temporary browser tooling and screenshots are local ignored artifacts, not application dependencies.

After committing and pushing, use the existing alwaysdata update:

```bash
cd ~/marketplace
git pull --ff-only && php scripts/deploy.php
```
