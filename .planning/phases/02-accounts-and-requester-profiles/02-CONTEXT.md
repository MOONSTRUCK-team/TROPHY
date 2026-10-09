# Phase 2: Accounts and requester profiles - Context

**Gathered:** 2026-10-09
**Status:** Ready for planning

<domain>
## Phase Boundary

Deliver individual email/password registration, login/logout, consent recording, administrator authorization, administrator-assisted password recovery, and editable student/startup profiles with validated request eligibility. Requirements: AUTH-01–06 and PROF-01–04. Deliver the completeness indicator based on the explicit user choice below.

Mentor registration receives an account and welcome page in this phase; mentor profile submission, vetting, approval and manual invitations remain Phase 3. Working discovery, requests and accepted contact cards remain Phase 4. Preserve the selected mentor destination for that later integration without claiming a working request flow now.
</domain>

<decisions>
## Implementation Decisions

### Previously confirmed scope
- Self-registration uses unique normalized email, password and required privacy consent; no emailed verification, fabricated verified-email status or student/startup approval step.
- Mentor approval stays unchanged; administrators cannot be selected at registration. Accounts belong to individuals; no shared startup accounts.
- All live email and request reminder/expiry timers remain deferred. Private contact email is required and initially the account email for requesters; phone is optional.
- Recovery is administrator-only after identity checking, records actor/time, invalidates existing sessions and recovery credentials and never logs passwords or plaintext tokens.
- Initial interface is English and uses the existing TROPHY application design.

### Registration and first login
- **D-01:** Role-specific profile setup immediately; save progress and finish later.
- **D-02:** Choose Student, Startup representative or Mentor first, then enter account details.
- **D-03:** Mentor welcome page confirming the account and explaining upcoming profile submission and approval. No requester setup.
- **D-04:** Preserve the selected mentor and return there when Phase 4 is available.

### Profile completion
- **D-05:** Both required for every startup, including idea stage. Website and phone remain optional.
- **D-06:** Biography optional; full name, contact email, institution/organization, study area/interest, location and goals required. Phone optional.
- **D-07:** One Save profile button saves valid progress, checks required fields and permits requests only once complete. User explicitly confirmed after explanation.
- **D-08:** Clear incomplete/complete notice, list missing fields, mark missing fields in form. Deliver completeness indicator.

### Password recovery
- **D-09:** Configurable administrator support email and recovery instructions; actual support address not yet supplied. Platform sends no email.
- **D-10:** Admin copies and manually shares a private single-use reset link; user chooses password, admin never sees it.
- **D-11:** 48 hours. Replacement invalidates previous recovery link.
- **D-12:** Required admin confirmation of identity check; optional short note. Automatically record administrator and time. No identity-document upload.

### Account settings
- **D-13:** Administrator assistance required; users can edit their private contact email themselves.
- **D-14:** Roles fixed for this version; role corrections deferred. No self-service or admin role-switch feature.
- **D-15:** Account settings form requiring current password and new password confirmation.
- **D-16:** Keep current session, invalidate other sessions. Administrator-assisted recovery invalidates all existing sessions.

### Required field and validation interpretation
- Student completion requires full name, private contact email, institution/organization, study area/interest, location and goals. Biography and phone are optional. This explicitly overrides the earlier all-fields-required interpretation of PROF-01 and the initial data model.
- Startup completion requires representative full name, private contact email, role in startup and location; startup name, description, industry/domain, development stage, founded year, team size and support needed. Website and phone are optional. Founded year/team size are required even at idea stage, overriding the initial model's provisional optional fields. Do not invent placeholder years for unformed startups.
- Stage choices remain idea, prototype, early market and growth from the product source. Validate supplied values even on incomplete drafts; missing required data can be saved but cannot pass request eligibility. Recompute completeness from validated current data rather than trusting a completion timestamp.
- A single Save profile action persists valid progress, then displays incomplete/complete status and missing-field guidance. No separate draft/submit workflow is needed.

