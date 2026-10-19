# Phase 03: Mentor onboarding and consent - Pattern Map

**Mapped:** 2026-10-19. Scope: all proposed files and existing edits in RESEARCH.md slices 1–4; grouped below to keep assignments compact. Proposed names are not existing implementations.
**Tracked-source gate:** Every existing analog below was verified with `git ls-files`; no runtime mirrors used. Root AGENTS.md and project skill directories were absent.

## File Classification

Paths below are relative to their stated directory; brace groups enumerate proposed files. Match quality describes structure, not equivalent mentor business behavior.

| New/modified files | Role / data flow | Closest tracked analog | Quality |
|---|---|---|---|
| `app/Models/MentorProfile.php`; edits to `User` relationships | model / CRUD | `app/Models/StudentProfile.php` | role-match |
| `app/Models/{ExpertiseArea,SupportType}.php`; `database/seeders/MentorTaxonomySeeder.php` | model, config / CRUD, batch | `app/Models/IndustryDomain.php` for model; seeder needs separate inspection | partial |
| `app/Enums/Mentor{ApprovalStatus,JoiningPath,Availability}.php` | model / transform | No lifecycle analog extracted | none |
| `app/Services/Mentors/{MentorProfileCompleteness,SaveMentorProfile,MentorPublication,SetMentorConsent}.php` | service / CRUD, transform | `app/Services/Profiles/ProfileCompleteness.php`; `app/Http/Controllers/RequesterProfileController.php` | role/flow-match; publication/consent new |
| `app/Http/Controllers/MentorProfileController.php`; `app/Http/Requests/{SaveMentorProfileRequest,SetMentorConsentRequest}.php` | controller, utility / request-response | `app/Http/Controllers/RequesterProfileController.php`; `app/Http/Requests/SaveRequesterProfileRequest.php` | exact structure |
| `app/Services/Mentors/{ReviewMentorProfile,ManageMentorVisibility,ManageMentorInvitation,AcceptMentorInvitation,CreateMentorAccount,ActivateMentorAccount}.php` | service / CRUD | `app/Services/Accounts/ManualPasswordRecovery.php`; `app/Services/Accounts/CredentialRevocation.php` | partial |
| `app/Models/MentorInvitation.php` | model / CRUD | No invitation lifecycle analog | none |
| `app/Http/Controllers/Mentor{Invitation,Activation}Controller.php`; `app/Http/Requests/{AcceptMentorInvitation,ActivateMentorAccount}Request.php` | controller, utility / request-response | Requester controller/request for boundaries; ManualPasswordRecovery for consumption | partial |
| `app/Support/MentorInvitationDestination.php`; login continuation edits | utility / request-response | No invitation continuation analog | none |
| `app/Filament/Pages/{MentorReviews,MentorInvitations,CreateMentor}.php`; `app/Providers/Filament/AdminPanelProvider.php` edits | component, provider / request-response | `app/Filament/Pages/AccountAssistance.php`; existing panel provider | exact structure |
| `app/Services/Mentors/MentorMailDelivery.php`; `app/Jobs/SendMentorMail.php`; `app/Models/MentorMailAttempt.php` | service, service, model / event-driven | `app/Services/Accounts/AccountMailDelivery.php`; `app/Jobs/SendAccountMail.php`; `app/Models/AccountMailAttempt.php` | exact structure |
| `app/Mail/Mentor{ReviewOutcome,PendingReview,Invitation,Activation}Mail.php`; corresponding `resources/views/mail/mentor-*.blade.php` | service, component / event-driven | Existing worker demonstrates transport invocation; template bodies not extracted | partial |
| `resources/views/account/mentor-profile.blade.php`; `resources/views/filament/pages/{mentor-reviews,mentor-invitations,create-mentor}.blade.php`; `resources/views/mentors/{invitation,activation}.blade.php` | component / request-response | No template excerpt extracted; retain inherited account/UI contract | none extracted |
| `database/migrations/2026_10_19_03000{1_create_mentor_profiles_and_taxonomies,2_create_mentor_credentials_mail_and_audit_fields}.php`; AdminActionLog schema/casts edits | migration, model / CRUD | `database/migrations/2026_10_09_100002_create_requester_profiles_tables.php`; `database/migrations/2026_10_12_210001_create_account_mail_attempts_table.php` | role-match |
| `tests/Feature/Mentor{Profile,Publication,Review,MailDelivery,Concurrency,Invitation,Activation}Test.php`; `tests/Feature/PhaseThreeAcceptanceTest.php`; `tests/Support/mentor-race-worker.php` | test / request-response, event-driven | `tests/Feature/RecoveryConcurrencyTest.php` for race harness only | partial |
| `tests/Browser/phase-three-acceptance.cjs`; browser fixture helper | test / request-response | No browser source extracted | none extracted |
| RegisterAccount, AccountController, `routes/web.php`, `bootstrap/app.php`, account styles; `docs/{data-model,email-operations,account-operations,wireframes}.md` edits | service, controller, route, config, component, documentation / request-response, transform | Preserve owning file conventions; no additional analog claimed | in-place |

