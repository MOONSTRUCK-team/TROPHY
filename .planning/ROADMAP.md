# Roadmap: TROPHY Networking Platform

## Overview

Build a curated public mentor/opportunity directory with secure individual accounts, three mentor onboarding routes and mentorship decisions followed by accepted-only private contact cards (required email, optional phone). Original transactional email and 7-day reminder/14-day request expiry scope is restored by user decision on 2026-10-12; Phase 2.1 provides account email and infrastructure. See its CONTEXT.md and docs/communication-scope.md. The six delivery boundaries follow the PDF's Sprint 0–5 progression; phases are work scopes, not guaranteed two-week commitments. Source estimate: approximately 12 weeks, with no start date supplied.

## Milestones

- v1.0 MVP — Phases 1–6; Phases 1, 2 and inserted Phase 2.1 complete; Phase 3 is next. Product document v1.1 is the source revision, not the application's release number.

## Phases

- [x] **Phase 1: Foundation and UI direction** — Users can enter a TROPHY-branded public application, and the approved account/content workflows have a maintainable technical foundation. (completed 2026-10-09)
- [x] **Phase 2: Accounts and requester profiles** — Students and startup representatives can securely access individual accounts and complete the profiles needed for mentorship. (completed 2026-10-09)
- [x] **Phase 02.1: Email infrastructure and account email workflows** — Restore queued SMTP, verification and emailed recovery using Mailgun sandbox initially. (completed 2026-10-19)
- [x] **Phase 3: Mentor onboarding and consent** — Trusted experts can join through all three paths, and administrators control publication while preserving mentor consent. (completed 2026-10-20)
- [x] **Phase 4: Mentor discovery and mentorship requests** — Visitors discover suitable mentors, and eligible requesters complete a controlled accept/decline and private contact-card workflow. (completed 2026-10-21)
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
3. The development application runs using recorded stack/version choices, and a persisted queue and scheduler can deliver to local SMTP capture. Live SMTP provider/TROPHY sender-DNS/inbox verification is deferred and is not required for Phase 1 or launch unless scope changes again.

**Plans**: TBD
**Wave 1**
- [x] 01-01-PLAN.md

**Wave 2** *(blocked on Wave 1 completion)*
- [x] 01-02-PLAN.md
- [x] 01-03-PLAN.md

**UI hint**: yes

### Phase 2: Accounts and requester profiles

**Goal**: Students and startup representatives can securely access individual accounts and complete the profiles needed for mentorship.
**Depends on**: Phase 1
**Requirements**: AUTH-01, AUTH-02, AUTH-03, AUTH-04, AUTH-05, AUTH-06, PROF-01, PROF-02, PROF-03, PROF-04
**Success Criteria**:

1. A person can self-register as student, startup representative or mentor with a unique email/password and accepted privacy terms; no emailed confirmation or fabricated verified-email status. Existing mentor approval remains; no new student/startup approval step.
2. An account holder can log in, log out and recover a forgotten password through identity-checked administrator assistance after direct contact, with actor/time and existing session/credential invalidation; passwords are securely hashed and administrator functions reject nonadmins.
3. Students and startup representatives can complete and edit their respective profile fields, including startup details/stages, required private contact email and optional phone; incomplete profiles fail the request-eligibility check.
4. If the conditional completeness indicator is delivered, requesters see whether their profiles are complete.

**Plans**: TBD
**Wave 1**
- [x] 02-01-PLAN.md

**Wave 2** *(blocked on Wave 1 completion)*
- [x] 02-02-PLAN.md

**Wave 3** *(blocked on Wave 2 completion)*
- [x] 02-03-PLAN.md

**Wave 4** *(blocked on Wave 3 completion)*
- [x] 02-04-PLAN.md

**UI hint**: yes

### Phase 02.1: Email infrastructure and account email workflows (INSERTED)

**Goal:** Users can confirm account email and recover passwords by email through reliable configurable SMTP, with verified Mailgun sandbox delivery and retained administrator fallback.
**Requirements**: EMAIL-01, EMAIL-02, EMAIL-03, EMAIL-04, EMAIL-05
**Depends on:** Phase 2
**Success Criteria**:

1. Account email is queued after committed registration; signed confirmation/resend verifies ownership without blocking login/profile editing. Verified email is required for requests and mentor review submission.
2. Self-service recovery emails a single-use 60-minute link; replacement invalidates emailed/manual tokens, reset revokes sessions, and audited administrator recovery keeps its separate 48-hour lifetime.
3. Delivery attempts distinguish queued, SMTP-submitted and failed status, preserve account/progress on failure, offer retry and protect anonymous account existence and secret payloads.
4. A real worker delivers verification and recovery mail through the user's Mailgun sandbox to authorized recipients, with inbox receipt and successful link consumption recorded. Sandbox is not production sender/EU-processing evidence.
5. Future mentor/request emails and 7-day reminders/14-day expiry are restored in Phase 3/4 contracts; production verified domain, sender authentication and EU-processing evidence remain launch requirements.

