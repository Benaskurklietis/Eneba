# Authentication

Accounts use existing SQLite users and PHP sessions. Browsing and the [cart](cart.md) remain public. Checkout/history/details and purchased keys require login; [checkout.md](checkout.md) describes their APIs. Password reset and email verification remain deferred.

## Files and responsibilities

| File | Purpose |
| --- | --- |
| `backend/src/auth/api.php` | Four auth routes, methods, CSRF checks, JSON results and session closure |
| `backend/src/auth/session.php` | Private session storage, cookies, rotation, expiry and CSRF validation |
| `backend/src/auth/validation.php` | Bounded JSON bodies and account field validation |
| `backend/src/auth/service.php` | Prepared user queries, password hashing/verification and login throttling |
| `frontend/src/api/auth.js` | Same-origin GET/POST requests, timeout and server validation errors |
| `frontend/src/auth/AuthProvider.jsx` | Shared user/session state and serialized authentication requests |
| `frontend/src/auth/context.js` | Context and `useAuth` hook shared with forms/header/route guard |
| `frontend/src/auth/RequireAuth.jsx` | Checks login before private pages and remounts protected content on account changes |
| `frontend/src/auth/redirect.js` | Validates local return destinations |
| `frontend/src/pages/AuthPage.jsx` | Login and registration forms, confirmation and error messages |
| `backend/tests/auth.php` / `auth-router.php` | HTTP/session tests against a fresh temporary database and session directory |

No external auth service/package was added. Public catalog connections remain `query_only`. Auth writes users/attempt counters; private purchase POSTs separately write quote/order data after session/CSRF checks. Product controls add to the browser cart before explicit checkout confirmation.

## API contract

All routes reject query parameters. POST routes require `Content-Type: application/json`, a JSON object of at most 4096 bytes, the session cookie and `X-CSRF-Token`. Unknown account fields are rejected. JSON errors use the existing `error.code`, `error.message` and optional `error.details` envelope. All responses are `Cache-Control: no-store`.

Production must enforce HTTPS at the hosting layer, including the login/register documents. The final review found that the deployed HTTP URL was still served without redirection, despite cookies already being Secure. Enable alwaysdata's **Force HTTPS usage** and verify the redirect before submission; see the root README. This setting is separate from cookie flags and CSRF validation.

| Method / route | Request | Success |
| --- | --- | --- |
| `GET /api/auth/me` | No body | 200, `data.user`; 401 when signed out or expired |
| `POST /api/auth/register` | `email`, `password`, optional `password_confirmation` | 201, `data.user`; automatically logs in |
| `POST /api/auth/login` | `email`, `password` | 200, `data.user` |
| `POST /api/auth/logout` | `{}` | 200, `data.user: null`; also safe when already signed out |

The public user object contains only `id`, `email`, `display_name` and `created_at`. Passwords, password hashes, session identifiers, login counters and key codes are never included in JSON. The display name is derived from the email's part before `@`, because the existing table requires it and registration only asks for email/password.

```json
{
  "data": {
    "user": {
      "id": 1,
      "email": "buyer@example.test",
      "display_name": "buyer",
      "created_at": "2026-11-28T12:00:00.000Z"
    }
  }
}
```

| Status | Meaning |
| --- | --- |
| 400 | Malformed/non-object JSON, unsupported field or query parameter |
| 401 | No authenticated session on `/me`, or generic incorrect login credentials |
| 403 | Missing/stale/wrong CSRF token, or a mismatched Origin |
| 404 | Unknown auth endpoint |
| 405 | Wrong method; `Allow` specifies GET or POST |
| 409 | Email already registered |
| 413 / 415 | Body too large / content type is not JSON |
| 422 | Invalid account fields; `error.details.fields` names the fields |
| 429 | Login limit reached; includes `Retry-After` in seconds |
| 500 / 503 | Safe generic internal/database error, using existing API handling |

