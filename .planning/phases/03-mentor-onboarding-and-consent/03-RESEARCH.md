# Phase 03: Mentor onboarding and consent - Research

**Researched:** 2026-10-19
**Domain:** Laravel mentor onboarding, consent, administration, credential links and queued mail
**Confidence:** MEDIUM overall; repository behavior inspected directly, framework behavior checked against official current documentation.

<user_constraints>
## User Constraints (from CONTEXT.md)

The following is copied verbatim from the authoritative Phase 3 context. [VERIFIED: .planning/phases/03-mentor-onboarding-and-consent/03-CONTEXT.md:19-65,138]

### Locked Decisions

DATA_d832a1c9_START
### Carried-forward scope and constraints

- Initial interface is English and reuses the existing TROPHY account shell/design.
- Accounts belong to individuals, have one unique normalized email and fixed roles. No role switching or duplicate accounts; do not convert student/startup accounts through a mentor invitation.
- The 2026-10-12 email restoration supersedes older no-email statements in Phase 1/2 context, data-model and wireframe documents. Phase 3 owns invitation/activation/approval/rejection/change-request and administrator notification mail. Preserve private platform status alongside mail.
- Self-registered mentors may save progress before email verification but must be verified before review submission. Reuse the localized EmailVerificationPolicy; preserve account activity and credential safeguards.
- Invitation and activation links are fixed-email, single-use and valid for 14 days. Regeneration/resend invalidates old credentials; cancellation prevents redemption. Track invitation lifecycle separately from queued/submitted/failed transport status.
- Invited mentors follow the preselected approval path; record the inviting administrator as approver. Admin-created profiles stay hidden until the mentor activates, checks/completes the data and gives consent. Approval alone never creates consent.
- Public visibility requires an active account, approved complete profile and explicit current public-display consent; administrator hiding remains authoritative. Contact email/phone and internal notes are never public. Availability choices remain Available, Limited and Not accepting requests; the last prevents new requests in Phase 4.
- External vetting remains outside the platform. Record decisions, administrator and time; do not build an evaluation system.
- SMTP/provider/sender remain configurable. Mailgun US sandbox is test evidence only; production verified domain/DNS and EU-processing evidence remain Phase 6. No new external send is authorized by this discussion.

### Profile completion

- **D-01:** Require full name, organization, job title, biography, expertise areas, industry/domain, support offered, private contact email and availability before the profile is complete. Phone remains optional. Incomplete initial drafts may be saved.
- **D-02:** Use one Save profile action. Saving a complete, email-verified profile with public-display consent automatically submits it for review; no separate Submit for approval action. This applies to eligible self-registration/reopened/change-request review states, never as a bypass of rejection or administrator hiding. Existing pending saves stay pending, and approved saves preserve approval.
- **D-03:** Use one page with grouped professional details, expertise/support, contact details and consent.
- **D-04:** Initial availability defaults to Available; mentors can change it to Limited or Not accepting requests.

### Review and resubmission

- **D-05:** Administrators can Approve, Request changes or Reject. Deliver the request-changes feature in this phase.
- **D-06:** Request changes requires a mentor-facing explanation visible in the account and notification email. Keep internal notes separate and private.
- **D-07:** Rejected profiles may be resubmitted only after an administrator explicitly reopens them. The user initially selected automatic resubmission, then corrected the answer to administrator permission; the correction governs.
- **D-08:** Pending profiles remain editable. Valid saves keep the profile Pending, and administrators review the latest version. Planning must ensure an administrator decision applies to the version actually reviewed rather than silently approving conflicting newer edits.

### Invitation and activation edge cases

- **D-09:** When inviting someone who already has a mentor account, reuse it: they sign in and accept the invitation. Do not create another account or reset their password. Apply the invitation's pre-approved joining path subject to the explicit rejected-profile reopening rule.
- **D-10:** A newly invited mentor may set a password, save progress and finish the profile later after logging in. Keep the profile hidden until all required data and public consent are complete.
- **D-11:** For administrator-created mentors, name and email are enough to start and send activation. Administrators may enter additional profile data but need not fill every core field first. The mentor checks/completes all required fields and gives consent before publication.
- **D-12:** An invitation does not implicitly reopen an existing rejected profile. Require the administrator to reopen first, then invite.

### Publication and later edits

- **D-13:** Valid edits to an approved public profile publish immediately without another review; approval remains valid. Administrators retain the ability to hide.
- **D-14:** Withdrawing public-display consent removes visibility immediately. Giving consent again restores visibility automatically only while the account is active, the profile remains approved/complete and no administrator hide applies. Consent toggles never override administrator hiding.
- **D-15:** Administrator hiding requires a mentor-facing explanation displayed in the account. Internal administrator notes stay private. No separate hide-email behavior was selected.
- **D-16:** Reject an approved mentor's incomplete profile save, explain missing fields and retain the existing complete profile. Do not persist incomplete edits or hide that valid profile as a side effect. Preserve the independent ability to withdraw consent; required-field validation must not trap a mentor in public visibility.
DATA_d832a1c9_END

### Agent's Discretion and Planning Responsibilities

DATA_f90b253e_START
No product decision was explicitly delegated as “you decide.” Technical choices, schema/state representation, validation limits, exact layout details, secure credential storage, concurrency control, mail idempotency and regression strategy are planning/research responsibilities within these decisions.

Keep initial draft saving distinct from approved-profile editing. Automatic submission must remain state-aware: ordinary pending/approved saves are not new review requests, and rejected/administrator-hidden profiles cannot reopen through a save or invitation. A later consent action must preserve any administrator hide.

Resolve safe behavior for duplicate invitations, inactive/suspended existing accounts, interrupted activation and stale review screens without inventing role changes, resetting existing credentials or bypassing consent/rejection. Use the existing account/mail safeguards and document any remaining material product ambiguity rather than silently overriding a locked decision.
DATA_f90b253e_END

### Deferred Ideas (OUT OF SCOPE)

DATA_17ac4e52_START
No new out-of-scope ideas were proposed during this discussion. Existing phase boundaries remain: directory/search/requests and request emails/timers in Phase 4; general moderation/opportunities in Phase 5; operational reports and production sender/domain/DNS/EU evidence in Phase 6. Role switching and Serbian localization remain outside the current commitment.
DATA_17ac4e52_END
</user_constraints>

## Summary

Implement this as four vertical slices, with the first profile slice supplying a small shared mail/audit foundation. Keep account activity, approval, public consent, administrator hiding, invitation credential lifecycle and transport status independent. The locked decisions require incomplete initial drafts, immediate approved edits, editable pending profiles and consent withdrawal that cannot be blocked by required-field validation. [VERIFIED: .planning/phases/03-mentor-onboarding-and-consent/03-CONTEXT.md:21-57]

The account dependency already supplies normalized identity, active-account/credential enforcement and a specialized encrypted mail worker. Its mail renderer handles recovery or verification only; add a separate mentor dispatcher rather than passing new kinds to that worker. Administrators need an audit subject before a recipient account exists, and their decisions need the exact content version they reviewed. See the evidence ledger and slice map for the concrete source boundaries. [VERIFIED: app/Jobs/SendAccountMail.php:16-59; database/migrations/2026_10_09_100005_create_admin_action_logs_table.php:11-18; app/Http/Controllers/RequesterProfileController.php:28-39]

