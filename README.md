# TROPHY

An English-first mentor and opportunity application. Phase 1 provides the runtime and preview; accounts, directories and administration are delivered in subsequent phases. Source requirements and execution plans are in `.planning/`.

## Local setup

Prerequisites: PHP 8.5.12+ with PDO PostgreSQL, Composer 2, PostgreSQL 18 and Node 22.12+ with npm. Dependency versions are pinned in `composer.lock` and `package-lock.json`. On macOS: `brew install php@8.5 composer postgresql@18 node@22`. Put `/opt/homebrew/opt/php@8.5/bin`, `/opt/homebrew/opt/postgresql@18/bin` and `/opt/homebrew/opt/node@22/bin` first on PATH when using these keg-only packages.

PHP 8.5.12 is the security minimum for CVE-2026-109618 and CVE-2026-109619; see the [PHP advisory](https://www.php.net/archive/2026.php#2026-10-21-5). After upgrading PHP, restart the web server and any running queue/scheduler workers so they load the patched binary. Check the actual web-server runtime as well as `php -v`; deployed hosts must be patched separately.

Start your persistent local PostgreSQL server (`brew services start postgresql@18` on Homebrew), then create **two separate databases** owned by your local development role:

```sh
createdb trophy
createdb trophy_testing
composer install
cp .env.example .env
# Set DB_HOST/DB_PORT/DB_USERNAME/DB_PASSWORD to your local PostgreSQL settings.
php artisan key:generate
php artisan migrate --no-interaction
npm ci
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

Open http://127.0.0.1:8000. During development, `npm run dev` refreshes assets. Browser runners use `php` from your PATH; set `TROPHY_PHP` to override the executable explicitly. Do not expose the development server publicly. `.env` is private and ignored; `.env.example` contains no credentials. Account/profile tables are migrated too; the [data model](docs/data-model.md) specifies the domain. `composer dev` starts app/assets/logs and the account-mail/default worker; PostgreSQL must already be running. Keep APP_URL matched to port 8000.

## Checks

```sh
composer check-platform-reqs
php artisan test --compact
npm run build
```

Tests require the real PostgreSQL `trophy_testing` database. PHPUnit selects that database and the pgsql driver; connection host/port/user/password are inherited from your private `.env` or supplied environment. Never point tests at your development or production database. `FoundationBootTest` checks the real driver, server response and database name. Local queue/SMTP capture is documented in `docs/email-operations.md`. Email and timers were restored on 2026-10-12. Account confirmation and emailed recovery are implemented locally; live Mailgun sandbox proof awaits operator setup. Future mentor/request/timer ownership is in `docs/communication-scope.md`.

The Filament administrator panel requires an active administrator. English is the initial language; Serbian is deferred. Architecture and operational boundaries are in [docs/architecture.md](docs/architecture.md).

## Accounts and administrator assistance

Phase 2 provides role-first registration with privacy consent, login/logout, private student/startup drafts and completeness guidance, password settings, and an active-administrator Filament panel. Phase 2.1 adds confirmation/resend and 60-minute emailed recovery, retaining separate 48-hour audited manual recovery. See [account operations](docs/account-operations.md) for provisioning, support configuration, single-use recovery links and verification gates, credential revocation and browser acceptance. Mentor approval/profile work follows in Phase 3; mentorship requests and accepted contact cards follow in Phase 4.

## Laravel Cloud deployment

The project includes the official Cloud deployment skill, a local Cloud CLI and Resend support. See [Laravel Cloud setup](docs/laravel-cloud.md) for agent-driven deployment, build commands, the existing mail worker and domain/email setup.
