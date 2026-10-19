---
phase: 03-mentor-onboarding-and-consent
plan: "01"
subsystem: accounts
tags: [laravel, postgresql, mentor, onboarding, blade, tdd]
requires:
  - phase: 02.1-email-infrastructure-and-account-email-workflows
    provides: Fixed-role accounts, current credential checks and email verification policy
provides:
  - One private mentor draft per registered mentor, with safe existing-mentor backfill
  - Owner-locked supplied-value draft saves, availability and missing-field feedback
  - Grouped mentor account form with one Save profile action
affects: [03-02, 03-03, mentor-review, mentor-invitations]
tech-stack:
  added: []
  patterns:
    - User then profile row locking with fresh role, activity and credential checks
    - Explicit fillable scalar fields protect lifecycle and provenance
key-files:
  created:
    - database/migrations/2026_10_19_030001_create_mentor_profiles_and_taxonomies.php
    - app/Enums/MentorApprovalStatus.php
    - app/Enums/MentorAvailability.php
    - app/Models/MentorProfile.php
    - app/Services/Mentors/MentorProfileCompleteness.php
    - app/Services/Mentors/SaveMentorProfile.php
    - app/Http/Requests/SaveMentorProfileRequest.php
    - app/Http/Controllers/MentorProfileController.php
    - resources/views/account/mentor-profile.blade.php
    - tests/Feature/MentorProfileTest.php
  modified:
    - app/Models/User.php
    - app/Actions/Accounts/RegisterAccount.php
    - app/Http/Controllers/AccountController.php
    - routes/web.php
key-decisions:
  - "Draft saves validate only supplied fields; omitted contact email and availability retain registration defaults."
  - "Existing mentor accounts receive a private draft during additive migration without approval, consent or verification."
  - "Taxonomy selection and eligible complete-save submission remain Plan 03-02; publication and independent consent remain Plan 03-03."
requirements-completed: [MENT-01, MENT-02, MENT-04]
coverage:
  - id: D1
    description: Normalized mentor registration creates exactly one private draft atomically
    requirement: MENT-04
    verification:
      - kind: integration
        ref: tests/Feature/MentorProfileTest.php#test_registration_creates_one_normalized_private_mentor_draft
        status: pass
      - kind: integration
        ref: tests/Feature/MentorProfileTest.php#test_registration_rolls_back_if_mentor_draft_creation_fails
        status: pass
    human_judgment: false
  - id: D2
    description: Valid partial owner saves preserve Unicode, defaults and private lifecycle with named missing fields
    requirement: MENT-01
    verification:
      - kind: integration
        ref: tests/Feature/MentorProfileTest.php#test_partial_draft_save_preserves_unicode_and_lists_all_missing_fields
        status: pass
      - kind: integration
        ref: tests/Feature/MentorProfileTest.php#test_ownership_ignores_another_mentor_id_and_protected_lifecycle_fields
        status: pass
      - kind: integration
        ref: tests/Feature/MentorProfileTest.php#test_ownership_service_reloads_role_activity_and_current_credentials
        status: pass
    human_judgment: false
  - id: D3
    description: All three availability choices persist without altering approval or consent
    requirement: MENT-02
    verification:
      - kind: integration
        ref: tests/Feature/MentorProfileTest.php#test_availability_accepts_only_three_choices_without_review_or_consent_changes
        status: pass
    human_judgment: false
  - id: D4
    description: Grouped mentor account form follows the inherited shell and one Save action
    verification:
      - kind: integration
        ref: tests/Feature/MentorProfileTest.php#test_draft_page_has_grouped_private_save_action
        status: pass
    human_judgment: true
    rationale: Group structure and action count are automated; final visual readability and keyboard UX are assessed in Phase 03 browser/UAT plans.
actuals:
  tokens: 8142
  tasks: 1
  commits: 2
plan_head_before: 10a1dc5ccf645f01cb8d59e09676cfac12ae4ffa
plan_head_after: 18b7838557597ca5cdcadb4a278b9d7a688b9afe
duration: 21min
completed: 2026-10-19
status: complete
---

# Phase 3 Plan 1: Private mentor draft Summary

**Self-registered mentors now receive one private draft and save professional/contact details and availability through an owner-locked grouped form.**

## Performance

- **Duration:** 21 min, including execution approvals
- **Started:** 2026-10-19T13:09:15Z
- **Completed:** 2026-10-19T13:30:12Z
- **Tasks:** 1
- **Files modified:** 14 production/test files
- **Actuals:** 32,567 realized diff characters / 4, rounded to 8,142 tokens; two task commits measured from the persisted ledger before summary metadata.

## Accomplishments

- Additive mentor profile, taxonomy and unique-pivot schema with lifecycle/content/consent/hide columns protected by the model allowlist. Existing mentor accounts receive private drafts.
- Registration creates the draft in the existing account transaction. Duplicate normalized identities retain the original role and profile; creation failure rolls back the account.
- The save service rechecks current user activity, fixed mentor role and credential version under User-then-profile locks. Valid supplied values persist, omitted values remain, name mirrors to the account, and private lifecycle state stays unchanged.
- The account form groups professional details, expertise/support, private contacts and consent guidance, and has exactly one Save profile action. Phone is optional. Availability defaults to Available and accepts all three defined choices.

