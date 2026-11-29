# Shared layout and homepage

The frontend displays browsing, cart, checkout and private orders using React, JavaScript, React Router and plain CSS. No new npm dependency was added. See [store.md](store.md), [product.md](product.md), [auth.md](auth.md), [cart.md](cart.md) and [checkout.md](checkout.md) for the feature flows.

The visual direction follows the requested purple backgrounds, dark cards, white text, yellow buttons and centered layout. The original **Benas Market** logo is an inline geometric SVG and text, rather than a copied Eneba logo. Screenshot attachments were not visible in this conversation, so the written brief guided the implementation. Existing local placeholder product images and the geometric banner image remain unchanged.

## Visual polish, November 29

The update uses shared CSS, database banner copy and documentation. The original layout, branding, API requests and purchase flows are preserved. The earlier official-cover investigation is recorded in [the source review](image-sources.md); no additional artwork investigation was performed for the final styling adjustments.

The existing variables in `src/index.css` now use:

| Role | Variable | Color |
| --- | --- | --- |
| Main background | `--color-page` | `#4618AC` |
| Main header | `--color-header` | `#4618AC` |
| Navigation bar | `--color-nav` | `#341281` |
| Footer | `--color-footer` | `#321279` |
| Product cards and dark inputs | `--color-card` | `#1F0A4D` |
| Filters and secondary surfaces | `--color-panel` | `#5725CC` |
| Primary buttons | `--color-yellow` | `#FAD318` |
| Primary text | `--color-text` | `#FFFFFF` |
| Secondary text | `--color-muted` | `#D1C4E9` |
| Borders/secondary accents | `--color-border`, `--color-accent` | `#A182E8` |
| Success border/large confirmation heading | `--color-success` | `#23C299` |

The header shares the page background; navigation has its own variable and background so it remains visibly separate. The footer keeps its previous color, and the border variable aliases the accent. Gradients, shadows and hover fills derive from these variables with CSS `color-mix`; the primary hover is a lighter yellow. Readable error/warning colors remain distinct semantic variables. The select chevron is an embedded SVG using the same secondary-text color.

White and secondary text reach at least 8.26:1 and 5.03:1 respectively against the solid purple surfaces. Yellow buttons use dark card-colored text (11.91:1). Accent text is used on dark cards (5.69:1), rather than small text on the brighter panels. Success green on a panel reaches 3.64:1, so it is used for the border and bold 24px confirmation heading; supporting text stays in the secondary-text color. Focus outlines and existing reduced-motion behavior remain available.

Banners keep their layout and local geometric art. Headings use balanced wrapping, less compressed line height and restrained letter spacing. The final adjustments reduce the desktop featured minimum from 426px to 396px, tablet from 310px to 290px and mobile from 300px to 280px; smaller side-banner padding also reduces the height when content determines it. Heights remain flexible to avoid clipping copy or buttons. A dark palette-derived overlay keeps text readable over the artwork.

Promotional copy is more natural: “Find your next adventure”, “Discover great deals” and “Give the gift of choice”, with shorter subtitles. It still comes exclusively from the banners endpoint. The repeatable seed refreshes only title/subtitle pairs matching the original defaults, preserving custom copy, links, images, activation flags and purchase data. Run `php backend/database/initialize.php` locally to apply it; the normal deployment script already does this on the server after backing up SQLite. The footer and checkout retain their demo/no-real-payment notices.

Product cards keep their 3:4 image frames and existing responsive grid. Platform and title fields reserve two lines, region rows have a consistent minimum height, and prices remain anchored at the bottom. This aligns mixed game/gift-card cards without changing their metadata or formatting. Homepage and Store use the same component. Product details and cart continue reading the same API `image_path`; unchanged paths work with both existing and freshly seeded databases.

## Components and responsibilities

