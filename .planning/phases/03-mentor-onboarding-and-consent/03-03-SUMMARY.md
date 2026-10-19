---
phase: 03-mentor-onboarding-and-consent
plan: "03"
subsystem: accounts
tags: [laravel, postgresql, mentor, consent, publication, tdd]
status: complete
closeout_status: committed
requires:
  - phase: 03-02
    provides: Taxonomy-backed completion, initial consent and pending review Save
provides:
  - Verified independent consent and fresh allowlisted public projection
  - Verified atomic approved candidate validation and withdrawal-safe stale Save checks
affects: [03-04, 03-10, phase-04]
tech-stack:
  added: []
  patterns: [User-then-profile locks, fresh locked publication snapshot, explicit public field allowlist]
key-files:
  created:
    - app/Services/Mentors/MentorPublication.php
    - app/Services/Mentors/SetMentorConsent.php
    - app/Http/Requests/SetMentorConsentRequest.php
    - tests/Feature/MentorPublicationTest.php
  modified:
    - app/Services/Mentors/SaveMentorProfile.php
    - app/Http/Requests/SaveMentorProfileRequest.php
    - app/Http/Controllers/MentorProfileController.php
    - resources/views/account/mentor-profile.blade.php
    - routes/web.php
key-decisions:
  - Consent records permission only; fresh publication independently enforces approval, completeness, active verified Mentor, applicable data check and administrator hiding.
  - Withdrawal ignores stale expected versions; grants require current content and consent versions. Save never restores withdrawn consent even when client versions are omitted.
requirements-completed: []
actuals:
  tasks: 2
  commits: 4
  tokens: 10837
plan_head_before: f9a17eee4cac0868f6b56d88303d2831ea9b09d6
plan_head_after: f871518d000be1d9cbbb904a7662e15806d3ae5b
completed: 2026-10-19T22:55:08.025504+00:00
---

# Phase 3 Plan 3: Consent and approved-edit safety

**Mentors can withdraw consent independently, publish only eligible professional data, and safely edit approved profiles without losing saved complete data or restoring withdrawn consent.**

## Status

Both tasks are committed and verified. The parent resumed the interrupted checks, normalized PostgreSQL fixture timestamps and preserved the browser session cookie across the redirect in the feedback test. The forged-version regression now requires rejection before testing a valid owner update. No production workaround or weakened assertion was required for these test-fixture corrections.

Final related regression: **41 tests / 536 assertions passed**, with fail-on-empty, fail-on-skipped and fail-on-incomplete enabled. Whole-repository Pint and diff checks passed. Tests use `trophy_testing`; no external mail or development reset occurred.

## Completed task 1

- Minimal authenticated owner-only consent PUT is separate from the profile form, uses fresh active-role/credential authorization and User-then-profile locks.
- Withdrawal accepts invalid extra profile fields and stale version inputs without saving them. Grants require both current persisted versions and do not alter approval, completeness, data check or hiding.
- Publication checks fresh account/profile/taxonomy state under shared locks; does not trust caller-loaded relations or completed_at. Public project returns only id/name/organization/job title/biography/availability and ordered active category id/name pairs, or null when ineligible.
- No directory/search/request route, migration, package install, external email or development database reset was added.

## Task commits

1. `08469a7` — test(03-03): specify independent consent and safe public projection
2. `873987c` — feat(03-03): separate consent changes from safe public mentor projection
3. `45d5b05` — test(03-03): specify atomic approved edits and withdrawal-safe stale saves
4. `f871518` — feat(03-03): preserve approved profiles and withdrawn consent on edits

## TDD evidence

- Task 1 RED: 1 test / 3 assertions; successful fixture and page response followed by intended missing Withdraw control assertion. Unchanged JUnit report and JSON evidence: ignored `storage/logs/03-03-task1-red.xml` and `03-03-task1-red-evidence.json`. Classifier RED_EVIDENCE_OK after correcting the record field targetTest.
- Task 1 GREEN: exact focused filter consent|publication|projection|private passed **6 tests / 100 assertions**. Independent post-commit rerun passed **6 / 100** before task 2 expansion.
- Task 2 RED: 1 test / 2 assertions; current Save accepted incomplete approved candidate instead of throwing ValidationException. Unchanged report and evidence: ignored `storage/logs/03-03-task2-red.xml` and `03-03-task2-red-evidence.json`. RED_EVIDENCE_OK; target report was rerun after capturing run-start timestamp for report freshness.
- Task 2 GREEN: the complete MentorPublicationTest suite and related mentor/requester/account suites passed **41 tests / 536 assertions** after fixture correction. No tests were skipped or incomplete.

## Completed task 2

Paths: `app/Services/Mentors/SaveMentorProfile.php`, `app/Http/Requests/SaveMentorProfileRequest.php`, `app/Http/Controllers/MentorProfileController.php`, `resources/views/account/mentor-profile.blade.php`.

Save builds scalar and selected-category candidate data and accumulates required-field errors before profile/name/pivot writes; locks category choices through writes. It checks supplied content/consent versions under locks, retains original lifecycle/provenance and only initial consent can be granted through Save. UI includes expected versions and approved incomplete-save guidance. Controller reports approved edits without suggesting re-review.

The initial three failures, now resolved, were raw-attribute fixture timestamp representation differences:

1. `test_approved_incomplete_candidate_rejects_all_changes_before_any_write`: persisted string `2026-10-19 16:54:39+02` versus in-memory pre-refresh `2026-10-19 16:54:39`. Named missing-field assertions and zero-SQL-write assertion passed before this failure.
2. `test_approved_valid_edits_publish_immediately_and_preserve_approval_and_authorizer`: approved_at same formatting difference.
3. `test_pending_rejected_and_hidden_saves_preserve_independent_review_and_consent`: same timestamp formatting difference.

Fixtures now refresh persisted timestamps before comparison; equality and zero-write assertions remain. The redirect test carries its session cookie so JSON-serialized flash errors rehydrate as in a browser. Removing version fields from a stale profile Save cannot restore withdrawn consent; restoring consent uses the dedicated current-version command.

## Final verification

- MentorPublicationTest, MentorProfileTest, StudentProfileTest, StartupProfileTest, AccountRegistrationTest and EmailVerificationPolicyTest: **41 tests, 536 assertions, passed**.
- Repository Pint and `git diff --check`: passed.
- The independent task-1 tracer passed before task-2 expansion.
- No public directory or request endpoint added; the public projection remains a strict professional-field allowlist.

## Deviations

Rule 2 necessary integration: task 2 extends SaveMentorProfileRequest outside its declared list to retain/validate content_version at the HTTP boundary. Existing Save signature remains unchanged. Tests include a missing-version stale consent attack proving Save cannot restore withdrawn consent even without client versions.

## Issues encountered

Initial sandbox PostgreSQL connection was denied; actual scoped escalation succeeded. Several privileged tool approvals took tens of seconds despite tests running about one second. Parent requested terminal handoff after this became excessive. No tool approval or test process remains running; final process session 17617 exited 1 with the failures listed above.

## Self-Check: PASSED

All key files and four task commits exist on the current branch. Required behavior and related regression checks passed without empty/skipped suites. Shared requirement completion remains governed by sibling-plan readiness; phase-wide browser and integration verification remain later work.
