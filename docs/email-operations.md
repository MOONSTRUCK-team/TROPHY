# Email operations

All system email variants use the shared `mail-layout` and `mail-action` components,
with English copy and the same TROPHY signature. Contact details come from
`config/contact.php`, shared with the public contact section. The signature includes
Zorica Bogdanović, the faculty address/telephone/email, the configured `APP_URL`,
and an inline PNG export of the existing TROPHY logo. The logo is embedded in the
message rather than loaded from a remote tracking URL. Verification, password reset,
and delivery-check emails also retain a plain-text alternative with the same contact
signature and intact credential URLs. Existing subjects, expiry periods, recipients,
queue behaviour, and consent requirements remain unchanged. `SystemMailPresentationTest`
renders all 16 variants through an offline mail transport and checks the signature,
inline attachment, website link, and credential URL handling.

Phase 2.1 implements registration confirmation/resend and self-service password recovery. Phase 3 adds mentor invitation/activation, approval/rejection/change-request and administrator pending-review email. Authorized Mailgun US sandbox account verification and recovery both passed inbox receipt and link redemption on 2026-10-12; see `.planning/phases/02.1-email-infrastructure-and-account-email-workflows/02.1-LIVE-DELIVERY.md`. That account-only evidence is not a Phase 3 external inbox claim. Local captures, fakes and SMTP acceptance alone do not establish inbox delivery or production sender readiness.

## Development

Start persistent PostgreSQL separately: `brew services start postgresql@18`. Configure private `.env` for trophy on port 5432 (or your actual service). `composer dev` starts the application, asset server, logs and account-mail/default queue listener; it does not start/create/reset PostgreSQL. Use PHP 8.5 and Node 22 on PATH.

APP_URL must match the actual application URL, normally http://127.0.0.1:8000. After SMTP/URL changes run `php artisan config:clear`, `php artisan queue:restart` and restart `composer dev` so its listener and child workers load the configuration.

For local capture set MAIL_MAILER=capture in private development configuration, run `npm run mail:capture`, then register reserved .test addresses. The sink binds 127.0.0.1:2525, rejects non-.test recipients, never relays and writes private ignored MIME files to storage/app/private/mail-capture. Delete credential-bearing captures after checking them. Do not expose screenshots containing reset URLs.

Standalone worker:

```sh
php artisan queue:work database --queue=account-mail,default --sleep=3 --tries=3 --timeout=60
```

Jobs retry at most three times with 10/30-second backoff. Timeout is less than database retry_after (90 seconds). Account credentials are encrypted in queue/failed payloads; attempts retain ownership, recipient/version and queued/submitted/failed/cancelled metadata only. Submitted means transport acceptance. SMTP is at-least-once if a crash follows acceptance before the status commit. Duplicate messages reuse the same single-use credential. Verified, inactive, changed-address/version or replaced recovery messages are skipped when obsolete. Log/array/failover-to-log are rejected for credential delivery. Registration persists if dispatch fails; confirmation offers retry. Anonymous recovery always gives uniform retry/support guidance, with no public job lookup.

Inspect `php artisan queue:failed` privately; exceptions are sanitized. Fix configuration or outage, then request fresh confirmation/recovery. Retry an individual still-valid job only deliberately; never replay all historical notifications. Monitor queue age and failed attempts. Foundation probes stay on foundation-probes and are drained only explicitly; opt-in local scheduling remains diagnostic.

## Mentor mail and credentials (Phase 3)

The same `account-mail,default` worker processes dedicated `SendMentorMail` jobs through the configured delivery transport. Typed mentor attempts cover six events: invitation, activation, pending review, approval, rejection and changes requested. Saved profile/decision/credential state and attempt metadata commit before dispatch; queue failure records a failed attempt without undoing saved progress. Mentor jobs are encrypted, including credential-bearing queue and failed-job payloads; attempts store subject/recipient, audit reference, account credential version, review cycle or credential generation, not raw tokens. Each mentor job has three attempts, 10/30-second backoff and a 30-second timeout, below the database's 90-second retry_after. The standalone worker above supports these jobs; no separate mentor queue is needed.

Invitation and activation email carries a fixed-email, single-use 14-day credential. Explicit resend/regeneration creates a new generation and hash, invalidates all previous links and cancels obsolete queued attempts. Use the newest message. Cancellation blocks unused redemption; it does not delete an existing account/profile. Completed credentials are history, not a password-reset mechanism. A new invited recipient creates a password and accepts privacy terms; an existing active mentor signs in and accepts with the exact-email account, preserving the password. Admin-created activation sets the password and privacy acceptance, followed by checking/completing profile data and choosing public-display consent. Sending mail, administrator approval and activation do not grant public-display consent.

