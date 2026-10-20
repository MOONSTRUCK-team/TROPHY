---
phase: 03-mentor-onboarding-and-consent
plan: "07"
status: complete
subsystem: mentor-invitations
tags: [laravel, postgresql, concurrency, identity, tdd]
requires:
  - phase: 03-06
    provides: Digest-only invitation issuance and landing
provides:
  - Single-use new and exact-identity existing mentor acceptance
  - Protected login continuation and delayed inviter authorization
  - Explicit generation-bound regenerate/resend/cancel
  - Bounded two-process identity and lifecycle races
affects: [03-08, 03-09, 03-10, 03-11]
tech-stack:
  added: []
  patterns: [Encrypted HttpOnly proof cookie with validated session ID only, Original authorizer and mentor performer attribution]
key-files:
  created:
    - app/Services/Mentors/AcceptMentorInvitation.php
    - app/Support/MentorInvitationDestination.php
    - app/Http/Requests/AcceptMentorInvitationRequest.php
    - tests/Feature/MentorConcurrencyTest.php
    - tests/Support/mentor-race-worker.php
  modified:
    - app/Services/Mentors/SaveMentorProfile.php
    - app/Services/Mentors/ManageMentorInvitation.php
    - app/Http/Controllers/Auth/LoginController.php
    - app/Http/Controllers/MentorInvitationController.php
    - tests/Feature/MentorInvitationTest.php
requirements-completed: []
actuals:
  tasks: 1
  commits: 2
plan_head_before: 982a476
plan_head_after: d9fca59
completed: 2026-10-20T08:34:28.240615+00:00
---

# Phase 3 Plan 7: Single-use invitation acceptance and lifecycle

New recipients establish one fixed Mentor identity and hidden partial draft; existing mentors use normal login while retaining account credentials, role and approved history.

## Accomplishments

- Atomic hash/purpose/generation/expiry/recipient revalidation precedes acceptance. New recipients set their own password and prove the fixed email through redemption. Existing accounts require exact active Mentor authentication and current credentials; no password reset or role conversion occurs. Rejected profiles remain barred until explicit administrator reopen.
- Partial profiles can finish after later login. Eligible complete consenting Save retains original inviter as authorizer and mentor as performer with immutable issuance-linked audit; no completion or consent is invented at acceptance.
- Server continuation stores only validated invitation ID in session. A short-lived encrypted HttpOnly SameSite proof cookie survives normal login session rotation and is rechecked at redemption. Forms/session/previous URL do not persist plaintext bearer material.
- Confirmed generation-bound regenerate/resend/cancel controls invalidate old credentials and queued jobs, rotate a fresh 14-day lifetime, and keep terminal history. Admin page integrations make these actions reachable.
- Real bounded PostgreSQL process races cover double redemption, cancellation versus redemption, regeneration versus old credential, and normalized registration collision. All workers assert `trophy_testing`; temporary race payloads are private and cleaned.

## Task commits and TDD

- RED `cf6940c`: selected new-recipient acceptance test ran1 test/2 assertions and failed HTTP405 instead of redirect. Ignored timestamped JUnit/evidence passed canonical RED_EVIDENCE_OK.
- GREEN `d9fca59`: acceptance, continuation, delayed authorization, lifecycle controls and process tests.

## Verification

- Initial47-test run found dependent fixture cleanup errors and a validation-probe route collision. Disposable invitation audit events now delete child-first before issuance records; the test-only validation probe uses a noncolliding path. Production audit/migration protection and all behavior assertions remain intact.
- Final invitation/concurrency suite: **47 tests,917 assertions passed** (43 invitation tests and4 real-process races).
- Account access/registration/credential/recovery and mentor profile/publication/review/mail regressions: **88 tests,1040 assertions passed**.
- All commands reject empty/skipped/incomplete tests. Repository Pint, syntax and diff checks passed. No schema migration, package, external send or development reset.

## Deviations and next contracts

Necessary integrations beyond original file list: login controller, routes, admin invitation page/view and private profile guidance. Parent ran privileged DB/Git operations after executor handoffs.

`AcceptMentorInvitation::execute(id,token,generation,actor?,credentialVersion?,data): MentorProfile`; `ManageMentorInvitation::{regenerate,resend,cancel}(actor,invitation,expectedGeneration,credentialVersion,confirmed)`. POST `/mentor-invitations/{id}`. Delayed Save logs `mentor_invitation_approved` with original inviter actor and mentor performer.

Activation remains Plans08–09. Full integrated race/SMTP acceptance remains Plan10, browser Plan11. Shared requirement completion and flagged edges await final verification.

## Self-Check: PASSED

Created artifacts and both task commits exist. All acceptance, process-race and relevant account/mentor regressions pass. No pending activation or external inbox proof is claimed complete.
