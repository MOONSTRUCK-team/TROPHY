# Phase 04: Mentor discovery and mentorship requests — Research

**Researched:** 2026-10-20  
**Domain:** Existing Laravel request workflows, public projection, PostgreSQL concurrency, queued mail  
**Confidence:** MEDIUM — source inspection plus four narrow official-document checks; no runtime verification performed.

<user_constraints>
## User Constraints (from CONTEXT.md)

The following context sections are copied verbatim. Source: 04-CONTEXT.md, Implementation Decisions and Deferred Ideas.

<!-- DATA_29c70a31_START -->
## Implementation Decisions

### Administrator mentor workspace — FIRST planned work
- **D-01:** Consolidate mentor administration into one Mentors workspace with tabs. Invitation, account creation and review should be reachable from that workspace rather than scattered pages. Preserve differences between these workflows and existing authorization checks.
- **D-02:** Waiting for review is the initial tab. All mentors is another accessible tab with status filters. An activity-summary dashboard was offered but not selected.
- **D-03:** Individual mentor review opens on a separate full page, with return to the originating list and preserved filters. The user considered a modal but explicitly settled on a separate page for administrator review.
- **D-04:** Show independent explicit status badges, e.g. Approved and Consent not given, instead of collapsing them into one summary. Keep approval, consent, hiding, invitation lifecycle and mail transport distinct; email delivery can be secondary detail. The admin panel remains light-only with no theme switcher, as already implemented.

### Public mentor directory and filters
- **D-05:** Use a grid of simple mentor cards in the visual style of the existing homepage. Communicate a small amount of essential information intuitively; keep the required name, organization, expertise, support type and availability. Exact dimensions are flexible: same size or somewhat smaller than homepage cards, chosen for clarity. Full public profiles remain required; contacts never appear publicly.
- **D-06:** Apply keyword search and filter changes ONLY when the user presses Search. Do not automatically refresh while typing or selecting options.
- **D-07:** Support multiple selections in each expertise, industry/domain and support-type filter group.
- **D-08:** Expertise filtering uses ALL selected values (AND): a mentor selected for two expertise values must have both. Other nonempty filter groups also constrain results. The conversation explicitly decided within-group AND for expertise only; it did not separately decide within-group industry/support semantics. Research/planning must state and justify those remaining semantics without presenting them as a user-selected rule.

### Request creation, review and decisions
- **D-09:** Open the requester form in a modal on the mentor profile; show mentor identity, a support-type selection and a short message. Preserve required login/verified email/profile completeness, eligible role/account and mentor availability checks.
- **D-10:** After successful submission show confirmation inside the modal and a My requests button; do not automatically navigate away. The user can close the modal and continue browsing. Suggested meaning: Request sent; mentor will be notified. This confirms persisted submission, not external inbox delivery.
- **D-11:** Mentors inspect incoming requests in a modal over their incoming-request list. Include the request message, support type and requester profile with Accept and Decline actions. This is intentionally different from the separate administrator mentor-review page.
- **D-12:** Allow an OPTIONAL short explanation when declining; the requester can read it. A mentor may decline without an explanation. Keep requester cancellation and persisted request states/history within the required scope.

### Transactional email and deadlines
- **D-13:** A new-request email to the receiving mentor includes requester name, support type, the FULL request message and a View request button. Decisions occur on the authenticated platform; no accept/decline mutation directly from an unauthenticated email link. This full-message choice was explicit after reviewing PDF §§3.9/4.4.
- **D-14:** A decline email announces the outcome and links to authenticated request details. The optional decline explanation appears ONLY on the platform, not in the email.
- **D-15:** Send one SHORT reminder after 7 unanswered days: requester name, link to the request and the exact expiry date. Do not repeat the full request message. Keep the existing required 14-day automatic unanswered expiry and atomic/idempotent terminal-state protections.
- **D-16:** The main expiry-email button is View request and opens the expired request details, rather than sending the user directly to discovery. Preserve a path back to discovery in the application.

### Carried-forward requirements and constraints
- Only active students/startup representatives with verified account email and complete profiles may submit. Prevent another pending request for the same requester/mentor. Not accepting mentors have no request button; approved current-consent public eligibility remains mandatory.
- After acceptance, email both participants the counterpart contact details and retain accepted-only current private contact cards while both accounts remain active. Recheck relationship/activity before queued contact email submission; previously delivered contacts cannot be retracted.
- Stored request messages are available only to the requester, receiving mentor and administrators. D-13 deliberately includes the message in the receiving mentor's email; do not expose it publicly, to other users, in general logs or unrelated notifications.
- Use existing configurable TLS SMTP/database queues, finite retries, encrypted sensitive payloads and honest mail status. Sending domain/provider/EU evidence is a separate launch concern. The development fixtures or capture evidence are not production inbox proof.
- Runtime: PHP 8.5, Laravel 13, Filament 5, Livewire 4, PostgreSQL 18. No Redis: sessions, cache and queue use the existing database services. Node is a build tool; no independent frontend application/server is requested.

### Agent's Discretion and Unspecified Details
- The user explicitly allowed card dimensions to follow visual clarity rather than a fixed size.
- Exact spacing, responsive layout, pagination/page size, result ordering, empty-state copy, search field matching and within-group industry/support filter semantics were not individually selected. Research/planning may propose suitable defaults consistent with the requirements; do not invent user-approved choices, extra restrictions or new capabilities.
- Required public fields, contact privacy, 7/14-day timing, the explicit Search action, expertise AND semantics, modal/separate-page distinctions and email content choices above are locked. Conversation examples are semantic labels, not a request to translate the inherited English UI.

### Folded Todos
- `.planning/todos/pending/2026-10-20-clarify-admin-panel-navigation-and-workflows.md` — the user found mentor administration unintuitive during Phase 03 UAT and explicitly requested this as the next work. Include it as the first Phase 04 plan, with clear navigation, workflow purposes, statuses, actions, confirmations and empty states, then verify with human UAT. Keep it pending until implemented and verified.

## Deferred Ideas

No new out-of-scope ideas were introduced. Opportunity management/general moderation/reporting and production provider/domain/DNS/EU verification remain in their existing later phases. No internal chat, attachments, booking or advanced matching were requested.

