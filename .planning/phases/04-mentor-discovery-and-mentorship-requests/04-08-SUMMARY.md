---
phase: 04-mentor-discovery-and-mentorship-requests
plan: "08"
status: complete
subsystem: testing
tags: [postgresql-races, smtp-capture, privacy]
requires: [{phase: "04-07", provides: complete request state and notification lifecycle}]
provides: [bounded PostgreSQL transition races, composed privacy journey, real queue and local SMTP proof]
affects: [04-09]
tech-stack: {added: [], patterns: [committed owned process fixtures, exception-class-only worker output, reserved local SMTP recipients]}
key-files:
  created: [tests/Support/mentorship-race-worker.php, tests/Feature/MentorshipConcurrencyTest.php, tests/Feature/PhaseFourAcceptanceTest.php]
  modified: [tests/Feature/MentorshipMailTest.php]
key-decisions: [Process clocks serialize microseconds losslessly, Real SMTP verifies exact recipient subject and authenticated request link for every submitted event]
requirements-completed: [REQ-02, REQ-03, REQ-05, REQ-06, REQ-07, REQ-08, MAIL-03, MAIL-04]
actuals: {tokens: 7200, tasks: 2, commits: 2}
plan_head_before: a9432fb
plan_head_after: 6a3463cda6f6334370f516efef612c43ae44d760
coverage:
  - id: request-races
    description: Duplicate submissions, conflicting outcomes, overlapping sweeps and duplicate workers have one authoritative result
    verification: [{kind: integration, ref: tests/Feature/MentorshipConcurrencyTest.php, status: pass}]
    human_judgment: false
  - id: composed-privacy
    description: Public discovery through accepted contacts preserves stranger and pending-contact privacy
    verification: [{kind: integration, ref: tests/Feature/PhaseFourAcceptanceTest.php, status: pass}]
    human_judgment: false
  - id: local-smtp
    description: Real account-mail worker submits required notification families and suppresses stale recipients and duplicate jobs
    verification: [{kind: integration, ref: "tests/Feature/MentorshipMailTest.php#test_real_database_worker_submits_all_event_families_to_owned_local_smtp", status: pass}]
    human_judgment: false
duration: 15min
completed: 2026-10-21
---

# Phase 04 Plan 08: Request integration evidence Summary

Real PostgreSQL processes preserve atomic request outcomes, and the real database worker submits every required request email family to an owned loopback SMTP capture.

## Accomplishments

- Race worker refuses non-testing/non-pgsql/non-trophy_testing or DB_URL before bootstrap, verifies the actual connection afterward, requires committed fixtures, and bounds ready barriers, SQL locks/statements and child lifetime.
- Duplicate creates produce one pending row/event and loser validation guidance. Accept versus decline/cancel/expiry yields one terminal outcome and exact recipient-event count. Overlapping day-seven/day-fourteen sweeps and duplicate mail workers remain idempotent. Contact update versus accepted mail shares ordered profile locks.
- Composed server journey checks directory privacy, persisted submission, receiving mentor review, accepted current contacts and stranger denial.
- Real SMTP captures seven content-correct messages across new request, both accepted contacts, decline, reminder and expiry. It verifies escaped full messages only in new-request mail, platform-only notes absent, current profile contacts, exact To/subject/authenticated request URL, original failed-enqueue recovery, duplicate-job suppression and changed/deactivated recipients cancelling.
- Real PostgreSQL insert/update faults prove private message and decline-note sentinels are absent from sanitized reported exceptions and chained bindings.

## Verification

- PostgreSQL races plus composed journey: **5 tests / 434 assertions passed** in the focused run. A subsequent integration set after owned race cleanup passed **14 tests / 594 assertions**.
- Mail suite after real failed-enqueue recovery and stale-recipient expansion: **9 tests / 158 assertions passed**.
- Latest real SMTP refinement (exact recipient/detail-link binding and owned attempt/job cleanup): **1 test / 104 assertions passed**. Scoped Pint passed.
- All runs used fail-on-empty/skipped/incomplete; no external provider email, package/browser installation or complete repository regression occurred.
- Captures are deleted using only random filenames emitted by the owned sink. Race and SMTP attempt/job cleanup is scoped to owned request IDs; test database lifecycle remains guarded by the existing DatabaseMigrations infrastructure.

## Deviations from Plan

- [Rule 1 - Test fixture] Standard ISO serialization dropped persisted microseconds in child-process clocks; lossless UTC strings now preserve exact boundary races.
- [Rule 2 - Privacy] Added genuine SQL fault-injection coverage for the mutation exception sanitization identified during integration review.
- Corrected inaccurate placeholder run-start metadata in the initial 04-06 RED record. Its genuine newly-created JUnit report and intended failing assertion remain unchanged; exact run-start was not captured for that initial report. The 04-07 RED record captures actual start/report timestamps.
- Both tasks add evidence to already implemented behavior and are test-only; no production behavior was added in 04-08, so no artificial RED failure was manufactured.

## Evidence limits and next step

SMTP acceptance is submission, not inbox delivery; a crash between SMTP and committed state can replay. The focused browser tracer and human comprehension/keyboard/narrow-screen judgment remain 04-09. Its explicit human-check gates final docs/regression: do not execute task 04-09-02 before feedback. No phase-complete claim is made here.

## Self-Check: PASSED

All three created artifacts exist; ecfc7a7 and 6a3463c are ancestors of HEAD. Ready for 04-09 browser tracer only.
