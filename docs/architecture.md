# Architecture

A single server-rendered Laravel application implements the PDF's maintainability proposal. Resolved Phase 1 dependencies: Laravel 13.34.0, Filament 5.9.0, Livewire 4.4.7, PHP tested at 8.4.26, PostgreSQL tested at 17.11. Composer/npm lockfiles are authoritative for exact dependency versions. Node 22 is used for the Vite 8 build. [Laravel installation](https://laravel.com/framework/docs/13.x), [Filament installation](https://filamentphp.com/docs/5.x/introduction/installation), and [Livewire installation](https://livewire.laravel.com/docs/4.x/installation) document the framework boundaries.

Public route → controller/service → Blade component is the homepage path. Livewire is used for the small responsive navigation component. Tailwind 4 provides build-time CSS. No separate frontend API, external provider SDK, AI integration or custom authentication exists in this phase. Public fixtures are confined to local/testing and production renders honest empty states until published records are integrated.

## Persistence and boundaries

PostgreSQL is the application and test database. Framework migrations create users/password resets/sessions, cache/locks and jobs/batches/failed jobs. The domain model is specified in `data-model.md`; domain tables, role policies and account workflows are delivered later. Do not confuse installed Filament dependencies with a configured panel: no panel provider is registered and /admin is unavailable. The framework User model has no implicit administrator privileges.

Database queues persist work independently of HTTP responses. Console-only test probes demonstrate worker and scheduler paths; production workers/cron and EU SMTP sender verification are documented separately. Business notifications, 7-day reminders and 14-day expiries belong to Phase 4. No public mail endpoint is created. HTTP pages do not send test mail.

## Configuration and operation

Private environment supplies app key, PostgreSQL credentials and SMTP settings. APP_LOCALE=en; localization remains possible through framework conventions, with Serbian deferred. Production requires APP_ENV=production, APP_DEBUG=false, HTTPS and secure cookies, restrictive database access, EU hosting, EU email-processing evidence and authenticated sender identity. Vendor choice and deployment are not represented as already complete. Backups, monitoring, privacy retention and production hardening are launch work.

README documents install/migrate/build/serve and tests. Production uses document root `public/`; never serve the repository root. Tests use a separate PostgreSQL database, while migrations initially touch framework tables only. Lockfiles are committed; .env, vendor, node_modules, compiled assets, credentials and local test evidence containing secrets are ignored. Runtime/setup changes require corresponding documentation and verification.