| File | Purpose |
| --- | --- |
| `src/App.jsx` | Route definitions, with shared layout around all pages |
| `components/Layout.jsx` | Header, main-content outlet, footer and keyboard skip link |
| `components/Header.jsx` | Logo, search form, category navigation, cart and login links; scrolls to top or section anchors during navigation |
| `components/Footer.jsx` | Shared navigation and an explicit demo/no-real-payments notice |
| `components/Brand.jsx` / `Icon.jsx` | Local inline SVG logo and interface icons; no icon package or network request |
| `components/ProductCard.jsx` | One reusable linked product card with API metadata and prices |
| `components/homepage/BannerSection.jsx` | Independently fetches and displays database banners |
| `components/homepage/ProductSection.jsx` | Reusable independently loaded product section, used once for Best Sellers and once for Deals |
| `components/SectionState.jsx` | Empty/error presentation and retry button |
| `api/client.js` | Reads API envelopes, retains HTTP error status and validates homepage collection arrays |
| `hooks/useCollection.js` | Per-component loading, success and error state; request cancellation, timeout and retry |
| `hooks/useApiResource.js` | URL-specific catalog/filter/product/offer responses, stale-response protection and independent retry |
| `pages/HomePage.jsx` | Composes the three homepage sections |
| `pages/StorePage.jsx` / `components/store/` | Backend-driven catalog, sidebar price/filter form and pagination |
| `pages/ProductPage.jsx` / `components/product/` | Product metadata/pricing, cheapest seller, available offers and product state views |
| `utils/format.js` | Shared EUR price, whole-number discount and seller rating formatting |
| `auth/` / `api/auth.js` / `pages/AuthPage.jsx` | Shared session state, protected routes, safe login returns and responsive account forms; see [auth.md](auth.md) |
| `cart/` / `pages/CartPage.jsx` | Offer-based React context, validated localStorage selections, fresh API prices/stock, quantities and totals; see [cart.md](cart.md) |
| `pages/PlaceholderPage.jsx` | Future-feature pages and the not-found view |
| `src/index.css` | Shared CSS variables, layouts, responsive breakpoints, interaction/focus states and skeletons |

## Independent API loading

| Section | Request |
| --- | --- |
| Promotions | `GET /api/homepage/banners` |
| Best Sellers | `GET /api/homepage/best-sellers?limit=6` |
| Deals | `GET /api/homepage/deals?limit=6` |

Each section owns its own `useCollection` instance. There is no combined request or page-wide loading gate. A section displays its result as soon as it is ready, even if another request fails.

- **Loading:** a skeleton reserves space and accessible status text names the section. It contains no fake product or promotional content.
- **Empty:** a successful `data: []` response displays a section-specific empty message.
- **Error:** HTTP errors, invalid JSON/collection payloads and a 15-second timeout show a message with **Try again**.
- **Retry:** resets and refetches only that section. Other sections keep their state and content.
- **Unmount:** aborts the request and clears its timer; stale responses are ignored. This also supports React StrictMode's development effect cleanup.

Banner titles, subtitles, image paths, button labels, destinations and order come directly from the API. The first returned banner is the larger featured tile; the remaining banners are smaller tiles. No carousel or automatic rotation is implemented. Product names, metadata, prices, discounts and section ordering all come from the API. Static navigation labels, section names and status messages are interface text, not seeded promotional content.

## Product cards

Cards show the existing local image, product name, platform, region, original price, current lowest price and a discount badge when applicable. Monetary values are received as integer cents and formatted for display in EUR with `Intl.NumberFormat`. Discount badges round the API percentage to a whole number for display only. Backend discount calculations, ordering and prices remain unchanged. The same card is used on the homepage and Store.

An original price is struck through only when the product has a positive discount. If an unavailable product is supplied to the reusable component, it shows **Currently unavailable** rather than a zero price or purchase control. The public homepage endpoints normally exclude those products.

Each entire card is one accessible link to the functional `/products/{id}` details page. There are no nested purchase buttons or simulated cart actions on cards. Images use explicit dimensions, an aspect ratio and lazy loading; no cover downloads or external fonts were added. Product Details reuses the same price/percentage formatters for consistency.

## Routes and intended behavior

| Route | Current behavior |
| --- | --- |
| `/` | Functional API-driven homepage |
| `/store` | Functional filterable/sortable catalog with results count and pagination |
| `/store?q=...` | Backend-ranked full/partial/fuzzy search, combined with URL filters |
| `/products/:id` | Read-only product metadata, pricing, cheapest seller and all available offers |
| `/login` | Sign-in form; returns to a validated protected destination |
| `/register` | Registration with password confirmation and automatic login |
| `/cart` | Guest-accessible offer-based cart, current API prices/stock, quantities and persisted selections |
| `/orders` | Owned paginated history, requires login |
| `/orders/:id` | Owned confirmation/details and copyable delivered demo keys |
| `/checkout` | Server quote and explicit simulated payment; restores quote URL on refresh |
| Other paths | Shared-layout not-found page |

Submitting the header form trims the input, encodes it with `URLSearchParams` and navigates to the Store. When already on the Store, it preserves filters/sort/page size, changes or clears `q`, and resets the page. From other pages it starts a fresh catalog search. The form reflects the URL query during back/forward navigation. The Store fetches the results; the header does not fetch live suggestions. Query text is rendered through React's escaping.

Category links, gift-card links and database banner links now apply real Store URL filters. `sort=discount`, used by the existing deals banner and View all link, returns discounted available products through the catalog API. Best Sellers uses `sort=popularity_desc`. No seed edits were required.

The header/footer remain mounted around pages via React Router's `Outlet`. Footer section links navigate to `/#best-sellers` and `/#deals`. Direct URLs and refreshes work through Vite's development fallback and the existing Apache `.htaccess` in production.

