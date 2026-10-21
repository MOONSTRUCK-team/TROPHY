---
phase: 04-mentor-discovery-and-mentorship-requests
plan: "07"
status: complete
subsystem: scheduling
tags: [utc, postgresql, request-expiry]
requires: [{phase: "04-06", provides: guarded request mail events}]
provides: [bounded expire-before-remind processor, exact UTC action expiry, short reminder and expired-detail email]
affects: [04-08, 04-09]
tech-stack: {added: [], patterns: [microsecond-preserving SQL bounds, small ordered-lock transactions]}
key-files:
  created: [app/Services/MentorshipRequests/ProcessDueMentorshipRequests.php, app/Console/Commands/ProcessDueMentorshipRequests.php, tests/Feature/MentorshipTimingTest.php]
  modified: [app/Models/MentorshipRequest.php, routes/console.php]
key-decisions: [Persisted UTC instants retain microseconds in candidate queries as well as locked comparisons, The shared expireIfDue seam reserves expiry events in the same HTTP or scheduler transaction]
requirements-completed: [REQ-07, MAIL-04]
actuals: {tokens: 3627, tasks: 2, commits: 3}
plan_head_before: bfd2756
plan_head_after: 8f4a4f9ab536acb6849ecb937a66f9755f6ef40b
coverage:
  - id: exact-timing
    description: Exact day-seven reminder and day-fourteen expiry including lag and terminal actions
    verification: [{kind: integration, ref: tests/Feature/MentorshipTimingTest.php, status: pass}]
    human_judgment: false
  - id: timing-mail
    description: Short reminder and authenticated expired-detail CTA with original-event bounded recovery
    verification: [{kind: integration, ref: tests/Feature/MentorshipTimingTest.php, status: pass}]
    human_judgment: false
duration: 10min
completed: 2026-10-21
---

# Phase 04 Plan 07: Exact request deadlines Summary

Bounded scheduler transactions expire overdue requests before reserving one reminder, with the same deadline rule on HTTP actions and SMTP guards.

## Accomplishments

- `trophy:process-mentorship-requests --limit=1..100` selects expiry candidates first, rechecks fresh ordered locks, and commits each unit independently. Every-minute scheduling has overlap prevention.
- Exact persisted UTC day-seven/day-fourteen boundaries include microseconds. Late catch-up expires directly; duplicate sweeps retain one event.
- Reminder content excludes the original message and labels the exact expiry UTC. Expiry email links to authenticated details, whose secondary Explore mentors path remains available.
- Original reminder/expiry attempts retain enqueue recovery identity and budget, canceling late reminders or changed recipients.

## Verification

- Latest focused suite: **8 tests / 39 assertions passed**, no skipped/incomplete tests; scoped Pint passed.
- Genuine RED exact-day-seven assertion failed expected1/actual0; actual JUnit report/run timestamps captured and classifier returned `RED_EVIDENCE_OK` before 2ed0d68 → 71f52d6.
- Additional privacy/recovery verification committed 8f4a4f9. Includes SQL enqueue failure, recovery on original expiry event, recipient-change cancellation, direct exact-day-fourteen acceptance losing to expiry, and accepted terminal preservation.

## Deviations from Plan

- [Rule 1 - Bug] Default Laravel SQL date binding truncates microseconds; explicit UTC microsecond strings fix candidate selection at the exact persisted instant.
- Event renderers and exhaustive job/recovery event guards were introduced together in 04-06 to keep the typed event match coherent. Task 2 therefore required focused behavioral tests, with no further production change after its existing behavior was confirmed.

## Self-Check: PASSED

All created files exist; 2ed0d68, 71f52d6 and 8f4a4f9 are ancestors of HEAD. Ready for bounded PostgreSQL and real local SMTP integration in 04-08.