**Plans:** 4/4 plans complete

**Canonical refs:** .planning/phases/02.1-email-infrastructure-and-account-email-workflows/02.1-CONTEXT.md; .planning/intel/sources/product-summary-v1.1.txt; docs/communication-scope.md

Plans:
**Wave 1**
- [x] 02.1-01-PLAN.md

**Wave 2** *(blocked on Wave 1 completion)*
- [x] 02.1-02-PLAN.md

**Wave 3** *(blocked on Wave 2 completion)*
- [x] 02.1-03-PLAN.md

**Wave 4** *(blocked on Wave 3 completion)*
- [x] 02.1-04-PLAN.md

### Phase 3: Mentor onboarding and consent

**Goal**: Trusted experts can join through all three paths, and administrators control publication while preserving mentor consent.
**Depends on**: Phase 2.1
**Requirements**: MENT-01, MENT-02, MENT-03, MENT-04, MENT-05, MENT-06, MENT-07, MENT-08, MENT-09, MENT-10, MENT-11, MAIL-01, MAIL-02
**Success Criteria**:

1. A self-registering mentor sees a pending, hidden profile until external vetting is recorded as approval/rejection; private administrator views show pending approvals and the mentor sees the decision through email plus private platform notification/status; verified email is required before self-registered mentor submission.
2. An invited expert follows an admin-generated, emailed, single-use 14-day personal link with fixed email, sets a password, completes their profile and consents; the profile is auto-approved with the inviting administrator recorded.
3. An admin-created mentor can activate within 14 days, review/correct data and consent; the profile stays hidden until consent, and admins can regenerate expired activation links (invalidating old tokens) and email them.
4. Admins can track queued/submitted/failed delivery and resend/cancel invitations, hide mentors, and record approval decisions with actor/time; mentors edit profile data including required private contact email/optional phone and choose availability.
5. Only approved consenting mentors are public; if the conditional change-request feature is delivered, admins can return a profile for changes.

**Plans**: 12/12 plans complete (0 complete)
**Wave 1**
- [x] 03-01-PLAN.md — Self-registration private draft

**Wave 2** *(blocked on Wave 1 completion)*
- [x] 03-02-PLAN.md — Taxonomy, completeness and pending review

**Wave 3** *(blocked on Wave 2 completion)*
- [x] 03-03-PLAN.md — Consent, publication and approved edits

**Wave 4** *(blocked on Wave 3 completion)*
- [x] 03-04-PLAN.md — Versioned approval and mentor mail

**Wave 5** *(blocked on Wave 4 completion)*
- [x] 03-05-PLAN.md — Changes, rejection, reopen and hiding

**Wave 6** *(blocked on Wave 5 completion)*
- [x] 03-06-PLAN.md — Invitation issuance and mail

**Wave 7** *(blocked on Wave 6 completion)*
- [x] 03-07-PLAN.md — Invitation acceptance and lifecycle

**Wave 8** *(blocked on Wave 7 completion)*
- [x] 03-08-PLAN.md — Administrator-created activation issuance

**Wave 9** *(blocked on Wave 8 completion)*
- [x] 03-09-PLAN.md — Activation and delayed completion

**Wave 10** *(blocked on Wave 9 completion)*
- [x] 03-10-PLAN.md — Backend, race, queue and SMTP acceptance

**Wave 11** *(blocked on Wave 10 completion)*
- [x] 03-11-PLAN.md — Responsive browser acceptance

**Wave 12** *(blocked on Wave 11 completion)*
- [x] 03-12-PLAN.md — Operational documentation and coverage audit

**UI hint**: yes

### Phase 4: Mentor discovery and mentorship requests

**Goal**: Visitors discover suitable mentors, and eligible requesters complete a controlled accept/decline and private contact-card workflow.
**Depends on**: Phase 3
**Requirements**: DISC-01, DISC-02, DISC-03, DISC-04, DISC-05, REQ-01, REQ-02, REQ-03, REQ-04, REQ-05, REQ-06, REQ-07, REQ-08, MAIL-03, MAIL-04
**Success Criteria**:

