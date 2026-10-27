# Deployment handoff

**Laravel Cloud:** use [the Cloud setup](laravel-cloud.md), its committed build/deploy scripts and official deployment skill. The server/SMTP instructions below are the alternative for a conventional host. Cloud manages HTTPS, process restarts and scheduling; Resend replaces SMTP there.

Prepared 2026-10-26, reviewed 2026-10-27 for the user/DevOps deployment discussion. Hosting, domain and production email are still to be arranged. **OPS-01 is not live-verified. OPS-02 documentation is prepared; private-repository handover remains pending.** Local checks and sandbox mail do not prove production readiness.

## What to provision

- EU-hosted web service running PHP 8.5.12+ with the extensions required by `composer.lock`, including PDO PostgreSQL; PostgreSQL 18. Run `composer check-platform-reqs` on the actual host.
- A web server/PHP-FPM with document root `<release>/public`, HTTPS and the agreed domain. Configure trusted proxy handling for the actual hosting topology when TLS terminates upstream.
- Composer 2 and Node 22.12+/npm in the build environment. Deploy built assets; a permanent Vite/Node server is unnecessary.
- PostgreSQL-backed sessions, cache and queues. Redis is not needed. Allow the runtime user to write `storage/` and `bootstrap/cache/`; preserve required persistent storage between releases.
- A supervised queue worker and a once-per-minute scheduler, both using the same environment and release as the web process.
- Daily off-server database backups, protected persistent files/secrets, a restore procedure and error monitoring with an assigned recipient.

The application is Laravel 13 / Filament 5 / Livewire 4 / Tailwind 4; use the committed Composer/npm locks. Review [account/admin onboarding and recovery](account-operations.md), [email operations](email-operations.md) and [data governance/retention](communication-scope.md#data-governance-and-retention) before opening access.

## Private production configuration

Start from `.env.example`; supply these privately rather than copying local credentials:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://<agreed-domain>
APP_KEY=<production-key>
DB_CONNECTION=pgsql
DB_HOST=<database-host>
DB_PORT=5432
DB_DATABASE=<production-database>
DB_USERNAME=<application-role>
DB_PASSWORD=<secret>
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
MAIL_MAILER=smtp
MAIL_SCHEME=<provider-required-scheme>
MAIL_HOST=<production-smtp-host>
MAIL_PORT=<provider-required-port>
MAIL_USERNAME=<secret>
MAIL_PASSWORD=<secret>
MAIL_REQUIRE_TLS=true
MAIL_FROM_ADDRESS=<verified-sender>
MAIL_FROM_NAME=TROPHY
TROPHY_SUPPORT_EMAIL=<real-support-address>
LOG_LEVEL=warning
FOUNDATION_PROBE_SCHEDULE=false
```

Generate `APP_KEY` once for a new installation; preserve it on updates and include it in secure recovery arrangements. Select the real SMTP scheme/port with DevOps; verify sender domain and SPF/DKIM/DMARC, EU-processing arrangements and delivery to an agreed test inbox. The existing US sandbox evidence is not production evidence. See [email operations](email-operations.md).

## Release commands and background processes

After installing private configuration, use the deployment platform's release process:

```sh
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
composer check-platform-reqs
npm ci
npm run build
php artisan migrate --force
php artisan config:cache
php artisan view:cache
php artisan queue:restart
```

Build dependencies/assets before switching traffic to a release. Composer's post-autoload hook publishes installed Filament assets; `php artisan filament:assets` is the manual equivalent. Back up before updating an existing database; keep the previous release and confirm schema compatibility before switching back. If incompatible, use the rehearsed database restore procedure with an explicit data-loss assessment rather than blindly rolling migrations back. Preserve `APP_KEY`, private configuration and persistent storage on rollback. The web runtime does not need `node_modules`.

Supervise and automatically restart this worker:

```sh
php artisan queue:work database --queue=account-mail,default --sleep=1 --tries=3 --timeout=30
```

Run this cron entry as the application runtime user, substituting the absolute PHP/application paths:

```cron
* * * * * cd /path/to/current && /usr/bin/php artisan schedule:run >> /path/to/private-scheduler.log 2>&1
```

The scheduler processes 7-day mentorship reminders and 14-day expiry. Rotate its private log. On first installation, provision the administrator interactively with `php artisan trophy:create-admin`; see [account operations](account-operations.md). Do not seed demonstration accounts/content or run tests against production.

## Before opening access

Confirm HTTPS/secure cookies, `/up`, public pages and admin login. Test registration verification and recovery using an agreed inbox, then confirm the worker and scheduler stay running. Inspect sanitized mail failures and configure error alerts without capturing tokens, message bodies or contact details. Record a successful backup restore to an isolated database. `/up` alone does not verify mail, database recovery or scheduled work.

## Pending operator checklist

No live setup or external email was performed by this plan. Each row awaits actual operator evidence; provider names, credentials and repository URLs must be supplied privately.

| Obligation | Owner | Required evidence | Status |
|---|---|---|---|
| EU host and data processing | User/DevOps | Actual host region, provider processing/subprocessor arrangements and runtime/platform check | Pending |
| Domain, HTTPS and secure cookies | User/DevOps + DNS owner | Agreed domain, valid TLS, redirect/proxy settings and HTTPS session check | Pending |
| SMTP sender and SPF/DKIM/DMARC | User/DevOps + DNS owner | Verified sender/domain, provider-specific DNS, TLS/EU processing and agreed-inbox receipt/redemption | Pending |
| Support address and governance | User/operator | Real support contact, approved privacy text, D-09 retention/erasure review | Pending |
| Daily automatic off-server database backup | DevOps | Protected separate destination, schedule/retention and successful backup record | Pending |
| Isolated restore and recovery | DevOps | Dated isolated restore proof, recovered key/files and documented recovery steps | Pending |
| Monitoring and sanitized logs | DevOps | Assigned alert recipient, received test alert, credential-route redaction and log rotation | Pending |
| Persistent worker and minute scheduler | DevOps | Supervision/restart proof, queue health and every-minute request processor execution | Pending |
| Hosted core performance | User/DevOps | Normal-condition Search/profile/opportunity timings with host/dataset/asset/cache conditions | Pending |
| Private consortium Git handover | User/repository owner | Actual private repository, consortium read-access confirmation, release reference and release/recovery walkthrough | Pending |

User/DevOps owns deployment at the planned follow-up. Record live results in this checklist after setup; documentation preparation does not complete OPS-01 or the live-transfer portion of OPS-02.
