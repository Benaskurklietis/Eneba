# Final project review — November 29, 2026

## Readiness decision

The required marketplace flows are implemented and suitable for an internship demonstration. The review found no checkout atomicity, order-ownership or SQL-injection defect in the inspected paths. This is a code and configuration review with targeted verification, not a penetration-test certification.

**Deployment follow-up resolved.** The original review found missing HTTP-to-HTTPS enforcement and framing headers. The author has since deployed the reviewed application, enabled Force HTTPS and manually verified authentication, checkout, delivery and history. Independent submission checks confirmed that the HTTP login URL redirects to HTTPS, the framing headers are deployed, direct React URLs work, and health returns JSON. The public GitHub link is also reachable without authentication.

No blocking functional or deployment issue remains identified for this educational demo. Before sending the submission, ensure the final documentation and transcript are committed/pushed. Re-export history if further conversation is added, and provide the repository URL, HTTPS application URL and full transcript. See [deployment.md](deployment.md) for later updates.

The code review and documentation checks themselves made no hosting-account changes or production account/purchase/inventory mutations. Local application data was also preserved; tests used disposable databases. Manual deployed-flow verification was performed by the author separately.

## Requirement assessment

| Requirement | Assessment and implementation evidence |
| --- | --- |
| Homepage banners, Best Sellers and Deals | Met. Three independent React section requests call three backend homepage services. Banner content/order comes from `banners`; sales ordering and discount ranking use separate queries over current available offers. Shared pricing SQL does not merge the section retrieval logic. No product/price/promotional dataset is hardcoded into React. |
| Store catalog and combined filters | Met. Backend allowlists platform, region, type, genre, integer-cent price bounds, sorting and pagination. Query/count reads share a transaction snapshot; ID tie-breakers stabilize ordering. React stores state in the URL and handles invalid and empty results. |
| Global partial and typo-tolerant search | Met for this catalog. Header submits to Store; PHP ranks exact, substring and bounded fuzzy matches. Numeric terms are protected against fuzzy matching a different edition/value. It is a small-catalog scan, not an external search engine. |
| Product pages and multiple seller offers | Met. Product and offer endpoints supply metadata, images, prices, ratings and stock. Only active offers with unsold keys are returned; missing and sold-out products have distinct states. |
| Shopping cart | Met. Offer IDs distinguish sellers. Context/localStorage support guests, quantities and refresh. Stored identities/quantities are bounded and validated; client prices are not authoritative. API refresh exposes changed/unavailable offers before checkout. |
| Simulated checkout and key delivery | Met. Authentication/CSRF precede quote/confirmation processing. Actual prices and stock are read on the server. One order item and one unique key are allocated per unit in a single transaction. Explicit confirmation is required. |
| Duplicate purchase prevention | Met for repeated confirmation of the same quote. A durable token-hash record links to one order; retries recover that order. Separate quote tokens represent separate purchase intents. |
| Registration, login and persistent session | Met. Normalized validated emails, unique accounts, PHP password hashing/verification, session regeneration, HttpOnly/SameSite/Secure cookies and server-side idle expiry. Login attempts have account/IP limits. |
| Protected checkout and order history | Met. React redirects with a validated local return URL; PHP independently enforces authentication. Public browsing remains available. |
| Private order history and key recovery | Met. Order and item queries include the authenticated owner. History omits key codes; owned details deliver keys again with `no-store` responses. Account changes unmount private React content. |
| Eneba-inspired appearance and responsiveness | Met in layout/color direction with original Benas Market branding. Homepage/Store share product cards; CSS variables and responsive layouts are reused. All artwork remains placeholder artwork, a material presentation limitation. |
| Frontend/backend separation and stack | Met. React/JavaScript/Vite/plain CSS and Router are in `frontend/`; PHP/PDO/SQLite are in `backend/`. Small services/validation/query helpers avoid a framework or unnecessary production dependencies. |
| Database and integrity | Met. 20 requested products, 5 sellers, 61 initial offers and 610 unique invalid demo keys. STRICT tables, cents, foreign keys, unique key assignment and a composite key/offer constraint protect relationships. Repeatable initialization preserves user/order/sold-key data; only explicitly matched original banner copy is refreshed. |
| Deployment and hosting | Met. Compatible with tested PHP 8.4/8.5 and Node 24; the final application is deployed. Force HTTPS and reviewed framing headers were independently confirmed, along with public links, direct React URLs and health. The author manually verified private purchase flows. |
| GitHub, public application and conversation history | Public URLs are documented and reachable; full visible messages are exported from the original session. Submit the final documentation/transcript commit. Documentation preparation does not push or redeploy the application. |

## Review findings and changes

