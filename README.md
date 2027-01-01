# PicDrop Photo Gallery

A web-based photo gallery and event management system built with PHP and MySQL/MariaDB. This project allows users to register, log in, upload and view images, manage events, and participate in leaderboards. It also includes an admin interface and email notifications using PHPMailer.

## Features

- **User Registration & Authentication**: Secure user registration, login, e-mail verification and password reset.
- **Photo Gallery**: Guests upload photos from their phone – also several at once, with progress – and view them in the gallery and live slideshow.
- **Event Management**: Dashboard grouped into own, shared and (for admins) other users' events, with search and an archive for past events. Settings per event: logo, guest link with QR code (PNG/SVG), upload and slideshow options, drink menu, team members.
- **Gallery**: Select several photos and download them as a ZIP or delete them together.
- **Guest app**: Phone-first pages with a tab bar (photos, drinks, "Mein Pegel", ranking) in an iOS-like dark look.
- **Drink mode**: Guests check in drinks (amount via glass presets or a slider in 10 ml steps, alcohol content in 0.1 % steps, by default with a photo, also as a round for others) and can correct them afterwards.
- **"Mein Pegel"** (separate setting per event, off for events created before it existed): estimated blood alcohol curve with forecast, stats, badges, team ranking and a story image to share. The slideshow can show the photographer's estimated BAC at the time of the photo. All BAC values are rough estimates (Widmark formula) and must not be used to decide whether someone can drive.
- **Leaderboard**: Guests and teams ranked by pure alcohol (grams) or by their highest estimated BAC, teams by their members' average. A phone always stays the same person, also after renaming; the same name on two phones counts as one person, and a one-time code moves a guest to another browser or phone.
- **Email Notifications**: Uses PHPMailer for sending emails (e.g., verification, notifications).
- **Download as ZIP**: Download all images of an event (plus a CSV export) as a ZIP archive.
- **Configurable via Docker**: Includes Docker and Docker Compose setup for easy deployment.

## Project Structure

```
├── Dockerfile                 # Multi-stage build (Composer deps + PHP/Apache runtime)
├── docker-compose.yml         # Production-style stack (app + MariaDB, Traefik labels)
├── composer.json / .lock      # PHP dependencies (PHPMailer, QR code generator, PHPStan, PHPUnit)
├── tests/                     # PHPUnit tests
│   └── e2e/                   # Playwright end-to-end tests (own package.json)
├── docker/
│   ├── apache.conf            # Security headers, blocks lib/ and script execution in uploads/
│   ├── php.ini                # Upload limits, session hardening, OPcache
│   └── entrypoint.sh          # Runs DB migrations, then starts Apache
├── db/migrations/             # Versioned schema migrations (NNNN_name.sql / .php)
└── src/                       # Web root
    ├── lib/                   # Internal includes – never served over HTTP
    │   ├── auth.php           # Sessions, login throttling, access checks
    │   ├── config.php         # Configuration from environment variables
    │   ├── db.php             # Database connection
    │   ├── helpers.php        # Escaping, CSRF, UUIDs, safe image uploads
    │   ├── images.php         # Thumbnail / display-size variants
    │   ├── mail.php           # E-mails via PHPMailer
    │   ├── metadata.php       # Lossless removal of GPS/location data from photos
    │   ├── migrate.php        # CLI migration runner
    │   └── migrations.php     # Migration logic + bootstrap admin
    ├── index.php              # Guest upload page (per event)
    ├── admin.php              # Dashboard
    ├── manage_event.php       # Event settings, drinks, invites
    ├── manage_guests.php      # Block devices / remove spam
    ├── gallery.php, slideshow.php, leaderboard.php
    ├── image.php              # Serves (and lazily creates) resized images
    └── healthz.php            # Container health check
```

## Getting Started

