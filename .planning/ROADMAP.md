# Roadmap: TROPHY Networking Platform

## Overview

Build a curated public mentor/opportunity directory with secure individual accounts, three mentor onboarding routes and mentorship decisions followed by email contact exchange. The six delivery boundaries follow the PDF's Sprint 0–5 progression; phases are work scopes, not guaranteed two-week commitments. Source estimate: approximately 12 weeks, with no start date supplied.

## Milestones

- v1.0 MVP — Phases 1–6, not started. Product document v1.1 is the source revision, not the application's release number.

## Phases

- [ ] **Phase 1: Foundation and UI direction** — Users can enter a TROPHY-branded public application, and the approved account/content workflows have a maintainable technical foundation.
- [ ] **Phase 2: Accounts and requester profiles** — Students and startup representatives can securely access individual accounts and complete the profiles needed for mentorship.
- [ ] **Phase 3: Mentor onboarding and consent** — Trusted experts can join through all three paths, and administrators control publication while preserving mentor consent.
- [ ] **Phase 4: Mentor discovery and mentorship requests** — Visitors discover suitable mentors, and eligible requesters complete a controlled accept/decline and contact-exchange workflow.
- [ ] **Phase 5: Opportunities and administration** — Visitors discover published opportunities while administrators maintain content, users and filter categories.
- [ ] **Phase 6: Operational reporting and launch** — Administrators can measure platform activity, and the consortium receives a usable, documented production platform.

## Phase Details

### Phase 1: Foundation and UI direction

**Goal**: Users can enter a TROPHY-branded public application, and the approved account/content workflows have a maintainable technical foundation.
**Depends on**: Nothing (first phase)
**Requirements**: FOUND-01, FOUND-02, FOUND-03, FOUND-04
**Success Criteria**:

1. Visitors can open the home page and follow clear navigation to mentor discovery, opportunities and account entry points in a runnable application.
2. Reference-based wireframes cover public and account journeys, with recorded design tokens and a documented initial model for roles, profiles, consent and lifecycle states.
3. The development application runs using recorded stack/version choices, and a queued email can be delivered through the configured integration with scheduling available.

**Plans**: TBD
**Wave 1**
- [ ] 01-01-PLAN.md

**Wave 2** *(blocked on Wave 1 completion)*
- [ ] 01-02-PLAN.md
- [ ] 01-03-PLAN.md

**UI hint**: yes

### Phase 2: Accounts and requester profiles

**Goal**: Students and startup representatives can securely access individual accounts and complete the profiles needed for mentorship.
**Depends on**: Phase 1
**Requirements**: AUTH-01, AUTH-02, AUTH-03, AUTH-04, AUTH-05, AUTH-06, PROF-01, PROF-02, PROF-03, PROF-04
**Success Criteria**:

1. A person can register as student, startup representative or mentor with a unique email, accept privacy terms and confirm their email.
2. An account holder can log in, log out and reset a forgotten password by email; passwords are securely hashed and administrator functions reject nonadmins.
3. Students and startup representatives can complete and edit their respective profile fields, including startup details and stages; incomplete profiles fail the request-eligibility check.
4. If the conditional completeness indicator is delivered, requesters see whether their profiles are complete.

**Plans**: TBD
**UI hint**: yes

### Phase 3: Mentor onboarding and consent

**Goal**: Trusted experts can join through all three paths, and administrators control publication while preserving mentor consent.
**Depends on**: Phase 2
**Requirements**: MENT-01, MENT-02, MENT-03, MENT-04, MENT-05, MENT-06, MENT-07, MENT-08, MENT-09, MENT-10, MENT-11, MAIL-01, MAIL-02
**Success Criteria**:

1. A self-registering mentor sees a pending, hidden profile until external vetting is recorded as approval/rejection; admins receive the mandatory pending-approval email and the mentor receives the decision email.
2. An invited expert follows a 14-day personal link with fixed email, sets a password, completes their profile and consents; the profile is auto-approved with the inviting administrator recorded.
3. An admin-created mentor can activate within 14 days, review/correct data and consent; the profile stays hidden until consent, and expired activation emails can be resent.
4. Admins can track/resend/cancel invitations, hide mentors, and record approval decisions with actor/time; mentors edit profile data and choose availability.
5. Only approved consenting mentors are public; if the conditional change-request feature is delivered, admins can return a profile for changes.

**Plans**: TBD
**UI hint**: yes

### Phase 4: Mentor discovery and mentorship requests

**Goal**: Visitors discover suitable mentors, and eligible requesters complete a controlled accept/decline and contact-exchange workflow.
**Depends on**: Phase 3
**Requirements**: DISC-01, DISC-02, DISC-03, DISC-04, DISC-05, REQ-01, REQ-02, REQ-03, REQ-04, REQ-05, REQ-06, REQ-07, REQ-08, MAIL-03, MAIL-04
**Success Criteria**:

