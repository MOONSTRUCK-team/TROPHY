---
phase: 04-mentor-discovery-and-mentorship-requests
plan: "03"
subsystem: requests
tags: [postgresql, native-dialog, authorization, request-history]
requires:
  - phase: 04-02
    provides: Public profile and eligible-requester continuation
provides:
  - Locked request admission and PostgreSQL pending-pair uniqueness
  - Accessible native submission dialog with persisted in-modal confirmation
  - Owner-scoped request history and exact-expiry-safe cancellation
affects: [mentor-decisions, accepted-contacts, request-mail, request-timers]
actuals: {tasks: 2, commits: 4}
tech-stack:
  added: []
  patterns: [Canonical ordered participant locks, Immutable original message and UTC deadlines, Native modal focus lifecycle]
key-files:
  created:
    - database/migrations/2026_10_20_040001_create_mentorship_requests.php
    - app/Models/MentorshipRequest.php
    - app/Enums/MentorshipRequestStatus.php
    - app/Services/MentorshipRequests/CreateMentorshipRequest.php
    - app/Services/MentorshipRequests/CancelMentorshipRequest.php
    - app/Services/MentorshipRequests/MentorshipRequestContext.php
    - app/Http/Controllers/MentorshipRequestController.php
    - app/Http/Requests/StoreMentorshipRequestRequest.php
    - resources/views/mentorship-requests/index.blade.php
    - resources/views/mentorship-requests/show.blade.php
    - tests/Feature/MentorshipRequestTest.php
    - tests/Support/MentorshipFixtures.php
  modified: [routes/web.php, bootstrap/app.php, resources/views/mentors/show.blade.php, resources/views/account/profile.blade.php, resources/css/app.css]
key-decisions:
  - Original messages are immutable text up to 2000 characters; global trimming excludes message and decline_note.
  - Canonical lock helper supports shared services; logical expiry commits before loser-visible returns.
requirements-completed: [DISC-04, REQ-01, REQ-02, REQ-06, REQ-08]
coverage:
  - id: D1
    description: Fresh admission, one pending pair, UTC deadlines and in-modal success
    verification: [{kind: integration, ref: tests/Feature/MentorshipRequestTest.php, status: pass}]
    human_judgment: false
  - id: D2
    description: Owner-only retained history and idempotent deadline-safe cancellation
    verification: [{kind: integration, ref: tests/Feature/MentorshipRequestTest.php, status: pass}]
    human_judgment: false
status: complete
completed: 2026-10-21
---
# Phase 04 Plan 03 — Request submission and requester history

**Verified complete requesters can submit one pending request, see in-modal confirmation and inspect or cancel retained private history.**

## Accomplishments

- Additive request migration includes immutable participant/support/message/deadline fields, terminal timestamps and named partial pending-pair index. Applied locally once; migration status is current.
- Fresh requester role/activity/verification/completeness/credentials, mentor publication/availability and offered active support are checked under ordered locks. Only the named pending-pair unique violation becomes duplicate feedback after rollback.
- Native dialog provides named title, autofocus, browser focus containment/Escape, focus return, field errors, CSRF and double-submit prevention. Success returns HTTP 200 on the profile with My requests, without an SMTP delivery claim.
- Owner-scoped newest-first history/details escape message text and omit contacts. Cancellation is idempotent; exact deadline persists expiry and does not cancel. A later request preserves terminal history, including overdue replacement reconciliation.

## Task Commits

- Task 1 RED 4ecf8d5; GREEN afac93c.
- Task 2 RED 514b8e3; GREEN is the feat(04-03) private-history commit immediately preceding this summary.

## Verification

- Task 1: 5 targeted tests / 45 assertions passed; additive migration and status checks passed.
- Task 2: all 9 request tests / 81 assertions passed; Pint and diff checks passed.
- Both RED targets used existing profile/account routes and failed on missing dialog/history navigation assertions. Machine RED_EVIDENCE_OK and semantic assessment preceded implementation; records remain in .planning/tmp/tdd/04-03-0{1,2}-red.{json,xml}.
- Full regression/browser verification remains Plan 09; bounded database races remain Plan 08.

## Deviations from Plan

Added one shared lock-context helper and reusable test fixture trait to prevent lock-order drift across later decision, contact and mail services. Added private exception headers and excluded original message from global trimming; account profile gains the necessary My requests navigation. No dependencies installed.

## Issues Encountered

None.

## Next Phase Readiness

Mentor decisions, participant/admin projections, contacts, mail and scheduling build on this schema. Mail and scheduled sweep are not claimed complete by this plan; currently shared expiry seam protects HTTP actions/replacement.

## Self-Check: PASSED

Created files exist, task commits are reachable, additive migration and focused checks pass.