1. Visitors browse directory/cards/full profiles, filter expertise/domain/support and search by keyword without logging in; public responses never expose mentor contacts, and the request CTA prompts login/registration.
2. An eligible active student or startup representative with verified account email sends a support type and short message; incomplete profiles and duplicate pending requests to the same mentor are rejected, while not-accepting mentors show no request button.
3. Mentors see requests/requester profiles and accept or decline; requesters view status and cancel pending requests. Messages are restricted to the requester, receiving mentor and administrators.
4. Emails and private platform views notify mentors of new requests and requesters of acceptance/decline. Acceptance emails share counterpart contacts; accepted requests also show each participant the counterpart's current required email and optional phone in a private card; access requires both accounts active and is denied after either account is deactivated/suspended. Other users and other request states cannot access the contacts; declined requesters can return to discovery.
5. Send one reminder to the mentor after 7 unanswered days and automatically expire pending requests after 14 days, with requester expiry email and persisted history (REQ-07). Timer transitions are atomic/idempotent and never affect already accepted/declined/cancelled requests. Optional decline notes and clear/reapply filter controls are verified if delivered. The 14-day invitation/activation security expiry remains.

**First planned work — admin panel clarity (user priority, 2026-10-20):**

Before implementing discovery/request screens, improve the existing administrator experience: clear navigation and page purposes; distinguish invitation, account creation, review and category management; explain lifecycle, review, visibility and mail statuses; make next actions and confirmations clear. Preserve authorization, consent and credential safeguards and the light-only theme. Confirm the revised workflows in human UAT. Source: Phase 03 UAT test 4; task: `.planning/todos/done/2026-10-20-clarify-admin-panel-navigation-and-workflows.md`.

**Plans**: 9/9 plans complete; admin clarity delivered first in 04-01.
**Wave 1**
- [x] 04-01-PLAN.md

**Wave 2** *(blocked on Wave 1 completion)*
- [x] 04-02-PLAN.md

**Wave 3** *(blocked on Wave 2 completion)*
- [x] 04-03-PLAN.md

**Wave 4** *(blocked on Wave 3 completion)*
- [x] 04-04-PLAN.md

**Wave 5** *(blocked on Wave 4 completion)*
- [x] 04-05-PLAN.md

**Wave 6** *(blocked on Wave 5 completion)*
- [x] 04-06-PLAN.md

**Wave 7** *(blocked on Wave 6 completion)*
- [x] 04-07-PLAN.md

**Wave 8** *(blocked on Wave 7 completion)*
- [x] 04-08-PLAN.md

**Wave 9** *(blocked on Wave 8 completion)*
- [x] 04-09-PLAN.md — browser/human feedback, documentation and regression complete; final phase verification in progress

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
5. The production platform uses EU hosting and HTTPS with daily off-server backups and error monitoring; live email uses a verified sender domain with authenticated DNS and recorded EU-processing evidence; the consortium receives deployment notes, onboarding/admin procedures and private repository handover.

**Plans**: TBD
**UI hint**: yes

## Delivery rules

- Operational reports and private pending-mentor admin notifications are Must. The 2026-10-12 restoration re-enables email and REQ-07; Phase 2.1 owns account delivery, Phase 3 mentor mail, Phase 4 request mail/timers and Phase 6 production readiness. Remaining source Should items are planned only if time allows; Could extras are outside the committed roadmap.
- Each requirement has one owning phase. Enforce privacy, role restrictions and consent from the first relevant feature; Phase 6 owns integrated verification, not initial enforcement.
- Phase 1 prepares infrastructure and initial model; later phases add persistence with each complete workflow rather than building all technical layers first.
- Proposed stack and operations are starting assumptions, not locked ADRs. Confirm exact versions/providers during Phase 1 using official documentation at implementation time.
- Full governance/retention, active-user definitions, report date semantics, performance baseline and remaining wireframes are development questions; no unresolved source conflict prevents planning.

## Progress

Execution order: Phase 1 → 2 → 2.1 → 3 → 4 → 5 → 6.

| Phase | Plans Complete | Status | Completed |
|-------|----------------|--------|-----------|
| 1. Foundation and UI direction | 3/3 | Complete    | 2026-10-09 |
| 2. Accounts and requester profiles | 4/4 | Complete    | 2026-10-09 |
| 2.1. Email infrastructure and account email workflows | 4/4 | Complete | 2026-10-19 |
| 3. Mentor onboarding and consent | 12/12 | Complete    | 2026-10-20 |
| 4. Mentor discovery and mentorship requests | 9/9 | Complete    | 2026-10-21 |
| 5. Opportunities and administration | 0/TBD | Not started | - |
| 6. Operational reporting and launch | 0/TBD | Not started | - |

**Coverage:** All 67 active requirement IDs (61 Must, 6 Should), including EMAIL-01–05 and restored REQ-07, map to their owning phases in REQUIREMENTS.md. Phases 1, 2 and 2.1 are complete; Phase 3 is next. Quick tasks are tracked in STATE.md, not as roadmap phases.
