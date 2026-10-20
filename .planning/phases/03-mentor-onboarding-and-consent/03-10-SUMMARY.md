---
phase: 03-mentor-onboarding-and-consent
plan: "10"
status: complete
subsystem: mentor-verification
tags: [postgresql, smtp, queue, concurrency, acceptance]
requires:
  - phase: 03-09
    provides: All three mentor joining paths and publication gates
provides:
  - Integrated three-path acceptance and privacy/provenance evidence
  - Fourteen real process race scenarios
  - Real database-worker local SMTP proof for all six mentor event types
affects: [03-11, 03-12]
tech-stack:
  added: []
  patterns: [Reserved-test owned SMTP captures, Committed bounded multi-process fixtures]
key-files:
  created:
    - tests/Feature/PhaseThreeAcceptanceTest.php
  modified:
    - tests/Feature/MentorConcurrencyTest.php
    - tests/Feature/MentorMailDeliveryTest.php
    - tests/Support/mentor-race-worker.php
requirements-completed: []
actuals:
  tasks: 1
  commits: 1
plan_head_before: bf320b9
completed: 2026-10-20T09:28:07.294912+00:00
---

# Phase 3 Plan 10: Integrated server, race and SMTP acceptance

All three mentor paths compose with review, consent, visibility and attribution; real encrypted queue jobs submit six typed messages to an owned local reserved-test SMTP sink.

## Accomplishments

- Three integrated journeys compose real services/routes for self-registration and changes/rejection/reopen, new invitation and admin-created delayed completion, and existing mentor reuse. Publication/private projection, independent consent/hide and authorizer/performer assertions retain all16 decisions.
- Seven new process modes join the seven existing credential races: Save/decision, competing decisions, withdrawal/Save, hide/renewal, parallel availability writes, duplicate completion and duplicate worker. All require committed `trophy_testing` fixtures, bounded readiness/timeouts and narrow cleanup.
- Real database `account-mail` workers submit pending-review, approval, changes, rejection, invitation and activation messages through existing loopback SMTP capture. Six owned MIME captures prove recipient/subject/escaped body/link and submitted timestamps. Persisted duplicate jobs and obsolete/cancelled generations produce no extra captures. Cleanup removes only filenames emitted by the owned sink; no external send occurred.

## Verification

- Focused integrated acceptance/race/mail: **38 tests,1672 assertions passed**.
- Required full regression: **245 tests,4498 assertions passed**, rejecting empty/skipped/incomplete tests. Prior account, credential, recovery, SMTP and concurrency suites remain green.
- Repository Pint, production `npm run build`, syntax and `git diff --check` passed.
- This is verification-only work, exempt from behavior-adding RED/GREEN staging; no artificial failing assertion or production change was introduced. No migration, package or development reset.

## Boundaries and deviations

The worker helper was necessarily extended beyond the three listed test paths. Parent executed privileged DB/socket/Git checks after typed executor terminal handoff. SMTP submitted means transport acceptance, never inbox delivery. Flagged unclassified edge rows remain explicitly retained for final verification. Shared requirement completion waits for browser-owning plans where applicable.

## Self-Check: PASSED

All four artifacts and test commit exist. Full regression, real PostgreSQL races, actual local SMTP, formatting and build pass. Browser journeys and documentation remain Plans11–12.
