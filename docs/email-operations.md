# Email operations

Phase 2.1 implements registration confirmation/resend and self-service password recovery. Authorized Mailgun US sandbox verification and recovery both passed inbox receipt and link redemption on 2026-10-12; see `.planning/phases/02.1-email-infrastructure-and-account-email-workflows/02.1-LIVE-DELIVERY.md`. Local captures, fakes and SMTP acceptance alone do not establish inbox delivery or production sender readiness.

## Development

Start persistent PostgreSQL separately: `brew services start postgresql@17`. Configure private `.env` for trophy on port 5432 (or your actual service). `composer dev` starts the application, asset server, logs and account-mail/default queue listener; it does not start/create/reset PostgreSQL. Use PHP 8.4 and Node 22 on PATH.

APP_URL must match the actual application URL, normally http://127.0.0.1:8000. After SMTP/URL changes run `php artisan config:clear`, `php artisan queue:restart` and restart `composer dev` so its listener and child workers load the configuration.

For local capture set MAIL_MAILER=capture in private development configuration, run `npm run mail:capture`, then register reserved .test addresses. The sink binds 127.0.0.1:2525, rejects non-.test recipients, never relays and writes private ignored MIME files to storage/app/private/mail-capture. Delete credential-bearing captures after checking them. Do not expose screenshots containing reset URLs.

Standalone worker:

```sh
php artisan queue:work database --queue=account-mail,default --sleep=3 --tries=3 --timeout=60
```

Jobs retry at most three times with 10/30-second backoff. Timeout is less than database retry_after (90 seconds). Account credentials are encrypted in queue/failed payloads; attempts retain ownership, recipient/version and queued/submitted/failed/cancelled metadata only. Submitted means transport acceptance. SMTP is at-least-once if a crash follows acceptance before the status commit. Duplicate messages reuse the same single-use credential. Verified, inactive, changed-address/version or replaced recovery messages are skipped when obsolete. Log/array/failover-to-log are rejected for credential delivery. Registration persists if dispatch fails; confirmation offers retry. Anonymous recovery always gives uniform retry/support guidance, with no public job lookup.

Inspect `php artisan queue:failed` privately; exceptions are sanitized. Fix configuration or outage, then request fresh confirmation/recovery. Retry an individual still-valid job only deliberately; never replay all historical notifications. Monitor queue age and failed attempts. Foundation probes stay on foundation-probes and are drained only explicitly; opt-in local scheduling remains diagnostic.

## Mailgun sandbox

Follow the phase USER-SETUP checklist. Select the sandbox domain, confirm its actual region and use its SMTP credentials (not an API key). Authorize the designated test inbox in the dashboard; the recipient must accept the invitation. Configure these only in private .env:

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=smtp.eu.mailgun.org
MAIL_PORT=587
MAIL_REQUIRE_TLS=true
MAIL_USERNAME=YOUR_DOMAIN_SMTP_LOGIN
MAIL_PASSWORD=YOUR_PRIVATE_SMTP_PASSWORD
MAIL_FROM_ADDRESS=postmaster@YOUR_SANDBOX_DOMAIN
MAIL_FROM_NAME=TROPHY
APP_URL=http://127.0.0.1:8000
```

Use smtp.mailgun.org for an actual US-domain sandbox or smtp.eu.mailgun.org for an EU domain. Port 587 uses STARTTLS with TLS required; implicit TLS uses MAIL_SCHEME=smtps and port 465. Certificate verification stays enabled. Remove conflicting MAIL_URL overrides. Never paste secrets into chat, CLI arguments, Git or planning docs. Test only synthetic accounts and the explicitly designated authorized inbox. Region selection follows the real domain, never an assumed sandbox default.

Live acceptance requires both verification and recovery: queued application jobs, server acceptance, recipient inbox confirmation and successful link redemption. Only safe timestamps, attempt IDs/status and optional provider message IDs belong in evidence. Full token URLs and passwords do not.

## Production obligations

Client/operator must configure a verified production domain and actual provider-specific SPF/DKIM/DMARC, unrestricted recipient sending, real support contact, supervised worker and scheduler, monitoring and log redaction. Confirm original EU-processing requirement through actual regional configuration, contracts and subprocessors; a hostname or US sandbox test does not prove compliance. Phase 6 owns deployment evidence. Sandbox delivery does not verify the TROPHY production domain.

Phase 3 owns mentor invitation/activation/decision/admin emails. Phase 4 owns request/decision/accepted-contact emails, the 7-day reminder and 14-day unanswered expiry. Do not replay historical notifications automatically.

## Automated acceptance

Tests use PostgreSQL trophy_testing and local capture only. Browser acceptance uses a separate server with APP_ENV=testing, DB_DATABASE=trophy_testing, SESSION_DRIVER=database, APP_URL=http://127.0.0.1:8002 and MAIL_MAILER=capture. Create a private fixture with `php tests/Support/browser-fixture.php create /private/tmp/trophy-phase2-browser.json`. Set TROPHY_BROWSER_URL and TROPHY_BROWSER_FIXTURE; PLAYWRIGHT_MODULE/CHROMIUM_PATH select the installed runner. Run both tests/Browser/phase-email-acceptance.cjs and phase-two-acceptance.cjs, then cleanup the fixture. The email script starts its own local SMTP capture and invokes isolated database workers. Never run migrations/tests against trophy for this purpose.
