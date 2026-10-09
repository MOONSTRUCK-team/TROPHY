# TROPHY

An English-first mentor and opportunity application. Phase 1 provides the runtime and preview; accounts, directories and administration are delivered in subsequent phases. Source requirements and execution plans are in `.planning/`.

## Local setup

Prerequisites: PHP 8.4+ with PDO PostgreSQL, Composer 2, PostgreSQL 17 and Node 22.12+ with npm. Dependency versions are pinned in `composer.lock` and `package-lock.json`. On macOS: `brew install php@8.4 composer postgresql@17 node@22`. Put `/opt/homebrew/opt/php@8.4/bin`, `/opt/homebrew/opt/postgresql@17/bin` and `/opt/homebrew/opt/node@22/bin` first on PATH when using these keg-only packages.

Start your local PostgreSQL server, then create **two separate databases** owned by your local development role:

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

Open http://127.0.0.1:8000. During development, `npm run dev` refreshes assets. Do not expose the development server publicly. `.env` is private and ignored; `.env.example` contains no credentials. Only framework runtime tables exist initially; the [data model](docs/data-model.md) specifies later domain tables.

## Checks

```sh
composer check-platform-reqs
php artisan test --compact
npm run build
```

Tests require the real PostgreSQL `trophy_testing` database. PHPUnit selects that database and the pgsql driver; connection host/port/user/password are inherited from your private `.env` or supplied environment. Never point tests at your development or production database. `FoundationBootTest` checks the real driver, server response and database name. Local queue/SMTP capture is documented in `docs/email-operations.md`. All live email and mentorship request timers are deferred by the 2026-10-09 scope change; future account/onboarding/contact-card contracts are in `docs/communication-scope.md`.

Filament dependencies are installed but no admin panel or admin access is registered. Accounts and authorization must exist before a panel is exposed. English is the initial language; Serbian is deferred. Architecture and operational boundaries are in [docs/architecture.md](docs/architecture.md).

## Accounts and administrator assistance

Phase 2 provides role-first registration with privacy consent, login/logout, private student/startup drafts and completeness guidance, password settings, and an active-administrator Filament panel. All transactional email remains deferred. See [account operations](docs/account-operations.md) for provisioning, support configuration, single-use 48-hour recovery links, credential revocation and browser acceptance. Mentor approval/profile work follows in Phase 3; mentorship requests and accepted contact cards follow in Phase 4.
