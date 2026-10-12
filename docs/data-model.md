# Data model contract

Source: Product Summary v1.1 §§3–5, extracted in `.planning/intel/sources/product-summary-v1.1.txt`. The 2026-10-09 user scope override in `communication-scope.md` supersedes email verification/delivery and request timers and adds private contact phone fields. Source state values remain documented for traceability; disabled transitions are identified below. SQL types, indexes and transition enforcement are implementation proposals for the relevant workflow phases. Phase 1 only migrates Laravel runtime tables (users, sessions, password resets, cache and jobs); this contract does not claim domain workflows exist.

## Conventions and relationships

Proposed primary keys are bigint identities, foreign keys bigint, timestamps `timestamptz` in UTC, short strings varchar(255), long content text, and flags boolean. Unless marked optional, fields are required once the relevant profile/workflow is complete. Draft profiles may have nullable content until completion validation. All mutable entities have created_at/updated_at. Lifecycle events store actor and time, with system actions distinguished from administrator actions. Deletion/retention rules require governance decisions before launch; do not cascade-delete request histories by default.

Each User has one role and at most one matching StudentProfile, StartupProfile or MentorProfile; administrators have no profile. Each profile has a unique user_id foreign key. Role/profile consistency needs transaction-level application validation; uniqueness alone cannot enforce it across three tables. Startup details belong to the individual representative, with no shared organization account. A StartupProfile belongs to one IndustryDomain. MentorProfile has many ExpertiseAreas, IndustryDomains and SupportTypes through unique `(mentor_profile_id, taxonomy_id)` pivot pairs. A User sends many MentorshipRequests, each addressed to one MentorProfile and one SupportType. Administrators send MentorInvitations, each accepted invitation links to one resulting MentorProfile. Administrators create Opportunities and AdminActionLogs.

## Entities and proposed storage

| Entity | Fields and types | Constraints and indexes |
|---|---|---|
| User | id; email string; password string (framework hash); role string; status string; email_verified_at optional timestamp (source: email confirmed at); consent_accepted_at optional timestamp; last_login_at optional timestamp; created_at timestamp | Unique normalized email, role/status checks; status index. Password and tokens excluded from serialization. Phase 2 extends the framework users table. |
| StudentProfile | user_id; full_name string; institution string; field_of_interest string; biography text; location string; goals text; contact_email string; contact_phone optional string; completed_at optional timestamp | Unique user_id; required private contact email initially uses account email; optional phone never blocks completeness; complete-profile gate uses validated required fields, not just a timestamp. |
| StartupProfile | user_id; full_name string; role_in_startup string; location string; startup_name string; description text; industry_domain_id; development_stage string; year_founded optional smallint; team_size optional integer; website optional string; support_needed text; contact_email string; contact_phone optional string; completed_at optional timestamp | Unique user_id; required private contact email initially uses account email; optional private phone; industry/domain and development-stage indexes; positive team size/year validation when supplied. Requiredness of optional business details finalized in Phase 2. |
| MentorProfile | user_id; full_name string; organization string; job_title string; biography text; contact_email string; contact_phone optional string; availability string; joining_path string; approval_status string; approved_by optional User FK; approved_at optional timestamp; public_consent_at optional timestamp | Unique user_id; approval/availability indexes; approval actor/time paired. Taxonomy pivots above. Required contact email and optional phone private regardless of publication. |
| MentorInvitation | email string; full_name string; personal_note optional text; invited_by User FK; status string; created_at timestamp; handed_off_at optional timestamp (manual admin sharing); expires_at timestamp; accepted_at optional timestamp; mentor_profile_id optional FK; token_hash string (proposed security refinement) | Unique token hash; email/status and status/expires_at indexes; handoff does not prove email delivery; resulting mentor profile unique when set. Recipient email immutable. |
| MentorshipRequest | requester_id User FK; mentor_profile_id FK; support_type_id FK; message text; status string; mentor_note optional text; created_at timestamp; responded_at optional timestamp; cancelled_at optional timestamp; reminder_sent_at and expires_at deferred (no active request timers) | Partial unique `(requester_id, mentor_profile_id)` WHERE status='pending'; mentor/status and requester/status indexes; No pending/expiry index is needed while automatic request expiry is disabled. Decide whether duplicate policy also includes support type in Phase 4; source prevents another pending request to the same mentor. |
| Opportunity | title string; category string; description text; source string; external_link string; deadline optional timestamp; publish_status string; publish_date optional timestamp; created_by User FK | Publish status/date, category/deadline indexes; external URLs restricted to HTTP(S) and safely rendered. Rich-text sanitation policy finalized in Phase 5. |
| ExpertiseArea | name string; active boolean | Proposed unique normalized name, active index; inactive choices remain available on historic associations. |
| IndustryDomain | name string; active boolean | Same taxonomy constraints; referenced by startups and mentors. |
| SupportType | name string; active boolean | Same taxonomy constraints; referenced by mentors and requests. |
| AdminActionLog | administrator_id User FK; action string; target_type string; target_id bigint; note optional text; created_at timestamp | Actor/date and target/date indexes; append-only by application policy. Target is a controlled type discriminator, not arbitrary class input. Never log passwords, invitation tokens or request message bodies. |

