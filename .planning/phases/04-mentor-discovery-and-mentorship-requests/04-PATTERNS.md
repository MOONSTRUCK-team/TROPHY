# Phase 04: Mentor discovery and mentorship requests — Pattern Map

**Mapped:** 2026-10-20  
**Scope:** Proposed file families below; exact new filenames are planner choices, not existing contracts. Existing analog paths were checked with `git ls-files`. No runtime checks performed.

## File Classification

| New/modified file or family | Role | Data flow | Closest tracked analog | Quality |
|---|---|---|---|---|
| `app/Filament/Pages/MentorReviews.php`, proposed Mentors workspace/full-review pages; invitation/create page integration | component | request-response | `app/Filament/Pages/MentorReviews.php` | exact existing review; role-match new navigation |
| `resources/views/filament/pages/mentor-*.blade.php`, workspace/review views; `app/Providers/Filament/AdminPanelProvider.php` | component/provider | request-response | existing review page and provider | role-match |
| Proposed public directory/detail controller and `resources/views/mentors/` views; `routes/web.php` | controller/route/component | request-response | `app/Services/Mentors/MentorPublication.php`; `resources/views/components/mentor-card.blade.php` | partial; no real directory yet |
| `app/Services/Mentors/MentorPublication.php`; proposed directory query | service | transform/CRUD | `app/Services/Mentors/MentorPublication.php` | exact projection; partial list query |
| `app/Support/SafeAccountDestination.php`, `app/Http/Controllers/Auth/LoginController.php`; requester completion integration | utility/controller | request-response | same existing files | exact continuation seams |
| Proposed request controller/form request or Livewire component; request list/detail/submission and decision modal views; account navigation | controller/component | request-response | `app/Filament/Pages/MentorReviews.php`; `resources/views/components/form-feedback.blade.php` | role-match; no dialog analog |
| Proposed request state enum, request model, request-mail-attempt model, request migrations | model/migration | CRUD | `app/Enums/MentorAvailability.php`; `app/Models/MentorMailAttempt.php`; `database/migrations/2026_10_19_030002_create_mentor_credentials_mail_and_audit_fields.php` | role-match |
| Proposed create/transition/private-profile/contact-reader services | service | CRUD/transform | `app/Services/Mentors/SaveMentorProfile.php`; `app/Services/Profiles/RequestEligibility.php` | role-match; contact entitlement new |
| Proposed request delivery service, encrypted job, mailables and mail views | service/component | event-driven | `app/Services/Mentors/MentorMailDelivery.php`; `app/Jobs/SendMentorMail.php`; `app/Mail/MentorPendingReviewMail.php` | strong role/data-flow match |
| Proposed due-request command/service; `routes/console.php` | service/config | batch/event-driven | `routes/console.php`; mail job guarded execution | partial; deadline workflow new |
| `tests/Feature/{MentorWorkspace,MentorDiscovery,MentorshipRequest,MentorshipPrivacy,MentorshipConcurrency,MentorshipTiming,MentorshipMail}Test.php` | test | request-response/batch/event-driven | `tests/Feature/MentorConcurrencyTest.php`; `tests/Feature/MentorMailDeliveryTest.php` | role-match |
| Proposed `tests/Support/mentorship-*` fixtures/worker; `tests/Browser/{run-phase-four-acceptance,phase-four-acceptance}.cjs` | test/utility | file-I/O/request-response | `tests/Support/mentor-browser-fixture.php`; `tests/Support/mentor-race-worker.php`; `tests/Browser/run-phase-three-acceptance.cjs` | strong role/data-flow match |
| Touched architecture/data-model/email/wireframe documentation | config/documentation | transform | existing respective `docs/` contracts | update in place |

## Pattern Assignments

### 1. Administrator workspace and full review — FIRST plan (D-01–04)

**Primary analog:** `app/Filament/Pages/MentorReviews.php:5–11,19–26,38–54`.

```php
use App\Services\Mentors\ReviewMentorProfile;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

public static function canAccess(): bool
{
    return auth()->user()?->fresh()?->isAdministrator() ?? false;
}
// Inside reviewProfile():
abort_unless(static::canAccess(), 403);
$snapshot = app(ReviewMentorProfile::class)->snapshot(auth()->user(), $id, (int) session('credential_version'));
```

Copy service-backed snapshot/version checks and action authorization into a separate full review page. Locked properties supplement, never replace, authorization. Keep invitation and account creation commands behind the workspace rather than merging their distinct semantics. Waiting for review is initial; All mentors has independent filters. Use validated tab/filter/page values to reconstruct return navigation. Preserve independent approval/consent/hide/invitation/transport badges and the light-only provider. Keep old authorized URLs working or update all first-party deep links, including `app/Jobs/SendMentorMail.php:228` (`/admin/mentor-reviews`). Existing review interaction is not a request-modal template.

### 2. Public discovery, explicit Search and safe continuation (D-05–08)

