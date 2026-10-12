# Extracted constraints

**Latest restoration — 2026-10-12:** The user restores original email and mentorship reminder/expiry scope. Phase 2.1 CONTEXT.md supersedes the older deferral notice below. MAIL and REQ-07 implementation belong to their owning future phases; do not treat original source extraction or historical completion as verified live delivery.

**Active scope override — 2026-10-09:** The source-derived entries below preserve the original PDF/2026-10-06 decisions. For current implementation, `.planning/REQUIREMENTS.md` and `docs/communication-scope.md` take precedence: all live email and 7-day mentorship reminders/14-day mentorship expiry are deferred; users self-register without emailed verification; admins handle recovery and manually share 14-day mentor links; platform views show notifications and accepted-only current email/optional phone cards while both accounts are active. Do not implement conflicting source delivery/timer requirements or label local capture as live verification.

All constraints originate in the primary PRD; the technical stack and data model remain proposed/initial. No API contract or protocol specification was supplied.

## Proposed application architecture
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §6; p. 13
- type: nfr
- content: Single Laravel application, Filament admin, Blade/Livewire public and user pages, Tailwind CSS, PostgreSQL. All choices are proposed, not ADR-locked; current stable versions to be selected during technical setup.

## Proposed operations
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §6; p. 13
- type: nfr
- content: EU virtual server; HTTPS throughout; transactional email with EU data processing (Brevo or Mailgun EU examples), TROPHY sender domain with authentication; Laravel queues and scheduler; daily automatic off-server database backups and error monitoring; private Git repository transferred to consortium.

## Initial entities and attributes
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §5.1; p. 11
- type: schema
- content: User: id, email, hashed password, role, status, email_confirmed_at, consent_accepted_at, last_login_at, created_at.
  StudentProfile: user, full_name, institution, field_of_interest, biography, location, goals, completed_at.
  StartupProfile: user, full_name, role_in_startup, location, startup_name, description, industry_domain, development_stage, year_founded, team_size, website, support_needed, completed_at.
  MentorProfile: user, full_name, organization, job_title, biography, contact_email, availability, joining_path, approval_status, approved_by, approved_at, public_consent_at; expertise, industries and support via relations.
  MentorInvitation: email, full_name, personal_note, invited_by, status, sent_at, expires_at, accepted_at, resulting_mentor_profile.
  MentorshipRequest: requester_user, mentor_profile, support_type, message, status, mentor_note, created_at, responded_at.
  Opportunity: title, category, description, source, external_link, deadline, publish_status, publish_date, created_by.
  ExpertiseArea, IndustryDomain, SupportType: name, active.
  AdminActionLog: administrator, action, target_type, target_id, note, created_at.
  Field types/indexes to be defined during development; initial model may be refined in Sprint 0.

## Initial relationships
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §5.2; p. 12
- type: schema
- content: Each individual user has one role-appropriate profile; admins have none. Mentor profiles have many-to-many expertise/domain/support types. Startup profile belongs to one domain. Student/startup users send many requests; mentors receive many; each request concerns one support type. Admin sends invitations and creates opportunities/audit entries. Accepted invitation leads to one mentor profile. No shared startup accounts.

## Initial state values
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §5.3; p. 12
- type: schema
- content: User role: student, startup, mentor, administrator.
  User status: invited, active, inactive, suspended.
  Mentor joining path: self-registered, invited, added by admin.
  Mentor approval: draft, pending, approved, rejected, hidden.
  Mentor availability: available, limited, not accepting requests.
  Invitation: sent, accepted, expired, cancelled.
  Request: pending, accepted, declined, expired, cancelled.
  Startup stage: idea, prototype, early market, growth.
  Opportunity category: funding, event, program.
  Opportunity publication: draft, published, archived.

## Privacy boundaries
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §5.4, 8; pp. 12, 14
- type: nfr
- content: Contact details only for an accepted requester; request message only for requester, mentor, administrators; anonymous aggregate visitor usage; secure password hashing; minimize data and restrict access; mentor consent required before public display. Request-message retention remains unspecified and belongs in governance notes.

## Usability, performance and accessibility
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §8; p. 14
- type: nfr
- content: Desktop/tablet/mobile support; intuitive first-time-user UI; WCAG 2.1 AA principles where feasible; search/profile/opportunity lists under 2 seconds in normal conditions, with test conditions not specified.
