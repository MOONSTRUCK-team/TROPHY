# Requirements: TROPHY Networking Platform

## Scope restoration — 2026-10-12

The user has restored the initial PDF email and mentorship timer scope. The authoritative decisions are in `.planning/phases/02.1-email-infrastructure-and-account-email-workflows/02.1-CONTEXT.md`; they supersede conflicting 2026-10-09 deferral statements below. Phase 2 remains complete against its historical scope. Phase 2.1 adds Mailgun sandbox setup, registration confirmation/resend and self-service emailed password recovery (60-minute links), retaining audited administrator recovery as a fallback. Users may edit profiles before verification; requests and mentor review submission require verification. Phase 3 restores mentor invitation/activation/approval and administrator emails. Phase 4 restores request/decision/contact emails, 7-day reminders and 14-day automatic request expiry. A verified sending domain and EU-processing evidence remain production requirements. Newly restored behavior is pending implementation, not verified or complete. During Phase 2.1 planning, reconcile detailed requirement descriptions/ownership, roadmap goals/dependencies and operational instructions with this restoration; do not implement older no-email criteria.

**Defined:** 2026-10-06
**Core Value:** Students and startups can find a trusted mentor and reach them through an accepted mentorship request.

## Source and priority rules

The primary source is TROPHY_Networking_Platform_Product_Summary_v1.1.pdf (21 September 2026, v1.1). PDF section references appear beside each requirement; grouped extraction and page references are in intel/requirements.md. The website is a UI reference per user instruction.

User clarification on 2026-10-06 made operational reports, request timers and pending-mentor admin notifications Must. The 2026-10-09 change supersedes email delivery and request timers: all live email and REQ-07 are deferred; approvals/request notifications are shown privately in the platform. Users self-register without emailed verification, contact admins for password recovery, and exchange required email/optional phone through accepted-only private cards. Invitation/activation links are shared manually and still expire after 14 days. See docs/communication-scope.md and .planning/quick/261009-e3w-defer-all-live-email-and-request-timers-/261009-e3w-CONTEXT.md. Requirement IDs remain stable; MAIL IDs now identify platform notifications. Keyword search is Must under public-access and completion criteria. Other PDF Should items stay planned conditionally; they have not been promoted by this clarification. Could extras are outside MVP commitment. Phase 1 confirmed the framework stack; remaining provider/operations choices are planning assumptions; no ADR-locked architecture exists.

## v1 Requirements

### Foundation

- [x] **FOUND-01** (Must): Provide a public home page and shared navigation styled from the TROPHY reference, with clear routes to mentors, opportunities and account access. Source: User instruction; PDF §§8–9.
- [x] **FOUND-02** (Must): Document the role-specific entities, relationships and state values for development, including invitation/activation, approval, requests and consent; resolve field types and indexes in technical setup. Source: PDF §§5, 9.
- [x] **FOUND-03** (Must): Provide a runnable technical foundation and document stack/version decisions, using the proposed Laravel/Filament/Blade/Livewire/Tailwind/PostgreSQL architecture as the starting point. Source: PDF §§6, 9.
- [x] **FOUND-04** (Must, revised): Configure and verify a persisted queue, scheduler and local SMTP capture; retain configurable SMTP for possible later email. Live provider, EU-processing/sender-DNS and inbox verification are deferred, not verified and not a launch prerequisite. Source: PDF §6; user override 2026-10-09.

### Accounts

- [x] **AUTH-01** (Must): Register an individual account with email and password, choosing student, startup representative or mentor; enforce one account per email. Source: PDF §3.2.
- [x] **AUTH-02** (Must, revised): Self-registration and login work without emailed confirmation; do not mark an unverified address as verified. Preserve unique account email and existing role, consent and profile gates. Source: PDF §§3.2, 3.9; user override 2026-10-09.
- [x] **AUTH-03** (Must): Allow account login and logout. Source: PDF §3.2.
- [x] **AUTH-04** (Must, revised): Users contact an administrator for password recovery; provide admin-only identity-checked secure password setup with actor/time and session/recovery-credential invalidation. No automated reset email. Source: PDF §§3.2, 3.9; user override 2026-10-09.
- [x] **AUTH-05** (Must): Record privacy and consent acceptance at registration and store passwords with standard secure hashing. Source: PDF §§3.2, 5.1, 8.
- [x] **AUTH-06** (Must): Restrict administrator functions to administrators; registration never grants administrator access. Source: PDF §§2, 3.2.

