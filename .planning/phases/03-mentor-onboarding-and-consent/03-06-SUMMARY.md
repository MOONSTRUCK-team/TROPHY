---
phase: 03-mentor-onboarding-and-consent
plan: "06"
status: complete
subsystem: mentor-invitations
tags: [laravel, filament, queue, credentials, tdd]
requires:
  - phase: 03-05
    provides: Review lifecycle barriers and dedicated mentor mail
provides:
  - Fixed-email 14-day digest-only invitation issuance
  - Encrypted invitation event and safe identity-specific landing
  - Separate invitation lifecycle and transport administration
affects: [03-07, 03-08, 03-09, 03-10, 03-11]
tech-stack:
  added: []
  patterns: [Explicit generation-bound mail event, Secret query removal before session previous URL storage]
key-files:
  created:
    - app/Services/Mentors/ManageMentorInvitation.php
    - app/Http/Controllers/MentorInvitationController.php
    - app/Filament/Pages/MentorInvitations.php
    - app/Mail/MentorInvitationMail.php
    - tests/Feature/MentorInvitationTest.php
  modified:
    - app/Jobs/SendMentorMail.php
    - app/Services/Mentors/MentorMailDelivery.php
    - bootstrap/app.php
    - routes/web.php
requirements-completed: []
actuals:
  tasks: 1
  commits: 2
plan_head_before: d042aa3
plan_head_after: f98475f
completed: 2026-10-20T08:02:21.887473+00:00
---

# Phase 3 Plan 6: Fixed-recipient invitation issuance

Administrators issue normalized fixed-email invitations with 14-day credentials, independent delivery status and protected recipient-specific landing guidance.

## Accomplishments

- Fresh administrator identity, role/activity and credential checks precede issuance under sorted user/profile locks. Wrong-role, inactive and rejected recipients cannot be converted, activated or reopened. Duplicate open credentials resolve to the existing invitation, including expired open records.
- Secure random 32-byte credentials persist only as SHA-256 digests in invitation storage. Generation-bound typed mail uses encrypted after-commit jobs, nullable pre-account identity, fixed recipients and fresh expiry/lifecycle/account checks. Delivery/provider failures preserve domain history and expose sanitized status.
- Issuance creates no account, verification, consent or approval. Landing distinguishes new account, existing mentor and wrong identity, with generic terminal responses. Private no-store/no-referrer headers, escaped output, secret flash exclusions and removal of bearer query before previous-URL session storage protect the credential.
- Administrator page renders invitation lifecycle and queued/submitted/failed/cancelled transport separately. Internal notes stay administrator-only.

## Task commits and TDD

- RED `9db950e`: four landing/admin tests. Exact seeded valid-link target ran one test/two assertions and failed HTTP200 versus404. Timestamped unchanged JUnit/evidence in ignored `storage/logs/03-06-red*` passed canonical RED_EVIDENCE_OK.
- GREEN `f98475f`: full 13-path implementation plus 25 meaningful invitation tests.

## Verification

- Initial combined mentor suite ran94 tests. Ten invitation tests errored only during teardown: protected migration rollback correctly refused invitation-only audit loss while restoring the old account-only NOT NULL constraint. All prior69 mentor tests passed, and invitation behavior assertions completed.
- Disposable invitation test history is now cleaned explicitly before DatabaseMigrations rollback, guarded to `trophy_testing`; production audit protections remain intact and after-commit tests still commit for real.
- Final invitation suite: **25 tests,350 assertions passed**, with fail-on-empty/skipped/incomplete flags. Prior review/mail/profile/publication regression: **69 tests,884 assertions passed** during the combined run.
- Repository Pint passed; final changed-test Pint, PHP syntax and `git diff --check` passed. No schema migration, package, external send or development reset was needed.

## Next contracts and boundaries

`ManageMentorInvitation::issue(User actor,string email,string fullName,int credentialVersion,?string note=null): MentorInvitation`; `MentorMailDelivery::invitation(MentorInvitation,AdminActionLog,string token)`; encrypted `SendMentorMail(attemptId,?invitationToken)` on `account-mail`.

Landing: GET `/mentor-invitations/{id}?generation=1&token=…`, route `mentor-invitations.show`. Admin `/admin/mentor-invitations`, action `issue`. Acceptance, explicit regeneration/resend and cancellation remain Plan07. Process races/local SMTP remain Plan10; browser checks Plan11. Shared requirements remain incomplete until every owning plan finishes.

Parent ran actual privileged DB/Git checks after executor terminal handoffs; no permission mechanism was bypassed.

## Self-Check: PASSED

Created artifacts and both task commits exist; all new behavior and relevant prior mentor regressions pass. Pending later acceptance and external inbox delivery are not claimed complete.
