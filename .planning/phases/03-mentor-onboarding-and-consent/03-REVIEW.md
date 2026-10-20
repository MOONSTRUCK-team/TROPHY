---
phase: 03-mentor-onboarding-and-consent
reviewed: 2026-10-20T11:05:56Z
depth: standard
files_reviewed: 83
files_reviewed_list:
  - app/Actions/Accounts/RegisterAccount.php
  - app/Enums/MentorApprovalStatus.php
  - app/Enums/MentorAvailability.php
  - app/Enums/MentorJoiningPath.php
  - app/Filament/Pages/CreateMentor.php
  - app/Filament/Pages/MentorInvitations.php
  - app/Filament/Pages/MentorReviews.php
  - app/Filament/Pages/MentorTaxonomies.php
  - app/Http/Controllers/AccountController.php
  - app/Http/Controllers/Auth/LoginController.php
  - app/Http/Controllers/MentorActivationController.php
  - app/Http/Controllers/MentorInvitationController.php
  - app/Http/Controllers/MentorProfileController.php
  - app/Http/Requests/AcceptMentorInvitationRequest.php
  - app/Http/Requests/ActivateMentorAccountRequest.php
  - app/Http/Requests/SaveMentorProfileRequest.php
  - app/Http/Requests/SetMentorConsentRequest.php
  - app/Jobs/SendMentorMail.php
  - app/Mail/MentorActivationMail.php
  - app/Mail/MentorInvitationMail.php
  - app/Mail/MentorPendingReviewMail.php
  - app/Mail/MentorReviewOutcomeMail.php
  - app/Models/AdminActionLog.php
  - app/Models/ExpertiseArea.php
  - app/Models/MentorInvitation.php
  - app/Models/MentorMailAttempt.php
  - app/Models/MentorProfile.php
  - app/Models/SupportType.php
  - app/Models/User.php
  - app/Providers/Filament/AdminPanelProvider.php
  - app/Services/Mentors/AcceptMentorInvitation.php
  - app/Services/Mentors/ActivateMentorAccount.php
  - app/Services/Mentors/CreateMentorAccount.php
  - app/Services/Mentors/ManageMentorInvitation.php
  - app/Services/Mentors/ManageMentorTaxonomy.php
  - app/Services/Mentors/ManageMentorVisibility.php
  - app/Services/Mentors/MentorMailDelivery.php
  - app/Services/Mentors/MentorProfileCompleteness.php
  - app/Services/Mentors/MentorPublication.php
  - app/Services/Mentors/MentorRecipientLock.php
  - app/Services/Mentors/ReviewMentorProfile.php
  - app/Services/Mentors/SaveMentorProfile.php
  - app/Services/Mentors/SetMentorConsent.php
  - app/Support/MentorActivationDestination.php
  - app/Support/MentorInvitationDestination.php
  - bootstrap/app.php
  - config/database.php
  - database/migrations/2026_10_19_030001_create_mentor_profiles_and_taxonomies.php
  - database/migrations/2026_10_19_030002_create_mentor_credentials_mail_and_audit_fields.php
  - database/seeders/MentorTaxonomySeeder.php
  - docs/account-operations.md
  - docs/data-model.md
  - docs/email-operations.md
  - docs/wireframes.md
  - resources/css/app.css
  - resources/js/app.js
  - resources/views/account/mentor-profile.blade.php
  - resources/views/components/form-feedback.blade.php
  - resources/views/filament/pages/create-mentor.blade.php
  - resources/views/filament/pages/mentor-invitations.blade.php
  - resources/views/filament/pages/mentor-reviews.blade.php
  - resources/views/filament/pages/mentor-taxonomies.blade.php
  - resources/views/mail/mentor-activation.blade.php
  - resources/views/mail/mentor-invitation.blade.php
  - resources/views/mail/mentor-pending-review.blade.php
  - resources/views/mail/mentor-review-outcome.blade.php
  - resources/views/mentors/activation.blade.php
  - resources/views/mentors/invitation.blade.php
  - routes/web.php
  - tests/Browser/phase-three-acceptance.cjs
  - tests/Browser/run-phase-three-acceptance.cjs
  - tests/Feature/AccountAccessTest.php
  - tests/Feature/MentorActivationTest.php
  - tests/Feature/MentorConcurrencyTest.php
  - tests/Feature/MentorInvitationTest.php
  - tests/Feature/MentorMailDeliveryTest.php
  - tests/Feature/MentorProfileTest.php
  - tests/Feature/MentorPublicationTest.php
  - tests/Feature/MentorReviewTest.php
  - tests/Feature/PhaseThreeAcceptanceTest.php
  - tests/Feature/PhaseTwoAcceptanceTest.php
  - tests/Support/mentor-browser-fixture.php
  - tests/Support/mentor-race-worker.php