### Requester profiles

- [x] **PROF-01** (Must): Students can complete and edit full name, required private contact email (initially account email), optional private phone, institution/organization, study area/interest, biography, location and goals. Source: PDF §3.3. User override: 2026-10-09.
- [x] **PROF-02** (Must): Startup representatives can complete and edit person name, required private contact email (initially account email), optional private phone, startup role and location; startup name, description, domain, stage, founded year, team size, optional website and support needed. Source: PDF §3.4. User override: 2026-10-09.
- [x] **PROF-03** (Must): Determine requester profile completeness for student and startup roles and prevent mentorship submission until required fields are complete. Source: PDF §§3.3–3.4, 4.4.
- [x] **PROF-04** (Should): Show students and startup representatives whether their profile is complete. Source: PDF §§3.3–3.4.

### Mentor profiles and onboarding

- [ ] **MENT-01** (Must): Mentors can complete and edit name, organization, job title, biography, expertise areas, domains, support types, required private contact email, optional private phone and availability. Source: PDF §§3.5, 5. User override: 2026-10-09.
- [ ] **MENT-02** (Must): Mentors can select available, limited or not accepting requests; the last setting hides the request button. Source: PDF §3.5.
- [ ] **MENT-03** (Must): Publish only approved mentors with recorded public-display consent; all unapproved or nonconsenting profiles remain hidden. Source: PDF §§3.5–3.6, 4.
- [ ] **MENT-04** (Must): A self-registering mentor completes profile, gives consent and submits for pending review without emailed confirmation; pending status and nonpublic visibility are visible to the mentor. Source: PDF §4.1. User override: 2026-10-09.
- [ ] **MENT-05** (Must): Administrators record external vetting results by approving/rejecting self-registered mentors, with optional internal note, actor and timestamp; the platform does not perform vetting. Source: PDF §§3.6, 4.1.
- [ ] **MENT-06** (Must): Admins invite an expert using name, email and optional note; generate a personal, single-use, fixed-email registration link valid for 14 days that the admin copies and shares manually; do not send email. Source: PDF §§3.6, 4.2. User override: 2026-10-09.
- [ ] **MENT-07** (Must): An invited expert sets a password, completes the mentor profile and consents; automatically approve the profile and record the inviting administrator as approver. Source: PDF §4.2.
- [ ] **MENT-08** (Must): Admins can view invitation link creation/manual handoff and accepted/expired/cancelled states, regenerate links including expired ones (invalidating old links), and cancel invitations; do not equate handoff with email delivery. Source: PDF §§3.6, 4.2. User override: 2026-10-09.
- [ ] **MENT-09** (Must): Admins can directly create a mentor account/profile and copy/share a secure single-use 14-day activation link manually; mentor sets password, reviews/corrects data and consents before public display; regenerate expired links and invalidate old tokens. Source: PDF §§3.6, 4.3. User override: 2026-10-09.
- [ ] **MENT-10** (Must): Admins can hide any mentor profile at any time. Source: PDF §3.6.
- [ ] **MENT-11** (Should): Admins can request changes to a self-registered profile rather than reject it. Source: PDF §3.6.

### Mentor notifications

- [ ] **MAIL-01** (Must): Show a self-registered mentor a private platform notification/status when approved or rejected; no live email. Source: PDF §§3.9, 4.1. User override: 2026-10-09.
- [ ] **MAIL-02** (Must): Show administrators new self-registered mentors awaiting approval through private platform notifications/views; no live email. Source: PDF §§3.9, 4.1; user clarification. User override: 2026-10-09.

### Mentor discovery