## Pattern Assignments

### Profile, completeness and request boundaries
Imports: `app/Http/Controllers/RequesterProfileController.php:5–14` uses concrete `App\Models`, `App\Services`, injected FormRequest and `Illuminate\Support\Facades\DB`; copy this dependency style into mentor controller/services.
Core update: `app/Http/Controllers/RequesterProfileController.php:30–35`:
```php
$complete = DB::transaction(function () use ($r, $c) {
    $user = User::whereKey($r->user()->id)->lockForUpdate()->firstOrFail();
    abort_unless($user->isActive() && $user->isRequester() && $r->session()->get('credential_version') === $user->credential_version, 403);
    $profile = $user->role === UserRole::Startup ? $user->startupProfile()->firstOrFail() : $user->studentProfile()->firstOrFail();
    $profile->fill($r->validated());
    $complete = $c->isComplete($profile);
```
Adapt to mentor role, locked profile and pivot writes; move orchestration into SaveMentorProfile. Do not copy requester redirects or persist incomplete approved candidates. `SaveRequesterProfileRequest.php:16–29` trims strings, maps empty strings to null and delegates rules; `ProfileCompleteness.php:20–50` separates supplied-value rules from complete validation. Concrete validation primitive (`ProfileCompleteness.php:48–50`):
```php
$validator = Validator::make($profile->getAttributes(), $this->rules($startup, true));

return array_keys($validator->errors()->messages());
```
Mentor completeness must also validate expertise/support pivots and required biography; phone is optional. Model relationship pattern: `app/Models/StudentProfile.php:9–18` guards server fields, casts completion datetime and uses `belongsTo(User::class)`. Mentor approval/consent/hide/provenance must be protected from mass assignment.

### Administrator pages, review and invitation services
`app/Filament/Pages/AccountAssistance.php:30–33`:
```php
public static function canAccess(): bool
{
    return auth()->user()?->fresh()?->isAdministrator() ?? false;
}
```
Copy Page/view binding, validated public input and service delegation (`:14–45`), Locked output properties (`:20–28`) and ValidationException-to-field feedback (`:61–68`). Services must independently reload/authorize administrators, as `ManualPasswordRecovery.php:18–20` does. Register pages explicitly in `app/Providers/Filament/AdminPanelProvider.php:27`, retaining persistent active-account, credential-version and private-response middleware. Locked properties do not replace authorization or expected-version comparison.