<!-- DATA_29c70a31_END -->
</user_constraints>

## Summary

Use the existing monolith and database-backed services. Start with the administrator Mentors workspace, preserving the existing onboarding command services and versioned review rules. Then deliver the directory and the smallest complete request lifecycle, followed by request mail and scheduled deadlines. This ordering honors the first-work requirement without reopening completed Phase 03. [VERIFIED: .planning/phases/04-mentor-discovery-and-mentorship-requests/04-CONTEXT.md:17-46]

Existing publication and requester-eligibility services provide the two admission boundaries; existing mentor mail demonstrates encrypted jobs, per-event attempts, ordered row locks and sanitized transport errors. Add request-specific persistence/services rather than widening invitation/review mail types. The principal risks are stale publication, conflicting terminal actions, deadline enforcement when scheduling lags, private requester data in hydrated modals, and contact disclosure from delayed jobs. [VERIFIED: app/Services/Mentors/MentorPublication.php:16-68; app/Services/Profiles/RequestEligibility.php:13-19; app/Jobs/SendMentorMail.php:27-95]

**Primary recommendation:** Build one transactional request lifecycle with a database duplicate invariant, one fresh authorization/projection boundary for each audience, and request-specific mail attempts patterned on the existing implementation. This is a research recommendation, not a newly locked product decision.

## Architectural Responsibility Map

Recommended allocation within the locked single-application architecture. [VERIFIED: .planning/phases/04-mentor-discovery-and-mentorship-requests/04-CONTEXT.md:45-46]

| Capability | Primary Tier | Secondary Tier | Rationale |
|---|---|---|---|
| Directory search and safe profile projection | Laravel backend | Blade/browser | Server evaluates eligibility and filters; browser submits explicit Search |
| Mentor admin workspace/full review | Filament server components | Browser | Existing service authorization remains authoritative |
| Submission/accept/decline/cancel | Laravel domain services | PostgreSQL | Atomic current-state admission and transition rules |
| Contact cards and request messages | Laravel authorized projection | PostgreSQL | Participant/admin scope checked before serialization |
| Duplicate pending protection/history | PostgreSQL | Domain service | Unique predicate plus retained terminal records |
| Reminder and expiry | Scheduler/domain service | Database queue | Due-row selection, locked transitions, typed mail |
| Email contents/transport | Queue job | SMTP provider | Fresh recipient/relationship checks at submission |

<phase_requirements>
## Phase Requirements

Descriptions below come from the current requirement source. [VERIFIED: .planning/REQUIREMENTS.md:70-90]

| ID | Description | Research Support |
|---|---|---|
| DISC-01 | Visitors and registered users can browse approved consenting mentors and open full profiles without logging in; cards show name, organization, expertise, support type and availability. Source: PDF §§3.1, 3.7. | Publication boundary, directory/cards/detail |
| DISC-02 | Users can filter mentors by expertise, industry/domain and support type and search by keyword. Source: PDF §§3.1, 3.7, 10. | Explicit GET search, taxonomy predicates |
| DISC-03 | Public directory and profile responses never disclose mentor email or phone. Source: PDF §§3.1, 5.4. | Allowlisted projections, response privacy assertions |
| DISC-04 | Visitors choosing Request mentorship are directed to login or student/startup registration. Source: PDF §§3.1, 4.4. | Selected-mentor safe authentication/profile return |
| DISC-05 | Users can quickly clear and reapply mentor filters. Source: PDF §3.7. | Clear link and applied-filter query preservation |
| REQ-01 | An active student/startup representative with verified account email and complete profile sends support type and one short message to an eligible mentor. Source: PDF §§3.8, 4.4; restored 2026-10-12. | Locked submission eligibility and selected support validation |
| REQ-02 | Prevent a second pending request by the same requester to the same mentor; discovery matching uses categories and user-selected filters. Source: PDF §3.8. | Partial unique requester/mentor pending index and race test |
| REQ-03 | Mentors can view incoming requests with requester profiles and accept or decline each request. Source: PDF §§3.8, 4.4. | Mentor inbox modal and terminal transition service |
| REQ-04 | A declining mentor can add a short note. Source: PDF §3.8. | Optional escaped platform-only decline explanation |
| REQ-05 | After acceptance, email each participant the counterpart's contact details and continue conversation outside the platform. Preserve accepted-only current private contact cards while both accounts are active; public/other-user/other-state contact disclosure remains forbidden. Check relationship and activity again before queued contact mail submission. Previously delivered contacts cannot be retracted. Source: PDF §§3.8, 4.4; restored 2026-10-12. | Fresh contact projection and delivery-time relationship checks |
| REQ-06 | Requesters can view request states and cancel pending requests; preserve request state records for reporting. Source: PDF §3.8. | Requester history/cancel and immutable response timestamps |
| REQ-07 | Remind the mentor after 7 days of an unanswered request and automatically expire it after 14 days. Persist transitions atomically/idempotently; accepted, declined or cancelled requests receive no stale reminder/expiry. Invitation/activation validity is a separate 14-day security policy. Source: PDF §§3.8, 4.4; restored 2026-10-12. | Absolute deadlines, one-shot reminder, idempotent expiry |
| REQ-08 | Only the requester, receiving mentor and administrators can access the stored request message. Source: PDF §5.4. | Participant/admin message authorization |
| MAIL-03 | Email mentors on new mentorship requests; preserve private incoming-request views. Source: PDF §3.9; restored 2026-10-12. | Typed encrypted new-request job with full message |
| MAIL-04 | Email requesters acceptance, decline and expiry outcomes; declined requesters can return to discovery. Private request status remains available. Source: PDF §§3.8–3.9, 4.4; restored 2026-10-12. | Accepted/declined/expired outcomes and private detail links |
</phase_requirements>

## Project Constraints (from AGENTS.md)

No root AGENTS.md or project-local skill directories were found in the performed discovery; this is an observation of this checkout, not proof about external instruction scopes. No additional project conventions are inferred. [ASSUMED]

The parent task explicitly limits this research to source/docs inspection and this artifact: no application edits, test execution, installs, servers, database operations, private fixture changes or commits. Execution verification must use targeted behavior tests during implementation, one full regression at phase end, a focused browser journey, and human judgment for UAT. These are invocation constraints.