**Primary analog:** `app/Services/Mentors/MentorPublication.php:16–68`: fresh public eligibility and explicit allowlist; user/profile/taxonomy snapshot under shared locks. Reuse details projection and extract a consistent SQL candidate eligibility predicate before pagination. Never expose full model objects or filter an overbroad page after pagination. `resources/views/components/mentor-card.blade.php:1–11` supplies the homepage array-based card shape; adapt allowlisted values into it and add detail navigation.

No existing explicit multi-filter directory analog: implement a normal GET form with Search, preserving applied query arrays across pagination. Expertise is AND within group. Research recommends industry/support OR within group and AND between groups; label these as implementation defaults, not user choices. Validate active taxonomy IDs, escape literal keyword wildcards, avoid private-field search. Nonaccepting public mentors remain visible without a request CTA.

**Continuation analog:** `app/Support/SafeAccountDestination.php:12–24`:

```php
$id = $request->input('mentor');
if (is_scalar($id) && preg_match('/^[1-9][0-9]{0,8}$/', (string) $id)) {
    $request->session()->put('selected_mentor_id', (int) $id);
}
// afterProfile(), after checking the stored integer and named route:
return route('mentors.show', ['mentor' => $id]);
```

Preserve `mentor` route parameter and selected-mentor session contract. `app/Http/Controllers/Auth/LoginController.php:38–44` currently gives invitation continuation priority then returns to account: integrate selected mentor without breaking invitation priority or ordinary login. Profile completion already uses the destination. Recheck publication, verification and completeness on return and submission.

### 3. Request admission, state transitions and private readers (D-09–12)

**Primary mutation analog:** `app/Services/Mentors/SaveMentorProfile.php:5–17,25–45,78–79` uses explicit imports, injected services, `DB::transaction`, fresh ordered user locks, credential checks and `ValidationException::withMessages`.

```php
// Existing ordered-user lock pattern (lines 29–35; query abbreviated):
->orderBy('id')->lockForUpdate()->get()->keyBy('id');
$user = $users->get($actor->id);
abort_unless($user, 404);
abort_unless($user->isActive() && $user->role === UserRole::Mentor && $credentialVersion === $user->credential_version, 403);
$profile = $user->mentorProfile()->lockForUpdate()->firstOrFail();
```

Adapt role checks to the specific action. Share one lock order across actions, timers and SMTP: participant users ascending ID → profiles in fixed order → request → attempt. Revalidate identity bindings under locks. `app/Services/Profiles/RequestEligibility.php:13–19` is the admission seam:

```php
if (! app(EmailVerificationPolicy::class)->allowsRequests($user)) {
    return false;
}
// Existing method then loads the role-specific profile and calls completeness.
```

Use immutable original message, optional decline note, `pending/accepted/declined/expired/cancelled` states and audit timestamps. Availability uses `app/Enums/MentorAvailability.php:11–13` (`return $this !== self::NotAcceptingRequests;`). Add the new pending-pair partial unique index; it has no existing exact analog. Catch only its named constraint after rollback. Reconcile an overdue pending pair before a replacement submission.

Private request readers authorize requester, receiving mentor or active administrator before loading messages. Pending requester profile projection must exclude email/phone. A separate accepted-contact reader checks caller/relationship and both active accounts, then reads current counterpart profile contact fields; no acceptance-time snapshots. Accepted entitlement is independent of later mentor publication/hiding.

### 4. Request modals and private response boundary

`resources/views/components/form-feedback.blade.php:14–43` supplies focusable summary, dynamic-error observation and field links. Its field-link excerpt (line 43):

```blade
<a href="#{{ $target }}" x-on:click.prevent="document.getElementById(@js($target))?.focus()">{{ $error }}</a>
```

Reuse stable field IDs and error mappings in submission and mentor decision dialogs. No existing accessible dialog was found in `resources/views`: use native dialog/framework primitives with accessible name, initial focus, contained Tab, Escape/close, return focus and scroll-safe narrow layout. Submission success remains inside the modal with My requests; receiving mentor decisions remain over the incoming list. Admin mentor review remains a separate page.

Copy `app/Http/Middleware/PrivateAccountResponse.php:12–14` onto authenticated request response boundaries:

```php
$response->headers->set('Cache-Control', 'no-store, private');
$response->headers->set('Referrer-Policy', 'no-referrer');
```

Authorize every action/component hydration; use authenticated CSRF-protected mutations. Never serialize contact-bearing requester models into modal state.

### 5. Dedicated request mail, event identity and deadlines (D-13–16)

**Primary analogs:** `app/Services/Mentors/MentorMailDelivery.php:107–116,136–163`; `app/Jobs/SendMentorMail.php:20–39,60–95,185–192,231–233`.

```php
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendMentorMail implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;
    public int $tries = 3;
    public int $timeout = 30;
    public array $backoff = [10, 30];
    // Existing constructor calls $this->afterCommit().
}
```