- [ ] **DISC-01** (Must): Visitors and registered users can browse approved consenting mentors and open full profiles without logging in; cards show name, organization, expertise, support type and availability. Source: PDF §§3.1, 3.7.
- [ ] **DISC-02** (Must): Users can filter mentors by expertise, industry/domain and support type and search by keyword. Source: PDF §§3.1, 3.7, 10.
- [ ] **DISC-03** (Must): Public directory and profile responses never disclose mentor email or phone. Source: PDF §§3.1, 5.4.
- [ ] **DISC-04** (Must): Visitors choosing Request mentorship are directed to login or student/startup registration. Source: PDF §§3.1, 4.4.
- [ ] **DISC-05** (Should): Users can quickly clear and reapply mentor filters. Source: PDF §3.7.

### Mentorship requests

- [ ] **REQ-01** (Must): A student or startup representative with a complete profile sends a request to a mentor using support type and one short message. Source: PDF §§3.8, 4.4.
- [ ] **REQ-02** (Must): Prevent a second pending request by the same requester to the same mentor; discovery matching uses categories and user-selected filters. Source: PDF §3.8.
- [ ] **REQ-03** (Must): Mentors can view incoming requests with requester profiles and accept or decline each request. Source: PDF §§3.8, 4.4.
- [ ] **REQ-04** (Should): A declining mentor can add a short note. Source: PDF §3.8.
- [ ] **REQ-05** (Must): After acceptance, show each participant the other's required contact email and optional phone in a private request card using current profile values. Cards remain available while accepted and both accounts are active; deactivation/suspension of either party denies access to both. No counterpart contacts appear publicly, for other users, or for other request states. Conversation continues outside the platform; no live email. Source: PDF §§3.8, 4.4. User override: 2026-10-09.
- [ ] **REQ-06** (Must): Requesters can view request states and cancel pending requests; preserve request state records for reporting. Source: PDF §3.8.
- [ ] **REQ-07** (Deferred, former Must): Both the 7-day reminder and 14-day automatic request expiry are disabled; pending requests remain until accepted, declined or cancelled. Restoration needs a new scope decision. This does not change the 14-day invitation/activation link validity. Source: PDF §§3.8, 4.4; user override 2026-10-09.
- [ ] **REQ-08** (Must): Only the requester, receiving mentor and administrators can access the stored request message. Source: PDF §5.4.

### Request notifications

- [ ] **MAIL-03** (Must): Show a mentor a private platform notification/status when a new request arrives; no live email. Source: PDF §3.9. User override: 2026-10-09.
- [ ] **MAIL-04** (Must): Show the requester private platform notifications/status for acceptance or decline; declined requesters can return to the mentor directory. Do not generate expiry notifications while automatic expiry is disabled; no live email. Source: PDF §§3.8–3.9, 4.4. User override: 2026-10-09.

### Opportunities

- [ ] **OPP-01** (Must): Visitors and registered users can browse published opportunities and open details without an account. Source: PDF §§3.1, 3.10.
- [ ] **OPP-02** (Must): Support funding, event and program categories, with title, category, description, source, date/deadline, external link, publication status and publish date. Source: PDF §§3.10, 5.
- [ ] **OPP-03** (Must): Admins can create, edit, publish, archive and delete opportunities. Source: PDF §3.10.
- [ ] **OPP-04** (Should): Users can filter opportunities by category and date. Source: PDF §3.10.

### Administration

- [ ] **ADMIN-01** (Must): Admins can view/manage users of all roles, status and profile completeness, deactivate users and archive content. Source: PDF §3.11.
- [ ] **ADMIN-02** (Must): Admins can manage expertise areas, industries/domains and support types used in profiles, filters and reports. Source: PDF §3.11.
- [ ] **ADMIN-03** (Must): Admins can view all mentorship requests and their states. Source: PDF §3.11.
- [ ] **ADMIN-04** (Should): Record approvals, invitations, deactivations and opportunity publishing in an audit log with actor, action, target, note and timestamp. Source: PDF §§3.11, 5.1.

