# Microfinance Management System (MSP) — V1

This is a multi-tenant microfinance management system built on Laravel 13 with a Tabler interface. A platform team onboards institutions. Each institution runs its branches, clients, KYC, loans, savings, payments, general ledger, reconciliation and reports. Every money movement goes through a maker-checker workflow and is posted to the ledger.

Version: see [`VERSION`](VERSION). Changes: [`CHANGELOG.md`](CHANGELOG.md).

## Requirements

| Item | Requirement |
|---|---|
| PHP | 8.4.1 or later, with ctype, curl, dom, fileinfo, gd, iconv, json, libxml, mbstring, openssl, pdo, pdo_mysql, simplexml, tokenizer, xml, xmlreader, xmlwriter, zip and zlib |
| Database | MariaDB 10.6+ or MySQL 8.0+; InnoDB; utf8mb4 |
| Web server | Apache (`public/.htaccess`) or Nginx, with the document root at `public/` |
| Cron | `schedule:run` and a queue worker, each every 5 minutes |
| Not required on the server | Node.js, npm, root access. Composer is needed only to build the release archive |

Check a server with `php artisan v1:install --check`.

## Install

Production: follow [`docs/V1_OPERATIONS.md`](docs/V1_OPERATIONS.md) §2. In short:

```bash
cp .env.example .env && chmod 600 .env       # then set APP_*, DB_*, MAIL_*, QUEUE_CONNECTION=database
php artisan key:generate
php artisan v1:install --check
php artisan v1:install --admin-email=owner@example.org --admin-name="Platform Owner"   # password prompted
php artisan storage:link && php artisan optimize
```

The installer creates no demo data and sets no default password.

An existing installation is upgraded by the procedure in [`docs/V1_OPERATIONS.md`](docs/V1_OPERATIONS.md) §3, not by `v1:install`.

## Development

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed                       # reference data only
MF_SEED_DEVELOPMENT_DATA=true php artisan db:seed --class='Database\Seeders\Development\ComprehensiveDevelopmentSeeder'   # local/testing only
vendor/bin/pest                                  # SQLite suite
vendor/bin/pest -c phpunit.mariadb.xml           # MariaDB suite (needs a database whose name ends in _test)
```

There is no frontend build. Assets are static files under `public/assets`. After adding or removing a `ti ti-*` icon in a view, run `php tools/v1/ui/build_icons.php`.

## Documentation

| For | Read |
|---|---|
| Operators (install, upgrade, cron, backup and restore, monitoring, incidents, rollback) | [`docs/V1_OPERATIONS.md`](docs/V1_OPERATIONS.md) |
| Release reviewers | [`docs/V1_RELEASE_HANDOVER.md`](docs/V1_RELEASE_HANDOVER.md) |
| Administrators | [`docs/ADMIN_SETUP.md`](docs/ADMIN_SETUP.md), [`docs/ROLE_SCOPING.md`](docs/ROLE_SCOPING.md) |
| Users | [`docs/USER_MANUAL.md`](docs/USER_MANUAL.md); the same guides are in the app under Help |
| Developers | [`docs/SYSTEM_TECHNICAL_REFERENCE.md`](docs/SYSTEM_TECHNICAL_REFERENCE.md), [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md), `docs/V1_*.md`, [`docs/v1/ROUTE_TABLE.md`](docs/v1/ROUTE_TABLE.md) |
| Status, defects and open decisions | [`docs/V1_WORKFLOW_MATRIX.md`](docs/V1_WORKFLOW_MATRIX.md) |

## Security

- Never commit `.env`, database dumps, logs or uploaded client documents.
- Keep `APP_KEY` with the backups. It decrypts the two-factor secrets, provider credentials and signed exports.
- Report vulnerabilities privately to the repository owner.