## Standard Stack

Retain the locked dependencies; no new package installation or version upgrade is needed. The following quotes identify the actual lockfile versions, rather than registry currency claims. [VERIFIED: composer.lock:1191-1195; composer.lock:2245-2249; composer.lock:3399-3403; composer.lock:9531-9535]

| Existing dependency | Exact lockfile quote | Use |
|---|---|---|
| Filament | `"name": "filament/filament"`, `"version": "v5.9.0"` | Administrator pages, tabs, badges |
| Laravel | `"name": "laravel/framework"`, `"version": "v13.34.0"` | Controllers/services, validation, transactions, mail, scheduler |
| Livewire | `"name": "livewire/livewire"`, `"version": "v4.4.7"` | Existing admin components and private modals where useful |
| PHPUnit | `"name": "phpunit/phpunit"`, `"version": "12.5.38"` | Targeted feature, timing and race tests |

Runtime contract: PHP 8.5, PostgreSQL 18, database sessions/cache/queues, no Redis; these are carried-forward requirements, not fresh process probes. [VERIFIED: .planning/phases/04-mentor-discovery-and-mentorship-requests/04-CONTEXT.md:45-46]

**Installation / Package Legitimacy Audit:** Not applicable: recommend no packages. Reuse installed dependencies; skip registry/legitimacy probes and ecosystem survey.

## Architecture Patterns

### System Architecture Diagram

Recommended request data flow:

```mermaid
flowchart TD
    Visitor[Visitor or requester] --> Search[Explicit search/filter submit]
    Search --> Public[Current public eligibility and allowlist]
    Public --> Profile[Mentor profile]
    Profile --> Admission{Authenticated eligible requester?}
    Admission -->|No| Setup[Safe login, verification or profile completion]
    Setup --> Profile
    Admission -->|Yes| Submit[Modal submits support and message]
    Submit --> TX[Lock participants and profiles; validate; persist request and attempt]
    TX --> PG[(PostgreSQL)]
    TX --> Confirm[Modal confirmation and My requests]
    PG --> Inbox[Authorized mentor inbox modal]
    Inbox --> Transition{Pending and before expiry?}
    Transition -->|Yes| Decision[Accept or decline atomically]
    Transition -->|No| Current[Show current terminal state]
    PG --> Cancel[Requester cancel under same transition rules]
    Clock[Minute scheduler] --> Due[Lock due rows: expiry before reminder]
    Due --> PG
    Decision --> PG
    PG --> Worker[Encrypted mail job; fresh authorization and recipient checks]
    Worker --> SMTP[Configured SMTP transport]
    PG --> Private[Authorized detail/history]
    Private --> Active{Accepted and both accounts active?}
    Active -->|Yes| Contacts[Current counterpart contact card]
    Active -->|No| NoContacts[Details without contact fields]
```

### Component Responsibilities and Reuse

These are source references, not assertions that newly proposed files already exist.

| Existing source | Read findings / planning action |
|---|---|
| app/Services/Mentors/MentorPublication.php, lines 16–68 | Re-reads locked current user/profile/taxonomies; rejects stale publication and returns an allowlist. Reuse on details; centralize an equivalent candidate predicate for filtered/paginated lists. |
| app/Services/Profiles/RequestEligibility.php, lines 13–19; app/Services/Accounts/EmailVerificationPolicy.php, lines 10–17 | Fresh requester profile completeness plus active eligible role/verified email. Call after acquiring participant locks, not only while rendering CTA. |
| app/Services/Mentors/ReviewMentorProfile.php, lines 22–46; app/Filament/Pages/MentorReviews.php, lines 43–54,107–149 | Preserve snapshot/version and credential checks while moving review to full page. |
| app/Filament/Pages/MentorInvitations.php, lines 27–52; app/Filament/Pages/CreateMentor.php, lines 33–50 | Retain existing invitation/account-creation service calls and purpose distinctions behind workspace tabs. |
| app/Jobs/SendMentorMail.php, lines 27–95,185–233; app/Services/Mentors/MentorMailDelivery.php, lines 93–163 | Reuse delivery pattern with a dedicated request attempt/job; do not put request messages into mentor onboarding attempts. |
| app/Support/SafeAccountDestination.php, lines 10–27; app/Http/Controllers/Auth/LoginController.php, lines 16–44 | Mentor selection is captured, but ordinary login still returns to account. Finish the safe selected-mentor return flow. |
| app/Http/Controllers/RequesterProfileController.php, lines 28–47 | Complete profile can already redirect through selected mentor destination. Preserve this behavior and recheck eligibility after return. |
| resources/views/components/mentor-card.blade.php, lines 1–11 | Card consumes a small array rather than model. Adapt public projection into this visual shape and add detail link. |
| resources/views/components/form-feedback.blade.php, lines 14–43 | Reuse linked validation summary and focus behavior inside modals. |
| app/Http/Middleware/PrivateAccountResponse.php, lines 10–16 | Private responses already set no-store and no-referrer; extend this boundary to request details/components. |

All findings in the table are verified by source reads at the cited lines. [VERIFIED: app/Services/Mentors/MentorPublication.php:16-68; app/Services/Profiles/RequestEligibility.php:13-19; app/Services/Accounts/EmailVerificationPolicy.php:10-17; app/Services/Mentors/ReviewMentorProfile.php:22-46; app/Filament/Pages/MentorReviews.php:43-54; app/Filament/Pages/MentorReviews.php:107-149; app/Filament/Pages/MentorInvitations.php:27-52; app/Filament/Pages/CreateMentor.php:33-50; app/Jobs/SendMentorMail.php:27-95; app/Jobs/SendMentorMail.php:185-233; app/Services/Mentors/MentorMailDelivery.php:93-163; app/Support/SafeAccountDestination.php:10-27; app/Http/Controllers/Auth/LoginController.php:16-44; app/Http/Controllers/RequesterProfileController.php:28-47; resources/views/components/mentor-card.blade.php:1-11; resources/views/components/form-feedback.blade.php:14-43; app/Http/Middleware/PrivateAccountResponse.php:10-16]

### First plan: administrator Mentors workspace