Existing delivery reserves with `firstOrCreate(['event_key' => ..., 'recipient' => ...], ...)` and dispatches only recently created attempts. Its after-commit callback dispatches on `database` / `account-mail`; enqueue failure marks the attempt failed without undoing the domain action. Copy into a dedicated request delivery service/job/attempt table: onboarding event checks explicitly exclude request events.

Schema analog: `database/migrations/2026_10_19_030002_create_mentor_credentials_mail_and_audit_fields.php:45–68`:

```php
$t->timestampTz('submitted_at')->nullable();
$t->timestampTz('failed_at')->nullable();
$t->timestampTz('cancelled_at')->nullable();
$t->timestampsTz();
$t->unique(['event_key', 'recipient']);
```

`app/Models/MentorMailAttempt.php:10–20` provides UUID/casts/service-only construction conventions. Request model/enum/migration are new contracts, not copies of onboarding state.

The job locks fresh users/profile/attempt, suppresses nonqueued/stale bindings and sends while locks remain held. Extend with request/event/deadline/current-contact guards. Load sensitive content freshly from request/profile records; queue metadata/references only, encrypted. Copy sanitized exception handling (`SendMentorMail.php:92–94`) and truthful `submitted` status (`185–192`); no external SMTP auto-retry transaction or exactly-once claim. `app/Mail/MentorPendingReviewMail.php:9–13` supplies a small typed constructor and Blade-view `build()` pattern.

Mail content is fixed: new request includes full original message; reminder includes name/link/exact expiry only; decline excludes note; accepted mail separately gives both participants fresh counterpart profile contacts; expiry CTA opens authenticated expired details. No unauthenticated decision links or duplicate accepted notification.

`routes/console.php:11–14` supplies scheduler registration syntax only. The actual request sweep is new: absolute UTC day-7/day-14 timestamps, bounded due batches, expire before remind, one persisted reminder event. Every action and sending guard independently rechecks expiry; at the exact deadline expiry wins. Persist encountered expiry without throwing inside the same transaction and rolling it back. Late catch-up after expiry sends no reminder. Failed dispatch/retry reuses the logical event identity.

### 6. Isolated fixtures and lean verification

**Primary analogs:** `tests/Feature/MentorConcurrencyTest.php:18–35,76–109`; `tests/Browser/run-phase-three-acceptance.cjs:14–27,51–77`; `tests/Support/mentor-browser-fixture.php:14–24,43,138–176`.

```php
$this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
$this->assertSame('pgsql', DB::connection()->getDriverName());
$this->assertSame('trophy_testing', DB::selectOne('select current_database() as name')->name);
// Before bounded process races:
$this->assertSame(0, DB::transactionLevel(), 'Process fixtures must be committed.');
```

Copy committed-fixture readiness barriers, bounded Symfony Process workers and cleanup-in-finally into request races; assert final state and event counts. Reuse local SMTP capture patterns from `tests/Feature/MentorMailDeliveryTest.php`, not external delivery. Browser runner pins `APP_ENV=testing`, `DB_DATABASE=trophy_testing`, empty `DB_URL`, private temporary paths and installed tooling. Fixture ownership is persisted before mutation; cleanup only owned records in dependency order. No development reset or package/browser downloads.

Follow `04-VALIDATION.md`: create substantive behavior suites with their implementation slices, run affected checks during implementation, one full regression at phase end and one focused browser journey. Preserve required privacy/auth/concurrency/deadline/mail coverage; do not rerun Phase 03 acceptance as a substitute.

## Shared Patterns

- Fresh authorization and credential-version checks inside the locked mutation, not only route/button visibility.
- Allowlisted public and pending-request projections, distinct accepted-contact reader, private no-store responses.
- Domain state/event/attempt commit together; after-commit encrypted database dispatch; submission status is independent of state and inbox delivery.
- Independent administrator status axes and inherited English UI; preserve D-01–16 exactly.

## No Exact Analog Found

| File family | Reason / planner instruction |
|---|---|
| Directory filter query | Existing publication is per-record; centralize eligible SQL candidates before pagination and implement explicit Search semantics. |
| Accessible request dialogs | Existing feedback is reusable; dialog lifecycle/focus behavior is new. |
| Request partial uniqueness/state/deadline sweep | No request domain exists; use RESEARCH.md transaction/schema algorithms with database constraints. |
| Accepted-only current contact projection | Existing requester models do not supply a safe entitlement projection; build explicitly. |

## Metadata

**Search scope:** tracked `app/`, `resources/views/`, `routes/`, `database/migrations/`, `tests/`, `scripts/`; Phase04 context/research/validation. No project-root AGENTS.md or project-local skill indexes were found in the initial scoped check. Five primary pattern groups were selected; smaller tracked integration seams are cited only where needed. No source/config edits, tests, services, database access or package operations performed.
