# Requirements: TROPHY Networking Platform

## Scope restoration — 2026-10-12

The user has restored the initial PDF email and mentorship timer scope. The authoritative decisions are in `.planning/phases/02.1-email-infrastructure-and-account-email-workflows/02.1-CONTEXT.md`; they supersede conflicting 2026-10-09 deferral statements below. Phase 2 remains complete against its historical scope. Phase 2.1 adds Mailgun sandbox setup, registration confirmation/resend and self-service emailed password recovery (60-minute links), retaining audited administrator recovery as a fallback. Users may edit profiles before verification; requests and mentor review submission require verification. Phase 3 restores mentor invitation/activation/approval and administrator emails. Phase 4 restores request/decision/contact emails, 7-day reminders and 14-day automatic request expiry. A verified sending domain and EU-processing evidence remain production requirements. Account verification/recovery and authorized Mailgun sandbox receipt/redemption are verified in completed Phase 2.1. Mentor/request email and timers remain future phase work; production sender/DNS/EU evidence remains Phase 6. Follow the restored scope rather than older no-email criteria.

**Defined:** 2026-10-06
**Core Value:** Students and startups can find a trusted mentor and reach them through an accepted mentorship request.

## Source and priority rules

The primary source is TROPHY_Networking_Platform_Product_Summary_v1.1.pdf (21 September 2026, v1.1). PDF section references appear beside each requirement; grouped extraction and page references are in intel/requirements.md. The website is a UI reference per user instruction.

User-confirmed restoration on 2026-10-12 supersedes the 2026-10-09 live-email/timer deferral. Initial PDF transactional emails and 7-day reminders/14-day request expiry are restored. Phase 2 completion remains historical evidence; supplemental EMAIL-01–05 cover the new Phase 2.1 work without falsely marking restored behavior complete. Phase 3 owns mentor mail, Phase 4 request mail/timers, Phase 6 integrated production readiness. Operational reports and pending-mentor admin notifications remain Must; other Should/Could priorities and unrelated Phase 2 profile decisions remain. Phase 2.1 context governs the exact verification/recovery behavior.

## v1 Requirements

### Foundation

- [x] **FOUND-01** (Must): Provide a public home page and shared navigation styled from the TROPHY reference, with clear routes to mentors, opportunities and account access. Source: User instruction; PDF §§8–9.
- [x] **FOUND-02** (Must): Document the role-specific entities, relationships and state values for development, including invitation/activation, approval, requests and consent; resolve field types and indexes in technical setup. Source: PDF §§5, 9.
- [x] **FOUND-03** (Must): Provide a runnable technical foundation and document stack/version decisions, using the proposed Laravel/Filament/Blade/Livewire/Tailwind/PostgreSQL architecture as the starting point. Source: PDF §§6, 9.
- [x] **FOUND-04** (Must, revised): Configure and verify a persisted queue, scheduler and local SMTP capture; retain configurable SMTP for possible later email. Live provider, EU-processing/sender-DNS and inbox verification are deferred, not verified and not a launch prerequisite. Source: PDF §6; user override 2026-10-09.

### Restored email infrastructure and account workflows — Phase 2.1

- [x] **EMAIL-01** (Must): Persist transactional email on the database queue with configurable SMTP/TLS; local capture integration remains available; preserve account commits and report queued/submitted/failed attempts honestly.
- [x] **EMAIL-02** (Must): Confirm unique account email by signed emailed link and support resend; allow login/profile editing before verification, require verification for requests and mentor review submission, and invalidate stale verification after login-email correction.
- [x] **EMAIL-03** (Must): Offer self-service emailed password recovery with 60-minute single-use links, replacement invalidation and full session/credential revocation; retain identity-checked audited manual recovery with its separate 48-hour policy.
- [x] **EMAIL-04** (Must): Show private verification delivery status and safe retry on terminal failure; anonymous recovery responses/status do not reveal account existence; queued obsolete credentials must not be sent and sensitive payloads must not leak.
- [x] **EMAIL-05** (Must): Document and verify real Mailgun sandbox registration/verification and recovery delivery with authorized recipients and inbox/link evidence. Keep provider switch configurable; record production verified-domain/DNS/EU-processing requirements separately.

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