### Open operator input and planning responsibility
- The real support email has not been supplied. Make it configurable and identify it as required before launch; do not invent a client address or display a fake working contact.
- Login-email changes require administrator assistance, while contact email remains self-editable. Research/planning must define administrator identity checks, uniqueness, audit and session/credential handling consistent with recovery and unverified-address policy. Exact mechanics were not separately selected by the user.
- Role changes, including administrator role corrections, are deferred for this version. No profile conversion or role-switch workflow.

### Agent's Discretion
No product choices were explicitly delegated as “you decide.” Technical implementation, validation limits, safe redirect handling, token storage and precise form layout remain research/planning responsibilities within the confirmed behavior. Do not present inferred implementation choices as user-confirmed preferences.
</decisions>

<canonical_refs>
## Canonical References

Downstream agents MUST read these before planning or implementing. This Phase 2 context supersedes provisional field requiredness in earlier model documents; the communication contract supersedes the source's email requirements.

- `.planning/ROADMAP.md` — Phase 2 ownership and success criteria; later phase boundaries.
- `.planning/REQUIREMENTS.md` — AUTH-01–06 and PROF-01–04.
- `.planning/PROJECT.md` — individual accounts, privacy and scope exclusions.
- `docs/communication-scope.md` — active no-email account, recovery and contact policy.
- `docs/data-model.md` — initial roles/entities/states; founded-year/team-size optionality and student biography requiredness are superseded here.
- `docs/wireframes.md` — public/account journeys and profile fields.
- `docs/ui-direction.md` — established English TROPHY UI direction.
- `.planning/phases/01-foundation-and-ui-direction/01-CONTEXT.md` — prior confirmed design and language choices.
- `.planning/quick/261009-e3w-defer-all-live-email-and-request-timers-/261009-e3w-CONTEXT.md` — confirmed email/timer/account scope revision.
- `TROPHY_Networking_Platform_Product_Summary_v1.1.pdf` — primary product document, especially sections 3.2–3.4, subject to subsequent user overrides.
- `.planning/intel/sources/product-summary-v1.1.txt` — local page-marked source extraction.
</canonical_refs>

<code_context>
## Existing Code Insights

### Reusable Assets
- `app/Models/User.php` — Laravel authenticatable model with hashed password cast and hidden password/remember token. Actual roles, activity status, consent and profile persistence are not implemented yet. Email verification column exists as scaffold; do not populate it without evidence.
- `resources/views/components/layout.blade.php` and `resources/css/app.css` — established responsive application shell and styling.
- `app/Livewire/PublicNavigation.php` and `resources/views/livewire/public-navigation.blade.php` — existing mobile navigation and account entry points.

### Established Patterns
- Laravel 13, Filament 5, Livewire 4, Tailwind 4, PostgreSQL; PHP 8.4 and Node 22.
- Phase 1 homepage uses explicit public preview fields and production sample suppression; keep account contact details private.
- Database queue/scheduler and console-only loopback mail diagnostics exist; they are not business email workflows.
- No existing codebase maps, working authentication screens, admin panel or role-specific profiles were found during scouting.

### Integration Points
- `routes/web.php` currently serves login/register preview routes. Replace those with working account flows.
- Add protected account/profile routes and explicit administrator authorization. Mentor welcome route must not permit requester actions.
- Request eligibility must be reusable by Phase 4 and check active role/account plus actual required profile fields.
- Preserve only safe internal mentor destinations across account/profile setup; Phase 4 supplies the live directory/request destination.
- Recovery/password and login-email actions must account for sessions and stored recovery credentials. Provide the minimum administrator surface needed for this phase; full moderation/reporting remains in later phases.
</code_context>

<specifics>
## Specific Ideas

The user emphasized that entering the necessary data is the main requirement. They approved the plain one-button Save profile explanation: save progress when fields are missing, explain what remains, and permit mentorship requests only after completion. They explicitly made the recovery identity-check note optional and selected a 48-hour recovery link lifetime.
</specifics>

<deferred>
## Deferred Ideas

- Role corrections/switching — beyond this version; no committed phase.
- Full mentor onboarding and approval — Phase 3.
- Mentor destination continuation and accepted contact cards — live integration in Phase 4.
- All live email and request reminder/expiry timers — require a future scope decision; not automatic launch gates.
</deferred>

---

*Phase: 02-accounts-and-requester-profiles*
*Context gathered: 2026-10-09*