Use the existing custom Filament Page approach, with tabs for Waiting for review (initial), All mentors (status filters), Invitations and Create mentor. Make taxonomy management clearly reachable without rebuilding it. Open review on a separate parameterized full page. Preserve typed list context (tab/filter/page) in query parameters and reconstruct the return URL from validated values; never trust an arbitrary return URL. Prefer retaining old admin URLs as authorized redirects/aliases so existing links remain usable. These are implementation recommendations supporting D-01–04. [VERIFIED: .planning/phases/04-mentor-discovery-and-mentorship-requests/04-CONTEXT.md:17-21]

Filament provides Blade tab components and anchor-style items; use those in existing pages rather than requiring a full resource conversion. [CITED: https://filamentphp.com/docs/5.x/components/tabs]

Keep each status axis visible independently. Existing approval values are `'draft'`, `'pending'`, `'changes_requested'`, `'rejected'`, `'approved'`; these are profile approval values, never request/mail state aliases. [VERIFIED: app/Enums/MentorApprovalStatus.php:7-11] Preserve `darkMode(false)->themeSwitcher(false)->defaultThemeMode(ThemeMode::Light)`. [VERIFIED: app/Providers/Filament/AdminPanelProvider.php:32]

Existing pending-review email targets `url('/admin/mentor-reviews')`; maintain or update this deep link when consolidating navigation. [VERIFIED: app/Jobs/SendMentorMail.php:228] Do not replace meaningful workflow purpose, independent lifecycle badges, confirmations or stale-version guidance with a single combined status.

### Directory and filter defaults

Use a normal GET form with explicitly submitted Search, arrays of selected active taxonomy IDs, and submitted state preserved in pagination links. A GET form naturally leaves results unchanged while users edit controls. For any Livewire alternative, keep draft versus applied filters separate and do not bind query execution to typing.

**Recommended defaults, not user-selected rules:** industry OR within its group, support OR within its group, AND between nonempty groups; expertise AND for every selected value is locked. OR lets users express alternative domains/support needs without requiring unrelated overlapping services. Use a bound, literal case-insensitive substring across public name, organization, job title and biography; escape wildcard characters. No fuzzy search, relevance engine or private-field search. Order directory by name then ID, 12 per page; requests newest first with ID tie-breaker, 20 per page. Clear returns to an unfiltered directory, and Search resets page. These are proposed defaults within the explicit discretion in context, not assumed requirements. [VERIFIED: .planning/phases/04-mentor-discovery-and-mentorship-requests/04-CONTEXT.md:25-27; .planning/phases/04-mentor-discovery-and-mentorship-requests/04-CONTEXT.md:48-51]

For expertise, add one existence predicate per distinct selected active ID (or a distinct-count equivalent). Other groups must also constrain candidates. Validate IDs and bound selection sizes; explain stale/inactive selections rather than silently displaying broader results. Paginate eligible candidates at SQL level; projecting after paginating an overbroad list risks gaps and incorrect counts. The existing projector performs per-record transactions/queries, so use a shared eligibility predicate and safe bounded projections rather than projecting the entire catalogue. [VERIFIED: app/Services/Mentors/MentorPublication.php:40-68; app/Services/Mentors/MentorProfileCompleteness.php:70-85]

Existing availability values are `'available'`, `'limited'`, `'not_accepting_requests'`; `acceptsRequests()` excludes only `NotAcceptingRequests`. Keep publicly eligible nonaccepting mentors discoverable but remove their request CTA. [VERIFIED: app/Enums/MentorAvailability.php:7-13]

The existing safe return contract stores `'selected_mentor_id'`, checks `'mentors.show'`, and builds `route('mentors.show', ['mentor' => $id])`. Preserve that parameter convention or explicitly adapt its caller; do not introduce open redirects. Preserve invitation login precedence, ordinary account login, registration/profile flow and verified-email gating. [VERIFIED: app/Support/SafeAccountDestination.php:12-27; app/Http/Controllers/Auth/LoginController.php:38-44; app/Http/Controllers/RequesterProfileController.php:43-47]

### Persistence and state transitions

The documented request values are `pending, accepted, declined, expired, cancelled`. These are proposed storage contracts, not an existing request enum. Add the enum, database check and timestamp constraints consistently. [VERIFIED: docs/data-model.md:41; docs/data-model.md:59]

Recommended minimal persistence: request participant references, selected support reference, immutable original message, state, optional decline note, created/expiry/reminder-due timestamps, actor/time for response/cancellation/expiry, and a one-shot reminder event marker. Retain records for reporting; do not invent retention deletion or cascade histories. Add request-specific mail attempts with unique event/recipient identity, status/timestamps, expected recipient identity/version, and request/event references. Only metadata and references belong in attempt/queue records; load fresh sensitive content in the encrypted job. Source contract already proposes request FKs, pending uniqueness and response timestamps. [VERIFIED: docs/data-model.md:7-9; docs/data-model.md:21; docs/data-model.md:59]

| Transition | Actor | Required current-state guard | Durable consequence |
|---|---|---|---|
| Create pending | Requester | Active verified complete requester; fresh publicly eligible accepting mentor; active support currently offered; no pending pair | Request and new-request mail attempt |
| Pending to accepted | Receiving mentor | Actor/credential ownership; both accounts active; deadline not reached; still pending | Response actor/time; one accepted-contact event per participant |
| Pending to declined | Receiving mentor | Actor/credential ownership; deadline not reached; still pending | Response actor/time and optional note; requester outcome event |
| Pending to cancelled | Requester | Owner/credential and active actor; deadline not reached; still pending | Cancellation actor/time; no additional cancellation email required |
| Pending to expired | System | Current deadline reached and still pending | Expiry time/event; requester outcome |
| Due reminder | System | Seven-day due; before expiry; still pending; no reminder event | One event for mentor, no state transition |

This is the recommended realization of the required state contract. Do not introduce terminal-to-terminal transitions, closed mentorships or permanent restrictions on reapplying after terminal outcomes. Publication/hiding/availability govern discovery and new admission; accepted contact entitlement depends on the accepted relationship and active accounts, independently of later public visibility. [VERIFIED: docs/data-model.md:57-62; .planning/REQUIREMENTS.md:78-90]

### Concurrency and deadlines

Use one documented lock order across HTTP actions, timers and mail: all participant Users in ascending ID order, then relevant profiles in a fixed order, then request, then mail attempt. Validate identity bindings again after locking; reject stale actor credentials. Do not call a helper that acquires additional users after already holding a profile/request. Existing mentor saving and sending establish ordered-user-before-profile precedent. [VERIFIED: app/Services/Mentors/SaveMentorProfile.php:25-35; app/Jobs/SendMentorMail.php:60-74]

Back duplicate prevention with a partial unique pair index, excluding support type: the source prohibits a second pending request to the same mentor. PostgreSQL supports uniqueness constrained to matching rows. A preflight existence check is UX only. Translate only the named duplicate constraint after the transaction has rolled back; do not catch a uniqueness exception and continue using an aborted PostgreSQL transaction. [CITED: https://www.postgresql.org/docs/18/indexes-partial.html] [VERIFIED: .planning/REQUIREMENTS.md:79; app/Services/Mentors/ManageMentorTaxonomy.php:30-36]

Persist absolute UTC reminder/expiry instants from creation using one captured clock instant. At exactly expiry, expiry wins: actions that acquire locks after that instant must not accept/decline/cancel merely because the scheduled sweep has not run. Materialize expiry through the same service when an action encounters an overdue pending request; do not throw inside a transaction after recording expiry and accidentally roll it back. Before creating another request to that pair, reconcile a due old pending row under the same participant locks.

Recommended scheduling: minute sweep of indexed due candidates, bounded batches, expire before remind, recheck each under locks. Scheduler overlap protection is defense in depth; row/event invariants remain correct even with simultaneous sweeps. A catch-up run at day 15 expires directly without sending a late reminder. A reminder queued on day 7 rechecks pending state and expiry immediately before SMTP. Cancellation/acceptance completed first suppresses it. No 7-day/14-day sleeping jobs or catch-up bursts of reminders.

These are technical recommendations for atomic/idempotent REQ-07, not additional timing requirements. Exact 7/14-day behavior is locked. [VERIFIED: .planning/REQUIREMENTS.md:84; .planning/phases/04-mentor-discovery-and-mentorship-requests/04-CONTEXT.md:38]

### Privacy, modal state and accepted contacts

Authorize the requester, receiving mentor or active administrator before loading a request message. IDs and Livewire locked properties are not authorization. Never hydrate full requester models into pending modals: build an explicit noncontact requester profile projection, excluding private email/phone until accepted. Public mentor models being hidden by default do not protect requester model serialization. Existing requester models use guarded fields without a public privacy projection. [VERIFIED: app/Models/MentorProfile.php:11-13; app/Models/StudentProfile.php:7-13; app/Models/StartupProfile.php:7-13]

Use one fresh accepted-contact reader that checks relationship, caller identity and both active accounts, then reads the counterpart's current profile contact email/optional phone. Reuse its rules in queued accepted mail under the same locks. Contacts come from private profile contact fields, not login email; do not persist acceptance-time contact snapshots. Keep authorized administrative message access distinct from participant contact sharing. [VERIFIED: docs/data-model.md:16-17; docs/data-model.md:62]

Submission and mentor decision modals need a named dialog, initial focus, contained Tab navigation, Escape/close, focus return, scroll-safe mobile layout and validation feedback. Acceptance/decline must happen through authenticated CSRF-protected platform actions. [CITED: https://www.w3.org/WAI/ARIA/apg/patterns/dialog-modal/] [VERIFIED: .planning/phases/04-mentor-discovery-and-mentorship-requests/04-CONTEXT.md:29-38]

### Request mail / SMTP boundaries

Create a dedicated request delivery service, attempt table, encrypted queued job and Blade mailables. Existing mentor attempts enforce `event_type IN ('approval', 'rejection', 'changes_requested', 'pending_review', 'invitation', 'activation')` and `status IN ('queued', 'submitted', 'failed', 'cancelled')`; do not overload this domain. Existing uniqueness is `unique(['event_key', 'recipient'])`. [VERIFIED: database/migrations/2026_10_19_030002_create_mentor_credentials_mail_and_audit_fields.php:62-68]

Copy the established mechanics: request/state/event/attempt commit atomically; dispatch after commit on the existing `'database'` connection and `'account-mail'` queue; dispatch failure marks the attempt failed without undoing submission. Existing job bounds are `$tries = 3`, `$timeout = 30`, `$backoff = [10, 30]`; database `retry_after` defaults to `90`. [VERIFIED: app/Services/Mentors/MentorMailDelivery.php:154-163; app/Jobs/SendMentorMail.php:27-39; config/queue.php:38-44] Laravel documents encrypted jobs and after-commit dispatch. [CITED: https://laravel.com/framework/docs/13.x/queues]

Use deterministic persisted event identity plus recipient identity uniqueness. Before sending, lock participants/profiles/request/attempt, recheck allowed event state, roles/activity, recipient account address/version and request bindings, then render sensitive content from fresh data. Preserve the existing SMTP send inside the locking transaction so a concurrent account/contact/state mutation cannot pass between the final authorization check and submission. Keep SMTP/queue timeouts bounded; this serializes competing operations and can hold user locks during provider latency. Do not use transaction auto-retries around external SMTP side effects.

A submitted attempt suppresses normal repeated jobs, but SMTP plus a local database transaction cannot provide exactly-once delivery across crashes. Existing documentation explicitly states the at-least-once crash window after SMTP acceptance and before commit. Do not promise exactly once; keep logical state/event processing idempotent and disclose submitted versus delivered accurately. Failed/queued events need a bounded explicit retry/reconciliation path using the same identity and fresh checks, not automatic replay of all historic attempts. [VERIFIED: docs/email-operations.md:19-21; docs/email-operations.md:38; app/Jobs/SendMentorMail.php:185-192]

| Event | Recipient | Contents / freshness |
|---|---|---|
| New request | Mentor account email | Requester name, support type, full original message, authenticated detail CTA; suppress obsolete nonpending notification |
| Accepted | Both participant account emails separately | Outcome plus current counterpart profile contact email/optional phone; require accepted relationship and both active at SMTP |
| Declined | Requester account email | Outcome + authenticated details, no decline note |
| Reminder | Mentor account email | Requester name, details link, exact expiry date/time with timezone; no full message; pending and unexpired |
| Expired | Requester account email | Outcome + View request to expired details; discovery available in application |

Contents are locked choices, not design alternatives. [VERIFIED: .planning/phases/04-mentor-discovery-and-mentorship-requests/04-CONTEXT.md:35-45] Avoid an additional acceptance notification duplicating the accepted-contact outcome. Keep reminder-event reservation separate from actual SMTP submission time; a failed send must not produce a second logical reminder event.

## Don't Hand-Roll

| Problem | Use instead | Reason / source |
|---|---|---|
| Admin navigation | Existing Filament pages + Blade tabs | Existing commands retain safeguards; official tabs support active states and links. [CITED: https://filamentphp.com/docs/5.x/components/tabs] |
| Publication eligibility | Existing publication/completeness boundary | Consent version, joining path and account activity are already checked. [VERIFIED: app/Services/Mentors/MentorPublication.php:40-49] |
| Duplicate pending requests | PostgreSQL partial unique index | Database enforces the invariant under concurrency. [CITED: https://www.postgresql.org/docs/18/indexes-partial.html] |
| Mail encryption/queue lifecycle | Existing Laravel queued-job pattern | Existing source implements encryption, retry bounds and after commit. [VERIFIED: app/Jobs/SendMentorMail.php:27-39] |
| Search | Bound SQL predicates over existing fields/relations | Research recommendation: no new search service/package is warranted by this scope |
| Modal accessibility | Native dialog or existing framework dialog primitives, validated against APG | Research recommendation: avoid a bespoke focus-trap engine. [CITED: https://www.w3.org/WAI/ARIA/apg/patterns/dialog-modal/] |

## Runtime State Inventory

Admin navigation consolidation is a UI refactor, not a stored identity rename. Inventory is scoped accordingly.

| Category | Finding | Required action |
|---|---|---|
| Stored data | Existing review/invitation/mail records must survive navigation changes. [VERIFIED: docs/data-model.md:19-26] | Code/UI changes only; add request tables without migrating historical onboarding values |
| Live service config | Not inspected; task forbids service operations | Preserve existing SMTP/worker settings; no provider migration assumed |
| OS-registered state | Not inspected; task forbids runtime operations | No proposed service/process rename |
| Secrets/env vars | Not read; no new secret names proposed | Reuse current private configuration; no credential migration |
| Build artifacts/installed packages | No dependency change proposed | Rebuild affected assets during implementation; no package reinstall research |

## Common Pitfalls

- **Paginating before publication filtering:** creates empty pages and wrong totals. Centralize SQL eligibility and keep final public projection current. [VERIFIED: app/Services/Mentors/MentorPublication.php:40-68]
- **Reusing full profile objects in pending inbox state:** leaks contact fields through HTML/component payloads even when not visibly rendered. Use explicit requester/contact projections. [VERIFIED: app/Models/StudentProfile.php:7-13; app/Models/StartupProfile.php:7-13; docs/data-model.md:62]
- **Scheduler-only deadline checks:** permits acceptance after 14 days if the sweep is late. Guard deadlines inside every terminal-action transaction. [VERIFIED: .planning/REQUIREMENTS.md:84]
- **Reminder sent marker at queue creation:** confuses reservation with transport submission and complicates retries. Use one unique event, independent attempt state. Research recommendation.
- **Assuming afterCommit means guaranteed enqueue:** persisted attempt plus recovery/retry must cover enqueue failures; do not roll back request confirmation. [VERIFIED: app/Services/Mentors/MentorMailDelivery.php:154-163]
- **Breaking old admin/email URLs or safe mentor return:** preserve aliases or update first-party callers; retain invitation login precedence. [VERIFIED: app/Jobs/SendMentorMail.php:228; app/Http/Controllers/Auth/LoginController.php:38-44]
- **Reading historical docs as current scope:** architecture prose still says `Live email, 7-day request reminders and 14-day request expiry are deferred`; current communication/context explicitly supersede that. Update touched operational docs during delivery; no Phase 03 re-verification campaign. [VERIFIED: docs/architecture.md:11; docs/communication-scope.md:3-11]

## Code Examples

**Proposed migration sketch, not existing implementation:** names below are proposed request-schema names. State spelling is grounded in the documented request values `pending, accepted, declined, expired, cancelled`. [VERIFIED: docs/data-model.md:41] Partial uniqueness follows the official database pattern. [CITED: https://www.postgresql.org/docs/18/indexes-partial.html]

```sql
CREATE UNIQUE INDEX mentorship_requests_one_pending_pair
ON mentorship_requests (requester_id, mentor_profile_id)
WHERE status = 'pending';
```

**Existing encrypted dispatch pattern, quoted verbatim:** `SendMentorMail::dispatch($attempt->id, $invitationToken)->onConnection('database')->onQueue('account-mail');`. Use the request-specific job equivalent. [VERIFIED: app/Services/Mentors/MentorMailDelivery.php:158]

**Proposed transition algorithm (pseudocode):**

```text
transaction:
  lock both participant users in ascending ID order
  lock relevant profiles in a fixed order
  lock request; validate immutable participant bindings
  authorize current actor and credential version
  if already terminal: return current outcome without duplicate events
  if deadline reached: persist expiry and unique requester outcome attempt
  otherwise: persist requested terminal state and unique outcome attempt(s)
after commit:
  dispatch newly created attempts; record enqueue failure honestly
```

## Validation Architecture

Validation remains enabled because config contains no explicit opt-out; its actual current workflow quote is `"_auto_chain_active": false`. [VERIFIED: .planning/config.json:1-5]

### Test framework and environment

Existing PHPUnit is `"version": "12.5.38"`; test configuration sets `DB_CONNECTION=pgsql`, `DB_DATABASE=trophy_testing`, `DB_URL=""`, `MAIL_MAILER=array`, `QUEUE_CONNECTION=database`, `CACHE_STORE=array`, `SESSION_DRIVER=array`. Real process races assert the actual connected database is `'trophy_testing'`, use committed fixtures and bounded child processes. Do not substitute SQLite or development data. [VERIFIED: composer.lock:9531-9532; phpunit.xml:21-31; tests/Feature/MentorConcurrencyTest.php:29-35; tests/Feature/MentorConcurrencyTest.php:76-109]

Commands below are implementation targets, **not commands executed in research**. New test/runner filenames are proposed and do not yet exist. Target a specific behavior or class during implementation; do not repeat the full suite per task or wave. Capture time during implementation rather than claiming unmeasured sub-30-second execution.

| Requirement / change | Proposed substantive target | Target command |
|---|---|---|
| D-01–04 | MentorWorkspaceTest: tab default, filter-preserving full-page review, auth, independent badges, existing commands still work | `php artisan test --compact --filter=MentorWorkspaceTest` |
| DISC-01–03/05 | MentorDiscoveryTest: eligibility changes, expertise AND vs other-group OR, explicit applied search, pagination, no contacts across response payload | `php artisan test --compact --filter=MentorDiscoveryTest` |
| DISC-04 | MentorshipRequestTest: safe selected mentor through login/register/profile completion; hidden/removed mentor after return | `php artisan test --compact --filter=MentorshipRequestTest` |
| REQ-01/02 | MentorshipRequestTest: active/verified/complete gates; currently offered support; stale publication/availability; duplicate pair | Same focused class or method filter |
| REQ-03/04/06 | MentorshipRequestTest: mentor ownership, accept/decline/note/cancel, terminal preservation/history | Same focused class or method filter |
| REQ-05/08 | MentorshipPrivacyTest: participant/admin message access; noncontact pending profile; accepted current contacts; either inactive/suspended; direct endpoint and component tampering | `php artisan test --compact --filter=MentorshipPrivacyTest` |
| REQ-02/06/07 | MentorshipConcurrencyTest: duplicate create, accept/cancel, accept/decline, accept/expire, repeated sweeps and duplicate jobs; assertions on final state and event count | `php artisan test --compact --filter=MentorshipConcurrencyTest` |
| REQ-07 | MentorshipTimingTest: day 7/14 exact boundaries, scheduler lag, catch-up past expiry, no stale reminder, one logical event | `php artisan test --compact --filter=MentorshipTimingTest` |
| MAIL-03/04 + REQ-05/07 | MentorshipMailTest: full new message; no reminder body/decline note; both accepted contacts; inactive/changed recipient suppression; retry/enqueue failure; local SMTP capture and encrypted payloads | `php artisan test --compact --filter=MentorshipMailTest` |

Do not test only button hiding or mirror enum constants. Exercise HTTP/Livewire authorization and service behavior, realistic SQL races and real configured local SMTP in a bounded integration case. Reuse the established committed-fixture/process/capture patterns without rerunning Phase 03 acceptance. [VERIFIED: tests/Feature/MentorConcurrencyTest.php:76-109; tests/Feature/MentorMailDeliveryTest.php:30-39; docs/email-operations.md:38; docs/email-operations.md:73-75]

### Sampling rate and phase gate

- Per implementation task: relevant behavior/method filters above; repeat only after changes or meaningful failures.
- Per wave: new/affected targeted checks and required planning/security gates; **no full-regression repetition**.
- Once at phase end: `php artisan test --compact`; run asset build when UI assets changed and formatting checks on changed PHP.
- One focused browser journey: admin waiting-review → filtered all-mentors → full review/back; public multi-filter/Search → profile/modal → requester confirmation/history → mentor decision modal → accepted contacts. Include one decline-note/expired-detail branch and keyboard/modal close/focus checks, with a narrow responsive check.
- Human UAT judges admin clarity/status comprehension, card/filter usefulness and modal feedback. Do not ask humans to prove row locks, privacy or timer arithmetic.

These frequencies are the invocation's user-approved lean verification policy.

### Wave 0 gaps

Create only the above behavior suites as their slices land; centralize fixture helpers only where reused. Add one bounded Phase 04 browser runner adapted from the existing guarded runner, using installed browser tooling and owned test fixtures. Proposed later command: `node tests/Browser/run-phase-four-acceptance.cjs`. Existing runner checks installed Playwright/Chromium without downloading, creates a private temporary directory and pins its isolated service to `DB_DATABASE: 'trophy_testing'`. [VERIFIED: tests/Browser/run-phase-three-acceptance.cjs:14-27; tests/Browser/run-phase-three-acceptance.cjs:51-74]

No new test framework install. Test-owned data only; do not reset development DB or mutate private fixture scripts.

## Security Domain

Security is enabled by absence of an explicit false setting. [VERIFIED: .planning/config.json:1-5] Use a versioned ASVS mapping rather than mixing category numbers across releases; the table below explicitly uses ASVS 4.0.3 architectural categories verified in the official source. This is a relevant-control mapping, not a compliance certification. [CITED: https://raw.githubusercontent.com/OWASP/ASVS/v4.0.3/4.0/en/0x10-V1-Architecture.md]

| ASVS 4.0.3 category | Applies / control |
|---|---|
| V1.2 Authentication architecture | Existing auth; fresh active actor/credential and verified submission checks |
| V1.3 Session management architecture | Retain existing database sessions/credential invalidation and private middleware |
| V1.4 Access control architecture | Participant/admin authorization on every read/action; accepted active relationship for contacts |
| V1.5 Input/output architecture | Active taxonomy/support validation, bounded strings, bound SQL and escaped Blade/mail |
| V1.6 Cryptographic architecture | Laravel encrypted jobs, existing key handling; no custom cryptography |
| V1.7 / V1.8 Logging and data protection | No request bodies/contacts in generic logs; no-store private response; explicit projections |
| V1.11 Business logic architecture | Database uniqueness, canonical lock order, guarded deadline transitions and unique events |

Research-derived threat map:

| Threat | STRIDE | Required mitigation / evidence target |
|---|---|---|
| Forged participant/request ID or Livewire payload | Spoofing / information disclosure | Fresh service authorization; negative HTTP/component tests |
| Stale publication or pending profile contacts | Information disclosure | Current allowlisted projections and no raw models in modal state |
| Concurrent duplicate or conflicting action | Tampering | Pair unique predicate, ordered row locks, terminal guards; PostgreSQL races |
| Late accept/stale reminder | Tampering | Absolute deadline guard at action and SMTP time; boundary tests |
| Queued contacts after deactivation/address change | Information disclosure | Fresh relationship/account/address binding under locks through SMTP submit |
| User HTML/provider exception leaking content | Information disclosure | Escaped text and sanitized exceptions; payload/capture assertions |
| Replayed worker/event | Repudiation / duplicate side effect | Unique persisted event and attempt; submitted guard; honest SMTP crash limitation |

Controls are implementation recommendations derived from the locked privacy/timer rules and existing mail/locking implementation. [VERIFIED: .planning/REQUIREMENTS.md:78-90; app/Jobs/SendMentorMail.php:60-95; docs/email-operations.md:38]

## Environment Availability

Research deliberately did not probe runtimes, start services or connect to databases. The phase context supplies the runtime baseline; availability/version satisfaction is an execution preflight, not a research blocker. [VERIFIED: .planning/phases/04-mentor-discovery-and-mentorship-requests/04-CONTEXT.md:45-46]

| Dependency | Evidence now | Execution action / fallback |
|---|---|---|
| PHP/Composer dependencies | Read lockfile and runtime requirement; no process probe | Use existing PHP 8.5 and installed vendor |
| PostgreSQL 18 / test DB | Config specifies `'pgsql'`, `'trophy_testing'`; service not probed | Guard actual database before executing tests; never fallback to dev/SQLite |
| Database worker + scheduler | Source dispatch uses `'database'`, `'account-mail'`; console only has existing probe scheduling | Reuse worker; add request sweep and document scheduler operation |
| SMTP capture | Existing sink creates `path.resolve('storage/app/private/mail-capture')` and listens on `2525, '127.0.0.1'` | Reuse owned local capture during implementation; no external send required for automated evidence |
| Browser tooling | Guarded runner resolves installed Playwright/Chromium; not run | Resolve installed paths at focused browser step; surface actual absence then, no research install |
| Redis | Explicitly excluded | No Redis dependency or fallback |

[VERIFIED: phpunit.xml:26-30; app/Services/Mentors/MentorMailDelivery.php:158; routes/console.php:11-14; scripts/smtp-capture.cjs:5-6; scripts/smtp-capture.cjs:20; tests/Browser/run-phase-three-acceptance.cjs:14-27]

No missing dependency is established by a failed lookup; no runtime availability claim is made.

## State of the Art

This phase is repository integration, not a stack upgrade. Preserve the current locked stack and restored communication contract. Current official Laravel queue docs corroborate encryption/after-commit patterns already used locally; PostgreSQL 18 documents the partial unique predicate needed here. [CITED: https://laravel.com/framework/docs/13.x/queues] [CITED: https://www.postgresql.org/docs/18/indexes-partial.html]

Outdated local statements about deferred mail/timers and absent Filament panel should be corrected in touched documentation; current source and Phase 04 context govern. [VERIFIED: docs/architecture.md:9-15; app/Providers/Filament/AdminPanelProvider.php:32; docs/communication-scope.md:3-11]

## Assumptions Log

| # | Claim | Section | Risk if wrong |
|---|---|---|---|
| A1 | Root/project-local instruction discovery reflects available additional project rules | Project Constraints | Additional instruction scope could require follow-up; no rules invented |

All newly proposed defaults, schema names, services, test names, ordering and lock strategy are explicitly research recommendations within the delegated implementation scope; they are not reported as preexisting code or user-approved decisions. No unresolved assumed package, compliance rule, retention interval, performance promise or runtime compatibility claim is introduced.

## Open Questions

No blocking product question remains. Planner should explicitly adopt or adjust the recommended industry/support OR semantics, public-field search, stable ordering/page sizes and bounded short-text limits within context discretion. Proposed limits: request message 1000 characters, optional decline note 500; these are implementation defaults, not source requirements.

Record reminder reservation separately from submission and decide the smallest bounded failed-enqueue retry path while preserving one logical reminder/event. Keep request details available to authorized participants after terminal outcomes; contact access remains its separate accepted/active gate.

Governance retention, production sender/domain/DNS/EU evidence and operational reporting stay in later owning phases. [VERIFIED: .planning/phases/04-mentor-discovery-and-mentorship-requests/04-CONTEXT.md:9-11; .planning/phases/04-mentor-discovery-and-mentorship-requests/04-CONTEXT.md:141-144]

## Sources and Metadata

- Repository source and current phase context/requirements cited inline; exact lockfile versions inspected, no latest-version claim.
- [PostgreSQL 18 partial indexes](https://www.postgresql.org/docs/18/indexes-partial.html): conditional uniqueness.
- [Laravel 13 queues](https://laravel.com/framework/docs/13.x/queues): encrypted jobs and transaction dispatch.
- [Filament 5 tabs](https://filamentphp.com/docs/5.x/components/tabs): existing-page tab composition.
- [W3C APG modal dialog](https://www.w3.org/WAI/ARIA/apg/patterns/dialog-modal/): keyboard/focus semantics.
- [OWASP ASVS 4.0.3 architecture](https://raw.githubusercontent.com/OWASP/ASVS/v4.0.3/4.0/en/0x10-V1-Architecture.md): explicitly versioned applicable control categories.
- Primary PDF extraction sections 3.7–3.9, 4.4 and 5.4 were read; the initial-message/full-body decision is supplied by D-13, not inferred from the PDF.

Research-plan seam returned jina for four specific official-URL scrape questions; no callable jina tool was available, so official URLs were opened with the available web fetch capability. Confidence seam returned MEDIUM for jina/verified and LOW for unrecognized provider labels; no invented HIGH rating. Cache persistence was omitted to honor artifact-only ownership. Graph context was disabled. No package installs, service probes, tests, migrations or commits were performed.

| Area | Confidence | Basis |
|---|---|---|
| Existing stack/seams | MEDIUM | Lockfile and concrete source reads; no fresh runtime probes |
| Proposed architecture | MEDIUM | Existing patterns and narrow official docs; new lifecycle still needs implementation tests |
| Pitfalls | MEDIUM | Concrete stale projection/login/mail seams and documented SMTP limitation |

**Valid until:** Recheck if dependency lockfiles, publication/auth services or phase context change. No ecosystem survey required.

