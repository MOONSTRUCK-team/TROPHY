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
requirements-completed: [FOUND-04]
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
    status: deferred
    human_judgment: true
    rationale: User deferred all live email on 2026-10-09; no provider/DNS/inbox verification or external send performed. Not required by revised FOUND-04.
metrics: {tasks_completed: 2, tasks_total: 2, tasks_deferred: 1, task_commits: 4}
duration: 12min
completed: 2026-10-09
status: complete
acceptance_revision: User scope override 2026-10-09, quick task 261009-e3w
deferred_tasks: [01-03-03]
live_sender_verified: false
---

# Local email infrastructure — complete under revised scope

**Console probes persist in PostgreSQL and reach local SMTP through a real worker. The user deferred live email on 2026-10-09; this plan and revised FOUND-04 are complete against local acceptance. Live verification was not performed; Phase 1 verification remains.**

## Accomplishments

- Explicit recipient/authorization command; database queue foundation-probes; separate loopback capture transport; local .test restrictions; live TLS requirement.
- smtp-server 3.19.17 pinned as a development-only tool, no Docker assumption, sink never relays and writes private ignored MIME.
- Opt-in local/testing scheduler with independent production guard; default disabled. Operations docs cover worker/cron/retry/reload and EU sender/DNS setup.

## Task Commits

| Task | RED test commit | Implementation commit |
|---|---|---|
| 01-03-01 console/queue/capture | 853ef21 | 0d423d0 |
| 01-03-02 scheduler/operations | 49b1051 | 55ed70f |
| 01-03-03 live sender verification | Deferred by user 2026-10-09 | Not performed |

## Verification

- Tests initially failed on missing commands/mailable/schedule; implementation passed.
- FoundationMailTest: 8 tests, 42 assertions passed. Includes invalid/missing/unapproved recipients, reserved .test policy, persisted jobs, English mailable and configurable actual sender headers via in-memory transport, absent public mail route, production capture guard, disabled/production scheduled probes and local/testing event restrictions.
- Direct probe: one persisted development PostgreSQL job; queue:work database --queue=foundation-probes --once delivered it; remaining jobs zero. Decoded MIME From TROPHY <probe@trophy.test>, To probe@example.test, subject TROPHY delivery check and expected English body.
- Opt-in schedule:run executed scheduled command; real worker delivered second MIME to scheduled@example.test. Exactly two captured messages decoded and checked.
- Full application suite: 19 tests, 90 assertions passed. Frontend build and git diff --check passed.
- Private .env and captured MIME ignored; safe evidence recorded in docs/email-operations.md. Local capture is not live inbox evidence.

## Deviations and Issues

Added scripts/smtp-capture.cjs and pinned npm development dependency/package scripts outside declared mail file list because a runnable pinned local capture tool was required and Docker absent. No production dependency or provider API/SDK added. Mail transport options include require_tls; Symfony transport implementation inspected to confirm enforcement.

## Scope Revision and Deferred Setup

The original summary halted at live sender setup. User decision on 2026-10-09 supersedes that acceptance: local queue/scheduler/capture is sufficient for FOUND-04; all live email and request timers are deferred. No provider/DNS/inbox evidence is claimed. See 01-USER-SETUP.md and docs/communication-scope.md for conditional future setup and replacement account/onboarding/request contracts. Original local implementation commits and test/capture evidence above are unchanged.

## Resume Instructions

Do not rerun tasks 1–2 or seek live credentials. Resume `$gsd-execute-phase 1` for the remaining phase-level review/validation/security/UI/goal-verification hooks as applicable, and complete the phase only after those pass. This quick task does not run phase.complete or certify the entire phase.

## Self-Check: PASSED

Local infrastructure key files, commits, test/build and real SMTP evidence verified. Plan and revised FOUND-04 are complete under the 2026-10-09 scope change. Live sender verification remains deferred; full phase verification is not claimed.

## Phase Verification Refresh — 2026-10-09

Dependencies restored from locks. Code review fixed composite mailer lists in f9a27f9, with an offline regression reproducing the original TypeError and then passing. Full suite: 20 tests/94 assertions; build/platform/Pint checks passed. Fresh console and opt-in schedule probes each persisted one PostgreSQL job and delivered through a real worker to loopback capture; exactly two new reserved-recipient MIME files validated; final foundation-probes queue count zero. No external send or live sender/provider/DNS evidence. Phase-level verdict is recorded separately in 01-VERIFICATION.md.