findings:
  critical: 0
  warning: 0
  info: 0
  total: 0
status: clean
incremental_reviewed: "2026-10-20"
incremental_diff_base: 3a6e2db65dc0b2a8ee808e184841c63e9ba5b470
incremental_head: d79f3e48981d071dbdd96bdf5b9c38ef2440c389
incremental_files_reviewed: 4
incremental_files_reviewed_list:
  - app/Providers/Filament/AdminPanelProvider.php
  - composer.json
  - tests/Browser/phase-email-acceptance.cjs
  - tests/Browser/run-phase-three-acceptance.cjs
---

# Phase 03: Code Review Report

**Reviewed:** 2026-10-20T11:05:56Z
**Depth:** standard
**Files Reviewed:** 83 (original 82-file review scope plus the new recipient-lock helper)
**Status:** clean

## Summary

Reviewed the explicit existing-file scope in `storage/logs/03-review-scope.txt`, with Phase 03 plans, summaries, context and requirements as the behavior contract. The canonical evaluation scope was reported degraded because task-commit rows are absent; the orchestrator supplied this explicit 82-file scope anchored at `10a1dc5`. No structural pre-pass or external reviewer evidence was supplied. No root AGENTS.md or project skill directories were present.

Focused closure review of the four original findings is complete against the current source following the supplied fix commit `d698542` (regressions introduced in `9ed0245`) and final UI correction `f950def`. All four findings are resolved; current open counts are zero. The original 82-file scope is retained, with `MentorRecipientLock.php` added because it directly implements CR-02. This was a source review of those fixes and their targeted tests, not a new unrelated-scope audit.

The orchestrator reports the final full suite passed **257 tests / 5167 assertions**, including the distinct-administrator create/invite race and six catalog add/rename races, and the expanded browser run passed all **41 criteria at 390/768/1280**. Its private browser artifact is `/var/folders/70/rhvchhqs5s382w41b1sgdl3c0000gn/T/trophy-phase3-0daQuY`. These execution results are attributed to the orchestrator; this reviewer did not rerun tests or use Git, databases, browsers, servers or escalation commands. The conclusions below follow from the inspected source and regression assertions.

## Narrative Findings (AI reviewer)

No open findings remain from the focused closure review.

## Incremental runtime/theme review — 2026-10-20

The required `execute:post` hook ran inline at resolved `standard` depth using the inherited session model. The diff base is the last commit touching this report, `3a6e2db65dc0b2a8ee808e184841c63e9ba5b470`; the reviewed head is `d79f3e4`. The four executable/configuration files listed in the incremental frontmatter were read in full. This is an explicit incremental source scope for the runtime/theme changes, preserving the original 83-file report and all four resolved findings. README/architecture/email-operation runtime wording and the Composer lock diff were supporting evidence, not a fresh review of unrelated code. No external reviewer lane or structural pre-pass was requested.

