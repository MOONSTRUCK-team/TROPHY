---
phase: 04-mentor-discovery-and-mentorship-requests
plan: "05"
subsystem: privacy
tags: [accepted-contacts, authorization, fresh-profile-projection]
requires:
  - phase: 04-04
    provides: Authorized request projection and canonical participant locks
provides:
  - Accepted-only current counterpart contact card for both participant roles
  - Shared locked-context contact projection suitable for queued SMTP guards
affects: [request-mail, request-concurrency]
actuals: {tasks: 1, commits: 2}
tech-stack:
  added: []
  patterns: [Separate contact entitlement from message audience, Current contacts without snapshots]
key-files:
  created:
    - app/Services/MentorshipRequests/AcceptedContactCard.php
    - resources/views/components/accepted-contact-card.blade.php
  modified: [app/Services/MentorshipRequests/MentorshipRequestProjection.php, resources/views/mentorship-requests/show.blade.php, resources/views/mentorship-requests/incoming.blade.php, tests/Feature/MentorshipPrivacyTest.php]
key-decisions:
  - Required profile email fails closed; optional missing phone is omitted; login email is never substituted.
  - Contact projection can be reused under the same locked context by SMTP without a browser session.
requirements-completed: [REQ-05, REQ-08]
coverage:
  - id: D1
    description: Current accepted participant-only contact cards, both-active-account guard and administrator exclusion
    verification: [{kind: integration, ref: tests/Feature/MentorshipPrivacyTest.php, status: pass}]
    human_judgment: false
status: complete
completed: 2026-10-21
---
# Phase 04 Plan 05 — Accepted participant contacts

**Both active accepted participants see current counterpart profile contacts, while message audiences and public eligibility remain separate.**

## Accomplishments

- Shared AcceptedContactCard checks accepted status, immutable participant/profile bindings, current roles, both active accounts and valid required profile email under the canonical lock order.
- Contact values are read fresh, with no acceptance-time snapshot or login-email fallback. Missing optional phone renders cleanly; missing required email suppresses the whole card.
- Requester details and mentor incoming modal show the same role-labelled contact component. Nonaccepted states, nonparticipants and administrators receive no contacts.
- Later mentor hiding, consent withdrawal or not-accepting availability does not revoke an otherwise active accepted relationship. Account inactivity/suspension removes contact access immediately.

## Task Commits

RED b76692f; GREEN is the feat(04-05) contact-entitlement commit immediately preceding this summary.

## Verification

- All 20 request/privacy tests / 223 assertions passed, including current-contact edits, missing optional phone, all nonaccepted states, missing required email, inactive/suspended counterpart, administrator separation and unchanged publication-independent entitlement.
- RED target performed real submission, acceptance and authorized detail load, then failed on absent accepted email; RED_EVIDENCE_OK and semantic inspection preceded GREEN. Raw local evidence: .planning/tmp/tdd/04-05-01-red.{json,xml}.
- Pint and diff checks passed. No full-suite repeat; process races remain Plan 08.

## Deviations from Plan

Added one shared view component so details and incoming dialog render identical contact boundaries. No dependencies installed.

## Issues Encountered

None.

## Next Phase Readiness

The fromLockedContext API is available for accepted-contact SMTP delivery under fresh user/profile/request locks. Request mail, timers, process races, browser acceptance and final regression remain Plans 06–09.

## Self-Check: PASSED

Created service/component exist, RED/GREEN commits are reachable and all focused behavior checks pass.
