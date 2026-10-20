---
phase: 03-mentor-onboarding-and-consent
reviewed: 2026-10-20T10:29:50Z
depth: standard
files_reviewed: 82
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
  critical: 2
  warning: 2
  info: 0
  total: 4
status: issues_found
---

# Phase 03: Code Review Report

**Reviewed:** 2026-10-20T10:29:50Z
**Depth:** standard
**Files Reviewed:** 82
**Status:** issues_found

## Summary

Reviewed the explicit existing-file scope in `storage/logs/03-review-scope.txt`, with Phase 03 plans, summaries, context and requirements as the behavior contract. The canonical evaluation scope was reported degraded because task-commit rows are absent; the orchestrator supplied this explicit 82-file scope anchored at `10a1dc5`. No structural pre-pass or external reviewer evidence was supplied. No root AGENTS.md or project skill directories were present.

Four actionable defects remain: unfinished pre-approved onboarding loses its authorization after legitimate login-email correction; concurrent joining paths can create conflicting credentials; signing out of a wrong account destroys credential continuation; concurrent category uniqueness conflicts become server errors. Findings below are established by current-source control flow and database constraints. Existing passing suites were read as coverage evidence, not proof that these cases are correct. This review ran no tests, database operations, browsers or servers and changed no source files. Cosmetic findings already recorded by the separate UI audit are not duplicated.

## Narrative Findings (AI reviewer)

## Critical Issues

### CR-01: Login-email correction strands unfinished invited and activated mentors

**Classification:** BLOCKER  
**File:** `/Users/veljko/Arbeit/TROPHY/app/Services/Mentors/SaveMentorProfile.php:132-139`  
**Related evidence:** `/Users/veljko/Arbeit/TROPHY/app/Services/Accounts/ChangeLoginEmail.php:20-34`; `/Users/veljko/Arbeit/TROPHY/app/Services/Mentors/ReviewMentorProfile.php:30-35`.

**Trigger:** Accept an invitation, or activate an administrator-created account, and leave its profile incomplete. An administrator then uses the existing identity-checked account-assistance flow to correct the active mentor's login email. The mentor signs in with the corrected address, confirms it and saves a complete consenting profile, including the explicit check for an administrator-created profile.

**Issue:** Delayed approval looks up the already consumed authorization with `where('email', $user->email)`. The credential retains its immutable old recipient email, so the lookup now returns null even though its target user ID, profile ID, purpose, original authorizer and consumption record still identify the same mentor. Every otherwise eligible Save remains Draft. Ordinary administrator approval cannot recover this profile because that service accepts only the self-registration joining path. This breaks both resumable pre-approved paths after a supported account operation.

**Fix:** Resolve consumed historical authorization by its bound target user ID, profile ID, purpose, original authorizer and successful consumption/issuance provenance. Do not require its historic recipient email to equal the account's later corrected email. Continue requiring current verified email, current credentials, completeness, consent, explicit administrator-created checking and no hide/rejection. Keep the fixed-email comparison for unused credential redemption and delivery. Add invitation and activation regressions that consume, correct email, reverify and complete while preserving the original approver and mentor performer.

### CR-02: Concurrent invitation and account creation escape the conflicting-onboarding check

**Classification:** BLOCKER  
**File:** `/Users/veljko/Arbeit/TROPHY/app/Services/Mentors/CreateMentorAccount.php:36-43`  
**Related evidence:** `/Users/veljko/Arbeit/TROPHY/app/Services/Mentors/ManageMentorInvitation.php:78-109`; `/Users/veljko/Arbeit/TROPHY/database/migrations/2026_10_19_030002_create_mentor_credentials_mail_and_audit_fields.php:31-33`.

**Trigger:** Two different administrators concurrently use Send invitation and Create mentor for the same previously absent normalized email.

**Issue:** Both operations can finish their absence checks before either creates the recipient or credential. They hold different administrator locks; there is no recipient row to lock yet. Create checks for open credentials only once, while invitation issuance retains its earlier absent-recipient snapshot. One transaction can therefore create the Invited account and activation while the other inserts an invitation with a null target. Both commits succeed because the partial unique index distinguishes `(email, purpose)`. A concrete ordering is: Create passes its user/open checks and pauses; Invite passes its checks and commits; Create resumes and commits its new account/activation without rechecking. The recipient now has conflicting open onboarding records despite the creation service's explicit conflict rule. The invitation can even be delivered before Create resumes, leaving two different credential paths to the same account.

