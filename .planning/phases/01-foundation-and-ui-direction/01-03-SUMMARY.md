---
phase: 01-foundation-and-ui-direction
plan: "03"
subsystem: infra
tags: [smtp, queues, scheduler, postgresql]
requires: [{phase: "01-01", provides: Laravel and database queues}]
provides: [Console-only persisted email probe, local SMTP capture, production-safe scheduler boundaries]
affects: [transactional notifications, production operations]
tech-stack: {added: [smtp-server 3.19.17 development-only], patterns: [explicit recipient authorization, isolated probe queue]}
key-files:
  created: [app/Mail/FoundationProbeMail.php, app/Console/Commands/SendFoundationMail.php, docs/email-operations.md, scripts/smtp-capture.cjs]
  modified: [config/mail.php, routes/console.php, .env.example]
key-decisions: [Local capture uses reserved .test recipients and loopback SMTP only, TLS required for live SMTP]
patterns-established: [Database queue foundation-probes isolated from application notification jobs]
requirements-completed: []
coverage:
  - id: D1
    description: Persisted console probe delivered by real worker to local capture
    verification: [{kind: integration, ref: FoundationMailTest and real database worker plus decoded MIME, status: pass}]
    human_judgment: false
  - id: D2
    description: Local scheduler delivers capture probe and production schedule is inert
    verification: [{kind: integration, ref: FoundationMailTest and schedule:run plus captured second MIME, status: pass}]
    human_judgment: false
  - id: D3
    description: Live EU provider and authenticated TROPHY sender delivery
    requirement: FOUND-04
    verification: []
    human_judgment: true
    rationale: Provider credentials/domain DNS and authorized recipient have not been supplied; no external send performed.
metrics: {tasks_completed: 2, tasks_total: 3, task_commits: 4}
duration: 12min
completed: null
status: halted
checkpoint: {type: human-action, task: 01-03-03, reason: Live EU provider and TROPHY sending domain setup required}
---

# Local email infrastructure — live sender pending

**Console probes persist in PostgreSQL and reach local SMTP through a real worker; live provider verification is pending.**

## Accomplishments

- Explicit recipient/authorization command; database queue foundation-probes; separate loopback capture transport; local .test restrictions; live TLS requirement.
- smtp-server 3.19.17 pinned as a development-only tool, no Docker assumption, sink never relays and writes private ignored MIME.
- Opt-in local/testing scheduler with independent production guard; default disabled. Operations docs cover worker/cron/retry/reload and EU sender/DNS setup.

## Task Commits

| Task | RED test commit | Implementation commit |
|---|---|---|
| 01-03-01 console/queue/capture | 853ef21 | 0d423d0 |
| 01-03-02 scheduler/operations | 49b1051 | 55ed70f |
| 01-03-03 live sender checkpoint | Pending | Pending |

## Verification

- Tests initially failed on missing commands/mailable/schedule; implementation passed.
- FoundationMailTest: 8 tests, 42 assertions passed. Includes invalid/missing/unapproved recipients, reserved .test policy, persisted jobs, English mailable and configurable actual sender headers via in-memory transport, absent public mail route, production capture guard, disabled/production scheduled probes and local/testing event restrictions.
- Direct probe: one persisted development PostgreSQL job; queue:work database --queue=foundation-probes --once delivered it; remaining jobs zero. Decoded MIME From TROPHY <probe@trophy.test>, To probe@example.test, subject TROPHY delivery check and expected English body.
- Opt-in schedule:run executed scheduled command; real worker delivered second MIME to scheduled@example.test. Exactly two captured messages decoded and checked.
- Full application suite: 19 tests, 90 assertions passed. Frontend build and git diff --check passed.
- Private .env and captured MIME ignored; safe evidence recorded in docs/email-operations.md. Local capture is not live inbox evidence.

## Deviations and Issues

Added scripts/smtp-capture.cjs and pinned npm development dependency/package scripts outside declared mail file list because a runnable pinned local capture tool was required and Docker absent. No production dependency or provider API/SDK added. Mail transport options include require_tls; Symfony transport implementation inspected to confirm enforcement.

## User Setup Required

See 01-USER-SETUP.md. Missing EU provider selection/settings, TROPHY sender domain owner/DNS authentication, privately configured SMTP credentials, designated recipient and authorization for an external test send.

## Resume Instructions

Do not rerun tasks 1–2. Verify commits and local infrastructure; resume task 01-03-03 after setup is supplied. Execute authorized live probe/worker, obtain recipient/authentication evidence, then change status to complete and mark FOUND-04. Until then phase verification/completion hooks and phase.complete are not run.

## Self-Check: PASSED

Local infrastructure key files, commits, test/build and real SMTP evidence verified. This is a halted checkpoint summary, **not** plan/FOUND-04 completion.