### Prerequisites
- [Docker](https://www.docker.com/get-started) with Docker Compose

### Setup & Run

> Updating an existing installation? See [UPGRADING.md](UPGRADING.md) for the steps per release.

1. Copy `example.env` to `.env` and fill in real values (DB passwords, SMTP, `APP_URL`, admin user).
2. Start the stack:
   ```sh
   docker compose up -d
   ```
   The provided `docker-compose.yml` expects an external `traefik` network. For a local test without
   Traefik, add `ports: ["8080:8080"]` to the `picdrop` service and open http://localhost:8080.
   The container listens on port **8080** (it runs without root).

### Configuration

| Variable | Description |
| --- | --- |
| `APP_URL` | Public base URL, e.g. `https://picdrop.example.com`. Used for e-mail links and the QR code. |
| `PAGE_TITLE` | Name shown in the browser title and e-mails. |
| `REGISTRATION_CODE` | Code required for open sign-ups. **Empty = only invited users can register.** |
| `ADMIN_USERNAME` / `ADMIN_PASSWORD` / `ADMIN_EMAIL` | Creates an admin account on first start if all three are set. |
| `DB_HOST` / `DB_USER` / `DB_PASS` / `DB_NAME` | Database connection. |
| `SMTP_*` | Mail server settings (see `example.env`). `SMTP_SECURE` is `tls`, `ssl` or `none`. |
| `SKIP_MIGRATIONS=1` | Don't run migrations on container start. |
| `TZ` | Time zone of the events (default `Europe/Berlin`). Used for the capture time of photos and time-based badges. |
| `UPDATE_CHECK` | Daily check for a newer release on GitHub (default `true`; `false` turns it off). See [Update check](#update-check). |
| `UPDATE_NOTIFY_EMAIL` | Who is mailed about a new release: empty = all admin accounts with an address, one or more addresses (comma separated) = only there, `off` = no mails. |
| `UPDATE_CHECK_URL` | Release API to ask (default: this repository on GitHub), e.g. for a mirror or a fork. |

### Update check
Release images ask the GitHub API once a day for the latest release (GitHub sees the server's IP
address; nothing else is sent). Admins see a note on the dashboard and get one mail per new version,
if SMTP is configured. Images built from source or from `main` don't check.

### Database server
- MariaDB **12.3 LTS** (supported until June 2029). `MARIADB_AUTO_UPGRADE` upgrades the data
  directory automatically when the image version changes (tested from 10.11).
- Always take a backup before changing the database version:
  ```sh
  docker compose exec db sh -c 'mariadb-dump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --all-databases' > backup.sql
  ```

### Database migrations
- Migrations in `db/migrations` are applied automatically when the container starts
  (`php src/lib/migrate.php`), guarded by a DB lock so parallel starts are safe.
- New change? Add the next file, e.g. `db/migrations/0005_add_something.sql`. Migrations must be
  idempotent (`IF NOT EXISTS`, …) because MariaDB can't roll back DDL. For data migrations use a
  `.php` file that returns `function (mysqli $conn): void { … }`.

## Development

```sh
composer install      # dependencies incl. PHPStan
composer lint         # php -l on all files
composer analyse      # PHPStan
composer test         # PHPUnit
composer migrate      # apply migrations against DB_* from the environment
```

### End-to-end tests
Playwright tests run in real browsers (desktop Chrome and an iPhone for the guest page) against the
production `docker-compose.yml` plus a test override with [Mailpit](https://mailpit.axllent.org/)
catching all e-mails:

```sh
docker build -t picdrop:e2e .
cd tests/e2e
npm ci && npx playwright install chromium webkit
npm run stack:up      # start the stack (http://localhost:18080, Mailpit UI: http://localhost:18025)
npm test              # run the tests; `npx playwright test --ui` for the interactive mode
npm run report        # HTML report with screenshots/traces of failures
npm run stack:down
```

## CI/CD
- `.github/workflows/ci.yml` (pull requests): Composer validate/audit, PHP lint, PHPStan, PHPUnit,
  migration test against MariaDB, Hadolint, a Docker build, checks of the container hardening and the
  Playwright end-to-end tests (report with screenshots/traces is uploaded on failure).
- `.github/workflows/release.yml` (push to `main`): runs CI, then semantic-release (version + changelog)
  and publishes a multi-arch image (`linux/amd64`, `linux/arm64`) to `ghcr.io/<owner>/<repo>`.
  Image tags: `latest`, `vX.Y.Z`, `vX.Y` and `vX` point to releases; `main` and `sha-<commit>` are
  built from every push to `main` and may contain unreleased changes.
  Every image carries an SBOM and SLSA build provenance, and the provenance is signed keylessly
  via GitHub/Sigstore. Verify an image before deploying:
  ```sh
  gh attestation verify oci://ghcr.io/greidal/picdrop:v0.4.0 --owner Greidal
  docker buildx imagetools inspect ghcr.io/greidal/picdrop:v0.4.0 --format '{{json .SBOM}}'
  ```
- Dependabot keeps Composer packages, Docker images and GitHub Actions up to date (weekly).
  MariaDB major/minor upgrades are excluded on purpose — upgrade between LTS versions deliberately.

## Security Notes
- Use strong, unique values for all passwords and the registration code; never commit `.env`.
- Uploaded files are validated by content, stored under random names and can't be executed.
- All state-changing forms are CSRF-protected; logins are throttled per account.
- Password reset links are single-use, expire after 60 minutes and are stored hashed; verification
  links expire after 7 days. Account mails are limited to 3 per address and hour, and the forms
  don't reveal whether an account exists.
- Optional per event: GPS/location data is removed from uploaded photos (lossless; JPEG, PNG, WebP).

### Container hardening
- Apache/PHP run as `www-data` (UID 33) on port 8080; application code is owned by root and read-only.
- No setuid/setgid binaries; PHP has shell functions and remote file access disabled and is
  restricted to `/var/www` and `/tmp` (`open_basedir`).
- `docker-compose.yml` runs the app with a read-only root filesystem (tmpfs for `/tmp`), all Linux
  capabilities dropped, `no-new-privileges`, PID/memory limits and rotated logs.
- The database only sits on an internal network without internet access and keeps just the
  capabilities its entrypoint needs.

## Contributing
Contributions are welcome – see [CONTRIBUTING.md](CONTRIBUTING.md) for the workflow and
[AGENTS.md](AGENTS.md) for conventions and security rules (also read by AI coding agents).
Security issues: please report them privately as described in [SECURITY.md](SECURITY.md).

## License
Brought to you by [Klimarschanlage Vertrieb Ltd](https://klimarschanlage.de). Contact our [team via mail](mailto:vertrieb@klimarschanlage.de) for licensing information, help or to thank them for their incredible work.

## Credits
- [PHPMailer](https://github.com/PHPMailer/PHPMailer) for email functionality.