Invitations and administrator-created account activation share a fixed-email, 14-day link requirement but are different joining paths. Activation token storage (separate table versus framework token broker with appropriate policy), replay prevention and password setup are resolved in Phase 3. Never store plaintext invitation/activation tokens.

## Source value sets and current adaptations

| Field | Values |
|---|---|
| User role | student, startup, mentor, administrator |
| User status | invited, active, inactive, suspended |
| Mentor joining path | self-registered, invited, added by admin |
| Mentor approval status | draft, pending, approved, rejected, hidden |
| Mentor availability | available, limited, not accepting requests |
| Invitation status | sent, accepted, expired, cancelled |
| Mentorship request status | pending, accepted, declined, expired, cancelled |
| Startup development stage | idea, prototype, early market, growth |
| Opportunity category | funding, event, program |
| Opportunity publish status | draft, published, archived |

Invitation `sent` is a source value; use created/manually shared labels or equivalent explicit states without claiming email delivery. Request `expired` is reserved/legacy while automatic expiry is disabled. SQL/application enum representations may use stable machine values, with the above English labels retained. Do not silently collapse hidden/rejected or inactive/suspended.

## Lifecycle and access contract

These transitions implement source behavior; the precise state machine below is proposed enforcement, to be tested when each workflow ships.

- User: admin-created/invited account starts invited, activation leads to active; active ↔ inactive and active/inactive → suspended are administrator-controlled. Reinstatement policy is refined in Phase 2/5. Self-registration uses email/password and consent without emailed verification; do not populate email_verified_at or gate protected actions on it. Complete-profile and active-account gates remain. Recovery is administrator-assisted after identity checking, with secure setup and session/credential invalidation; see communication-scope.md.
- Self-registered mentor: draft → pending when submitted → approved or rejected by administrator after external vetting. Resubmission from rejected and hiding/republication require recorded admin decisions. Invited/admin-added mentors become approved via their preselected path once activation/profile conditions are fulfilled. Record joining path, approver and time; do not invent in-platform vetting.
- Public visibility requires an active, approved mentor with explicit public consent. Availability governs request eligibility; `not accepting requests` prevents new requests. Hiding, suspension or revoked consent removes public visibility; historical request access remains governed separately. Never infer consent from approval.
- Invitation: created/manually handed off (source machine value sent can be retained with truthful UI labels) → accepted by the fixed recipient before expires_at; sent → cancelled by administrator or expired after 14 days. Terminal links cannot be reused. Acceptance atomically records resulting profile and accepted_at. Admin activation links also expire after 14 days.
- Request: an active student/startup with a complete matching profile creates pending with one short message. Pending → accepted/declined by mentor or cancelled by requester. No reminder or system expiry transition is active; pending requests remain until acted upon. Source expired status is reserved/legacy, not an active transition. Accepted/declined are recorded with responder/time and optional mentor note; cancellation uses its own actor/time. Lock or conditional-update pending rows for accept/cancel races; terminal transitions must be idempotent. A partial unique index backs up duplicate prevention. Private platform status notifications use idempotency, finalized in Phase 4; no timer notifications.
- Opportunity: draft → published by administrator with publish date; published → archived; edits/republication recorded. Only published items with eligible dates enter public queries. Archive/date semantics finalized in Phase 5.

Accepted requests show each participant the counterpart's current required contact email and optional phone in a private card. Check accepted relationship, participant identity and both active account statuses on every read; deactivation/suspension of either party removes both participants' access. Do not snapshot contacts at acceptance or leak them through public serializers/caches. Administrators retain separate authorized management access. Mentor hiding/availability changes affect discovery/new requests; accepted access remains governed by account activity. Request messages are visible only to requester, target mentor and authorized administrators. Other users and anonymous responses cannot access contacts/messages or invitation notes. Backend policies enforce this even if UI hides fields. Profile readiness does not give administrator access. No Filament panel is registered before roles/policies exist.

## Deferred governance and metrics

All live email and both mentorship request timers are deferred by the 2026-10-09 user decision. Invitation/activation security expiry remains 14 days. Do not automatically restore either deferred feature at launch; reintroduction requires a new scope decision.

Request-message retention, account erasure/history handling, report definitions/date ranges, active-user definitions and anonymous metric aggregation require decisions in the relevant workflow/governance phases. No retention interval is invented. Visitors are not tracked individually. Homepage popularity currently uses explicitly fictional local/testing fixtures; production request/click metrics, tie windows and consent eligibility are refined in Phases 4/5. English is first; Serbian remains deferred.

## Implemented requester profiles (Phase 2)
Drafts are private and owned through the authenticated user. Student completion requires name, contact email, institution, study interest, location and goals; biography and phone are optional. Startup completion additionally requires role, startup name/description, active industry domain, stage, founding year (1900 through current year), positive team size and support needed. Website and phone are optional. Completion is recalculated from current fields; completed_at cannot grant eligibility. Sample industry seeding is restricted to local/testing.
