# Email operations

## Scope restoration — 2026-10-12

The user has restored the initial PDF email and mentorship timer scope. The authoritative decisions are in `.planning/phases/02.1-email-infrastructure-and-account-email-workflows/02.1-CONTEXT.md`; they supersede conflicting 2026-10-09 deferral statements below. Phase 2 remains complete against its historical scope. Phase 2.1 adds Mailgun sandbox setup, registration confirmation/resend and self-service emailed password recovery (60-minute links), retaining audited administrator recovery as a fallback. Users may edit profiles before verification; requests and mentor review submission require verification. Phase 3 restores mentor invitation/activation/approval and administrator emails. Phase 4 restores request/decision/contact emails, 7-day reminders and 14-day automatic request expiry. A verified sending domain and EU-processing evidence remain production requirements. Newly restored behavior is pending implementation, not verified or complete. During Phase 2.1 planning, reconcile detailed requirement descriptions/ownership, roadmap goals/dependencies and operational instructions with this restoration; do not implement older no-email criteria.

## Current scope — live email deferred

User decision 2026-10-09 defers all live email and both mentorship request timers. Phase 1 FOUND-04 and plan 01-03 are complete against the revised local queue/scheduler/capture acceptance; no live sender verification has occurred. Phase-level verification still remains. Account/onboarding/request replacements are specified in `communication-scope.md`. The future live setup section below is reference material, not a current execution instruction or launch gate.

## Local queue and SMTP capture

`smtp-server` 3.19.17 is pinned as a development dependency. `npm ci` installs it; Docker is not needed. Run `npm run mail:capture` in a separate terminal. The sink binds only 127.0.0.1:2525, accepts reserved `.test` recipients and never relays mail. Captures are private ignored `.eml` files in `storage/app/private/mail-capture`.

With development PostgreSQL migrated:

```sh
php artisan trophy:mail-probe --recipient=probe@example.test --authorized
# Inspect jobs in PostgreSQL: one job on foundation-probes.
php artisan queue:work database --queue=foundation-probes --once --tries=1
# Inspect jobs: zero remaining; inspect the new captured MIME file.
php artisan test --compact --filter=FoundationMail
```

The explicit recipient and `--authorized` flag are required; there is no default real inbox or public send endpoint. Without `--live`, probes require local/testing and `.test` recipients and use the dedicated capture mailer, regardless of MAIL_MAILER. Captured From is `TROPHY <probe@trophy.test>`. Live uses the configured TROPHY sender. All probe mail is persisted on the database queue `foundation-probes`, never sent by the command synchronously.

Verified on 2026-10-06: development PostgreSQL contained one persisted probe job before a real `queue:work --once`; after delivery jobs count was zero and the sink stored MIME with From `probe@trophy.test`, To `probe@example.test`, subject `TROPHY delivery check` and the English authorized-delivery body. Mail fakes and local capture do **not** establish live sender authentication or inbox delivery.

## Scheduler and worker operation

Local scheduler demonstration is explicit opt-in: set FOUNDATION_PROBE_SCHEDULE=true and FOUNDATION_PROBE_RECIPIENT=scheduled@example.test temporarily in private local `.env`, or supply them only for the command. Run `php artisan schedule:run`, drain `foundation-probes`, and inspect the second captured MIME. Reset FOUNDATION_PROBE_SCHEDULE=false afterward. The schedule is restricted to local/testing, and its command independently refuses to enqueue in production even if accidentally enabled. Recipient validation and the localhost capture mailer prevent scheduled external sends. `php artisan schedule:list` shows the configured schedule; disabled probes are inert.

In production, configure a process supervisor/systemd worker for `php artisan queue:work database --queue=default --sleep=3 --tries=3 --timeout=60`, with automatic restart and restricted application user. The timeout must stay below queue retry_after (90s initially). Future notification jobs use the default queue; the diagnostic foundation-probes queue is drained only deliberately. On deployment run `php artisan queue:restart` to reload code/config gracefully; supervise worker restart after exit. Inspect `php artisan queue:failed`, diagnose failures, then explicitly `queue:retry JOB_ID`. Do not retry everything blindly or discard failures without investigating.

Cron entry: `* * * * * cd /path/to/app && php artisan schedule:run >> /var/log/trophy-scheduler.log 2>&1`. Review permissions/log rotation and monitor failures. These production instructions do not imply cron/worker deployment is complete. Business reminders at 7 days and request expiry at 14 days are deferred; this phase schedules only the opted-in local capture probe.

## Future live sender setup — deferred by user

Choose an EU-processing transactional email provider and obtain TROPHY-domain owner access. Mailgun EU's recommended SMTP endpoint is `smtp.eu.mailgun.org`; provider remains environment-configurable. [Mailgun regional documentation](https://documentation.mailgun.com/docs/mailgun/api-reference/api-overview) describes its EU region. Confirm regional processing, contract/subprocessors and account configuration with the provider; an endpoint name alone is not compliance evidence.

Configure private `.env` with MAIL_HOST, MAIL_PORT (typically 587 STARTTLS or 465 implicit TLS), MAIL_SCHEME=smtp or smtps as appropriate, MAIL_USERNAME, MAIL_PASSWORD, MAIL_REQUIRE_TLS=true, MAIL_FROM_ADDRESS (verified TROPHY domain) and MAIL_FROM_NAME=TROPHY. Avoid conflicting MAIL_URL overrides. SMTP requires TLS by default; certificate verification remains enabled. Never paste secrets into planning docs, CLI arguments, Git or chat. The domain owner configures provider-specific SPF/DKIM records and appropriate DMARC; never guess DNS values.

After selecting a designated, authorized test recipient and explicitly authorizing the external send:

```sh
php artisan config:clear
php artisan trophy:mail-probe --live --recipient=AUTHORIZED_INBOX --authorized
php artisan queue:work database --queue=foundation-probes --once --tries=1
```

Use an isolated probe queue worker for this test. Record safe provider-region evidence, sending domain DNS verification, delivery result/message ID and recipient confirmation of sender authentication (e.g. DKIM/SPF headers). Local MIME receipt is insufficient. This would provide evidence only for a newly approved future live-email scope. It does not block revised FOUND-04, plan 01-03 or current launch. No external send has been performed.
