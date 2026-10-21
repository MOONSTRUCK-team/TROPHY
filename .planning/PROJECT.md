# TROPHY Networking Platform

## Scope restoration — 2026-10-12

The user has restored the initial PDF email and mentorship timer scope. The authoritative decisions are in `.planning/phases/02.1-email-infrastructure-and-account-email-workflows/02.1-CONTEXT.md`; they supersede conflicting 2026-10-09 deferral statements below. Phase 2 remains complete against its historical scope. Phase 2.1 adds Mailgun sandbox setup, registration confirmation/resend and self-service emailed password recovery (60-minute links), retaining audited administrator recovery as a fallback. Users may edit profiles before verification; requests and mentor review submission require verification. Phase 3 restores mentor invitation/activation/approval and administrator emails. Phase 4 restores request/decision/contact emails, 7-day reminders and 14-day automatic request expiry. A verified sending domain and EU-processing evidence remain production requirements. Account verification/recovery and authorized Mailgun sandbox receipt/redemption are verified in completed Phase 2.1. Mentor onboarding and decision email are validated in Phase 3; request email and timers are validated in Phase 4; production sender/DNS/EU evidence remains Phase 6. Follow the restored scope rather than older no-email criteria.

## What This Is

A web application helping students and startup representatives find validated industry mentors, request mentorship and discover funding calls, events and programs. Visitors browse without an account; administrators curate mentors and opportunities, mentors accept or decline requests, and accepted participants see private cards with required contact email and optional phone, then communicate outside the platform.

## Core Value

Students and startups can find a trusted mentor and reach them through an accepted mentorship request.

## Business Context

- **Customer:** Individual students, startup representatives and mentors; administrators operate the consortium-funded platform.
- **Revenue model:** Project-funded and free during TROPHY; no MVP payments or subscriptions.
- **Success metric:** Accepted mentorship connections, supported by registration/onboarding/request/opportunity/activity reporting; no numerical platform adoption target supplied.
- **Strategy notes:** Primary product PDF §§1–2; future consortium operation, sponsorship and premium extensions are possibilities rather than commitments.

## Requirements

### Validated

- ✓ Public mentor directory/detail, explicit keyword/multiselect Search, private request decisions/history/current contact cards, queued request mail and exact 7/14-day deadlines — Phase 4; 331 tests/6425 assertions, guarded browser and user usability pass.
- ✓ Consolidated light-only Mentors workspace, independent status filters and full review/back context — Phase 4; human clarity passed.

- ✓ Mentor profile completion, self-registration, invitation and administrator-created onboarding; recorded review decisions, independent public consent and hiding — Phase 3.
- ✓ Mentor invitation/activation/review and administrator pending-review mail with durable private status — Phase 3; local SMTP evidence, not production inbox readiness.

- ✓ Secure individual accounts and editable requester profiles — Phase 2; account verification, configurable queued SMTP and self-service 60-minute recovery with audited 48-hour fallback — Phase 2.1.
- ✓ Authorized Mailgun US sandbox verification/recovery inbox receipts and credential redemption — Phase 2.1; production sender/domain/DNS/EU evidence remains Phase 6.

- ✓ TROPHY public homepage/shared navigation with English sample mentor/opportunity sections and honest production empty states — Phase 1.
- ✓ Initial role/entity/state/relationship and public/account journey contracts — Phase 1; later domain implementation remains active.
- ✓ Runnable locked Laravel/Filament/Livewire/Tailwind/PostgreSQL foundation — Phase 1.
- ✓ Persisted queue, scheduler and local SMTP capture under revised FOUND-04 — Phase 1; live sender/provider/DNS/inbox verification deferred.

Phase 1 goal verification passed on 2026-10-09: 20 tests/94 assertions, build/platform/browser checks, two real local SMTP deliveries, security/review/UI artifacts. Model-document content was reviewed procedurally; automated document coverage debt is retained in VALIDATION.md.

### Active

- [ ] Published opportunity workflows using the validated TROPHY homepage/shared shell.
- [ ] Opportunities, user moderation, filter taxonomies and required operational reports with date filters/CSV.
- [ ] Responsive and accessible user journeys, performance/privacy verification and documented production handover.

Atomic requirements and priorities: REQUIREMENTS.md (61 active Must and 6 planned conditional Should IDs; 67 total). The 2026-10-12 restoration supersedes the 2026-10-09 email/timer deferral; Phase 2.1 adds account email, Phase 3 mentor mail and Phase 4 request mail/timers. Historical completed requirements remain evidence of their earlier scope. See docs/communication-scope.md.

### Out of Scope

Shared organization accounts, researcher role, internal chat beyond one request message, AI recommendations, booking calendars, CRM, payments/subscriptions and community feed/forum are excluded by PDF §7. Bookmarks, chart dashboards and simple profile-overlap suggestions remain Could extras outside the MVP commitment (§3.13).

## Context

Primary source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf, v1.1, 21 September 2026, Moonstruck. All 15 pages were extracted; source-linked grouped requirements, initial schema and technical proposals are preserved in intel/.