Email is trimmed, lowercased, limited to 254 bytes and checked with `FILTER_VALIDATE_EMAIL`. SQLite's existing unique, case-insensitive email constraint prevents duplicate accounts, including simultaneous attempts. Registration requires at least 12 Unicode characters and at most 72 UTF-8 bytes, with no NUL byte. Spaces are kept, and passwords are never trimmed. The byte maximum prevents bcrypt's silent truncation. Login allows shorter existing passwords so this registration policy does not lock out earlier accounts. The frontend asks for matching confirmation; the API also validates confirmation when supplied.

Passwords are stored with `password_hash(PASSWORD_DEFAULT)`, checked with `password_verify()` and upgraded with `password_needs_rehash()` on successful login. A dummy bcrypt verification gives unknown emails comparable verification work and the same error as a wrong password. No plaintext password or real account credential is seeded or committed. See the [PHP password functions](https://www.php.net/manual/en/ref.password.php).

## Session and CSRF flow

The browser first calls `/api/auth/me`. A guest receives 401, an anonymous session cookie, and an `X-CSRF-Token` response header. The frontend treats that 401 as the normal signed-out state. It keeps the CSRF token in memory and sends it as the header on every auth POST, including registration and login. Auth responses return the current token header even after validation failures, allowing an explicit retry after session expiry/rotation.

For a manual browser-console check on the running application's origin:

```javascript
const session = await fetch('/api/auth/me', { credentials: 'same-origin' })
const token = session.headers.get('X-CSRF-Token')
const result = await fetch('/api/auth/login', {
  method: 'POST',
  credentials: 'same-origin',
  headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token },
  body: JSON.stringify({ email: 'your-registered-email', password: 'your-password' }),
})
console.log(result.status) // 200 for correct registered credentials
// Use result.headers.get('X-CSRF-Token') for a subsequent POST: login rotates it.
```

The token is generated with `random_bytes()` and checked with `hash_equals()` against the session. If an Origin header is present, it must match the request's scheme/host/port. No CORS access is enabled. Non-browser clients may omit Origin but must still supply the session cookie and token. This follows the [OWASP synchronizer-token pattern](https://cheatsheetseries.owasp.org/cheatsheets/Cross-Site_Request_Forgery_Prevention_Cheat_Sheet.html); SameSite cookies provide an additional layer.

`BMSESSID` is an HttpOnly, SameSite=Lax, host-only session cookie with path `/` and browser-session lifetime. It is Secure on HTTPS and production hosts, including hosting behind a TLS proxy. Only HTTP requests with both a loopback host and loopback client address are exempt, so local Vite/PHP works without HTTPS. Forwarded headers are not trusted. Always use the existing **HTTPS** alwaysdata URL. These attributes use [PHP's session cookie configuration](https://www.php.net/manual/en/function.session-set-cookie-params.php).

Session IDs and CSRF tokens rotate on successful registration/login and logout. Logout removes the authenticated data, invalidates the old ID and creates a new anonymous session. Strict session mode and cookie-only IDs are enabled. Authentication expires after 30 minutes without an authenticated auth request; `/me` refreshes this activity timestamp. Public catalog requests do not start sessions or extend the timeout. A page refresh restores login through `/me`; refocusing a tab also checks the session.

Session files live in ignored `backend/storage/sessions/`, outside `backend/public/`. PHP creates the directory with private permissions. Its 1% session garbage-collection probability cleans expired files in this custom directory; it does not depend on a hosting job knowing that path. The hosting PHP process must be able to write there. The database, private session files and backups remain outside the web root. No secret environment variable is required for this implementation.

The Vite proxy explicitly sets `changeOrigin: false`: PHP must see the browser's original Host to validate Origin correctly. Production uses same-origin Apache routing and needs no proxy or CORS change. Use `127.0.0.1` consistently for local URLs as in the README.

## Login limits

An additive `auth_rate_limits` table persists counters across new sessions. Keys are SHA-256 hashes identifying normalized emails or client IPs; passwords are never stored in this table. Login allows five attempts per email and twenty per client IP in a fixed 15-minute window. Successful login clears the email counter; it still counts against the IP limit. Expired counters are removed during login. Reservation/checking runs in a short write transaction before password verification, so concurrent requests cannot skip the limit.

This is basic protection suited to the small demo. Shared IPs can share a limit. Client IP comes from `REMOTE_ADDR`, without trusting arbitrary forwarded headers; if hosting uses a shared reverse-proxy address, this can make the IP limit broader. There is no permanent account lock or external rate-limit service.

## React behavior

`AuthProvider` wraps the app inside `BrowserRouter`. It owns the shared user state; forms and the header use the same context. Passwords stay only in form state, and neither user/session credentials nor CSRF tokens are written to localStorage or sessionStorage. Authentication requests are queued to avoid cookie/token races, including development StrictMode's repeated initialization effect. Fetches time out after 15 seconds.

The header shows the account/orders link and logout button when signed in. Registration and login share a responsive form with appropriate autofill labels, inline field errors and service errors. Login failures retain the form for correction; a failed logout keeps the current user visible. Session-service failures show retry instead of granting access.

`RequireAuth` checks login on entry to checkout/history/details. Login/registration preserve those local destinations, including quote URLs and `/orders/{id}`; external return URLs are rejected. APIs independently enforce session identity and CSRF on writes. `AuthProvider.request()` reuses its token/queue and clears login state on 401. Protected content remounts on account changes, with private results tied to account/route identity, so old keys are not displayed under another account.

## Testing and updating

Run from the repository root:

```powershell
php backend/tests/auth.php
php backend/tests/database.php
php backend/tests/api.php
npm.cmd --prefix frontend run lint
npm.cmd --prefix frontend run build
```

Use `npm` on Linux. Authentication tests need PHP's CLI, sessions, PDO SQLite, `proc_open` and a free loopback port. They start/stop their own PHP server, use a fresh temporary database and private session directory, and clean up afterward. A fixture-only response header is checked before account mutations to ensure the test reached the intended server. They never register users in `app.sqlite` or contact alwaysdata. Test routing is outside `backend/public/` and refuses to run except under PHP's CLI server with an explicit fixture directory.

Tests passed on PHP **8.4.28 and 8.5.13**: valid registration/login, normalized duplicate emails, field/body/method validation, public response fields, password hashing, session ID/token rotation, persistence, idle expiry, logout and old-cookie replay, CSRF/Origin checks, cookie policy, email/IP limits, cooldown recovery, and preservation of catalog/accounts/orders/keys during initialization. Existing database tests and all 107 API checks also pass.

Browser checks cover empty/short/mismatched input, duplicate email, wrong password, registration/login return destinations, reload persistence, logged-in header, logout, shared-cookie tab logout, forged logout rejection, public browsing, unsafe redirect rejection, service failure/retry, rate-limit messages and widths 320–1440px. The same auth checks run against development and the production build; homepage/Store/Product Details regressions remain covered. Browser tooling and screenshots are ignored local artifacts, with no runtime dependency added.

For a manual check, open checkout as a guest, register, refresh, open **My orders** and log out. Test wrong passwords/duplicate emails and verify public browsing/cart actions remain available. Quote/order destinations survive login; delivered keys disappear on logout.

After committing/pushing, use the existing SSH workflow:

```bash
cd ~/marketplace
git pull --ff-only && php scripts/deploy.php
```

Deployment now runs the isolated auth suite before backup/initialization/publication. The initializer creates only the missing rate-limit table/index; existing users, hashes, orders, sold keys and counters are preserved. Session files are also left in place. No `.htaccess` change is needed. Register a test account through the deployed HTTPS UI and verify refresh/logout/redirects after updating.