**Primary recommendation:** Use transaction-scoped application services, PostgreSQL uniqueness, a single publication predicate and encrypted mentor jobs on an actually consumed queue. This is a technical recommendation within the context, not an additional user decision. [CITED: https://laravel.com/docs/13.x/queries#pessimistic-locking] [CITED: https://laravel.com/docs/13.x/queues]

## Architectural Responsibility Map

The following assignments are planning recommendations based on the existing single-application design. [VERIFIED: .planning/PROJECT.md:60-65]

| Capability | Primary Tier | Secondary Tier | Rationale |
|---|---|---|---|
| Profile input, missing-field feedback and consent controls | Browser / Client | Frontend Server | Render one grouped page; browser restrictions are usability only. |
| Completeness, approval transitions and publication | API / Backend | Database / Storage | Central services enforce state under locks; views consume results. |
| Fixed-email invitation, activation and role safety | API / Backend | Database / Storage | Bind identity and consume credential atomically. |
| Admin decisions and attribution | API / Backend | Database / Storage | Filament delegates to the same authorized services and append-only audit. |
| Mail submission and stale-event checks | Backend worker | Database / Storage | Recheck current event/recipient before transport; persist honest status. |
| Phase 4 public projection | API / Backend | Frontend Server | Expose allowlisted fields only after the publication predicate. No directory in this phase. |

<phase_requirements>
## Phase Requirements

Descriptions are copied from REQUIREMENTS.md; support is the proposed implementation mapping. [VERIFIED: .planning/REQUIREMENTS.md:51-66]

| ID | Description | Research Support |
|---|---|---|
| MENT-01 (Must) | Mentors can complete and edit name, organization, job title, biography, expertise areas, domains, support types, required private contact email, optional private phone and availability. Source: PDF §§3.5, 5. User override: 2026-10-09. | Slice 1: validated drafts/approved updates, three taxonomy relationships, private contact fields. |
| MENT-02 (Must) | Mentors can select available, limited or not accepting requests; the last setting hides the request button. Source: PDF §3.5. | Slice 1: availability enum and request-eligibility contract for Phase 4. |
| MENT-03 (Must) | Publish only approved mentors with recorded public-display consent; all unapproved or nonconsenting profiles remain hidden. Source: PDF §§3.5–3.6, 4. | Slice 1: single publication policy, allowlisted public projection, independent consent/hide. |
| MENT-04 (Must) | A self-registering mentor verifies account email, completes the profile, gives consent and submits for pending external review; pending profiles remain hidden and the mentor sees status. Source: PDF §4.1; restored 2026-10-12. | Slices 1–2: complete verified consented Save enters pending once per review cycle. |
| MENT-05 (Must) | Administrators record external vetting results by approving/rejecting self-registered mentors, with optional internal note, actor and timestamp; the platform does not perform vetting. Source: PDF §§3.6, 4.1. | Slice 2: version-checked decisions, append-only audit, actor/time and internal note. |
| MENT-06 (Must) | Admins invite an expert using name, fixed email and optional note; email a personal single-use registration link valid for 14 days. Source: PDF §§3.6, 4.2; restored 2026-10-12. | Slice 3: fixed normalized recipient, hashed credential, private emailed 14-day link. |
| MENT-07 (Must) | An invited expert sets a password, completes the mentor profile and consents; automatically approve the profile and record the inviting administrator as approver. Source: PDF §4.2. | Slice 3: persisted preapproval authorizer; complete later Save invokes same completion rule. |
| MENT-08 (Must) | Track invitation queued/submitted/failed delivery separately from accepted/expired/cancelled lifecycle; resend/regenerate including expired links invalidates the previous token; cancellation blocks redemption. Submission is not inbox receipt. Source: PDF §§3.6, 4.2; restored 2026-10-12. | Slice 3 + mail foundation: generation rotation, atomic redemption/cancel, transport attempts. |
| MENT-09 (Must) | Admins create a mentor account/profile and email a secure single-use 14-day activation link; the mentor sets a password, reviews/corrects data and consents before publication. Resend/regenerate expired links and invalidate old tokens. Source: PDF §§3.6, 4.3; restored 2026-10-12. | Slice 4: minimally created invited account, activation and mentor-owned data check/consent. |
| MENT-10 (Must) | Admins can hide any mentor profile at any time. Source: PDF §3.6. | Slice 2: independent hide overlay with explanation; consent and saves cannot clear it. |
| MENT-11 (Should) | Admins can request changes to a self-registered profile rather than reject it. Source: PDF §3.6. | Slice 2: required mentor-facing change request; eligible resubmission on Save. |
| MAIL-01 (Must) | Email self-registered mentors approval/rejection decisions; private platform status remains available. Source: PDF §§3.9, 4.1; restored 2026-10-12. | Slice 2: approval/rejection/change-request mail plus durable private profile status. |
| MAIL-02 (Must) | Email administrators when a self-registered mentor awaits approval; private administration views remain. Source: PDF §§3.9, 4.1; user clarification; restored 2026-10-12. | Slice 2: one owned attempt per active administrator and pending review cycle. |
</phase_requirements>

## Project Constraints (from AGENTS.md)

No root AGENTS.md or project skill directories were found by the initial filesystem discovery; no extra project directives were loaded. This records the observation, not a claim about files outside the checkout. Configured agent-skill output supplied the researcher role itself and no additional project skill assignment. [VERIFIED: initial filesystem discovery and agent-skills query, 2026-10-19]

The phase context and inherited account contract remain authoritative: English TROPHY shell, fixed individual roles, no external send authorization, test-database/local-capture verification and Phase 4/5/6 boundaries. [VERIFIED: .planning/phases/03-mentor-onboarding-and-consent/03-CONTEXT.md:19-29,138]

## Standard Stack

### Existing dependencies — keep the lockfile

These are installed project dependencies, not new package recommendations. Exact lockfile values are quoted beside each claim. Do not make framework upgrades part of this phase. [VERIFIED: composer.json:11-25]

| Library / runtime | Current project value | Purpose / decision |
|---|---|---|
| Laravel | `"name": "laravel/framework", "version": "v13.34.0"` [VERIFIED: composer.lock:2245-2246] | Reuse transactions, Eloquent, validation, encrypted queue and mail. |
| Filament | `"name": "filament/filament", "version": "v5.9.0"` [VERIFIED: composer.lock:1191-1192] | Add protected mentor management pages. |
| Livewire | `"name": "livewire/livewire", "version": "v4.4.7"` [VERIFIED: composer.lock:3399-3400] | Existing Filament runtime; authorize every mutation. |
| PHPUnit | `"name": "phpunit/phpunit", "version": "12.5.38"` [VERIFIED: composer.lock:9531-9532] | Extend existing feature and real-PostgreSQL concurrency tests. |
| PHP | `"php": "^8.4"` [VERIFIED: composer.json:12] | Use installed PHP 8.4 explicitly; see environment audit. |
| Tailwind | `"tailwindcss": "^4.1.0"` [VERIFIED: package.json:18-20] | Reuse account styles; no component package needed. |
| PostgreSQL | Existing normalized email index: `CREATE UNIQUE INDEX users_normalized_email_unique ON users (lower(trim(email)))` [VERIFIED: database/migrations/2026_10_09_100001_add_account_fields_to_users_table.php:19] | Add relational constraints and real locking tests. |

**Version verification:** Versions above were read from the existing lock, not inferred from documentation or declared as latest registry releases. The installed lock's recorded package release times are 2026-09-29 (Laravel), 2026-09-26 (Filament), 2026-09-28 (Livewire), 2026-10-05 (PHPUnit), obtained by parsing each package record's time field. No package installation or upgrade is recommended; registry freshness does not change this phase's baseline. [VERIFIED: composer.lock, package records read and parsed in-session]

### Supporting patterns and alternatives

| Use | Instead of | Reason |
|---|---|---|
| Separate mentor job, attempts and typed mailables | Extending account mail with arbitrary strings | Existing non-recovery branch renders verification mail; mentor recipients may not have accounts yet. [VERIFIED: app/Jobs/SendAccountMail.php:40-55] |
| Durable profile status and admin review list | Installing a notification inbox or websocket stack | Required private status can come from domain rows. Laravel/Filament database notifications exist but add storage/panel wiring. [CITED: https://filamentphp.com/docs/5.x/notifications/database-notifications] |
| Pivots and small taxonomy models | JSON arrays of arbitrary category labels | Proposed product relationships support later filtering and reuse IndustryDomain. [VERIFIED: docs/data-model.md:9,22-24] |
| Explicit hidden overlay | A single approval value that overwrites approval | Context requires consent restoration to preserve administrator hiding and approved edits to retain approval. [VERIFIED: .planning/phases/03-mentor-onboarding-and-consent/03-CONTEXT.md:54-57] |

**Installation:** None. Use existing dependencies and normal project generators; do not add an authentication, invitation, state-machine or mail-provider package.

## Package Legitimacy Audit

Not applicable: this phase is planned with no new external packages. No registry-legitimacy claim is made for existing lockfile entries. If scope later introduces an installation, run the legitimacy gate against that ecosystem and verify the name through its official documentation before adding it to the plan.

## Existing Code Evidence and Reuse

Verbatim discrete values below are the source of truth for references in this report; proposed identifiers later in the document are explicitly prospective.

- Fixed account roles: `case Student = 'student'; case Startup = 'startup'; case Mentor = 'mentor'; case Administrator = 'administrator';` [VERIFIED: app/Enums/UserRole.php:7-10]
- Account lifecycle: `case Active = 'active'; case Inactive = 'inactive'; case Suspended = 'suspended'; case Invited = 'invited';` [VERIFIED: app/Enums/AccountStatus.php:7-10]
- Mentor submission policy: `return $user->isActive() && $user->role === UserRole::Mentor && $user->hasVerifiedEmail();` [VERIFIED: app/Services/Accounts/EmailVerificationPolicy.php:15-17]
- Account queue creation: `SendAccountMail::dispatch($attempt->id, $url, $token)->onConnection('database')->onQueue('account-mail');` [VERIFIED: app/Services/Accounts/AccountMailDelivery.php:33-37]
- Consumed queues: `DevCommands::artisan('queue:listen database --queue=account-mail,default --tries=3 --timeout=60', 'queue');` [VERIFIED: app/Providers/AppServiceProvider.php:25-26]
- Existing renderer: `$attempt->kind === 'recovery' ? new AccountPasswordResetMail($this->url) : new AccountVerificationMail($this->url)`; terminal attempt values `'queued'`, `'cancelled'`, `'submitted'`, `'failed'` are set/rechecked in the worker. [VERIFIED: app/Jobs/SendAccountMail.php:42-59,70-72]
- Existing audit target/actor columns: `$t->foreignId('actor_id')->constrained('users')->restrictOnDelete(); $t->foreignId('target_user_id')->constrained('users')->restrictOnDelete(); $t->string('action'); $t->text('note')->nullable(); $t->foreignId('issuance_id')->nullable()->constrained('admin_action_logs')->restrictOnDelete(); $t->timestampTz('created_at')->useCurrent();` [VERIFIED: database/migrations/2026_10_09_100005_create_admin_action_logs_table.php:13-18]
- Existing taxonomy storage: `Schema::create('industry_domains'`; `$t->string('name')->unique(); $t->boolean('active')->default(true);` [VERIFIED: database/migrations/2026_10_09_100004_create_industry_domains_table.php:11-15]
- Existing mentor page entry: `Route::get('/account/mentor-welcome', [AccountController::class, 'mentor'])->name('account.mentor');`; the response is `view('account.mentor-welcome')`. [VERIFIED: routes/web.php:34; app/Http/Controllers/AccountController.php:25-29]
- Private middleware: `'Cache-Control', 'no-store, private'` and `'Referrer-Policy', 'no-referrer'`. Existing exception privacy paths are `'reset-password*', 'account*', 'admin*', 'login', 'register', 'forgot-password'`; secret flash exclusion is `['password', 'password_confirmation', 'current_password', 'token']`. [VERIFIED: app/Http/Middleware/PrivateAccountResponse.php:13-14; bootstrap/app.php:22-26]
- Test settings: `name="DB_CONNECTION" value="pgsql"`, `name="DB_DATABASE" value="trophy_testing"`, `name="MAIL_MAILER" value="array"`, `name="QUEUE_CONNECTION" value="database"`. [VERIFIED: phpunit.xml:26-30]

Reuse the request/profile split and locked user recheck; do not extend the requester-specific completeness union with mentor exceptions. Create a dedicated mentor completeness service because approved mentors have different draft/validation rules. Reuse active/credential middleware, actual account identity and independent contact fields. [VERIFIED: app/Http/Controllers/RequesterProfileController.php:28-39; app/Services/Profiles/ProfileCompleteness.php:45-55]

Existing manual recovery illustrates separate authorizing administrator and later credential completer via issuance reference; its identity-check requirement belongs to recovery/email correction, not every mentor review. Reuse the authorization pattern, not the recovery method as a generic admin guard. [VERIFIED: app/Services/Accounts/ManualPasswordRecovery.php:16-23,56-62]

## Architecture Patterns

### System Architecture Diagram

Recommended flow; each decision is enforced by the backend, and all public exposure remains deferred to Phase 4.

```mermaid
flowchart TD
    A[Mentor Save or consent action] --> G[Authenticate role activity and credential version]
    B[Admin invitation creation review or hide] --> H[Authenticate current administrator]
    C[Invitation or activation POST] --> I[Validate fixed recipient credential and account state]
    G --> L[Transaction and ordered row locks]
    H --> L
    I --> L
    L --> V{Expected content version current?}
    V -->|No| E[Explain conflict and refresh review]
    V -->|Yes| S[Validate candidate and apply permitted transition]
    S --> D[(Profile pivots audit credential and mail attempts)]
    D --> P[Private mentor status and admin review list]
    D --> Q[After commit encrypted mentor job]
    Q --> T{Recipient generation and event still current?}
    T -->|No| X[Cancel obsolete attempt]
    T -->|Yes| M[Configured SMTP transport]
    M --> R[Submitted or finite retry then failed]
    D --> U[Publication predicate and public allowlist contract]
    U --> F[Phase 4 directory integration]
```

### State Representation and Completion

**Recommendation:** Add explicit PHP enums and relational columns for approval, joining path and availability. The following names are proposed implementation identifiers, not existing enum definitions: draft, pending, changes requested, rejected, approved; self-registration, invitation, administrator-created. Keep hide actor/time/explanation in separate nullable fields. Store current consent time, latest withdrawal time and consent-text version independently. Store content version, review-cycle number, approval actor/time, authorizing invitation/creation reference and mentor-checked time. Derive completeness from current validated fields plus pivots; completed time is informational. These implement D-01–D-16 rather than add product policy. [VERIFIED: .planning/phases/03-mentor-onboarding-and-consent/03-CONTEXT.md:33-65]

| Trigger | Required guard | Result |
|---|---|---|
| Initial partial Save | Active mentor; valid supplied values | Persist private draft and missing-field guidance; never submit or notify. |
| Complete self-registered/reopened/changes-requested Save | Verified through EmailVerificationPolicy; current consent; no hide; eligible state | Enter pending, increment review cycle and create MAIL-02 attempts once. |
| Pending Save | Valid supplied fields; retain pending even if later incomplete | Update full latest content and version; no new review cycle or duplicate admin mail; decision must validate latest completeness. |
| Approve / request changes / reject | Active admin; pending; expected content version matches under lock | Record decision actor/time/version; optional internal note; required mentor explanation for changes; queue mentor mail. Approve requires latest complete profile and valid submission conditions. |
| Rejected Save | Active owner | Save valid private progress, keep rejected; no submission. Explicit admin reopen clears rejection barrier and authorizes later eligible Save. |
| Approved Save | Candidate remains complete | Replace profile and pivots atomically; retain approval and hide/consent as independently authorized; publish eligible edits immediately. |
| Approved incomplete Save | Candidate missing required values | Reject profile/pivot/name mutation, retain old complete data; show missing-field errors. |
| Withdraw consent | Authenticated owner; active credential session; boolean/CSRF validation only | Commit withdrawal immediately, independently of invalid form data; do not clear hide or approval. |
| Give consent again | Owner; latest persisted complete profile | Restore only via full visibility predicate; no resubmission for an approved mentor and no hide override. |
| Admin hide | Active admin; mentor explanation required | Set overlay and append audit; never overwrite approval with a hidden status. No dedicated hide email. |
| Accepted invitation / activated administrator-created mentor | Fixed-email identity, valid single-use credential, correct role and account lifecycle | Persist preapproval authorization and mentor's check/consent as applicable; approve now only when completion conditions hold, otherwise approve on later eligible Save. |

The pending-incomplete behavior follows the user's allowance for pending edits and requirement to review the latest version. Show missing fields to both mentor and reviewer and disable approval at service level; do not approve an old snapshot. All entries above are technical interpretations of the cited locked decisions, with prospective schema names deliberately not represented as existing code.

**Consent boundary:** Use the same profile page and its one Save profile action, plus a clearly named independent “Withdraw public-display consent” control when currently consenting. Back it with a separate minimal request/service. A rejected incomplete profile edit must not roll back a separately requested withdrawal. Other edits cannot set consent indirectly through mass assignment. D-16 expressly preserves this independent operation. [VERIFIED: .planning/phases/03-mentor-onboarding-and-consent/03-CONTEXT.md:54-57]

**Publication recommendation:** One policy/service and query scope must require active mentor account, approved and currently complete persisted profile, activation/mentor data check where applicable, current explicit public consent and no admin hide. Availability does not remove directory visibility; Phase 4 must deny new requests when not accepting. Return only allowlisted public professional data; private contact email/phone, invitation notes, audit notes and credentials never appear in that projection. [VERIFIED: .planning/phases/03-mentor-onboarding-and-consent/03-CONTEXT.md:26-27,54-57]

### Invitation and Activation Contract

**Recommendation:** Use one invitation model with a typed purpose to distinguish invitation from administrator-created activation, immutable normalized email, name, optional private note, original authorizing admin, optional target account/profile, token hash, credential generation, expiry and acceptance/cancellation times. Generate a high-entropy random credential using PHP's secure random API, store only its digest, and compare with a timing-safe comparison. Set 14-day expiry on issuance/regeneration, not on job execution. PHP documents secure randomness and timing-safe comparison. [CITED: https://www.php.net/manual/en/function.random-bytes.php] [CITED: https://www.php.net/manual/en/function.hash-equals.php]

- New invitation: do not require a user row before acceptance. On POST acceptance, create the normalized mentor account and draft atomically, set password once, consume credential and preserve the authorizing admin for later completion. Account login may begin before profile completion; do not require public consent merely to create/save the initial account. Privacy-terms acceptance remains distinct from public-display consent. [VERIFIED: .planning/phases/03-mentor-onboarding-and-consent/03-CONTEXT.md:22,25-26,47-50]
- Existing active mentor: require normal sign-in and exact account-email match before acceptance; ignore/reject password setup fields, preserve credentials and role, and retain hide. Refuse inactive/suspended accounts. For an already approved account, preserve original approval history and record invitation acceptance separately. For an unapproved eligible account, use the invitation authorizer on completion. Never reopen rejection through acceptance. [VERIFIED: .planning/phases/03-mentor-onboarding-and-consent/03-CONTEXT.md:47-50,63-65]
- Administrator-created path: create an invited account with a random unusable password hash, profile from name/email and optional valid fields; do not mark it active or verified at creation. Activation POST sets its first chosen password and account active; record that the mentor reviewed the persisted data on the profile page. The existing active-account middleware cannot serve this initial invited activation action; use a dedicated token-gated endpoint, then normal login/profile flow. Existing login accepts only the active status. [VERIFIED: app/Http/Controllers/Auth/LoginController.php:29-35; app/Enums/AccountStatus.php:7-10]
- Regeneration and cancellation lock the same credential row as redemption. Rotate hash/generation, invalidate queued old-generation mail and return honest private statuses. Expiry is checked against current time at every POST and worker execution; display expiry without depending on a scheduler. Duplicate admin Create must resolve to the existing open recipient/purpose record, with explicit resend/regenerate, never silently produce concurrent valid links. Add unique normalized account email, unique profile user, unique token hash, unique taxonomy pivots and a database-enforced single-open invitation policy. PostgreSQL supports partial unique indexes; predicates should use stable lifecycle fields rather than wall-clock expiry expressions. [CITED: https://www.postgresql.org/docs/current/indexes-partial.html]
- When self-registration races invitation acceptance, uniqueness decides account creation. Retry as the existing-account sign-in branch rather than attach an anonymous acceptance to someone else's new account. Add an invitation-specific server-side continuation keyed by credential ID; existing SafeAccountDestination only stores a selected mentor ID and does not implement this continuation. Never accept an arbitrary redirect URL. [VERIFIED: app/Support/SafeAccountDestination.php:10-27]

**Email proof:** Do not fabricate verified state at admin creation. Safest bounded implementation: reuse existing account confirmation after invitation/activation, permit incomplete progress immediately, and require the existing verification policy before the final preapproval completion rule. Credited invitation-token possession as email verification would be a separate explicit implementation choice and needs evidence/tests of recipient binding; it is not a locked user decision. Existing policy currently requires confirmed email. [VERIFIED: app/Services/Accounts/EmailVerificationPolicy.php:15-17; .planning/phases/02.1-email-infrastructure-and-account-email-workflows/02.1-CONTEXT.md:19,28]

### Versioning, Lock Order and Races

Laravel supplies transaction and pessimistic-lock APIs; a lock serializes work but does not tell whether the reviewer saw the current content. Pair the lock with an expected version captured when the full review content was rendered. [CITED: https://laravel.com/docs/13.x/database#database-transactions] [CITED: https://laravel.com/docs/13.x/queries#pessimistic-locking]

**Recommendation:** All mentor mutations lock target User first, MentorProfile second, related invitation third, attempt last; sort multiple user IDs if an operation locks more than one. An invitation-only issuance can lock its own row, but must never then wait on a target user locked by a user-first flow. For a nonexistent identity, rely on database uniqueness plus rollback/retry, not a lock on a missing row. On profile Save, increment content version for every changed reviewed field, contact, availability, consent or taxonomy membership; sync pivots in the same transaction. Load review page data as one consistent versioned snapshot, not fields at one instant and version afterward. A locked Livewire property is defense in depth, not authorization. [CITED: https://livewire.laravel.com/docs/4.x/security]

| Race | Required invariant / test |
|---|---|
| Save vs Approve/Reject/Request changes | If Save commits first, stale decision conflicts; if decision first, Save obeys the new state. |
| Two admin decisions | Only one pending-to-decision transition, one decision audit and one event attempt set. |
| Two redemptions | One successful credential consumption; one account/profile/acceptance; loser gets safe invalid/used feedback. |
| Redeem vs cancel/regenerate/expire | Whichever authorized operation commits first governs; old generation never succeeds. |
| Duplicate invitations / registration collision | One normalized account and one open intended credential, regardless of simultaneous requests. |
| Consent withdrawal vs approval/hide | Withdrawal cannot be lost through stale form save or decision; hide remains authoritative. Require expected version on writes that could restore consent. |
| Account email/status change vs mail | Lock/recheck recipient identity, account state and credential/event generation before transport; obsolete mail cancels. |
| Pending Save vs admin notifications | Same review cycle, latest review content, no repeated MAIL-02 just for editing. |
| SMTP accepted then worker crashes | At-least-once mail may duplicate; link/event idempotency prevents duplicated domain effects. |

### Actor Attribution and Audit Schema

**Recommendation:** Extend the existing append-only AdminActionLog without rewriting historic rows. Permit target_user_id to be nullable only when an invitation subject FK exists; add an invitation subject, reviewed content version, separate mentor-facing message and optional performed-by-user reference. Keep existing note internal. Original actor remains the authorizing administrator for delayed preapproval, while performed-by identifies the mentor whose completion triggered it. Reference the original issuance log; never claim an administrator performed the mentor's password setup or consent. For direct admin decisions actor and performer are the acting admin. This follows the existing recovery issuance/completion distinction. [VERIFIED: app/Services/Accounts/ManualPasswordRecovery.php:34-35,56-62]

Issue invitation → audit invitation subject without a user → redeem links the resulting account/profile → later complete Save records automatic approval with original authorizing admin and current triggering mentor. Do not use a fake user target, silently drop invitation audits or change the existing account recovery audit semantics. Existing model prevents update/delete events, so record transitions with new rows. [VERIFIED: app/Models/AdminActionLog.php:18-21; database/migrations/2026_10_09_100005_create_admin_action_logs_table.php:13-18]

### Mail Pattern

**Recommendation:** Add MentorMailDelivery, MentorMailAttempt and SendMentorMail, plus explicit mailables for invitation, activation, review outcome and administrator pending review. Match events exhaustively; unknown kinds fail safely. Dispatch encrypted jobs after commit, with owned attempt metadata and no plaintext credential in attempts/audit. Keep finite retries, sanitized exceptions without original exception chaining, terminal status protection and stale-generation/event cancellation. Laravel documents encrypted jobs and commit-aware dispatch. [CITED: https://laravel.com/docs/13.x/queues]

Dispatch on the already consumed account-mail queue; the queue name is operational, not a request to reuse its renderer. If a mentor-mail queue is chosen instead, plan an explicit AppServiceProvider and operations-worker change in the same slice. Existing consumed queues are quoted in the evidence ledger. [VERIFIED: app/Providers/AppServiceProvider.php:25-26]

For pending mail, persist one event key per review cycle and one attempt per current active administrator recipient, with a database uniqueness constraint. Ordinary pending edits do not generate new events. For outcome mail, bind to the decision event and cancel obsolete unsent events when a newer decision supersedes them. Recheck recipient's current login email and role/activity; messages go to account email, not editable private contact email. Invitation mail binds immutable fixed email and credential generation instead of requiring an existing active user. Activation mail permits the intended invited account only. Private account/admin status survives dispatch/provider failures. No automatic historical replay and no dedicated hide email. [VERIFIED: .planning/phases/03-mentor-onboarding-and-consent/03-CONTEXT.md:23-29,56]

Hold the relevant transition locks through bounded SMTP submission if retaining the existing strong “nothing obsolete after cancellation commits” ordering. Releasing locks before SMTP creates a cancellation/send window; do not claim strict exclusion if choosing that tradeoff. SMTP cannot be rolled back: document possible duplicate submission after worker crash. Existing worker holds locks around send and sanitizes errors. [VERIFIED: app/Jobs/SendAccountMail.php:34-59]

## Exact Proposed Files Grouped by Vertical Slice

All new paths and class names below are **proposals**, not claims that those files currently exist. Migration filenames are intentionally proposed for dependency ordering. Keep slices end-to-end with routes, UI, persistence and tests rather than a database-only plan.

| Slice | New proposed files | Existing source edits | Done when |
|---|---|---|---|
| 1 — Mentor profile, consent and publication contract | app/Enums/MentorApprovalStatus.php; app/Enums/MentorJoiningPath.php; app/Enums/MentorAvailability.php; app/Models/MentorProfile.php; app/Models/ExpertiseArea.php; app/Models/SupportType.php; database/migrations/2026_10_19_030001_create_mentor_profiles_and_taxonomies.php; database/seeders/MentorTaxonomySeeder.php; app/Services/Mentors/MentorProfileCompleteness.php; app/Services/Mentors/SaveMentorProfile.php; app/Services/Mentors/MentorPublication.php; app/Services/Mentors/SetMentorConsent.php; app/Http/Requests/SaveMentorProfileRequest.php; app/Http/Requests/SetMentorConsentRequest.php; app/Http/Controllers/MentorProfileController.php; resources/views/account/mentor-profile.blade.php; tests/Feature/MentorProfileTest.php; tests/Feature/MentorPublicationTest.php | User relationships; RegisterAccount mentor draft creation; AccountController mentor entry; routes/web.php; existing account styles only as needed | Partial/complete/approved saves, private fields and withdrawal work; verified completeness leads to pending state; public predicate tested without building directory. |
| 2 — Latest-version review, hide/reopen and decision/admin mail | database/migrations/2026_10_19_030002_create_mentor_credentials_mail_and_audit_fields.php; app/Models/MentorInvitation.php; app/Models/MentorMailAttempt.php; app/Services/Mentors/ReviewMentorProfile.php; app/Services/Mentors/ManageMentorVisibility.php; app/Services/Mentors/MentorMailDelivery.php; app/Jobs/SendMentorMail.php; app/Mail/MentorReviewOutcomeMail.php; app/Mail/MentorPendingReviewMail.php; resources/views/mail/mentor-review-outcome.blade.php; resources/views/mail/mentor-pending-review.blade.php; app/Filament/Pages/MentorReviews.php; resources/views/filament/pages/mentor-reviews.blade.php; tests/Feature/MentorReviewTest.php; tests/Feature/MentorMailDeliveryTest.php; tests/Feature/MentorConcurrencyTest.php; tests/Support/mentor-race-worker.php | AdminActionLog schema/casts without removing existing semantics; AdminPanelProvider explicit page registration; SaveMentorProfile pending-event dispatch; docs/data-model.md and docs/email-operations.md | Approve/request changes/reject/reopen/hide are protected and audited; stale review conflicts; MAIL-01/02 use real queue/local SMTP and private status. |
| 3 — Administrator invitation and delayed completion | app/Services/Mentors/ManageMentorInvitation.php; app/Services/Mentors/AcceptMentorInvitation.php; app/Http/Controllers/MentorInvitationController.php; app/Http/Requests/AcceptMentorInvitationRequest.php; app/Support/MentorInvitationDestination.php; app/Filament/Pages/MentorInvitations.php; resources/views/filament/pages/mentor-invitations.blade.php; resources/views/mentors/invitation.blade.php; app/Mail/MentorInvitationMail.php; resources/views/mail/mentor-invitation.blade.php; tests/Feature/MentorInvitationTest.php | AdminPanelProvider; routes/web.php; bootstrap/app.php private exception coverage if using non-account URL; login continuation; mentor mail exhaustive cases; SaveMentorProfile preapproval completion; docs/account-operations.md | New/existing mentors accept once, complete later, approver persists; duplicate/wrong-role/rejected/stale recipient/regeneration/cancel races pass. |
| 4 — Administrator creation/activation and acceptance | app/Services/Mentors/CreateMentorAccount.php; app/Services/Mentors/ActivateMentorAccount.php; app/Http/Controllers/MentorActivationController.php; app/Http/Requests/ActivateMentorAccountRequest.php; app/Filament/Pages/CreateMentor.php; resources/views/filament/pages/create-mentor.blade.php; resources/views/mentors/activation.blade.php; app/Mail/MentorActivationMail.php; resources/views/mail/mentor-activation.blade.php; tests/Feature/MentorActivationTest.php; tests/Feature/PhaseThreeAcceptanceTest.php; tests/Browser/phase-three-acceptance.cjs | AdminPanelProvider; routes/web.php; bootstrap/app.php privacy/error coverage; invitation service purpose branch; mail case; browser fixture helper or dedicated safe fixture; docs/data-model.md, docs/wireframes.md, docs/account-operations.md, docs/email-operations.md | Name/email creation, 14-day setup, interrupted activation, mentor review/consent, delayed preapproval and all three journeys verified at mobile/tablet/desktop. |

The shared credential/mail/audit migration in Slice 2 creates the minimal support tables before invitations are exposed in Slice 3; this allows invitation-subject audit FKs and attempt metadata without circular migration dependencies. This is scaffolding inside a working review/mail slice, not a claim that invitation delivery is completed early. Admin review screens should render every reviewed field and taxonomy membership beside the captured version; pending-list status alone is insufficient.

## Don't Hand-Roll

| Problem | Don't build | Use instead |
|---|---|---|
| Session/role/account safety | A second account authentication stack | Existing middleware and User/credential services. [VERIFIED: bootstrap/app.php:19; app/Services/Accounts/CredentialRevocation.php:13-31] |
| Cryptography | Predictable codes, plaintext tokens or custom encryption | PHP secure randomness/digest comparison and Laravel encrypted jobs. [CITED: https://www.php.net/manual/en/function.random-bytes.php] |
| Concurrent lifecycle enforcement | JavaScript disabled buttons or check-then-save | Database constraints plus transaction locks and expected content version. [CITED: https://laravel.com/docs/13.x/queries#pessimistic-locking] |
| SMTP provider integration | Direct provider HTTP client / new vendor SDK | Existing configurable framework mail transport and local capture. [VERIFIED: docs/email-operations.md, read in-session] |
| Admin security | Hidden buttons as the guard | Fresh administrator authorization in each service/method. [CITED: https://livewire.laravel.com/docs/4.x/security] |

## Runtime State Inventory

This is mostly additive domain work; the proposed audit schema extension is a migration. Inventory is bounded to repository evidence, not an audit of unqueried external services.

| Category | Items Found | Action Required |
|---|---|---|
| Stored data | Existing users, normalized identity index, account attempts/audits and requester domain relationships. [VERIFIED: database/migrations/2026_10_09_100001_add_account_fields_to_users_table.php:12-19; database/migrations/2026_10_09_100004_create_industry_domains_table.php:11-17] | Add migrations; preserve rows and recovery issuance references. Backfill missing draft only for existing mentor-role accounts; never assign approval/consent/verification. |
| Live service config | Existing worker queue list quoted above; production provider settings were not queried. | Keep consumed queue, restart worker after new code; no provider/sender changes or live send. |
| OS-registered state | No OS rename/re-registration required by this additive design; OS registrations were not enumerated. | Existing PostgreSQL/worker operation only; no invented “none found” assertion. |
| Secrets/env vars | Existing configurable SMTP remains; private values were not read. | No new secret names needed; retain app encryption key across queued encrypted jobs. |
| Build artifacts | Existing Filament/public asset pipeline and installed dependencies. [VERIFIED: composer.json:45-49,59-63; package.json:6-9] | Build existing styles and publish Filament assets per normal project workflow; no package rename/reinstall. |

## Common Pitfalls

1. **Overloading hidden/approved/consent:** A single status loses approval or lets consent restore a hidden profile. Use the independent overlay and truth-table tests. [VERIFIED: .planning/phases/03-mentor-onboarding-and-consent/03-CONTEXT.md:54-57]
2. **Validating withdrawal through the full profile form:** An incomplete edit can trap visibility. Give withdrawal its own minimal command and assert the persisted complete profile remains unchanged. [VERIFIED: .planning/phases/03-mentor-onboarding-and-consent/03-CONTEXT.md:57]
3. **Checking version outside the lock:** Two reviewers or a mentor edit can silently approve unseen content. Compare the rendered version after acquiring locks and refresh the entire review on conflict. [CITED: https://laravel.com/docs/13.x/queries#pessimistic-locking]
4. **Approving only during token redemption:** Interrupted onboarding remains unapprovable later. Persist the authorizing path and run one completion rule both after redemption and on subsequent Save. [VERIFIED: .planning/phases/03-mentor-onboarding-and-consent/03-CONTEXT.md:26,47-50]
5. **Treating invitations as recovery or generic account mail:** This can reset existing credentials or send a verification template. Use typed mentor dispatch; account worker's branch is quoted above. [VERIFIED: app/Jobs/SendAccountMail.php:54]
6. **Unconsumed queue and fictitious delivery:** A queued row is not submitted mail, and SMTP submission is not inbox receipt. Execute a real database worker/local SMTP assertion; follow the consumed queue contract. [VERIFIED: docs/email-operations.md, read in-session; app/Providers/AppServiceProvider.php:26]
7. **Trusting Filament public properties:** ID/version/action arguments can be forged; reauthorize in methods and services, reload state, validate input and compare versions. Filament custom actions need explicit authorization. [CITED: https://filamentphp.com/docs/5.x/actions/overview] [CITED: https://livewire.laravel.com/docs/4.x/security]
8. **Copying stale provisional docs:** Older data-model/wireframes still contain manual-link/no-email and a hidden approval value. Update only this phase's active mentor contracts; current context supersedes those statements. [VERIFIED: docs/data-model.md:35-44,50-61; docs/wireframes.md:13-18; .planning/phases/03-mentor-onboarding-and-consent/03-CONTEXT.md:23]

## Code Examples

These are existing verified reusable primitives, not a complete mentor implementation.

### Lock and fresh credential check

Verbatim source excerpt (the requester role check must become a mentor check in the proposed service). [VERIFIED: app/Http/Controllers/RequesterProfileController.php:30-32]

DATA_708d6f1c_START
```php
DB::transaction(function () use ($r, $c) {
    $user = User::whereKey($r->user()->id)->lockForUpdate()->firstOrFail();
    abort_unless($user->isActive() && $user->isRequester() && $r->session()->get('credential_version') === $user->credential_version, 403);
    // Existing controller continues with requester profile persistence.
});
```
DATA_708d6f1c_END

### Commit-aware owned mail

Existing dispatch statement and callback shape, quoted without adding new domain kinds. [VERIFIED: app/Services/Accounts/AccountMailDelivery.php:33-39]

DATA_9a6b8453_START
```php
DB::afterCommit(function () use ($attempt, $url, $token) {
    try {
        SendAccountMail::dispatch($attempt->id, $url, $token)->onConnection('database')->onQueue('account-mail');
    } catch (\Throwable) {
        AccountMailAttempt::whereKey($attempt->id)->where('status', 'queued')->update(['status' => 'failed', 'failed_at' => now()]);
    }
});
```
DATA_9a6b8453_END

Use this pattern in the proposed mentor delivery service with its own job/model and exhaustive event cases; do not call the existing job with mentor kinds.

## State of the Art

| Earlier/provisional approach | Current phase contract | Impact |
|---|---|---|
| Manual mentor links and deferred email | 2026-10-12 restored transactional mentor mail | Preserve private status and add real queued submission. [VERIFIED: .planning/phases/03-mentor-onboarding-and-consent/03-CONTEXT.md:23] |
| Approval status also expresses hidden | 2026-10-19 independent consent/hide behavior | Model hiding separately; no re-review on approved edit. [VERIFIED: .planning/phases/03-mentor-onboarding-and-consent/03-CONTEXT.md:54-57] |
| Separate Submit / completed acceptance required up front | Single eligible Save; invitation account can complete later | Persist preapproval provenance and reuse one completion transition. [VERIFIED: .planning/phases/03-mentor-onboarding-and-consent/03-CONTEXT.md:34,48] |

No dependency deprecation or framework migration is required/recommended.

## Assumptions Log

No unverified package, compatibility, compliance, retention or performance claim is used to lock a decision. Proposed schema names, files and service boundaries are explicitly recommendations; they require planner review, not user re-approval of the already authorized product scope.

| # | Claim | Section | Risk if Wrong |
|---|---|---|---|
| — | None: factual claims are repository evidence or official citations; operational unknowns are listed below. | — | — |

## Resolved Open Questions

1. **RESOLVED — taxonomy content:** Plans 01–02 implement relational expertise/support models, reuse IndustryDomain, provide local/testing fixtures plus honest empty guidance, and add minimum usable Phase 3 administration. Production labels remain operator input; general taxonomy moderation stays Phase 5. Existing industry seeder remains restricted to local/testing. [VERIFIED: database/seeders/IndustryDomainSeeder.php:12-15; PLAN: 03-01, 03-02]
2. **RESOLVED — email proof on invitation/activation redemption:** Administrator issuance/creation never marks an address verified. A successful mailed-token redemption may verify only the immutable normalized recipient after purpose/generation/recipient binding is revalidated and negative-tested; self-registration continues to use EmailVerificationPolicy. [PLAN: 03-06, 03-07, 03-08, 03-09]
3. **RESOLVED — already-approved mentor invitation attribution:** Preserve existing approval/approver history and append invitation acceptance/authorizer separately. Delayed preapproval records the original inviter/creator as authorizer and the mentor as performer; accepting a new invitation never rewrites an earlier approval. [PLAN: 03-07, 03-09]
4. **RESOLVED — production operations ownership:** Phase 3 uses the existing configurable SMTP/database worker and reserved-.test local capture only. Sender/domain/DNS/EU-processing proof and approved production privacy/support wording remain explicit Phase 6/operator obligations; no external send is added or claimed here. [VERIFIED: .planning/phases/03-mentor-onboarding-and-consent/03-CONTEXT.md:29,138; PLAN: 03-10, 03-12]

## Environment Availability

Read-only probes were run during research. A negative socket probe is an observation, not proof that the service is uninstalled.

| Dependency | Observation | Execution recommendation |
|---|---|---|
| PHP baseline | Explicit Homebrew PHP reports 8.4.26; default shell php reports 8.5.11. [VERIFIED: runtime --version probes, 2026-10-19] | Put PHP 8.4 first on PATH before checks. |
| Node baseline | Explicit Homebrew Node 22 reports v22.23.3; default node reports v20.19.4. [VERIFIED: runtime --version probes, 2026-10-19] | Put Node 22 first on PATH for builds/capture/browser runner. |
| PostgreSQL CLI | pg_isready exists for PostgreSQL 17; /tmp and 127.0.0.1:5432 both returned “no response” in this research sandbox. [VERIFIED: pg_isready probes, 2026-10-19] | Verify/start the existing local service before tests; use only the dedicated test database. No database changes were run in research. |
| Local SMTP capture | Script accepts only reserved .test recipients, listens locally, never relays and creates private captures. Path creator: `const dir = path.resolve('storage/app/private/mail-capture'); fs.mkdirSync(dir, { recursive: true });` [VERIFIED: scripts/smtp-capture.cjs:5-15,20] | Start capture through existing npm script; no live sandbox mail. |
| Browser runner | Existing acceptance script and fixture patterns are in repository; runtime was not launched. [VERIFIED: docs/email-operations.md, read in-session] | Reuse configured installed runner; report a missing binary as an environment prerequisite, never add a package silently. |

Recommended shell setup:
```sh
export PATH="/opt/homebrew/opt/php@8.4/bin:/opt/homebrew/opt/node@22/bin:$PATH"
```
These absolute executable locations were probed directly, not inferred project artifacts.

## Validation Architecture

Nyquist and security enforcement default to enabled: config contains only the auto-chain workflow flag, with no explicit disabling value. Literal configuration is `"workflow": { "_auto_chain_active": false }`. [VERIFIED: .planning/config.json:1-5]

### Test Framework

| Property | Value |
|---|---|
| Framework | Existing PHPUnit 12.5.38, quoted in Standard Stack. |
| Config | phpunit.xml; dedicated PostgreSQL test settings quoted in evidence ledger. |
| Quick run | Proposed: `php artisan test --filter='MentorProfileTest\|MentorPublicationTest'` (use explicit PHP 8.4 PATH; separate individual files if shell/filter handling differs). |
| Full suite | `php artisan test` with the existing test config; `npm run build`; existing and new browser acceptance scripts for UI gate. |
| Concurrent tests | Adapt RecoveryConcurrencyTest and its separate-process barrier/cleanup; do not use uncommitted RefreshDatabase fixtures across child processes. Existing helper asserts the test database before racing. [VERIFIED: tests/Feature/RecoveryConcurrencyTest.php:18-54,78-84] |

Quick commands below target **proposed** files, which do not yet exist. Keep each focused test group under 30 seconds; split concurrency cases if necessary. The previous full-suite result is historic evidence, not a phase result or timing guarantee. [VERIFIED: .planning/phases/02.1-email-infrastructure-and-account-email-workflows/02.1-VERIFICATION.md:88]

### Phase Requirements → Test Map

| Req ID | Behavior / critical cases | Type | Proposed automated command | Exists? |
|---|---|---|---|---|
| MENT-01 | Draft, invalid inputs, pivot ownership, approved-incomplete rollback and independent contacts | Feature | `php artisan test tests/Feature/MentorProfileTest.php` | Wave 0 |
| MENT-02 | Default/three choices; not-accepting remains visible but request-ineligible contract | Feature | `php artisan test tests/Feature/MentorPublicationTest.php` | Wave 0 |
| MENT-03 | Publication truth table; no private projection leakage; withdraw/restore/hide | Feature | `php artisan test tests/Feature/MentorPublicationTest.php` | Wave 0 |
| MENT-04 | Unverified progress allowed; eligible Save submits once; pending edits latest | Feature | `php artisan test tests/Feature/MentorProfileTest.php` | Wave 0 |
| MENT-05 | Current admin authorization, stale version conflict, actor/time/internal privacy | Feature + race | `php artisan test tests/Feature/MentorReviewTest.php` | Wave 0 |
| MENT-06 | Fixed-email token, expiry boundary, role collision, normalized uniqueness | Feature + race | `php artisan test tests/Feature/MentorInvitationTest.php` | Wave 0 |
| MENT-07 | New/existing account path; no credential reset; delayed autoapproval original actor | Feature | `php artisan test tests/Feature/MentorInvitationTest.php` | Wave 0 |
| MENT-08 | Single consumption, cancel/regenerate races, lifecycle vs transport and stale jobs | Feature + race | `php artisan test tests/Feature/MentorConcurrencyTest.php` | Wave 0 |
| MENT-09 | Minimal creation, hidden before checked/consented completion, activation interrupted/expired | Feature | `php artisan test tests/Feature/MentorActivationTest.php` | Wave 0 |
| MENT-10 | Required hide message, internal-note exclusion, owner cannot unhide | Feature | `php artisan test tests/Feature/MentorReviewTest.php` | Wave 0 |
| MENT-11 | Required mentor-facing explanation in page/mail; Save resubmits eligible state | Feature | `php artisan test tests/Feature/MentorReviewTest.php` | Wave 0 |
| MAIL-01 | Outcome private status + queued job + real local SMTP; no note/token leak | Integration | `php artisan test tests/Feature/MentorMailDeliveryTest.php` | Wave 0 |
| MAIL-02 | Active admins only, one attempt per review cycle/recipient, latest review link | Integration | `php artisan test tests/Feature/MentorMailDeliveryTest.php` | Wave 0 |

### Sampling Rate and Wave 0 Gaps

- Per task: focused owning feature tests plus formatting check on changed PHP.
- Per wave: all mentor tests and relevant account email/role/credential regressions.
- Phase gate: complete suite, asset build, real PostgreSQL race tests, local SMTP capture and browser journeys at 390/768/1280 widths with keyboard/error/overflow checks.
- Create the proposed mentor test files, factories and separate-process worker as part of their owning vertical slices; reuse existing TestCase/config rather than installing another framework.
- Add real worker tests for after-commit rollback, encrypted failed payloads, sanitized provider exceptions, finite retries, immutable submitted state and dispatch failure preserving saved data.
- Add browser fixtures explicitly forcing the test database; all new email evidence stays in local capture with reserved .test recipients. No external send checkpoint is required or authorized.
- Manual visual review is required for grouped form readability, focus/error association, stale-review recovery and explanation visibility; server behavior and privacy must also have automated assertions.

## Security Domain

### Applicable ASVS Categories

Use ASVS **5.0** category numbering. The older template's V2/V3/V4 authentication/session/access labels belong to a different version and must not be copied as current. Official chapter titles verified below. [CITED: https://github.com/OWASP/ASVS/tree/v5.0.0/5.0/en]

| ASVS 5.0 category | Applies | Standard control / phase evidence |
|---|---|---|
| V1 Encoding and Sanitization | Yes | Escaped Blade text/notes/mail; bound ORM queries; no user HTML. [CITED: https://raw.githubusercontent.com/OWASP/ASVS/v5.0.0/5.0/en/0x10-V1-Encoding-and-Sanitization.md] |
| V2 Validation and Business Logic | Yes | Typed lifecycle, candidate completeness, independent withdrawal, uniqueness and race tests. [CITED: https://raw.githubusercontent.com/OWASP/ASVS/v5.0.0/5.0/en/0x11-V2-Validation-and-Business-Logic.md] |
| V6 Authentication | Yes | Existing account sign-in for existing mentors; no invitation password reset or role conversion. [CITED: https://raw.githubusercontent.com/OWASP/ASVS/v5.0.0/5.0/en/0x15-V6-Authentication.md] |
| V7 Session Management | Yes | Session regeneration on authentication and credential/version enforcement after activation. [CITED: https://raw.githubusercontent.com/OWASP/ASVS/v5.0.0/5.0/en/0x16-V7-Session-Management.md] |
| V8 Authorization | Yes | Fresh active admin/owner checks, fixed identity, safe field allowlist, hidden/contact privacy. [CITED: https://raw.githubusercontent.com/OWASP/ASVS/v5.0.0/5.0/en/0x17-V8-Authorization.md] |
| V11 Cryptography | Yes | Framework password hashing/encryption, random token digest and timing-safe comparison. [CITED: https://raw.githubusercontent.com/OWASP/ASVS/v5.0.0/5.0/en/0x20-V11-Cryptography.md] |
| V14 Data Protection | Yes | Private responses, no-referrer, secret flash exclusions, no secret logs or public contacts. [CITED: https://raw.githubusercontent.com/OWASP/ASVS/v5.0.0/5.0/en/0x23-V14-Data-Protection.md] |

### Known Threat Patterns and Required Tests

The following is the proposed phase threat model, not a certification claim.

| Threat | STRIDE | Mitigation / verification |
|---|---|---|
| Existing account takeover or role conversion via invitation | Spoofing / elevation | Signed-in matching existing mentor only; no password mutation; wrong-role/inactive/suspended denial. |
| Replay/regenerated/cancelled token accepted concurrently | Tampering | Lock + hash/generation/expiry/lifecycle checks and single terminal consumption. |
| Stale admin review approves unseen edit | Tampering | Exact full-content version captured/rendered, row-lock comparison and race test. |
| Mentor restores hidden profile through consent/Save | Elevation | Independent hide overlay, protected server fields and publication predicate. |
| Consent withdrawal blocked or lost | Tampering | Dedicated minimal command, expected version for restoration, stale-save race test. |
| Private notes, contacts or credential URL leak | Information disclosure | Public allowlist; private middleware/error responses; encrypted payload; sanitized unchained exception; no token in attempt/audit. |
| Duplicate notification flood | Denial of service | Transition-specific event keys, recipient uniqueness, bounded admin resend/throttle and retries. |
| False attribution of automatic approval | Repudiation | Immutable issuing admin + triggering mentor + reviewed version/time; no rewritten history. |

## Sources

### Primary repository evidence

Opened in-session: Phase 03 context; REQUIREMENTS/STATE/PROJECT/ROADMAP/config; extracted product source; data-model/wireframes/UI/communication/account/email operations; inherited Phase 2/2.1 context/UI/verification; account User/enums/registration/login/verification/recovery/credential/mail sources; requester completeness/save and IndustryDomain; audit migrations/model; Filament page/provider; routes/bootstrap/private middleware; mail/race tests and worker; lock/manifests and SMTP capture. Exact relevant source lines and verbatim discrete values are cited above.

### Official documentation (MEDIUM confidence by seam)

- [Laravel 13 queues](https://laravel.com/docs/13.x/queues): encrypted jobs, after-commit dispatch and queue selection.
- [Laravel 13 transactions](https://laravel.com/docs/13.x/database#database-transactions) and [pessimistic locks](https://laravel.com/docs/13.x/queries#pessimistic-locking): atomic state changes.
- [Filament 5 actions](https://filamentphp.com/docs/5.x/actions/overview), [database notifications](https://filamentphp.com/docs/5.x/notifications/database-notifications): explicit custom-action authorization and optional inbox plumbing.
- [Livewire 4 security](https://livewire.laravel.com/docs/4.x/security): untrusted action/public-property input.
- [PostgreSQL partial indexes](https://www.postgresql.org/docs/current/indexes-partial.html): database uniqueness over selected lifecycle states.
- [PHP random_bytes](https://www.php.net/manual/en/function.random-bytes.php), [hash_equals](https://www.php.net/manual/en/function.hash-equals.php): standard credential primitives.
- [OWASP ASVS 5.0](https://github.com/OWASP/ASVS/tree/v5.0.0/5.0/en): verified chapter mapping; no compliance certification.

## Metadata

Research-plan seam selected Context7 for library questions and websearch for security. Context7 tools and ctx7 CLI were unavailable in this host; official documentation was opened with the built-in browser fallback. The classify-confidence seam returned MEDIUM for websearch with official cross-check; unknown provider IDs returned LOW and were not used to inflate confidence. No graph context was injected because graphify status reported disabled. No implementation/config/state changes or tests were run by this research task. The canonical output is this file; orchestrator owns committing its phase artifacts together.

| Area | Confidence | Reason |
|---|---|---|
| Existing stack and integration seams | HIGH for inspected source | Lockfile and source definitions opened, discrete values quoted; no registry/current-version upgrade claim. |
| Framework capabilities | MEDIUM | Current official versioned docs opened; confidence tier obtained from code seam. |
| Architecture and race design | MEDIUM | Prescriptive technical synthesis of locked context and verified transactional APIs; implementation still needs tests. |
| Production environment/readiness | Unverified | Private external services and production evidence were not queried; explicitly deferred. |

**Research date:** 2026-10-19
**Valid until:** 2026-10-26 for framework/API details; recheck repository evidence after dependencies or account flows change.
