# TROPHY Networking Platform

## What This Is

A web application helping students and startup representatives find validated industry mentors, request mentorship and discover funding calls, events and programs. Visitors browse without an account; administrators curate mentors and opportunities, mentors accept or decline requests, and accepted conversations continue by email outside the platform.

## Core Value

Students and startups can find a trusted mentor and reach them through an accepted mentorship request.

## Business Context

- **Customer:** Individual students, startup representatives and mentors; administrators operate the consortium-funded platform.
- **Revenue model:** Project-funded and free during TROPHY; no MVP payments or subscriptions.
- **Success metric:** Accepted mentorship connections, supported by registration/onboarding/request/opportunity/activity reporting; no numerical platform adoption target supplied.
- **Strategy notes:** Primary product PDF §§1–2; future consortium operation, sponsorship and premium extensions are possibilities rather than commitments.

## Requirements

### Validated

None yet — application implementation has not started.

### Active

- [ ] Public mentor and opportunity discovery with TROPHY-reference UI.
- [ ] Secure email/password accounts and role-specific student/startup/mentor profiles.
- [ ] Self-registration, invitation and administrator-created mentor onboarding; external vetting recorded by admins and public consent enforced.
- [ ] Mentorship requests with mentor accept/decline, cancellation, 7-day reminders, 14-day expiry and accepted-only email contact exchange.
- [ ] Required transactional emails, including admin approval notifications.
- [ ] Opportunities, user moderation, filter taxonomies and required operational reports with date filters/CSV.
- [ ] Responsive and accessible user journeys, performance/privacy verification and documented production handover.

Atomic requirements and priorities: REQUIREMENTS.md (56 Must, 6 planned conditional Should). The user's priority clarification applies to the three reported conflicts; other source Should features retain their conditional status.

### Out of Scope

Shared organization accounts, researcher role, internal chat beyond one request message, AI recommendations, booking calendars, CRM, payments/subscriptions and community feed/forum are excluded by PDF §7. Bookmarks, chart dashboards and simple profile-overlap suggestions remain Could extras outside the MVP commitment (§3.13).

## Context

Primary source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf, v1.1, 21 September 2026, Moonstruck. All 15 pages were extracted; source-linked grouped requirements, initial schema and technical proposals are preserved in intel/.

User-designated UI reference: https://trophy.fon.bg.ac.rs/. Page content and HTML/CSS establish magenta/slate brand declarations and public listing/detail patterns; rendered appearance still needs verification during UI design. Website project KPIs and WordPress plugins do not extend application scope. See intel/sources/ui-reference.md for exact evidence and unavailable routes.

Accounts belong to individuals; startup details are attached to the representative's account. Vetting takes place outside the platform. No shared startup account or in-platform mentor evaluation is required. The repository currently contains the PDF and planning documents, with no application code.

## Constraints

- **Architecture proposal:** One Laravel application, Filament admin, Blade/Livewire user/public pages, Tailwind CSS and PostgreSQL; confirm exact versions and final decisions during Phase 1. Maintainable by a small team.
- **Operations proposal:** EU hosting and EU-processing transactional email, HTTPS, TROPHY sender authentication, queues/scheduler, daily off-server backups and error monitoring; vendors not selected.
- **Privacy:** Public mentor consent, contact disclosure only after acceptance, request-message access limited to participants/admins, secure password hashing and anonymous aggregate visitor measurement. Define retention in governance notes before launch.
- **Compatibility/accessibility:** Desktop/tablet/mobile browsers; WCAG 2.1 AA principles where feasible for MVP.
- **Performance:** Mentor search, profiles and opportunity lists under 2 seconds in normal conditions; specify measurement conditions during development.
- **Delivery source:** Six two-week sprints, approximately 12 weeks, with working-version reviews. No kickoff date or numerical budget supplied; roadmap phase durations are not fixed commitments.
- **Handover:** Deployment notes, admin/onboarding procedures, governance notes and private repository transfer to consortium.

## Key Decisions

| Decision | Rationale | Outcome |
|----------|-----------|---------|
| PDF is primary scope; existing TROPHY site is UI reference | Explicit user instruction | Confirmed by user |
| Reports, 7-day reminders/14-day expiry and admin approval notifications are Must | User resolved source-priority discrepancies | Confirmed by user |
| Keyword search is required | Explicit Must public-access requirement and completion criterion | Source-reconciled |
| Create project/requirements/roadmap/state scaffold | User selected Create planning setup | Approved |
| Laravel/Filament/Livewire/Tailwind/PostgreSQL architecture | PDF's maintainability proposal | Proposed; confirm during Phase 1 |

No accepted ADRs were supplied; none of the proposed technical choices are ADR-locked. User-confirmed scope decisions take precedence over conflicting source priorities.

## Open development questions

Resolve during appropriate phase planning: exact framework versions/providers, refined fields/indexes, request-message retention, active-user/report date definitions, performance baseline, languages/localization and rendered reference design details. Do not infer an extra role, feature or numerical target from missing information.

*Last updated: 2026-10-06 after approved document ingestion.*