**Fix:** Serialize the two issuance paths on a common lock derived from normalized email, acquired at the start of their transactions before any user locks. Recheck recipient/open-credential state after acquiring it. Preserve the planned per-purpose partial unique index and original credential identities. A PostgreSQL transaction-scoped advisory lock or equivalent dedicated identity-lock row can coordinate an email that has no user row yet. Add a real two-administrator create-versus-invite race that proves exactly one conflicting path succeeds and the loser receives recoverable existing-record guidance.

## Warnings

### WR-01: Wrong-account sign-out discards the proof needed to continue onboarding

**Classification:** WARNING  
**File:** `/Users/veljko/Arbeit/TROPHY/app/Http/Controllers/Auth/LoginController.php:46-52`  
**Related evidence:** `/Users/veljko/Arbeit/TROPHY/resources/views/mentors/invitation.blade.php:16-18`; `/Users/veljko/Arbeit/TROPHY/resources/views/mentors/activation.blade.php:17-19`; `/Users/veljko/Arbeit/TROPHY/app/Support/MentorInvitationDestination.php:31-34,49-60`; `/Users/veljko/Arbeit/TROPHY/app/Support/MentorActivationDestination.php:28-31`.

**Trigger:** Open a valid onboarding email while signed into another account and follow the displayed Sign out control. For an existing invitation recipient, then sign in with the fixed email as instructed; for activation, return to the clean landing URL.

**Issue:** Both landing controllers remember the validated record ID in the session and put the bearer in an encrypted cookie. Sign out invalidates the entire session and returns home, removing that record ID. Both proof helpers require the ID as well as the cookie. Normal login consequently cannot resume the invitation, and the clean invitation/activation URL returns 410 even while its encrypted cookie and credential remain valid. The user must discover that they need to reopen the original email link; the displayed recovery path does not complete. Existing wrong-identity tests stop at rendering the Sign out control.

**Fix:** Provide a credential-aware sign-out continuation that validates the current cookie/proof, invalidates authentication normally, then carries only the validated non-secret record ID into the new session and redirects to the clean onboarding URL. Keep the bearer encrypted and revalidate expiry/generation/identity at use. Alternatively, explicitly route the user through reopening the original email with accurate recovery guidance. Exercise sign-out followed by actual invitation login/acceptance and guest activation, not just the initial wrong-account screen.

### WR-02: Concurrent duplicate category saves return an unhandled database error

**Classification:** WARNING  
**File:** `/Users/veljko/Arbeit/TROPHY/app/Services/Mentors/ManageMentorTaxonomy.php:14-25`  
**Related evidence:** `/Users/veljko/Arbeit/TROPHY/app/Filament/Pages/MentorTaxonomies.php:29-36`; `/Users/veljko/Arbeit/TROPHY/database/migrations/2026_10_19_030001_create_mentor_profiles_and_taxonomies.php:12-17`.

**Trigger:** Two different administrators simultaneously add the same previously unused category name to one catalog, or rename different categories to the same unused name.

**Issue:** Both `Rule::unique` queries can pass before either write commits. Authorization locks each administrator's own row, so different administrators are not serialized. The database unique constraint then raises PostgreSQL SQLSTATE 23505 for the losing insert/update. Neither this service nor its page translates that error into a field validation error; the Livewire request fails with a server error instead of retaining the normal recoverable duplicate-name feedback. The constraint protects data, but the administration action is not robust under a normal concurrent edit.

**Fix:** Catch the relevant catalog-name unique violation outside the transaction and throw `ValidationException::withMessages(['name' => 'This category name is already in use.'])`. Match the known catalog/name constraint specifically and rethrow unrelated query failures. Retain the database constraint and transaction rollback. Add a concurrent duplicate-add/rename check asserting one successful write, one named validation error and no partial update.

---

_Reviewed: 2026-10-20T10:29:50Z_  
_Reviewer: gsd-code-reviewer_  
_Depth: standard_

