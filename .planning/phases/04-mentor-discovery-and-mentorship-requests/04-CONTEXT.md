# Phase 4: Mentor discovery and mentorship requests - Context

**Gathered:** 2026-10-20
**Status:** Ready for planning

<domain>
## Phase Boundary

Deliver the public mentor directory and profile pages with search/filtering, verified complete requester mentorship submissions, mentor decisions, private request history/contact cards and required request emails, one 7-day reminder and 14-day unanswered expiry. The first planned work is improving the existing administrator experience, explicitly promoted by the user from Phase 03 UAT into this phase. Preserve the approved onboarding, consent and privacy rules from prior phases.

Phase ownership: DISC-01–05, REQ-01–08 and MAIL-03–04. Opportunities, general moderation and operational reports remain later phases; production mail-domain/DNS/EU-processing evidence remains Phase 6. This discussion does not authorize a new messaging/chat system or a change of UI language.
</domain>

<decisions>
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
</decisions>

<canonical_refs>
## Canonical References

**Downstream agents MUST read these before planning or implementing.**

### Scope and source document
- `.planning/ROADMAP.md` — Phase 4 requirements/success criteria and first-work admin priority.
- `.planning/REQUIREMENTS.md` — DISC-01–05, REQ-01–08, MAIL-03–04 and restored mail/timer scope.
- `.planning/PROJECT.md` — product, runtime and privacy constraints.
- `.planning/intel/sources/product-summary-v1.1.txt` — page-marked extraction of the original PDF, specifically §§3.7–3.9, 4.4 and 5.4. User explicitly asked to verify the PDF notification requirement. The original PDF is absent from the checkout; this source extraction is available.
- `.planning/todos/pending/2026-10-20-clarify-admin-panel-navigation-and-workflows.md` — user-authorized first Phase 4 task.

### Prior decisions
- `.planning/phases/03-mentor-onboarding-and-consent/03-CONTEXT.md` — independent mentor approval/consent/hide state, public projection, taxonomies and onboarding safeguards.
- `.planning/phases/02-accounts-and-requester-profiles/02-CONTEXT.md` — individual requester accounts, editable complete profiles, private contact cards and shared shell.
- `.planning/phases/02.1-email-infrastructure-and-account-email-workflows/02.1-CONTEXT.md` — restored notifications/timers, verified-email gates, SMTP/queue infrastructure; supersedes older no-email scope.

### Application contracts
- `docs/communication-scope.md` — communication restoration and phase ownership.
- `docs/email-operations.md` — database worker, SMTP/TLS, private logging and honest transport status.
- `docs/data-model.md` — entities, state separation and private/public fields.
- `docs/wireframes.md` — existing account/public journeys.
- `docs/ui-direction.md` — inherited public design language.
- `docs/architecture.md` — single Laravel deployment and runtime baseline.
</canonical_refs>

<code_context>
## Existing Code Insights

### Reusable Assets
- `resources/views/components/mentor-card.blade.php` provides the homepage card visual language; adapt its existing view-model shape to real directory data rather than publishing model objects.
- `app/Services/Mentors/MentorPublication.php` provides fresh eligibility checks and an allowlisted public projection, including active categories and no contacts.
- `app/Services/Mentors/MentorProfileCompleteness.php` and requester completeness/eligibility services define active categories, required fields and verified-role submission gates.
- Existing mentor mail jobs/services provide encrypted, after-commit database dispatch and stale-recipient/event checks. Reuse their patterns rather than adding an unrelated mail subsystem.
- Existing grouped form feedback provides validation summaries, linked field errors, focus and stale-state guidance.

### Established Patterns
- Laravel/Blade/Livewire with Filament admin; PostgreSQL locks, explicit current-state checks and database sessions/queues. UI language stays as currently defined unless separately changed.
- Public and private data use distinct projections. Consent, approval, hiding, credential lifecycle and transport status must remain independent.
- Real integration tests use `trophy_testing`, local capture and bounded process races; browser fixtures own and clean their records. Never reset development data for automated tests.

### Integration Points
- `routes/web.php` currently has a public mentors preview; replace it with real directory/profile flows and protected request entry while preserving authentication return paths.
- `app/Providers/Filament/AdminPanelProvider.php` and current mentor pages are the consolidation point for the tabbed Mentors workspace; keep light-only configuration.
- Requester/mentor account views, current support taxonomies and account authorization connect to outgoing/incoming request lists and their modals.
- Laravel database jobs and scheduler connect to new-request/outcome/contact mail and one-shot reminder/expiry transitions.
</code_context>

<specifics>
## Specific Ideas

- Cards should feel like the homepage and communicate little information simply and intuitively; exact size matters less than clarity.
- One place for administrator mentor tasks, with tabs switching the concrete task. Waiting for review should be prominent.
- Explicit status badges communicate more to the user than a single collapsed explanation.
- Admin mentor review is a separate page; requester submission and mentor request decisions use modals.
- The user verified that email notification is a PDF Must before selecting message content. Do not reinterpret the chosen full initial message as mandatory for reminder or decline emails.
</specifics>

<deferred>
## Deferred Ideas

No new out-of-scope ideas were introduced. Opportunity management/general moderation/reporting and production provider/domain/DNS/EU verification remain in their existing later phases. No internal chat, attachments, booking or advanced matching were requested.
</deferred>

---

*Phase: 04-mentor-discovery-and-mentorship-requests*
*Context gathered: 2026-10-20*