Credential lifecycle (open/accepted/activated/expired/cancelled), account activity, profile approval, public consent, administrator hiding and mail transport remain separate. Operator status meanings:

| Transport status | Meaning and next action |
|---|---|
| queued | Attempt awaits processing; it proves neither SMTP acceptance nor receipt. Monitor queue age and worker health. |
| submitted | Accepted by the configured mail transport, with submitted_at recorded. **Submitted is not inbox delivered or read.** |
| failed | Dispatch failed or the finite retries were exhausted. Saved state remains available. Inspect sanitized failures privately, fix configuration/outage and use the explicit fresh-link action for an unused invitation/activation. |
| cancelled | Attempt became obsolete or ineligible and was skipped, for example after redemption, cancellation, regeneration, account/credential changes or a superseding decision. It does not mean the mentor account was cancelled. |

Event/recipient uniqueness and locked delivery checks suppress persisted duplicate jobs and obsolete generations/cycles. A crash after SMTP acceptance but before the status commit can still cause a repeated email; credential redemption remains single-use. Do not bulk replay historical mentor messages or infer delivery from lifecycle completion. Current account/admin status remains the durable private notification if mail fails. Pending-review mail sends administrators to the private latest-profile review. Review-outcome mail uses the recorded decision; changes requested includes the escaped mentor-facing explanation. Internal notes/private contact fields are excluded. Administrator hiding shows its explanation in the account and has no separate email event.

Keep invitation/activation tokens, their full URLs and private captures out of Git, chat, screenshots, tickets and general logs. Redact the `token` query on `/mentor-invitations/{id}` and `/mentor-activations/{id}` in proxy/access logs; disable request-body/URL diagnostics on those routes. Credential pages use no-store/no-referrer, hide unusable forms and never repopulate passwords or tokens after invalid input. Do not publish raw worker/provider diagnostics. Local capture remains loopback-only and reserved `.test`; use private configuration rather than live recipients for automated checks.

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

Phase 3 implements mentor invitation/activation/decision/admin emails. Phase 4 owns directory/search/requests, request/decision/accepted-contact emails, the 7-day reminder and 14-day unanswered expiry. Phase 5 retains general moderation/opportunities; Phase 6 retains production domain/DNS/EU-processing evidence. Do not replay historical notifications automatically.

## Automated acceptance

Delivery acceptance tests use PostgreSQL trophy_testing and local capture only. Phase 2 browser acceptance uses a separate server with APP_ENV=testing, DB_DATABASE=trophy_testing, SESSION_DRIVER=database, APP_URL=http://127.0.0.1:8002 and MAIL_MAILER=capture. Create a private fixture with `php tests/Support/browser-fixture.php create /private/tmp/trophy-phase2-browser.json`. Set TROPHY_BROWSER_URL and TROPHY_BROWSER_FIXTURE; PLAYWRIGHT_MODULE/CHROMIUM_PATH select the installed runner. Run both tests/Browser/phase-email-acceptance.cjs and phase-two-acceptance.cjs, then cleanup the fixture. The email script starts its own local SMTP capture and invokes isolated database workers. Never run migrations/tests against trophy for this purpose.

Recorded Phase 3 evidence is in `.planning/phases/03-mentor-onboarding-and-consent/03-10-SUMMARY.md` and `03-11-SUMMARY.md`: real database `account-mail` workers submitted all six mentor event types to an owned local SMTP sink; duplicate/obsolete jobs produced no additional captures. The full server suite passed 245 tests/4498 assertions and 14 process race scenarios. Guarded browser smoke/full acceptance passed all 41 criteria at 390/768/1280 pixels with zero uncaught JavaScript errors; the shared-feedback follow-up passed 128 tests/2184 assertions. Private screenshot locations remain in the browser summary. No Phase 3 external send or inbox receipt is claimed; end-of-phase human UAT and Phase 6 production evidence remain separate.

For a new isolated mentor browser run, use `node tests/Browser/run-phase-three-acceptance.cjs --smoke` or `node tests/Browser/run-phase-three-acceptance.cjs --full`. The guarded runner resolves installed Playwright/Chromium, owns its test-database fixtures, loopback server and private artifact directory, and cleans only run-owned records/processes. It uses an array mailer without a mail worker; the separate server integration suite owns actual local SMTP proof. It does not install tooling or reset development data. Preserve credential-bearing artifacts privately and remove them when no longer needed.
## Request notification operations (Phase 4)