| Priority | Finding | Resolution/status |
| --- | --- | --- |
| High, deployment | The earlier deployment served login-capable documents over plain HTTP. Secure cookies and CSRF alone do not protect a form opened over HTTP. | **Resolved.** The author enabled alwaysdata's Force HTTPS setting; independent submission checks confirmed redirection. No speculative proxy rewrite was introduced. |
| Medium, security | The earlier document/configuration lacked framing protection. An embedded UI can be used in clickjacking. | **Resolved and deployed.** Added CSP `frame-ancestors 'none'`, X-Frame-Options DENY, base/object restrictions, `nosniff`, a same-origin referrer policy and HTML revalidation. The deployed framing headers were independently confirmed. |
| Medium, accessibility | Disabled catalog pagination text measured 3.66:1 contrast on the page background. | Replaced opacity with the shared readable secondary-text color, preserving the layout. |
| Low, accessibility | Mobile Store cards and checkout/order items skipped heading levels. The key `code` element also carried an unsuitable `aria-label`. | Added a visually hidden Store results h2; corrected purchase/key heading levels while retaining styles; removed the unsupported code label so the actual key text remains exposed to assistive technology. |
| Low, correctness/readability | Product/cart UI and frontend README still claimed checkout was unavailable. A generic public API outage message instructed customers to inspect a PHP terminal. | Updated copy/documentation to describe the actual simulated flow and use a user-facing outage message. Removed the unreachable not-found page “Coming soon” label branch. |
| Low, consistency | Browser theme-color metadata still used an old purple. | Matched it to the shared page color. |

No database schema, authentication flow, checkout allocation algorithm, product assortment, layout or production dependency was changed. There was no new artwork sourcing investigation.