User-designated UI reference: https://trophy.fon.bg.ac.rs/. Page content and HTML/CSS establish magenta/slate brand declarations and public listing/detail patterns; rendered appearance still needs verification during UI design. Website project KPIs and WordPress plugins do not extend application scope. See intel/sources/ui-reference.md for exact evidence and unavailable routes.

Accounts belong to individuals; startup details are attached to the representative's account. Vetting takes place outside the platform. No shared startup account or in-platform mentor evaluation is required. Phase 1 now includes the runnable Laravel application, homepage, model/wireframes and tested local queue/scheduler/SMTP capture. Accounts/requester profiles and account email are now validated in Phases 2/2.1. Mentor onboarding is validated in Phase 3; discovery, requests, contact cards, request mail and deadlines are validated in Phase 4.

## Constraints

- **Architecture proposal:** One Laravel application, Filament admin, Blade/Livewire user/public pages, Tailwind CSS and PostgreSQL; Phase 1 confirmed Laravel 13, Filament 5, Livewire 4, Tailwind 4 and PostgreSQL, with PHP 8.4 and Node 22. Maintainable by a small team.
- **Operations proposal:** EU hosting, HTTPS, queues/scheduler, daily off-server backups and error monitoring. Mailgun sandbox is selected for initial tests; configurable SMTP allows a later provider change. Verified production sender/DNS and EU-processing evidence are required before launch.
- **Privacy:** Public mentor consent, mutual private contact disclosure only after acceptance while both accounts are active, request-message access limited to participants/admins, secure password hashing and anonymous aggregate visitor measurement. Define retention in governance notes before launch.
- **Compatibility/accessibility:** Desktop/tablet/mobile browsers; WCAG 2.1 AA principles where feasible for MVP.
- **Performance:** Mentor search, profiles and opportunity lists under 2 seconds in normal conditions; specify measurement conditions during development.
- **Delivery source:** Six two-week sprints, approximately 12 weeks, with working-version reviews. No kickoff date or numerical budget supplied; roadmap phase durations are not fixed commitments.
- **Handover:** Deployment notes, admin/onboarding procedures, governance notes and private repository transfer to consortium.

## Key Decisions

| Decision | Rationale | Outcome |
|----------|-----------|---------|
| PDF is primary scope; existing TROPHY site is UI reference | Explicit user instruction | Confirmed by user |
| Original email and 7/14-day request timer scope restored; account delivery added in Phase 2.1 | User restored initial scope on 2026-10-12 | Supersedes the 2026-10-09 email/timer deferral |
| Accepted requests show current required email and optional phone to the counterpart; deactivation removes access | Preserve accepted relationship privacy without email delivery | Confirmed by user 2026-10-09 |
| Editable profiles before verification; verification before requests/mentor review; emailed recovery 60 minutes plus audited manual fallback | User Phase 2.1 decisions | Confirmed 2026-10-12; emailed mentor links retain 14-day validity |
| Keyword search is required | Explicit Must public-access requirement and completion criterion | Source-reconciled |
| Create project/requirements/roadmap/state scaffold | User selected Create planning setup | Approved |
| Laravel/Filament/Livewire/Tailwind/PostgreSQL architecture | PDF's maintainability proposal | Confirmed during Phase 1 |
| Allowlist public fields and disable sample fixtures in production | Avoid exposing private contact/message data or invented activity | Verified in Phase 1 |
| Separate reserved-recipient loopback probes from application notifications | Preserve useful queue/scheduler evidence without external sends | Verified in Phase 1 |
| Keep mentor consent, review approval, administrator hiding and mail status independent | Preserve mentor control and honest operator status | Verified in Phase 3 |
| PHP 8.5 and PostgreSQL 18; database-backed cache, sessions and queues without Redis | User runtime upgrade and deployment preference | Verified in Phase 3 final regression |
| Improve admin-panel clarity first in Phase 4; use light theme only for now | Explicit user feedback during Phase 3 UAT | Verified in Phase 4; human clarity passed |

| Native requester/incoming dialogs; separate full admin review; explicit Search and expertise ALL | User D-01–D-16 decisions; industry/support ANY chosen as implementation default | Verified in Phase 4 |
| Shared PostgreSQL locks, pending-pair uniqueness and current accepted contacts | Enforce private relationship/activity and atomic decisions | Verified with process races in Phase 4 |
| Delivery transport allowlist, reference-only jobs and zero-attempt recovery | Keep private bodies out of logs and make interrupted enqueue recoverable | Review findings fixed; final Phase 4 regression passed |

No accepted ADRs were supplied; none of the proposed technical choices are ADR-locked. User-confirmed scope decisions take precedence over conflicting source priorities.

## Open development questions

Resolve during appropriate phase planning: exact framework versions/providers, refined fields/indexes, request-message retention, active-user/report date definitions, performance baseline, languages/localization and rendered reference design details. Do not infer an extra role, feature or numerical target from missing information.

*Last updated: 2026-10-21 after Phase 4 completion; Phase 5 awaits planning.*