### Mentor mail delivery, job and attempt model
`app/Services/Accounts/AccountMailDelivery.php:33–39`:
```php
DB::afterCommit(function () use ($attempt, $url, $token) {
    try {
        SendAccountMail::dispatch($attempt->id, $url, $token)->onConnection('database')->onQueue('account-mail');
    } catch (\Throwable) {
        AccountMailAttempt::whereKey($attempt->id)->where('status', 'queued')->update(['status' => 'failed', 'failed_at' => now()]);
    }
});
```
Implement with dedicated MentorMailDelivery/SendMentorMail/MentorMailAttempt. Keep consumed `account-mail` queue unless operational worker configuration changes explicitly. `SendAccountMail.php:16–28` implements ShouldBeEncrypted/ShouldQueue, three tries, 30-second timeout, `[10, 30]` backoff and afterCommit. Copy fresh locked-recipient/attempt checks (`:34–49`), submitted terminal update (`:55`) and sanitized unchained exception (`:57–59`); add exhaustive mentor event cases, generation/expiry/lifecycle checks and per-event/recipient uniqueness. Its recovery-versus-verification ternary (`:54`) cannot dispatch mentor mail. Attempt UUID pattern: `app/Models/AccountMailAttempt.php:5–12` uses HasUuids; do not expose its unrestricted mass-assignment approach to request data.

### Single-use credentials and concurrency tests
`app/Services/Accounts/ManualPasswordRecovery.php:51–55`:
```php
DB::transaction(function () use ($email, $token, $password) {
    $user = User::where('email', strtolower(trim($email)))->lockForUpdate()->first();
    if (! $user?->isActive() || ! Password::broker('manual')->tokenExists($user, $token)) {
        throw ValidationException::withMessages(['token' => 'This recovery link is invalid or expired. Contact the administrator for a new link.']);
    }
```
Copy atomic revalidation and audit attribution, not password-reset semantics. Invitation storage needs its own hashed 14-day credential, cancellation, generation and consumption. Existing mentors authenticate without password reset/role conversion; administrator-created invited accounts need a dedicated token-gated activation boundary. `CredentialRevocation.php:13–24` requires caller-held user lock and invalidates credential version/sessions; use only when account credentials actually change.
Race harness: `tests/Feature/RecoveryConcurrencyTest.php:16–54` uses DatabaseMigrations, asserts `trophy_testing`, starts two PHP processes behind ready/go barriers, applies timeouts and cleans up in finally. Exact single-consumer expectation (`:65`):
```php
$this->assertSame(['denied', 'success'], $this->race(['mode' => 'recovery', 'email' => $u->email, 'token' => $token]));
```
Adapt worker modes for redemption/cancel/regenerate, stale review, withdrawal/save and normalized identity races; committed fixtures are required across processes.

### Schema
`database/migrations/2026_10_09_100002_create_requester_profiles_tables.php:14`:
```php
$t->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
```
Use one mentor profile per user; retain nullable initial draft fields. Mail migration analog `database/migrations/2026_10_12_210001_create_account_mail_attempts_table.php:12–22` supplies UUID, owner FK, recipient, status/timestamps and indexes. Add mentor-specific subject/event keys, credential generation, unique pivots and single-open invitation constraint. Preserve existing audit/recovery issuance semantics.

## Shared Patterns and Missing Analogs

- Transactions own profile/pivots/audit/attempt writes; after-commit dispatch failures leave saved domain state intact. Normalize fixed login email separately from editable private contact email.
- No existing mentor publication or consent lifecycle: implement the complete predicate (active mentor, approved, complete, activated/checked where required, current consent, no admin hide) and allowlisted public fields. Availability does not itself hide a mentor.
- No existing versioned review: compare the full rendered content version under ordered locks; pending edits stay pending, approval preserves latest complete edits, rejection requires explicit admin reopen. Invitation never reopens rejection.
- Independent consent withdrawal must succeed despite invalid profile form fields. Consent restoration never clears administrator hiding; explanations stay distinct from internal notes.
- No invitation continuation/single-open policy, mentor notification deduplication or expertise/support pivot analog was found in inspected sources. Use RESEARCH.md's explicit designs and focused tests, not invented equivalence with recovery.
- UI/mail/browser/seeder excerpts were not extracted in this bounded map: planner should inspect owning templates/helpers before assigning copy instructions. Preserve inherited English form shell and private status; local SMTP capture only, no external sends.

## Metadata

**Search scope:** tracked app controllers/requests/models/services/jobs/Filament/provider, migrations and recovery race test. **Source files read:** 15. **Extraction date:** 2026-10-19. Only this pattern artifact was written; no implementation or tests were changed/run.