- [x] **MENT-01** (Must): Mentors can complete and edit name, organization, job title, biography, expertise areas, domains, support types, required private contact email, optional private phone and availability. Source: PDF §§3.5, 5. User override: 2026-10-09.
- [x] **MENT-02** (Must): Mentors can select available, limited or not accepting requests; the last setting hides the request button. Source: PDF §3.5.
- [x] **MENT-03** (Must): Publish only approved mentors with recorded public-display consent; all unapproved or nonconsenting profiles remain hidden. Source: PDF §§3.5–3.6, 4.
- [x] **MENT-04** (Must): A self-registering mentor verifies account email, completes the profile, gives consent and submits for pending external review; pending profiles remain hidden and the mentor sees status. Source: PDF §4.1; restored 2026-10-12.
- [x] **MENT-05** (Must): Administrators record external vetting results by approving/rejecting self-registered mentors, with optional internal note, actor and timestamp; the platform does not perform vetting. Source: PDF §§3.6, 4.1.
- [x] **MENT-06** (Must): Admins invite an expert using name, fixed email and optional note; email a personal single-use registration link valid for 14 days. Source: PDF §§3.6, 4.2; restored 2026-10-12.
- [x] **MENT-07** (Must): An invited expert sets a password, completes the mentor profile and consents; automatically approve the profile and record the inviting administrator as approver. Source: PDF §4.2.
- [x] **MENT-08** (Must): Track invitation queued/submitted/failed delivery separately from accepted/expired/cancelled lifecycle; resend/regenerate including expired links invalidates the previous token; cancellation blocks redemption. Submission is not inbox receipt. Source: PDF §§3.6, 4.2; restored 2026-10-12.
- [x] **MENT-09** (Must): Admins create a mentor account/profile and email a secure single-use 14-day activation link; the mentor sets a password, reviews/corrects data and consents before publication. Resend/regenerate expired links and invalidate old tokens. Source: PDF §§3.6, 4.3; restored 2026-10-12.
- [x] **MENT-10** (Must): Admins can hide any mentor profile at any time. Source: PDF §3.6.
- [x] **MENT-11** (Should): Admins can request changes to a self-registered profile rather than reject it. Source: PDF §3.6.

### Mentor notifications

- [x] **MAIL-01** (Must): Email self-registered mentors approval/rejection decisions; private platform status remains available. Source: PDF §§3.9, 4.1; restored 2026-10-12.
- [x] **MAIL-02** (Must): Email administrators when a self-registered mentor awaits approval; private administration views remain. Source: PDF §§3.9, 4.1; user clarification; restored 2026-10-12.

### Mentor discovery

- [x] **DISC-01** (Must): Visitors and registered users can browse approved consenting mentors and open full profiles without logging in; cards show name, organization, expertise, support type and availability. Source: PDF §§3.1, 3.7.
- [x] **DISC-02** (Must): Users can filter mentors by expertise, industry/domain and support type and search by keyword. Source: PDF §§3.1, 3.7, 10.
- [x] **DISC-03** (Must): Public directory and profile responses never disclose mentor email or phone. Source: PDF §§3.1, 5.4.
- [x] **DISC-04** (Must): Visitors choosing Request mentorship are directed to login or student/startup registration. Source: PDF §§3.1, 4.4.
- [x] **DISC-05** (Should): Users can quickly clear and reapply mentor filters. Source: PDF §3.7.

### Mentorship requests

- [x] **REQ-01** (Must): An active student/startup representative with verified account email and complete profile sends support type and one short message to an eligible mentor. Source: PDF §§3.8, 4.4; restored 2026-10-12.
- [x] **REQ-02** (Must): Prevent a second pending request by the same requester to the same mentor; discovery matching uses categories and user-selected filters. Source: PDF §3.8.
- [x] **REQ-03** (Must): Mentors can view incoming requests with requester profiles and accept or decline each request. Source: PDF §§3.8, 4.4.
- [x] **REQ-04** (Should): A declining mentor can add a short note. Source: PDF §3.8.
- [x] **REQ-05** (Must): After acceptance, email each participant the counterpart's contact details and continue conversation outside the platform. Preserve accepted-only current private contact cards while both accounts are active; public/other-user/other-state contact disclosure remains forbidden. Check relationship and activity again before queued contact mail submission. Previously delivered contacts cannot be retracted. Source: PDF §§3.8, 4.4; restored 2026-10-12.
- [x] **REQ-06** (Must): Requesters can view request states and cancel pending requests; preserve request state records for reporting. Source: PDF §3.8.
- [ ] **REQ-07** (Must): Remind the mentor after 7 days of an unanswered request and automatically expire it after 14 days. Persist transitions atomically/idempotently; accepted, declined or cancelled requests receive no stale reminder/expiry. Invitation/activation validity is a separate 14-day security policy. Source: PDF §§3.8, 4.4; restored 2026-10-12.
- [x] **REQ-08** (Must): Only the requester, receiving mentor and administrators can access the stored request message. Source: PDF §5.4.