Request notifications use encrypted reference-only jobs on the existing `database` connection and `account-mail` queue. Attempts contain event/recipient references, never original messages or contact bodies. Jobs have three tries, a 30-second timeout and 10/30-second retry backoff. Before submission they require the same explicit delivery-transport allowlist as account/mentor jobs; log, array and aggregate failover transports are rejected without exposing the mailable or marking it submitted. Browser runs may use array configuration because they do not drain request jobs. `queued`, `submitted`, `failed` and `cancelled` describe transport: submitted means SMTP accepted the message, not inbox delivery. A crash after SMTP accepts but before the database commit may submit again; this is at-least-once transport.

If enqueue fails after a request commits, inspect the original attempt and recover with `php artisan mentorship-requests:recover-mail-attempts --attempt=<uuid>`. A bounded batch uses `--limit=1..100`. Recovery also selects committed queued reservations with zero enqueue attempts, covering a process exit before the after-commit callback. The callback and recovery compete under the same locks and atomically create one job/increment. Due enqueue-stage failures below three persisted enqueue attempts remain eligible with 10/30-second backoff. Recovery retains the original event identity, rechecks current state, account activity, credentials and recipient binding, and cancels obsolete work. It never replays submitted/cancelled attempts or submission-stage failures. Exhausted failures remain operator evidence. Keep attempt identifiers and private output in authorized operations tooling.


### Event contents and fresh delivery checks

| Event | Intended recipient/content |
|---|---|
| new_request | Receiving mentor: requester name, support type, full escaped original message, authenticated View request. |
| accepted | Both participants separately: counterpart current profile contact email and optional phone, only while both remain active and the accepted relationship is valid. |
| declined | Active requester: outcome and authenticated details link; no optional platform decline note or original message. |
| reminder | Receiving mentor: requester name, authenticated link, exact expiry; no full message. Pending only, reserved once from day 7 and strictly before expiry. |
| expired | Active requester: expiry outcome and View request leading to expired details, with Explore mentors inside the application. |

Workers recheck current event state, intended destination, credential version and relevant account activity under canonical locks before submission. Accepted contact mail reuses the current-profile contact policy without a login-email fallback. Delayed obsolete new/reminder jobs cancel; recipient login-address/credential changes or participant deactivation cancel stale accepted jobs; counterpart profile-contact edits are read fresh at submission. Decline/expiry can still notify the active requester after mentor deactivation. Original messages/decline explanations are excluded from generic exceptions and unrelated events; no message/contact bodies are stored in attempt rows or queue payloads. Previously submitted mail cannot be retracted.

### Scheduler and bounded catch-up

Run the deployment's Laravel scheduler every minute (`php artisan schedule:run`) or supervise `php artisan schedule:work` locally. The registered command is:

```sh
php artisan trophy:process-mentorship-requests --limit=100
```

Limit must be 1–100; default 100. Each invocation chooses a bounded expiry-first candidate list, then locks/rechecks small individual transactions. Reminder due is creation +7 days; expiry is creation +14 days, UTC with microseconds. At the exact expiry instant, expiry wins over all pending decisions/cancellation. Scheduler delay does not extend validity; HTTP projections and actions reconcile overdue requests too. A late catch-up emits expiry without an obsolete reminder. `withoutOverlapping(5)` reduces overlap; database locks and event uniqueness remain authoritative. Monitor scheduler last success, due backlog, worker age, failed attempts and exhausted enqueue recovery. Repeated bounded invocations drain a larger backlog; this does not promise exact-time delivery or a mentor response.

Phase 4 server acceptance used owned loopback SMTP and real database workers for all five event types, including failed-enqueue recovery, duplicate jobs and changed/deactivated recipients. This proves local transport submission, not an external inbox or production sender/domain readiness. The guarded `tests/Browser/run-phase-four-acceptance.cjs --smoke|--full` runner uses installed tooling, trophy_testing and array mail, privately owns/cleans fixtures and processes, and replaces optional hosted font/avatar requests locally. Its desktop/390px keyboard/layout checks and user screenshot pass are scoped evidence, not full WCAG certification. Run migrations only against the isolated test database before browser fixture setup if prior integration tests removed that schema. Phase 6 retains actual production domain/DNS/EU-processing evidence.