1. Visitors browse directory/cards/full profiles, filter expertise/domain/support and search by keyword without logging in; public responses never expose mentor contacts, and the request CTA prompts login/registration.
2. An eligible student or startup representative sends a support type and short message; incomplete profiles and duplicate pending requests to the same mentor are rejected, while not-accepting mentors show no request button.
3. Mentors see requests/requester profiles and accept or decline; requesters view status and cancel pending requests. Messages are restricted to the requester, receiving mentor and administrators.
4. New requests notify mentors; accepted requests notify both parties with contact details, while declines/expiries notify requesters and return them to discovery. Contacts are shared only after acceptance.
5. Pending requests remind mentors after 7 days and expire after 14 days; optional decline notes and clear/reapply filter controls are verified if delivered.

**Plans**: TBD
**UI hint**: yes

### Phase 5: Opportunities and administration

**Goal**: Visitors discover published opportunities while administrators maintain content, users and filter categories.
**Depends on**: Phase 4
**Requirements**: OPP-01, OPP-02, OPP-03, OPP-04, ADMIN-01, ADMIN-02, ADMIN-03, ADMIN-04
**Success Criteria**:

1. Visitors browse published funding/event/program opportunities and open complete detail pages without an account; conditional category/date filters work if delivered.
2. Administrators create, edit, publish, archive and delete opportunities with the specified fields and publication states.
3. Administrators view/manage users of all roles with status and profile completeness, deactivate users and archive content.
4. Administrators manage expertise/domain/support lists and view all mentorship request states; approval/invitation/admin-created mentor tools remain accessible.
5. Required administrative activity data is retained for reports; the conditional audit-log feature records actor/action/target/note/time if delivered.

**Plans**: TBD
**UI hint**: yes

### Phase 6: Operational reporting and launch

**Goal**: Administrators can measure platform activity, and the consortium receives a usable, documented production platform.
**Depends on**: Phase 5
**Requirements**: REP-01, REP-02, REP-03, REP-04, REP-05, REP-06, QUAL-01, QUAL-02, QUAL-03, QUAL-04, OPS-01, OPS-02
**Success Criteria**:

1. Admins view all five required report groups (users, mentor onboarding, requests, opportunities, administrative activity), filter each by date range and export CSV; request reports include average response time and requester/expertise/support breakdowns.
2. Public and account workflows pass desktop/tablet/mobile acceptance checks and the PDF completion scenarios; accessibility review follows WCAG 2.1 AA principles with any remaining feasible-scope gaps documented.
3. Mentor search, profiles and opportunity lists meet the under-2-second target using recorded normal-condition measurements.
4. Data governance notes define message retention and access/purpose limits; consent/contact/message controls are verified and visitor measurement remains anonymous and aggregate.
5. The production platform uses EU hosting and HTTPS with daily off-server backups and error monitoring; the consortium receives deployment notes, onboarding/admin procedures and private repository handover.

**Plans**: TBD
**UI hint**: yes

## Delivery rules

- Operational reports, 7-day reminders/14-day request expiry and pending-mentor admin notification are Must per user clarification. Remaining source Should items are planned only if time allows; Could extras are outside the committed roadmap.
- Each requirement has one owning phase. Enforce privacy, role restrictions and consent from the first relevant feature; Phase 6 owns integrated verification, not initial enforcement.
- Phase 1 prepares infrastructure and initial model; later phases add persistence with each complete workflow rather than building all technical layers first.
- Proposed stack and operations are starting assumptions, not locked ADRs. Confirm exact versions/providers during Phase 1 using official documentation at implementation time.
- Full governance/retention, active-user definitions, report date semantics, performance baseline and remaining wireframes are development questions; no unresolved source conflict prevents planning.

## Progress

Execution order: Phase 1 → 2 → 3 → 4 → 5 → 6.

| Phase | Plans Complete | Status | Completed |
|-------|----------------|--------|-----------|
| 1. Foundation and UI direction | 0/3 | Planned     | - |
| 2. Accounts and requester profiles | 0/TBD | Not started | - |
| 3. Mentor onboarding and consent | 0/TBD | Not started | - |
| 4. Mentor discovery and mentorship requests | 0/TBD | Not started | - |
| 5. Opportunities and administration | 0/TBD | Not started | - |
| 6. Operational reporting and launch | 0/TBD | Not started | - |

**Coverage:** All 62 planned v1 requirements map to exactly one phase; 0 unmapped, 0 duplicated. None implemented or verified yet.
