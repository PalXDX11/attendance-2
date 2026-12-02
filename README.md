# Attendance System

## Project layout

- `admin/` — admin pages and admin-only image delivery.
- `employee/` — employee dashboard and payslip pages.
- `api/` — JSON endpoints used by the browser and fingerprint device.
- `includes/` — shared PHP setup, helpers, page layouts, actions, and dashboard sections.
- `includes/actions/` — dashboard form handlers grouped by feature.
- `includes/sections/` — individual sections rendered by the admin dashboard.
- `assets/` — browser JavaScript, stylesheets, and images.
- `config/` — application settings, including mail configuration.
- `database/migrations/` — SQL migrations kept separate from public page entry points.
- `docs/` — feature and privacy documentation.
- `storage/` — runtime status, logs, and private verification data.
- `lib/` — bundled third-party libraries.
- `includes/bootstrap.php` and `includes/auth_bootstrap.php` — shared PHP initialization.

Root PHP files such as `login.php` and `register.php` are kept in place because they are public entry points used by existing links and redirects.

## Local configuration

Copy `config.example.php` to `config.php` and configure the environment variables used by the template. The local `config.php` is intentionally excluded from Git because it can contain mail and fingerprint-device credentials. Runtime files under `storage/`, including biometric verification data and logs, are also excluded.

Email delivery defaults to log mode. Configure `MAIL_MODE`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_ENCRYPTION`, `MAIL_USERNAME`, `MAIL_PASSWORD`, and `MAIL_FROM_EMAIL` to enable SMTP. Set `APP_URL` when the application is not using automatic URL detection, and set `FINGERPRINT_DEVICE_TOKEN` to the same secret used by the fingerprint device.

## Shared PHP setup

- `includes/bootstrap.php` loads the database connection and shared functions. Use it for code that needs those services but does not need a login session.
- `includes/auth_bootstrap.php` starts the existing authentication/CSRF setup, then loads the database connection and shared functions. Use it for pages that need both authentication and database access.
- `auth.php` contains the existing login and role checks. `db.php` creates the shared PDO connection. `includes/functions.php` contains reusable application helpers.
- `includes/actions.php` routes submitted dashboard form actions. Feature-specific handler logic can live in `includes/actions/` to keep that router short and easier to scan.

The bootstrap files use paths relative to their own location, so callers can use them from the project root or a subfolder without changing public URLs.

## Database migrations

The SQL files in `database/migrations/` are one-time schema changes. Run only the migrations required by the database's current schema, using phpMyAdmin's SQL tab after selecting the application's database. Do not rerun a migration that has already been applied.

## Documentation

See [ID_VERIFICATION.md](docs/ID_VERIFICATION.md) for the face enrollment, ID review, and privacy details.

## Local development

Place the project under XAMPP's `htdocs` directory, start Apache and MySQL, and open:

`http://localhost/attendance-system-v2-main`

For access from another device on the same network, use the XAMPP computer's LAN IP in the browser. The fingerprint device's endpoint URLs are configured in its sketch, while the application's public base URL is configured as `app_url` in `config.php`.