No new BLOCKER or WARNING was established. The panel's theme calls match installed Filament APIs; its base layout forces stored light theme when dark mode is disabled. All pages, authentication guard and persistent active-account/credential/private middleware are retained. The two browser entry points now use the supplied `TROPHY_PHP` or the shell's `php` without command-string interpolation; argument-array process execution and the Phase 03 fixture's actual `trophy_testing` guard remain. The PHP requirement and lock platform both require `^8.5`; lock package names/versions/source references remain unchanged, including phpdotenv's existing reference despite its repository URL update.

The existing private runtime-upgrade record reports PHP 8.5.11/PostgreSQL 18.6, 257 tests/5185 assertions and 41 browser criteria at 390/768/1280 with development data preserved. These are attributed historical execution results, not tests rerun by this reviewer. `03-UAT.md` records 14 explicit human passes plus six automated passes. The theme configuration/Pint check was previously reported by the orchestrator; final regression after the theme change remains parent-owned. The Phase 04 admin-clarity task is a scheduled product improvement, not a reopened historical code finding.

## Resolved Findings

The following IDs, original classifications, triggers and defect descriptions preserve the initial review ledger. Each is closed by the source changes and regression coverage recorded under its resolution.

### CR-01: Login-email correction strands unfinished invited and activated mentors

**Classification:** BLOCKER (historical)  
**Status:** resolved  
**Resolution evidence:** `/Users/veljko/Arbeit/TROPHY/app/Services/Mentors/SaveMentorProfile.php:132-163` now resolves consumed authorization by target user, profile, purpose and original authorizer without comparing the historic recipient email to the current login email. It additionally requires the matching original issuance and later mentor-performed consumption audit, linked by issuance ID. Current verification, completeness, consent, checking and hide/rejection gates remain. Unused invitation and activation redemption retain their fixed-email checks at `AcceptMentorInvitation.php:64-69` and `ActivateMentorAccount.php:38-50`. Regression source: `tests/Feature/MentorInvitationTest.php:216-245` and `tests/Feature/MentorActivationTest.php:195-225` perform legitimate email correction, show no approval before reverification, then assert approval/publication with unchanged historical recipient and original authorizer. Negative consumption-provenance tests at `MentorInvitationTest.php:295-309` and `MentorActivationTest.php:296-318` retain the authorization boundary.  
**Original file evidence:** `/Users/veljko/Arbeit/TROPHY/app/Services/Mentors/SaveMentorProfile.php:132-139`  
**Original related evidence:** `/Users/veljko/Arbeit/TROPHY/app/Services/Accounts/ChangeLoginEmail.php:20-34`; `/Users/veljko/Arbeit/TROPHY/app/Services/Mentors/ReviewMentorProfile.php:30-35`.

**Original trigger:** Accept an invitation, or activate an administrator-created account, and leave its profile incomplete. An administrator then uses the existing identity-checked account-assistance flow to correct the active mentor's login email. The mentor signs in with the corrected address, confirms it and saves a complete consenting profile, including the explicit check for an administrator-created profile.

**Original issue:** Delayed approval looks up the already consumed authorization with `where('email', $user->email)`. The credential retains its immutable old recipient email, so the lookup now returns null even though its target user ID, profile ID, purpose, original authorizer and consumption record still identify the same mentor. Every otherwise eligible Save remains Draft. Ordinary administrator approval cannot recover this profile because that service accepts only the self-registration joining path. This breaks both resumable pre-approved paths after a supported account operation.

**Original fix recommendation:** Resolve consumed historical authorization by its bound target user ID, profile ID, purpose, original authorizer and successful consumption/issuance provenance. Do not require its historic recipient email to equal the account's later corrected email. Continue requiring current verified email, current credentials, completeness, consent, explicit administrator-created checking and no hide/rejection. Keep the fixed-email comparison for unused credential redemption and delivery. Add invitation and activation regressions that consume, correct email, reverify and complete while preserving the original approver and mentor performer.

