---
phase: 03-mentor-onboarding-and-consent
plan: "09"
status: complete
subsystem: mentor-activation
tags: [laravel, postgresql, credentials, provenance, tdd]
requires:
  - phase: 03-08
    provides: Invited mentor and purpose-bound activation
provides:
  - Single-use first-password activation with credential revocation
  - Explicit mentor check and delayed creator-authorized completion
  - Activation lifecycle controls and three process races
affects: [03-10, 03-11, 03-12]
tech-stack:
  added: []
  patterns: [Users-profile-credential-attempt lock order, Issuance-purpose audit validation]
key-files:
  created:
    - app/Services/Mentors/ActivateMentorAccount.php
    - app/Http/Requests/ActivateMentorAccountRequest.php
  modified:
    - app/Services/Mentors/SaveMentorProfile.php
    - app/Services/Mentors/ManageMentorInvitation.php
    - app/Services/Mentors/MentorProfileCompleteness.php
    - app/Http/Controllers/MentorActivationController.php
    - tests/Feature/MentorActivationTest.php
    - tests/Feature/MentorConcurrencyTest.php
    - tests/Support/mentor-race-worker.php
requirements-completed: []
actuals:
  tasks: 1
  commits: 2
plan_head_before: 40d289e
completed: 2026-10-20T09:16:30.048651+00:00
---

# Phase 3 Plan 9: Activation and mentor-owned completion

The fixed recipient activates once with a chosen first password and may finish later. Publication requires the mentor's explicit profile check, completeness and current consent, retaining original creator authorization.

## Accomplishments

- Ordered locks revalidate purpose, hash, recipient, generation, expiry, Invited status, admin-created draft and credential version. Activation advances credential version through shared revocation, consumes the credential and records bound email proof/privacy; it leaves profile check, consent and approval unset.
- Explicit `mentor_checked` acknowledgement is accepted only from the authenticated admin-created mentor. Complete checked consenting Save uses the activated credential and original creator authorizer, records mentor performer and immutable issuance-linked audit, and preserves hide/rejection/approved-edit/independent-consent barriers.
- Confirmed activation regeneration/resend/cancellation preserves creator, rotates lifetime/generation and cancels old attempts. Credential purpose must match its original issuance audit even for cancellation.
- Added real bounded double-activation, regeneration-versus-activation and duplicate-create process races, alongside earlier invitation races.

## TDD and verification

- RED `81df8c4`: valid existing landing followed by POST yielded405 instead of redirect,1test/3assertions. Timestamped unchanged JUnit/evidence in ignored logs passed canonical RED_EVIDENCE_OK.
- GREEN task commit immediately precedes this summary.
- First combined run exposed fixture authentication assumptions and missing original-issuance purpose check for cancellation. Fixtures now snapshot creator after normal logout, emulate a fresh authenticated user for credential revocation, and authenticate the profile owner. Production lifecycle now checks original issuance purpose; assertions are retained.
- Final activation/concurrency/invitation/profile/publication suite: **122 tests,2538 assertions passed**, with fail-on-empty/skipped/incomplete flags. This includes all7 real-process races.
- Repository Pint passed; final changed-file Pint and `git diff --check` passed. No schema migration, package, external send or development reset.

## Deviations and next contracts

Necessary integrations beyond plan list include explicit-check completeness validation, POST route, activation proof cleanup and administrator lifecycle controls. Parent performed actual privileged DB/Git checks after terminal executor handoffs.

`ActivateMentorAccount::execute(int,string,int,?User,?int,array): MentorProfile`; POST `/mentor-activations/{id}` consumes explicit or encrypted-cookie proof. First password advances credential version; later Save logs `mentor_activation_approved` with distinct original creator actor and mentor performer.

Integrated cross-slice races and actual local SMTP remain Plan10; browser checks11 and documentation12. Shared requirements and flagged assumptions await complete owning-plan evidence.

## Self-Check: PASSED

Artifacts and task commits exist. All focused activation, identity, publication and process-race assertions pass; no external delivery claim is made.
