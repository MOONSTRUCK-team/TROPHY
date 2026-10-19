---
phase: 03-mentor-onboarding-and-consent
plan: "04"
status: complete
subsystem: mentor-review
tags: [laravel, postgresql, filament, queue, audit, tdd]
requires:
  - phase: 03-03
    provides: Complete mentor profiles, independent consent and publication allowlist
provides:
  - Exact-version administrator approval and immutable attribution
  - Dedicated encrypted, after-commit mentor outcome delivery attempts
  - Additive invitation, activation, mail and audit schema
  - UTC PostgreSQL connection for correct timezone-aware timestamps
affects: [03-05, 03-06, 03-08, 03-10]
tech-stack:
  added: []
  patterns:
    - Sorted user locks before profile and mail-attempt locks
    - Explicit typed event dispatch and stale recipient/event cancellation
key-files:
  created:
    - database/migrations/2026_10_19_030002_create_mentor_credentials_mail_and_audit_fields.php
    - app/Services/Mentors/ReviewMentorProfile.php
    - app/Services/Mentors/MentorMailDelivery.php
    - app/Jobs/SendMentorMail.php
    - app/Models/MentorInvitation.php
    - app/Models/MentorMailAttempt.php
    - app/Filament/Pages/MentorReviews.php
    - app/Mail/MentorReviewOutcomeMail.php
    - tests/Feature/MentorReviewTest.php
    - tests/Feature/MentorMailDeliveryTest.php
  modified:
    - app/Models/AdminActionLog.php
    - app/Providers/Filament/AdminPanelProvider.php
    - app/Http/Controllers/MentorProfileController.php
    - resources/views/account/mentor-profile.blade.php
    - config/database.php
key-decisions:
  - Approval, immutable audit and one owned outcome attempt persist together; queue dispatch failure does not undo approval.
  - Mentor mail uses an exhaustive event match and the consumed account-mail queue; submitted means SMTP acceptance only.
  - PostgreSQL connections use UTC to match the application and preserve true approval and expiry instants.
requirements-completed: []
actuals:
  tasks: 1
  commits: 2
  tokens: 16977
plan_head_before: d3fb49b
plan_head_after: 165b4f3106e2d453ecd87783e28e05f77ffc8661
completed: 2026-10-19T23:46:13.925970+00:00
---

# Phase 3 Plan 4: Exact-version review and mentor outcome mail

**Administrators review one captured profile version, approve it with immutable attribution, and create one dedicated encrypted mentor outcome attempt.**

## Accomplishments

- The protected Filament page renders the full captured professional/private review snapshot and keeps its version stable until explicitly reloaded. Approval independently rechecks current administrator role/activity/credentials, pending state, version, active verified mentor, completeness, consent and hide state under ordered locks.
- Approval records actor, performer, time, reviewed version and cycle. Existing audit history remains immutable and its account/recovery references remain intact. The additive subject constraint permits a real invitation reference before account creation.
- Dedicated mail service, attempt, worker and escaped mailable use explicit event mapping, event/recipient uniqueness, encrypted after-commit database dispatch on `account-mail`, finite three attempts, 30-second timeout and [10,30] backoff. Recipient, account, credential, cycle and latest event are rechecked before SMTP; stale jobs cancel and provider errors are sanitized without chaining.
- Mentor owner status shows the persisted decision and queued/submitted/failed/cancelled transport state independently. No new package or external mail send occurred.

## Task commits and TDD

- RED `bbe5762`: 17 review/mail tests. The selected active-admin page test executed one test/two assertions and failed the intended HTTP 200 versus 404 assertion. Unchanged JUnit and timestamped evidence remain in ignored `storage/logs/03-04-red.xml` and `03-04-red-evidence.json`; classifier returned **RED_EVIDENCE_OK**. Authentication and fixture setup succeeded; missing production review behavior caused the assertion failure.
- GREEN `165b4f3`: exact-version review, immutable audit, dedicated mentor-mail pipeline and required integrations.
- No separate refactor commit was needed; repository Pint passed.

## Verification

- Applied additive migration `030002` to development as batch 5, then confirmed `migrate:status` before behavior checks. No development reset or fresh migration occurred.
- First focused review/mail run: 16/17 passed, exposing a real PostgreSQL timestamp-zone mismatch. Setting the connection timezone to UTC corrected the approval instant; the assertion was retained.
- Full final regression: **118 tests, 1,159 assertions, passed**, with fail-on-empty/skipped/incomplete flags. This includes review/mail tests and prior account, recovery, SMTP-capture, concurrency and profile coverage.
- Repository Pint and `git diff --check` passed; mentor routes include the protected review page, profile Save and independent consent command. Public discovery remains Phase 4.
- Test execution used `trophy_testing` and isolated local transports; no external inbox-delivery claim is made. Real mentor SMTP integration remains Plan 10.

## Deviations and resolutions

- Necessary integrations outside the declared list: private owner transport feedback and UTC database connection configuration.
- The full suite exposed two historical welcome-page assertions from Phase 2. They now expect the actual mentor-profile destination and explicitly retain the old welcome URL's redirect. No product scope changed.
- The invitation-only audit fixture rolls back its transaction before migration teardown restores the historic non-null target constraint. The migration refuses to destroy audit history to satisfy rollback.
- The parent performed privileged checks and Git writes after bounded executor handoffs to avoid the previous runtime's extended approval waits. All database/Git operations still used the actual approval tools.

## Next plan contracts

`ReviewMentorProfile::approve(User, MentorProfile, int $expectedVersion, int $credentialVersion, ?string $note = null): MentorProfile`; `snapshot(User, int $profileId, int $credentialVersion): array`; `MentorMailDelivery::outcome(MentorProfile, AdminActionLog): MentorMailAttempt`; `SendMentorMail(string $attemptId)`.

Plan 05 adds changes/rejection/reopen/hide and pending/outcome event cases explicitly. Invitation/activation columns and mail event types exist, but their services/workers remain later plans. Shared requirement IDs remain incomplete until every owning plan's summary exists.

## Self-Check: PASSED

Key artifacts and both task commits exist on the current branch. Required behavior and full regression passed; additive schema is applied. No skipped suite, unresolved implementation failure, external-send claim or unrelated user file was included.
