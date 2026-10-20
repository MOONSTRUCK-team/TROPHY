---
phase: 03-mentor-onboarding-and-consent
plan: "05"
status: complete
subsystem: mentor-review
tags: [laravel, filament, queue, privacy, tdd]
requires:
  - phase: 03-04
    provides: Versioned approval and dedicated mentor mail pipeline
provides:
  - Versioned changes, rejection and explicit reopen
  - Independent administrator hide/show overlay
  - Private outcome feedback and deduplicated pending administrator mail
affects: [03-06, 03-07, 03-10, 03-11]
tech-stack:
  added: []
  patterns: [Sorted user locks before profile and attempt locks, Explicit typed mail event matching]
key-files:
  created:
    - app/Services/Mentors/ManageMentorVisibility.php
    - app/Mail/MentorPendingReviewMail.php
    - resources/views/mail/mentor-pending-review.blade.php
  modified:
    - app/Services/Mentors/ReviewMentorProfile.php
    - app/Services/Mentors/SaveMentorProfile.php
    - app/Services/Mentors/MentorMailDelivery.php
    - app/Jobs/SendMentorMail.php
    - app/Filament/Pages/MentorReviews.php
    - resources/views/account/mentor-profile.blade.php
requirements-completed: []
actuals:
  tasks: 1
  commits: 2
plan_head_before: 9b8743e
plan_head_after: d2127c1
completed: 2026-10-20T00:40:10.049334+00:00
---

# Phase 3 Plan 5: Review lifecycle, visibility and private notifications

Administrators can request changes, reject, explicitly reopen, hide and show profiles through fresh authorization and captured-version checks. Mentor-facing explanations remain separate from internal audit notes.

## Accomplishments

- Changes require an explanation. Rejection remains a barrier until explicit reopen; reopen does not approve or publish. The admin page exposes rejected and hidden profiles and confirms destructive decisions inline.
- Hide requires a mentor-facing reason, sends no email, and preserves approval and consent. Show clears only the overlay. Escaped owner feedback persists in the private account page.
- First pending transition targets current active administrators once per cycle. Pending edits do not duplicate attempts. Explicit approval, rejection, changes and pending worker cases recheck accounts, role, recipient, credentials, cycle and current event. Sorted recipient/owner locking preserves lock order.

## Task commits and TDD

- RED `ebaded1`: lifecycle and mail tests. The selected Livewire test ran one test/two assertions and failed because the captured review lacked Request changes. Ignored timestamped JUnit/evidence in `storage/logs/03-05-red*` passed the canonical classifier with RED_EVIDENCE_OK.
- GREEN `d2127c1`: complete services, page actions, owner feedback and explicit typed mail expansion. Additional regression assertions and event-specific fixture counts preserve coverage after pending notifications became active.

## Verification

- Review/mail: **40 tests, 471 assertions passed**.
- Profile/publication regression: **29 tests, 413 assertions passed**.
- Both commands used fail-on-empty/skipped/incomplete flags against local PostgreSQL. Repository Pint, syntax/static checks and `git diff --check` passed.
- No migration, new dependency, development reset or external message was required. Process races and actual local SMTP integration remain Plan 10; browser checks remain Plan 11.

## Deviations and next contracts

The existing controller and private account view required integration beyond the declared paths to display durable escaped feedback. Parent executed privileged database checks and Git writes after executor terminal handoff. No approval mechanism was bypassed.

Review methods: `requestChanges(actor, profile, version, credentials, message, note?)`, `reject(actor, profile, version, credentials, message?, note?)`, `reopen(actor, profile, version, credentials, note?)`. Visibility methods: `hide(actor, profile, version, credentials, message, note?)`, `show(actor, profile, version, credentials, note?)`.

Shared requirements remain incomplete until all owning plans finish. Flagged unclassified edges are retained for final verification.

## Self-Check: PASSED

The created artifacts and both task commits exist. Focused behavior and relevant regressions passed. No skipped check or external-delivery claim is represented as complete.
