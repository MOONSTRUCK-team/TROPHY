---
phase: 04-mentor-discovery-and-mentorship-requests
plan: "06"
status: complete
subsystem: mail
tags: [postgresql, encrypted-queue, smtp]
requires: [{phase: "04-05", provides: current accepted contact projection}]
provides: [atomic request mail reservations, encrypted fresh-state delivery, bounded enqueue recovery]
affects: [04-07, 04-08]
tech-stack: {added: [], patterns: [ordered locks through SMTP, queue insert savepoint]}
key-files:
  created: [app/Services/MentorshipRequests/MentorshipRequestMailDelivery.php, app/Jobs/SendMentorshipRequestMail.php, app/Models/MentorshipRequestMailAttempt.php, app/Console/Commands/RecoverMentorshipRequestMailAttempts.php, tests/Feature/MentorshipMailTest.php]
  modified: [app/Services/MentorshipRequests/CreateMentorshipRequest.php, app/Services/MentorshipRequests/DecideMentorshipRequest.php, docs/email-operations.md]
key-decisions: [Queue insertion uses a savepoint so real PostgreSQL enqueue errors cannot abort failure accounting, Accepted mail reads current profile contacts while decline outcomes require the current active requester]
requirements-completed: [REQ-05, MAIL-03, MAIL-04]
actuals: {tokens: 8711, tasks: 2, commits: 4}
plan_head_before: 57d5e43
plan_head_after: 891156a7f77c03e2454eebcf5fa8faf4e6b007eb
coverage:
  - id: request-mail
    description: Atomic encrypted new-request notification with full escaped original message
    verification: [{kind: integration, ref: "tests/Feature/MentorshipMailTest.php", status: pass}]
    human_judgment: false
  - id: outcomes-recovery
    description: Current accepted contacts, private decline note, finite original-attempt recovery
    verification: [{kind: integration, ref: "tests/Feature/MentorshipMailTest.php", status: pass}]
    human_judgment: false
duration: 14min
completed: 2026-10-21
---

# Phase 04 Plan 06: Request notification delivery Summary

Requests and decisions reserve unique recipient events; encrypted jobs freshly authorize content and bounded recovery preserves the original event identity.

## Accomplishments

- Added constrained attempt schema, reference-only encrypted jobs, typed escaped content and truthful queued/submitted/failed/cancelled transport states.
- New-request mail includes the full original message. Decline excludes its platform-only note. Accepted mail separately loads both participants' current counterpart profile contacts.
- Recovery checks due enqueue failures with a persisted three-attempt budget and cancels stale recipients without replacement rows.

## Verification

- Latest focused mail suite: **7 tests / 53 assertions passed**; no skipped/incomplete tests.
- Additive local migration and migration status passed; recovery command discovered.
- Real SQL queue-insert constraint failure rolls back only the nested savepoint; request and failed original attempt persist, then command recovery submits that same event.
- Both RED reports passed `tdd-red-evidence` with `RED_EVIDENCE_OK`: missing initial event and missing two accepted recipient events failed their intended assertions after successful fixtures. Commits: c18bc0c → b504ed1; 6435b7f → 891156a.
- Pint formatted changed PHP. Real local SMTP remains owned by 04-08; no external transport was exercised.

## Deviations from Plan

- [Rule 2 - Privacy] Unexpected request insert/decision QueryExceptions are sanitized without chained bindings, to prevent original message or decline note leaking into general logs. Fault-injection evidence follows integration coverage.
- [Rule 1 - Bug] Used a nested queue-insert savepoint; catching a PostgreSQL insert failure inside its aborted transaction cannot otherwise persist failed-attempt state.

## Limitations

SMTP is at-least-once: acceptance before database commit can replay after a crash. Submitted never claims inbox delivery. No package installed and no external email sent.

## Self-Check: PASSED

Created files exist; all four listed task commits are ancestors of HEAD. Ready for 04-07 exact timing lifecycle.
