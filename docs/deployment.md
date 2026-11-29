# Deployment on alwaysdata

## Current deployment

- Public application: [benasmarketplace.alwaysdata.net](https://benasmarketplace.alwaysdata.net).
- Repository checkout on the server: `~/marketplace`.
- Site type: **PHP**, version **8.5**.
- Document root: **`marketplace/backend/public/`**, equivalent to `~/marketplace/backend/public` in the SSH filesystem.
- **Force HTTPS** enabled under Web → Sites → Modify site → SSL.

The author confirmed the final deployment and manually tested browsing, authentication, checkout, key delivery and order history on November 29, 2026. Independent read-only submission checks confirmed HTTP-to-HTTPS redirection, the expected framing headers, direct React URLs and API health. The earlier security findings are resolved; see [final-review.md](final-review.md).

The server provides PHP/PDO SQLite, Node.js 24.22.3, npm 11.19.1 and Git. Node builds the frontend; Apache/PHP serve the published application. Keep private source, SQLite, sessions and backups outside the document root. No hosting credentials belong in Git or the frontend build.

## Normal updates

Commit and push the intended source/documentation changes from the development computer first. Then use the existing SSH connection:

```bash
cd ~/marketplace
git pull --ff-only && php scripts/deploy.php
```

The script does not pull Git itself. `--ff-only` stops if the server branch has diverged. Review local source edits instead of discarding them. Run one deployment at a time.

The [deployment script](../scripts/deploy.php):

1. Runs `npm ci`, lint, frontend tests and a production build.
2. Runs the isolated database, public API, authentication and checkout suites. These require PHP CLI `proc_open` and free loopback ports; they do not mutate the application database.
3. Creates a uniquely named, consistent SQLite snapshot in private `backend/backups/` using `VACUUM INTO`, when a database already exists.
4. Runs repeatable initialization. Users, orders, edited catalog data and sold keys are preserved. Only banner copy still matching the original defaults is refreshed.
5. Copies the frontend build to `backend/public/`, preserving the PHP entry point and Apache configuration. Assets are copied before the new `index.html` is published with a rename.

A failed command stops the script. Failed build/tests prevent initialization and frontend publication. Git has already updated PHP source, so this is an in-place update rather than a fully atomic release system. Backups are never restored automatically, because restoration could discard later purchases. Keep enough free space for dependencies, the build and a backup. Old assets and backups accumulate; review storage use deliberately. On-account backups are not off-server backups.

## Fresh server clone

After installing the required tools and configuring the site/document root:

```bash
git clone https://github.com/Benaskurklietis/Eneba.git ~/marketplace
cd ~/marketplace
php scripts/deploy.php
```

The tracked routing configuration and local source images are included. The script initializes a missing SQLite database. No manual `dist/` copy or new credential file is needed.

## Routing and response headers

The tracked [`.htaccess`](../backend/public/.htaccess) routes `/api` to `index.php` before applying the React fallback. Existing assets are served directly; missing application paths load `index.html`, allowing direct URLs and refreshes. Missing API endpoints remain JSON 404 responses.

Apache headers deny framing, restrict base/object embedding, set `nosniff` and a same-origin referrer policy, and require revalidation of `index.html`. API responses separately use `Cache-Control: no-store`. Vite preview does not execute `.htaccess`; verify Apache behavior on hosting.

HTTPS enforcement is configured at alwaysdata's proxy through **Force HTTPS**, rather than a rewrite that guesses how TLS is terminated. Keep this enabled. See [alwaysdata's redirect instructions](https://help.alwaysdata.com/en/docs/web-hosting/sites/ssl-tls/redirect-http-to-https/), [site configuration](https://help.alwaysdata.com/en/docs/web-hosting/sites/add-a-site/), [.htaccess guidance](https://help.alwaysdata.com/en/docs/web-hosting/sites/http-servers/htaccess-file/) and [Apache Header documentation](https://httpd.apache.org/docs/2.4/mod/mod_headers.html#header).

## Verification after an update

```bash
curl -I http://benasmarketplace.alwaysdata.net/login
curl -I https://benasmarketplace.alwaysdata.net/
php backend/tests/api.php https://benasmarketplace.alwaysdata.net
```

The HTTP response should redirect to HTTPS. The HTTPS document should include `X-Frame-Options: DENY` and the configured Content-Security-Policy. Optional API HTTP checks make reads and rejected-method requests; account/purchase suites remain isolated locally.

Check homepage sections, [health](https://benasmarketplace.alwaysdata.net/api/health), a direct [Store search](https://benasmarketplace.alwaysdata.net/store?q=cyberpnk), and a React route refresh. An unknown API route must return JSON 404, while an unknown application route displays the React not-found page. When verifying purchases manually, use explicit **simulated payment**, inspect/copy the keys, refresh order details and reopen history. A successful demo purchase consumes inventory; use isolated fixtures for shortage/rollback tests.

## Older manual .htaccess installations

The current deployment already tracks `.htaccess`; use normal updates. For an older checkout where it is still **untracked**, Git may refuse to pull the tracked file over it. Confirm its status, back it up outside `public/`, and adopt the repository copy once. The earlier deployment instructions used:

```bash
cd ~/marketplace
git status --short --untracked-files=all
mkdir -p backend/backups
chmod 700 backend/backups
manual_htaccess_backup="backend/backups/htaccess-manual-$(date -u +%Y%m%d-%H%M%S)"
mv backend/public/.htaccess "$manual_htaccess_backup"

if git pull --ff-only; then
    php scripts/deploy.php
else
    cp "$manual_htaccess_backup" backend/public/.htaccess
    echo "Pull failed; the manual .htaccess was restored." >&2
    false
fi
```

This affects only the manual routing file. Perform the sequence together because routing is briefly unavailable. Do not use it for an already tracked file or to discard custom source edits. Do not move/delete database files when adopting configuration.