### Operational reports

- [ ] **REP-01** (Must): Admins can view users by role, active users over time and complete/incomplete profiles. Source: PDF §§1.5, 3.12, 10; user clarification.
- [ ] **REP-02** (Must): Admins can report mentors by onboarding path and pending/approved/rejected states, and invitation links created/manually handed off, accepted and expired; handoff is not email delivery. Source: PDF §§1.5, 3.12, 10; user clarification. User override: 2026-10-09.
- [ ] **REP-03** (Must): Admins can report request totals, student/startup requester type, accepted/declined/cancelled states (expired retained as a zero/legacy category while disabled), average response time, expertise and support type. Source: PDF §§1.5, 3.12, 10; user clarification. User override: 2026-10-09.
- [ ] **REP-04** (Must): Admins can report opportunities by category, published/archived status and upcoming deadlines. Source: PDF §§1.5, 3.12, 10; user clarification.
- [ ] **REP-05** (Must): Admins can report approvals, invitations, deactivations and opportunity updates; capture the activity data necessary for this report regardless of the separate audit-log UI's Should priority. Source: PDF §§3.12, 10; user clarification.
- [ ] **REP-06** (Must): Every operational report supports a date-range filter and CSV export. Source: PDF §§3.12, 10; user clarification.

### Quality and handover

- [ ] **QUAL-01** (Must): Public and account workflows work on desktop, tablet and mobile browsers with a simple first-time-user interface. Source: PDF §§8, 10.
- [ ] **QUAL-02** (Must, source qualification retained): Follow WCAG 2.1 AA accessibility principles where feasible for MVP; record any remaining gaps rather than claim unverified full conformance. Source: PDF §8.
- [ ] **QUAL-03** (Must): Mentor search, profiles and opportunity lists load in under 2 seconds under documented normal-condition measurements. Source: PDF §8.
- [ ] **QUAL-04** (Must): Deliver data governance notes covering data minimization, purpose/access limits, public consent and request-message retention; visitors are measured only anonymously in aggregate. Source: PDF §§5.4, 8.
- [ ] **OPS-01** (Must; proposed operations): Deploy to an EU data center with HTTPS, daily automatic off-server database backups and error monitoring. Source: PDF §6.
- [ ] **OPS-02** (Must): Provide deployment notes, admin onboarding/operating procedures and consortium code handover through a private Git repository, suitable for small-team maintenance. Source: PDF §§6, 8.

## Optional extensions

PDF §3.13 lists these as Could, only if core work finishes early; they are not committed to this roadmap:

- **OPT-01**: Bookmark mentors and opportunities.
- **OPT-02**: Simple analytics dashboard with charts.
- **OPT-03**: Suggested mentors based on profile/category overlap, without AI matching.

## Out of Scope

Per PDF §7: shared organization accounts, researcher role, internal chat beyond the request message, AI-driven recommendations, calendar booking, CRM relationship management, payments/subscriptions and community feed/forum. Each account belongs to an individual; a startup representative supplies startup data in their personal account.

## Traceability

Each planned v1 requirement has exactly one owning phase. Cross-cutting protections apply throughout delivery; ownership identifies where final coverage is verified, not permission to defer privacy or access controls. Local queue/scheduler/capture is Phase 1; self-registration without email verification and admin-assisted recovery are Phase 2; manual mentor links and approval notifications are Phase 3; accepted-only contact cards and request notifications are Phase 4. REQ-07 retains Phase 4 ownership as deferred. Live email is conditional future scope, not a Phase 6 gate.

