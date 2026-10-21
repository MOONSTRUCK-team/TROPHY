---
phase: 04-mentor-discovery-and-mentorship-requests
plan: "04"
subsystem: requests
tags: [native-dialog, authorization, privacy, terminal-transitions]
requires:
  - phase: 04-03
    provides: Request schema, admission, history and ordered lock context
provides:
  - Incoming-request modal and current receiving-mentor decisions
  - Participant/active-administrator message projection without requester contacts
affects: [accepted-contacts, request-mail, request-timers]
actuals: {tasks: 2, commits: 4}
tech-stack:
  added: []
  patterns: [Audience authorization after user locks before profile hydration, Pending-to-terminal single winner]
key-files:
  created:
    - app/Services/MentorshipRequests/DecideMentorshipRequest.php
    - app/Services/MentorshipRequests/MentorshipRequestProjection.php
    - resources/views/mentorship-requests/incoming.blade.php
    - tests/Feature/MentorshipPrivacyTest.php
  modified: [app/Services/MentorshipRequests/MentorshipRequestContext.php, app/Http/Controllers/MentorshipRequestController.php, resources/views/mentorship-requests/show.blade.php, resources/views/account/mentor-profile.blade.php, routes/web.php]
key-decisions:
  - Optional decline explanation is bounded to 1000 characters and shown only on private platform details.
  - Active administrator message entitlement does not grant participant action/contact entitlement.
requirements-completed: [REQ-03, REQ-04, REQ-06, REQ-08]
coverage:
  - id: D1
    description: Incoming modal, receiving-mentor accept/decline, optional escaped note and exact-expiry single winner
    verification: [{kind: integration, ref: tests/Feature/MentorshipPrivacyTest.php, status: pass}]
    human_judgment: false
  - id: D2
    description: Participant/admin message access and noncontact profile projection before hydration
    verification: [{kind: integration, ref: tests/Feature/MentorshipPrivacyTest.php, status: pass}]
    human_judgment: false
status: complete
completed: 2026-10-21
---
# Phase 04 Plan 04 — Mentor decisions and message audiences

**Receiving mentors review one request in a private modal, while fresh participant/admin authorization guards every message/profile read.**

## Accomplishments

- Mentor account links to a newest-first incoming list. Only the selected authorized request is hydrated into its named native dialog, with focus containment, Escape/close, focus return, CSRF forms and validation feedback.
- Accept/decline uses participant/profile/request locks and current receiving-mentor identity/credentials. Exact expiry wins. Repeated/competing terminal actions return the current state without overwriting actor/time or note.
- Decline permits no note or one escaped optional short note; requesters can read it privately.
- Projection loads only binding metadata initially. After all users lock in ascending ID order, an authorization callback rejects wrong, revoked or stale viewers before either private profile or message is loaded. Authorized output is an explicit noncontact array. Active administrators can read messages but cannot decide/cancel as a participant.

## Task Commits

- Task 1 RED 168586a; GREEN 91e50d7.
- Task 2 RED 03f869f; GREEN is the pre-hydration-authorization feat(04-04) commit immediately preceding this summary.

## Verification

- Task 1: 14 combined request/privacy tests / 135 assertions passed.
- Task 2: 17 combined tests / 174 assertions passed, including SQL observation that unauthorized readers do not load private profile/message rows.
- Both task RED targets executed real existing routes/fixtures and failed on intended navigation/audience assertions; RED_EVIDENCE_OK plus semantic assessment preceded GREEN. Records: .planning/tmp/tdd/04-04-0{1,2}-red.{json,xml}.
- Pint and diff checks passed; no full regression/browser repeat.

## Deviations from Plan

Added a before-profile authorization callback to the shared context helper to enforce the specified boundary under fresh user locks, rather than checking only after profile hydration. No package changes.

## Issues Encountered

None.

## Next Phase Readiness

Accepted-only contacts and request mail can reuse the locked participant context and immutable request state. Contact and email delivery are not implemented by this plan.

## Self-Check: PASSED

Created files exist, four scoped test/implementation commits are reachable, and the focused suites pass.