## Task Commits

1. **03-01-01 RED:** `0766fbf` — test(03-01): specify private mentor draft registration and saves
2. **03-01-01 GREEN:** `18b7838` — feat(03-01): save private mentor profile drafts under owner locks

## Verification

- Applied `php artisan migrate --force` to the local development database, then inspected `migrate:status`: mentor migration ran as batch 4. No fresh/reset migration was run against development.
- Exact focused command with `--fail-on-empty-test-suite --fail-on-skipped --fail-on-incomplete` and `--filter 'draft|registration|ownership|availability'`: **11 tests, 122 assertions, passed**.
- Required AccountRegistrationTest, EmailVerificationPolicyTest and MentorProfileTest regression suite with the same failure flags: **18 tests, 183 assertions, passed**.
- Whole-repository `vendor/bin/pint --test` and `git diff --check`: **passed**.
- Post-commit tracer rerun repeated the complete migration/status/focused command: no pending migrations; **11 tests, 122 assertions, passed**.
- Each new test asserts the active database is `trophy_testing`; PHPUnit configuration also selects that database and the array mail transport.
- Acceptance criterion passes through real registration, rendered form and partial-save feature paths without review submission/publication.
- Commit evaluation-scope resolved both task commits on the current branch. No destructive tracked-file deletions occurred.

## TDD Gate Compliance

- **RED:** The authenticated mentor page returned 200 but failed its intended `assertSee('Save profile')` assertion. One target executed with three assertions. The unchanged JUnit report and evidence record are retained under ignored `storage/logs/03-01-red.xml` and `03-01-red-evidence.json`. Machine classification returned **RED_EVIDENCE_OK** after using the exact emitted target method name.
- **Semantic assessment:** Registration, database fixture setup and HTTP response succeeded. Failure was the missing production profile form, not a syntax, collection, setup or unrelated failure.
- **GREEN:** All 11 feature cases passed after implementation; the RED commit precedes the GREEN commit.
- **REFACTOR:** No separate refactor was needed; Pint ran before the implementation commit.

## Files Created/Modified

- Migration: nullable draft fields, unique owner, protected lifecycle columns, three unique taxonomy pivots and safe mentor-only backfill.
- Mentor enums/model/completeness/save service: persisted draft domain, explicit validation limits, active-taxonomy missing-field checks and ordered locking.
- User and RegisterAccount: mentor relationship and transactional creation.
- Request/controller/routes: authenticated owner show/save, with old mentor-welcome URL redirecting to `/account/mentor-profile`.
- Blade form and MentorProfileTest: grouped private draft UX and 11 feature tests.

## Decisions Made

Followed the planned draft tracer boundary. Taxonomy pivots are named `mentor_profile_expertise_area`, `mentor_profile_industry_domain` and `mentor_profile_support_type`; Plan 03-02 must explicitly use these names in relationships. Availability values are `available`, `limited`, `not_accepting_requests`. Biography has a 3,000-character limit; names/organization/job title/contact email 255; phone 50.

Shared requirement IDs remain incomplete in REQUIREMENTS.md until their other owning plans finish; `requirements.ready-ids` returned **0/3 ready**. The frontmatter requirement list records this plan's scoped coverage only.

## Deviations from Plan

None in product scope. The parent orchestrator explicitly authorized a temporary local `git.allow_default_branch_commits=true` override to reconcile the protected-branch guard with this run's existing `branching_strategy:none` authorization. The override is excluded from commits; the parent will restore the originally absent value at phase end.

## Issues Encountered

The sandbox initially denied local PostgreSQL access. Retrying the intended commands through the actual escalation tool succeeded. The first JUnit classifier attempt used PHP namespace separators while the report used dotted class names; selecting the exact method name resolved the mismatch without modifying the report or production code.

## Known Stubs

| File | Line | Intentional boundary and owner |
|------|------|-------------------------------|
| resources/views/account/mentor-profile.blade.php | 25 | Draft tracer intentionally shows taxonomy preparation guidance; Plan 03-02 supplies active taxonomy controls and completion. |

Recorded in `.planning/WINDOWS.md` as open entry 1 for the owning expansion plan. This intentional tracer boundary does not prevent the promised valid partial draft save. Public consent controls, publication predicates, review submission/notifications, invitations and activation are later plan work and are not claimed here.

## User Setup Required

None.

## Next Phase Readiness

Ready for **03-02**. Stable service signature: `SaveMentorProfile::execute(User $actor, array $data, int $credentialVersion): MentorProfile`. The missing-field service includes required scalar fields and active membership in all three taxonomies. Extend the supplied-value rules, taxonomy synchronization and complete eligible Save transition in 03-02. No new package or external mail send occurred.

## Self-Check: PASSED

All key files exist; both task commits are ancestors of HEAD; evaluation-scope resolved both commits; focused and regression commands executed nonempty with no skipped/incomplete tests; migration and formatting checks passed.
