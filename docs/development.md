# Local development

The [README startup instructions](../README.md#run-locally) are the shortest path to running the application. This guide covers environment details and troubleshooting.

## Requirements

- Node.js 24 and npm, with Git available on PATH.
- PHP 8.4+ with PDO SQLite and session support. The code uses PHP's `Pdo\Sqlite` subclass, introduced in 8.4.
- SQLite 3.37+ for STRICT tables; the SQLite library is supplied by PHP's extension. No SQLite server or CLI is required.
- PHP CLI `proc_open`, sessions and free loopback ports for the isolated authentication/checkout suites.
- Write access to `backend/storage/` and its private session directory. Deployment also needs write access to `backend/backups/` and `backend/public/`.

The verified local runtimes were Node.js 24.22.3, npm 11.19.1, PHP 8.4.28 and PHP 8.5.13. The PHP SQLite library was 3.54.1. Composer is not needed because the backend uses built-in PHP functionality.

## Windows PHP configuration

Enable the PDO SQLite extension in the `php.ini` used by the CLI. For a portable Windows PHP installation, use your actual PHP extension directory:

```ini
extension_dir = "C:/path/to/php/ext"
extension = pdo_sqlite
date.timezone = Europe/Vilnius
display_errors = Off
log_errors = On
error_reporting = E_ALL
```

The separate `sqlite3` extension can also be enabled for local inspection tools, but application queries use PDO. On other systems, install/enable PDO SQLite through the PHP packages for that system.

Check the active configuration and extensions with:

```bash
php --ini
php -v
php -m
node --version
npm --version
git --version
```

See [PHP's PDO SQLite documentation](https://www.php.net/manual/en/ref.pdo-sqlite.php).

## Optional PowerShell helper

On the author's Windows computer, ignored portable tools live in `.tools/node` and `.tools/php`. Git is available through GitHub Desktop. From the repository root, each new PowerShell terminal can load them with:

```powershell
Set-ExecutionPolicy -Scope Process -ExecutionPolicy RemoteSigned
. .\scripts\dev-env.ps1
```

This changes PATH only for that terminal. It does not install tools or make a permanent system change. The `.tools/` directory is not in Git; reviewers should install the requirements themselves. The script also works when the tools are already on PATH. Use `npm.cmd` if PowerShell blocks `npm.ps1`.

## Requests and files

Vite listens on `127.0.0.1:5173` and proxies `/api` to PHP on `127.0.0.1:8000`. Keep those ports aligned with `frontend/vite.config.js`; proxying preserves the browser's Host for CSRF Origin validation. Local HTTP is supported only for genuine loopback development. Production uses HTTPS and the same-origin API.

SQLite lives at `backend/storage/app.sqlite`, outside `backend/public/`. Initialization creates a fresh catalog without accounts/orders. Re-running it preserves existing purchases and inventory; it does not restock sold keys. Do not delete the database to apply an update. See [database initialization](database.md#repeatable-initialization).

Source images in `frontend/public/images/` are committed and copied into the build by Vite. They need no external download step. `frontend/dist/` and the published copies under `backend/public/` are generated and ignored.

## Troubleshooting

| Symptom | Check |
| --- | --- |
| A command is missing | Install the requirements or load the optional helper; verify PATH. |
| PDO driver/class error | Use PHP 8.4+ and enable `pdo_sqlite` in the configuration reported by `php --ini`. |
| Catalog unavailable | Start PHP, initialize SQLite, and inspect the server terminal/private log. |
| Session or database permission failure | Ensure PHP can write private storage; do not move it into `public/`. |
| Vite port already used | Stop only the server you started, or deliberately update the documented port/proxy configuration. |
| CSRF failure after a session change | Refresh the session or explicitly retry; do not disable CSRF or cookie flags. |

Use [testing.md](testing.md) for regression commands and isolated fixtures. Deployment-specific routing, HTTPS and backups are covered in [deployment.md](deployment.md).