| Requirement | Phase | Priority | Status |
|-------------|-------|----------|--------|
| FOUND-01 | Phase 1 | Must | Complete |
| FOUND-02 | Phase 1 | Must | Complete |
| FOUND-03 | Phase 1 | Must | Complete |
| FOUND-04 | Phase 1 | Must, revised | Complete (local scope; live deferred) |
| AUTH-01 | Phase 2 | Must | Complete |
| AUTH-02 | Phase 2 | Must | Complete |
| AUTH-03 | Phase 2 | Must | Complete |
| AUTH-04 | Phase 2 | Must | Complete |
| AUTH-05 | Phase 2 | Must | Complete |
| AUTH-06 | Phase 2 | Must | Complete |
| PROF-01 | Phase 2 | Must | Complete |
| PROF-02 | Phase 2 | Must | Complete |
| PROF-03 | Phase 2 | Must | Complete |
| PROF-04 | Phase 2 | Should | Complete |
| MENT-01 | Phase 3 | Must | Pending |
| MENT-02 | Phase 3 | Must | Pending |
| MENT-03 | Phase 3 | Must | Pending |
| MENT-04 | Phase 3 | Must | Pending |
| MENT-05 | Phase 3 | Must | Pending |
| MENT-06 | Phase 3 | Must | Pending |
| MENT-07 | Phase 3 | Must | Pending |
| MENT-08 | Phase 3 | Must | Pending |
| MENT-09 | Phase 3 | Must | Pending |
| MENT-10 | Phase 3 | Must | Pending |
| MENT-11 | Phase 3 | Should | Pending |
| MAIL-01 | Phase 3 | Must | Pending |
| MAIL-02 | Phase 3 | Must | Pending |
| DISC-01 | Phase 4 | Must | Pending |
| DISC-02 | Phase 4 | Must | Pending |
| DISC-03 | Phase 4 | Must | Pending |
| DISC-04 | Phase 4 | Must | Pending |
| DISC-05 | Phase 4 | Should | Pending |
| REQ-01 | Phase 4 | Must | Pending |
| REQ-02 | Phase 4 | Must | Pending |
| REQ-03 | Phase 4 | Must | Pending |
| REQ-04 | Phase 4 | Should | Pending |
| REQ-05 | Phase 4 | Must | Pending |
| REQ-06 | Phase 4 | Must | Pending |
| REQ-07 | Phase 4 | Deferred | Deferred by user 2026-10-09 |
| REQ-08 | Phase 4 | Must | Pending |
| MAIL-03 | Phase 4 | Must | Pending |
| MAIL-04 | Phase 4 | Must | Pending |
| OPP-01 | Phase 5 | Must | Pending |
| OPP-02 | Phase 5 | Must | Pending |
| OPP-03 | Phase 5 | Must | Pending |
| OPP-04 | Phase 5 | Should | Pending |
| ADMIN-01 | Phase 5 | Must | Pending |
| ADMIN-02 | Phase 5 | Must | Pending |
| ADMIN-03 | Phase 5 | Must | Pending |
| ADMIN-04 | Phase 5 | Should | Pending |
| REP-01 | Phase 6 | Must | Pending |
| REP-02 | Phase 6 | Must | Pending |
| REP-03 | Phase 6 | Must | Pending |
| REP-04 | Phase 6 | Must | Pending |
| REP-05 | Phase 6 | Must | Pending |
| REP-06 | Phase 6 | Must | Pending |
| QUAL-01 | Phase 6 | Must | Pending |
| QUAL-02 | Phase 6 | Must, source qualification retained | Pending |
| QUAL-03 | Phase 6 | Must | Pending |
| QUAL-04 | Phase 6 | Must | Pending |
| OPS-01 | Phase 6 | Must; proposed operations | Pending |
| OPS-02 | Phase 6 | Must | Pending |
| OPT-01 | Unscheduled — outside MVP | Could | Outside committed scope |
| OPT-02 | Unscheduled — outside MVP | Could | Outside committed scope |
| OPT-03 | Unscheduled — outside MVP | Could | Outside committed scope |

**Coverage:** 62/62 tracked IDs mapped; 61 active requirements (55 Must and 6 conditional Should), 1 deferred (REQ-07); 0 unmapped. OPT-01–03 are also registered for traceability as unscheduled extras outside the committed MVP; they have no phase assignment. Revised requirements retain their IDs and original source references; latest user scope overrides delivery mechanisms.

*Last updated: 2026-10-09 after confirmed email/timer/contact scope change.*