The framing policy values were checked in a browser response fixture: embedding worked without them and was rejected with them. Vite preview does not execute `.htaccess`; actual hosting headers were subsequently confirmed during submission checks. Apache supports `Header` in `.htaccess`, and alwaysdata documents `mod_headers` usage there. See [Apache Header documentation](https://httpd.apache.org/docs/2.4/mod/mod_headers.html#header), [MDN frame-ancestors](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Content-Security-Policy/frame-ancestors) and [alwaysdata's HTTPS redirect documentation](https://help.alwaysdata.com/en/docs/web-hosting/sites/ssl-tls/redirect-http-to-https/).

## Security and data-integrity reasoning

The inspection followed the entry point through dispatch, validation, database access and response serialization. Request-controlled values are bound parameters. Dynamic SQL fragments come from fixed internal lists; search treats punctuation literally. Request bodies, pagination, IDs, quantities and filters are bounded. React renders content as escaped text; no unsafe HTML insertion or credential-bearing frontend environment configuration was found.

Authentication uses strict, cookie-only sessions stored outside the document root. The cookie is Secure on production hosts even behind TLS termination; loopback HTTP development is exempt. Session/CSRF values rotate on authentication changes, and an expired session fails server authorization. CSRF validation uses a session token and checks Origin when supplied. Password hashes and session identifiers are excluded from public user objects. The inspected settings align with [PHP's session-security guidance](https://www.php.net/manual/en/features.session.security.management.php); deployment must also force HTTPS.

Checkout acquires `BEGIN IMMEDIATE` before reading prices, stock or replay metadata. Thus a second SQLite writer waits before making an allocation decision. The unique `order_items.digital_key_id` and `(digital_key_id, offer_id)` foreign key provide additional constraints. Order creation, allocations, sales counts and replay receipt commit together; failure rolls them back. A changed quote is invalidated before any order writes. Busy/failed requests retain a retryable confirmation intent. No public product/offer query selects key codes.

The public document root is `backend/public`, containing only the PHP entry point, Apache rules and copied frontend assets. Database, sessions, backups, private PHP and test fixtures live outside it. Anonymous live probes of private-looking paths returned the SPA HTML shell, not a SQLite file or Git config; a 200 status on a client route alone is not evidence of exposure. Anonymous `/api/auth/me` and `/api/orders` returned 401, `Cache-Control: no-store` and cookies with Secure, HttpOnly and SameSite=Lax.

The repository review inspected tracked paths and all reachable Git blob versions, plus application/test/documentation content. No tracked database, session, backup, build output, environment credential file, high-confidence token or private-key pattern was found. The history scan covered 242 blob versions; the starting checkout had 122 tracked files. Public seed keys and fixture passwords are deliberately invalid demo/test data, not production secrets. Pattern scanning is not a guarantee against every possible secret format; ignored local runtime files were not included in the public-history assessment.

## Architecture and maintainability

The separation is appropriate for the assignment: shared React components/context/hooks, URL-driven browsing state, small PHP services, one connection helper, explicit public response fields and SQL schema/seed files. Homepage services reuse price logic while keeping separate retrieval. The longer cart/checkout components mainly handle stock refresh, uncertain results and recovery rather than adding unrelated features.

The production dependencies are React, React DOM and React Router. Development tooling/types support JSX, building and linting; no unused marketplace framework or payment/auth package was found. Broad template ignore patterns are harmless and were left alone. The not-found component name is historical but does not hide an unfinished feature. No runtime console/debug dumps were found. Larger-scale abstractions, a new migration framework or a styling rewrite would add risk without improving this submission, so they were not introduced.

## Final verification

| Verification | Result |
| --- | --- |
| PHP 8.4.28 | Database 80, public API 86, authentication 61 and checkout 84 checks passed: 311 checks. |
| PHP 8.5.13 | The same four suites passed: 311 checks, without PHP diagnostics. |
| Public API with actual HTTP routing on PHP 8.5 | All 107 checks passed. |
| Frontend business-logic tests | All 16 passed. |
| JavaScript lint and production build | Passed. |
| Browser regressions on the production build | Homepage independent states, Store filters/search/URL navigation, all 20 product pages, auth, cart, quantities/prices, checkout, keys, ownership, recovery and order history passed. Responsive checks covered 320–1440px. |
| New accessibility audit | 15 desktop/mobile states across public and private routes had zero reported violations after fixes, using WCAG A/AA and best-practice rules. Some SVG/gradient contrast checks remained marked for human review; palette checks and screenshots were inspected. This is not a full screen-reader/WCAG certification. |
| Framing-policy browser fixture and deployment | Configured policy values blocked framing; submission checks subsequently confirmed the headers on alwaysdata. |
| Dependency advisories | `npm audit --json` reported zero known vulnerabilities across the dependency tree on the review date. No dependency changes were made. |
| Repository/history checks | No private runtime paths or high-confidence secret patterns found. |
| Existing application data | The SQLite file's SHA-256 matched the pre-review baseline. No initialization, test purchase or account mutation was run against it. |

The normal commands are in README and [testing.md](testing.md). The accessibility/scanning/browser tooling and test artifacts are local ignored QA tools, not application dependencies. The deployment script runs the committed frontend/PHP suites before backing up SQLite, initializing safely and publishing the build. Documentation-only submission preparation did not change application code or rerun unrelated runtime tests; it checked links, repository/transcript exposure and the deployed public configuration.

## Remaining limitations and known boundaries

- The earlier HTTPS/header deployment findings are resolved. Keep Force HTTPS enabled and recheck the live configuration after later deployment changes.
- All 20 product images and the promotional artwork remain original placeholders. The written style/layout target is substantially covered, but this will reduce visual similarity and polish. No new permission investigation was performed.
- Fuzzy search is intentionally conservative and byte-based for edit distance; Unicode exact/substring matching is stronger than typo handling for accented words. It is appropriate for the current 20-title catalog, not a large multilingual index.
- Duplicate prevention is per server quote token. Independently created quotes are separate purchase intents, not globally deduplicated baskets. Quote validity is deliberately strict: stock/metadata changes can require review even if enough stock remains.
- Purchase prices and product/seller names are snapshots. Platform, region and image are read from the current catalog when displaying an old order; these fields are not historical snapshots.
- Browser storage is best effort; concurrent cart edits across tabs are not an atomic database. Server-side stock/price/key validation remains authoritative. Uncertain purchases should be recovered with the same quote and account.
- SQLite serializes writers. Under more load a request can receive a retryable 503. Expired draft quotes and deployment backups have no automatic retention policy; monitor storage on a free plan.
- Login throttling is a basic fixed account/IP window. The application intentionally has no email verification, password-reset service or production payment integration; those were outside the requested scope. All delivered keys are invalid demo keys.
- Tests used local Edge/Chromium and the listed PHP versions. Full assistive-technology, Safari/Firefox, load and adversarial security testing were not performed. A clean advisory scan is only a point-in-time result.

The final application is deployed with the security follow-up verified and is ready to submit as the requested educational marketplace demo, with the artwork and scope limitations stated honestly. Commit/push the final documentation and complete conversation history before providing the submission links/files.

## Final submission checklist

- Commit and push the final README, linked guides and exported conversation to the submission branch.
- Open the GitHub README/transcript without authentication and confirm the final response is included. Refresh the export if more conversation was added.
- Provide the public GitHub repository and HTTPS application links; attach the full transcript if the submission form requests a file.
- Keep the placeholder-artwork, fictional-seller, simulated-payment and invalid-key limitations explicit. There is no need to reset users, orders or demo inventory for submission.