### CR-02: Concurrent invitation and account creation escape the conflicting-onboarding check

**Classification:** BLOCKER (historical)  
**Status:** resolved  
**Resolution evidence:** `/Users/veljko/Arbeit/TROPHY/app/Services/Mentors/MentorRecipientLock.php:9-13` takes a PostgreSQL transaction-scoped advisory lock on the normalized email. Both entry points acquire it inside their transaction before user locks and absence checks: `CreateMentorAccount.php:27-43` and `ManageMentorInvitation.php:78-107`. Thus the second issuer reads the first committed account/credential and returns existing-record guidance; the per-purpose partial unique index is preserved. The nested activation issuance inherits the outer create transaction's lock. Regression source: `tests/Feature/MentorConcurrencyTest.php:143-171` uses distinct administrators and asserts one success/one email validation denial with record guidance, exactly one credential, one mail attempt/job/audit and the corresponding single joining path. The process worker's bounded check barrier is at `tests/Support/mentor-race-worker.php:63-82`.  
**Original file evidence:** `/Users/veljko/Arbeit/TROPHY/app/Services/Mentors/CreateMentorAccount.php:36-43`  
**Original related evidence:** `/Users/veljko/Arbeit/TROPHY/app/Services/Mentors/ManageMentorInvitation.php:78-109`; `/Users/veljko/Arbeit/TROPHY/database/migrations/2026_10_19_030002_create_mentor_credentials_mail_and_audit_fields.php:31-33`.

**Original trigger:** Two different administrators concurrently use Send invitation and Create mentor for the same previously absent normalized email.

**Original issue:** Both operations can finish their absence checks before either creates the recipient or credential. They hold different administrator locks; there is no recipient row to lock yet. Create checks for open credentials only once, while invitation issuance retains its earlier absent-recipient snapshot. One transaction can therefore create the Invited account and activation while the other inserts an invitation with a null target. Both commits succeed because the partial unique index distinguishes `(email, purpose)`. A concrete ordering is: Create passes its user/open checks and pauses; Invite passes its checks and commits; Create resumes and commits its new account/activation without rechecking. The recipient now has conflicting open onboarding records despite the creation service's explicit conflict rule. The invitation can even be delivered before Create resumes, leaving two different credential paths to the same account.

**Original fix recommendation:** Serialize the two issuance paths on a common lock derived from normalized email, acquired at the start of their transactions before any user locks. Recheck recipient/open-credential state after acquiring it. Preserve the planned per-purpose partial unique index and original credential identities. A PostgreSQL transaction-scoped advisory lock or equivalent dedicated identity-lock row can coordinate an email that has no user row yet. Add a real two-administrator create-versus-invite race that proves exactly one conflicting path succeeds and the loser receives recoverable existing-record guidance.

### WR-01: Wrong-account sign-out discards the proof needed to continue onboarding

**Classification:** WARNING (historical)  
**Status:** resolved  
**Resolution evidence:** `/Users/veljko/Arbeit/TROPHY/app/Http/Controllers/Auth/LoginController.php:47-69` validates cookie-backed context before logout, invalidates the old authentication/session normally, then carries only the selected validated record ID into the new session and redirects to its clean local landing. It never copies a supplied return URL or bearer. `MentorInvitationDestination.php:64-79` and `MentorActivationDestination.php:60-82` validate current proof, generation/purpose/lifecycle and recipient eligibility; activation also checks its account-version binding. Regression source: `tests/Feature/MentorInvitationTest.php:247-293` covers actual logout/login/acceptance and invalid proof; `tests/Feature/MentorActivationTest.php:228-293` covers actual logout/guest activation, invalid proof and choosing the last clean landing when both cookies exist. Authentication is cleared and raw bearer text is absent from new session state.  
**Original file evidence:** `/Users/veljko/Arbeit/TROPHY/app/Http/Controllers/Auth/LoginController.php:46-52`  
**Original related evidence:** `/Users/veljko/Arbeit/TROPHY/resources/views/mentors/invitation.blade.php:16-18`; `/Users/veljko/Arbeit/TROPHY/resources/views/mentors/activation.blade.php:17-19`; `/Users/veljko/Arbeit/TROPHY/app/Support/MentorInvitationDestination.php:31-34,49-60`; `/Users/veljko/Arbeit/TROPHY/app/Support/MentorActivationDestination.php:28-31`.