### Request notifications

- [x] **MAIL-03** (Must): Email mentors on new mentorship requests; preserve private incoming-request views. Source: PDF §3.9; restored 2026-10-12.
- [x] **MAIL-04** (Must): Email requesters acceptance, decline and expiry outcomes; declined requesters can return to discovery. Private request status remains available. Source: PDF §§3.8–3.9, 4.4; restored 2026-10-12.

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
- [ ] **REP-02** (Must): Report mentor onboarding paths and pending/approved/rejected states, invitation sending attempts/results and accepted/expired/cancelled lifecycle. Do not equate queued/submitted mail with inbox delivery. Source: PDF §§1.5, 3.12, 10; restored 2026-10-12.
- [ ] **REP-03** (Must): Report requests by requester type, accepted/declined/cancelled/expired states, average response time, expertise and support type. Restored expiry must produce real history, not synthetic counts. Source: PDF §§1.5, 3.12, 10; restored 2026-10-12.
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

EMAIL-01–05 are owned by Phase 2.1 and supersede the historic no-email portions of AUTH-02/04 and local-only FOUND-04. Their original Phase 1/2 completion records are preserved; they do not prove restored email readiness. Mentor email is Phase 3; request/contact emails and REQ-07 are Phase 4. Production launch verifies domain/DNS, processing and operations in Phase 6.

Each planned requirement has one owning phase. Cross-cutting privacy and credential protections apply throughout delivery.

| Requirement | Phase | Priority | Status |
|-------------|-------|----------|--------|
| FOUND-01 | Phase 1 | Must | Complete |
| FOUND-02 | Phase 1 | Must | Complete |
| FOUND-03 | Phase 1 | Must | Complete |
| FOUND-04 | Phase 1 | Must, revised | Complete (local scope; live deferred) |
| EMAIL-01 | Phase 2.1 | Must | Complete |
| EMAIL-02 | Phase 2.1 | Must | Complete |
| EMAIL-03 | Phase 2.1 | Must | Complete |
| EMAIL-04 | Phase 2.1 | Must | Complete |
| EMAIL-05 | Phase 2.1 | Must | Complete |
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
| MENT-01 | Phase 3 | Must | Complete |
| MENT-02 | Phase 3 | Must | Complete |
| MENT-03 | Phase 3 | Must | Complete |
| MENT-04 | Phase 3 | Must | Complete |
| MENT-05 | Phase 3 | Must | Complete |
| MENT-06 | Phase 3 | Must | Complete |
| MENT-07 | Phase 3 | Must | Complete |
| MENT-08 | Phase 3 | Must | Complete |
| MENT-09 | Phase 3 | Must | Complete |
| MENT-10 | Phase 3 | Must | Complete |
| MENT-11 | Phase 3 | Should | Complete |
| MAIL-01 | Phase 3 | Must | Complete |
| MAIL-02 | Phase 3 | Must | Complete |
| DISC-01 | Phase 4 | Must | Complete |
| DISC-02 | Phase 4 | Must | Complete |
| DISC-03 | Phase 4 | Must | Complete |
| DISC-04 | Phase 4 | Must | Complete |
| DISC-05 | Phase 4 | Should | Complete |
| REQ-01 | Phase 4 | Must | Complete |
| REQ-02 | Phase 4 | Must | Complete |
| REQ-03 | Phase 4 | Must | Complete |
| REQ-04 | Phase 4 | Should | Complete |
| REQ-05 | Phase 4 | Must | Complete |
| REQ-06 | Phase 4 | Must | Complete |
| REQ-07 | Phase 4 | Must | Pending (restored 2026-10-12) |
| REQ-08 | Phase 4 | Must | Complete |
| MAIL-03 | Phase 4 | Must | Complete |
| MAIL-04 | Phase 4 | Must | Complete |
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

**Coverage:** 67 tracked core IDs mapped; 67 active requirements (61 Must, 6 conditional Should), no deferred core ID. OPT-01–03 remain unscheduled extras. Historic completion is separate from restored email implementation.

*Last updated: 2026-10-12 after email/timer scope restoration and Phase 2.1 planning.*