Header scroll handling preserves Store filters/anchors and browser Back behavior. The header shares auth/cart state and adds **My orders** when signed in. Private checkout/history/details restore their destination after login. Public loading remains independent. See [checkout.md](checkout.md) for account-scoped requests, delivered keys and recovery.

## Responsive styles and accessibility

CSS variables define colors, font sizes, spacing and content width. The centered layout caps at 1280px. The product grid uses six columns on wide desktop screens, three at widths up to 1100px, and two at widths up to 540px. The search form moves below the logo/actions at 800px; category navigation scrolls horizontally within its own region. Banner tiles move from a featured-plus-sidebar layout to a stacked mobile layout.

The implementation includes a labelled search form, semantic navigation/main/footer regions, accessible SVG decoration, a skip link, visible keyboard focus, status/alert semantics and reduced-motion CSS. No hover action is required to access a card or navigation link.

## Health endpoint and PHP test compatibility

`GET /api/health` remains unchanged and available for manual/API checks. The old `SetupPage.jsx` and unused frontend health helper were removed; the homepage requests the three homepage endpoints instead.

The API test script now captures headers with [`http_get_last_response_headers()`](https://www.php.net/manual/en/function.http-get-last-response-headers.php). PHP added it in 8.4; it replaces the predefined variable deprecated in 8.5. There is no version-specific fallback or suppressed deprecation warning. The HTTP test suite passed under PHP 8.4.28 and PHP 8.5.13 with full error reporting and no warnings/deprecations.

## Verification

For the November 29 visual update, lint, all 16 frontend tests, the production build and the isolated database/API/authentication/checkout suites passed under local PHP 8.4.28. The public API suite also passed all 107 checks with HTTP routing, and the checkout suite passed all 84 checks including concurrent processes and rollback. No PHP code or dependency changed in this update.

Existing browser regression checks passed for homepage section states, Store filtering/search/navigation, all 20 product details, authentication, cart and purchase flows. Additional production-preview checks verified the requested palette, contrast samples, aligned card metadata/prices, consistent 3:4 frames and unclipped banner actions at 320, 375, 540, 800, 1100 and 1440px. Desktop/mobile screenshots were inspected. Simulated checkout, confirmations, key copying, order history and recovery passed against both development and production-preview builds using fresh isolated databases.

All 20 asset URLs loaded from the production output. A read-only check also verified that every image path in the existing application database exists in both source and build. For the final banner-copy adjustment, a private SQLite backup was made before applying initialization locally. A complete comparison across all ten tables confirmed that only the intended default banner text changed; repeated initialization made no further changes. Generated builds, backups, screenshots, browser tools and disposable fixtures remain ignored by Git.

Final-adjustment verification also passed lint, the 16 frontend tests, the production build and all four PHP regression suites. Database tests under PHP 8.4 and 8.5 cover the legacy banner refresh, repeatability and preservation of custom titles/subtitles and populated purchase data. Production-preview browser checks confirmed the exact rendered header/navigation/yellow colors, shorter banners, API-provided natural copy, footer notice, responsive layouts, homepage states/navigation and the simulated checkout flow with its disclaimer. No additional artwork research was performed.

The final project review corrected disabled-pagination contrast, added the missing Store results heading, corrected purchase/key heading levels and removed an unsupported name from the focusable key code element. Their existing visual styling is retained. Obsolete “checkout coming later” messages now describe the implemented simulated flow. Browser theme color matches the main purple. See [final-review.md](final-review.md) for accessibility scan scope and remaining deployment actions.

From the repository root with the development environment loaded:

```powershell
php backend/tests/database.php
php backend/tests/auth.php
php backend/tests/api.php http://127.0.0.1:8000
npm.cmd --prefix frontend run lint
npm.cmd --prefix frontend run build
```

The HTTP command requires the PHP server; in-memory API/database tests do not. Use `npm` instead of `npm.cmd` on alwaysdata/Linux. Existing deployment commands remain unchanged:

```bash
cd ~/marketplace
git pull --ff-only && php scripts/deploy.php
```

Browser checks exercised actual API content/prices/images, independent loading/empty/error/retry states, malformed responses, navigation, URL encoding, direct route reloads, footer anchors, reduced motion and layout widths from 320px to 1440px. The same checks passed against both Vite development and the generated production build served with `vite preview`. Screenshots and temporary browser tooling remain in ignored local directories; production dependencies were not changed.

For a manual check, load the homepage, open a product, submit a search containing spaces or `&`, and try cart/login/footer navigation. Resize to a narrow screen. Stop PHP and reload to check each section's error, then restart it and retry individual sections. Empty states can be inspected with mocked `data: []` responses without deleting database rows.