**Original trigger:** Open a valid onboarding email while signed into another account and follow the displayed Sign out control. For an existing invitation recipient, then sign in with the fixed email as instructed; for activation, return to the clean landing URL.

**Original issue:** Both landing controllers remember the validated record ID in the session and put the bearer in an encrypted cookie. Sign out invalidates the entire session and returns home, removing that record ID. Both proof helpers require the ID as well as the cookie. Normal login consequently cannot resume the invitation, and the clean invitation/activation URL returns 410 even while its encrypted cookie and credential remain valid. The user must discover that they need to reopen the original email link; the displayed recovery path does not complete. Existing wrong-identity tests stop at rendering the Sign out control.

**Original fix recommendation:** Provide a credential-aware sign-out continuation that validates the current cookie/proof, invalidates authentication normally, then carries only the validated non-secret record ID into the new session and redirects to the clean onboarding URL. Keep the bearer encrypted and revalidate expiry/generation/identity at use. Alternatively, explicitly route the user through reopening the original email with accurate recovery guidance. Exercise sign-out followed by actual invitation login/acceptance and guest activation, not just the initial wrong-account screen.

### WR-02: Concurrent duplicate category saves return an unhandled database error

**Classification:** WARNING (historical)  
**Status:** resolved  
**Resolution evidence:** `/Users/veljko/Arbeit/TROPHY/app/Services/Mentors/ManageMentorTaxonomy.php:16-37` catches `QueryException` outside the transaction, translates only SQLSTATE 23505 naming an allowed catalog's exact name-unique constraint into a `name` validation error, and rethrows unrelated failures. The transaction rolls back before translation, retaining the database uniqueness guarantee. Regression source: `tests/Feature/MentorConcurrencyTest.php:174-208` exercises add and rename for each of the three catalogs with different administrators, asserting one success/one `name` validation denial, one winning name and unchanged losing category/active-state data.  
**Original file evidence:** `/Users/veljko/Arbeit/TROPHY/app/Services/Mentors/ManageMentorTaxonomy.php:14-25`  
**Original related evidence:** `/Users/veljko/Arbeit/TROPHY/app/Filament/Pages/MentorTaxonomies.php:29-36`; `/Users/veljko/Arbeit/TROPHY/database/migrations/2026_10_19_030001_create_mentor_profiles_and_taxonomies.php:12-17`.

**Original trigger:** Two different administrators simultaneously add the same previously unused category name to one catalog, or rename different categories to the same unused name.

**Original issue:** Both `Rule::unique` queries can pass before either write commits. Authorization locks each administrator's own row, so different administrators are not serialized. The database unique constraint then raises PostgreSQL SQLSTATE 23505 for the losing insert/update. Neither this service nor its page translates that error into a field validation error; the Livewire request fails with a server error instead of retaining the normal recoverable duplicate-name feedback. The constraint protects data, but the administration action is not robust under a normal concurrent edit.

**Original fix recommendation:** Catch the relevant catalog-name unique violation outside the transaction and throw `ValidationException::withMessages(['name' => 'This category name is already in use.'])`. Match the known catalog/name constraint specifically and rethrow unrelated query failures. Retain the database constraint and transaction rollback. Add a concurrent duplicate-add/rename check asserting one successful write, one named validation error and no partial update.

---

_Reviewed: 2026-10-20T11:05:56Z_  
_Reviewer: gsd-code-reviewer_  
_Depth: standard_

