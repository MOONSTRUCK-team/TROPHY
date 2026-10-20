# Public and account wireframes

Active communication scope: `communication-scope.md` (2026-10-12 restoration supersedes the earlier email/timer deferral). Account journeys and email are implemented through Phase 2.1; the mentor onboarding/review/consent and mail journeys below are implemented in Phase 3. Public directory/search and mentorship requests remain Phase 4; opportunities/general moderation remain Phase 5, and reporting/production sender/domain/DNS/EU-processing evidence remain Phase 6. Shared shell: TROPHY header, public navigation, account entry, skip link, constrained content, clear primary action, footer. English first; Serbian deferred.

| Screen | Main content and actions | States/access |
|---|---|---|
| Home | Short introduction; Find a mentor / Explore opportunities; popular mentors; popular opportunities | Clearly marked local samples; truthful production empty states. Production popularity definitions refined in Phases 4/5. |
| Mentor list | Search, expertise/domain/support filters, availability; result count; mentor cards; pagination | Approved consenting active mentors only; loading/error/no matches; preserve filter state. No contacts on cards. |
| Mentor detail | Name, organization/job title, biography, taxonomies, availability; Request mentorship | No contacts publicly. Anonymous sign-in entry; incomplete profile completion entry; unavailable mentor disables new requests. |
| Opportunity list | Category/date filters; title/category/summary/deadline cards; pagination | Published only; empty/no-match states. |
| Opportunity detail | Description, category, source, deadline; labelled external link | Safe links; archived/unpublished unavailable to public. Click metrics aggregate without individual visitor tracking. |
| Login | Email/password; emailed password recovery; administrator fallback help; registration link | Validation, rate limit, uniform recovery guidance; no account enumeration. |
| Register | Individual role selection student/startup/mentor; email/password; required privacy consent | Queued email confirmation and resend; editing before verification, confirmed email required for mentor review submission. Unique fixed-role account; administrators cannot self-select. No shared startup account. |
| Student profile | Full name, institution, interest, biography, location, goals; required private contact email and optional phone; Save | Draft/incomplete vs complete; request gate clearly explains missing fields. |
| Startup profile | Representative name/role/location; startup name/description/domain/stage/year/team/site/support needed; required private contact email and optional phone; Save | Individual account; validated completeness; no organization member management. |
| Mentor self-onboarding | One grouped page: professional details, expertise/support, private contacts, availability and public consent; **Save profile** | Valid drafts before email confirmation. Complete, verified, consenting and unhidden eligible Save enters review automatically. Pending edits remain pending; Request changes shows explanation and returns through eligible Save. Rejected profiles need explicit administrator Reopen review. |
| Mentor invitation | Fixed email and purpose/expiry; new recipient sets password/accepts privacy terms; existing mentor logs in then Accept invitation; complete profile and choose public consent | Emailed, single-use, generation-bound 14-day credential. New recipient can finish later after login; existing account/password preserved. Preselected approval applies on eligible Save using original administrator; rejection must be reopened first. Acceptance alone does not publish. |
| Admin-added mentor activation | Administrator starts with name/email, optionally more data; recipient sets password/accepts privacy terms, checks/corrects supplied profile, acknowledges it and gives public consent | Emailed, single-use 14-day credential. Invited account/private draft until activation; activation alone does not publish. Mentor completion/acknowledgement/consent and eligible Save apply original administrator approval. |
| Mentor publication/consent | Independent Withdraw public-display consent / Give public-display consent; separate account, approval, consent, hide and availability guidance | Withdrawal works despite invalid unsaved form data. Approved valid edits publish immediately when eligible; incomplete approved edits retain the prior complete version. Consent restoration never overrides administrator hiding. Not accepting requests affects Phase 4 new requests separately. |
| Mentor review | Latest saved profile and reviewed version; Approve / Request changes / Reject; Message to mentor separate from Internal note | Active administrators only. Changes require a mentor-facing explanation. Stale decision requires reload. Rejection requires explicit confirmation; Reopen review is an administrator action. Outcome email and durable account status remain separate. |
| Mentor credential administration | Send invitation / Create mentor and send activation; lifecycle beside queued/submitted/failed/cancelled transport; confirmed Send new link / Cancel unused link | Replacement invalidates old generations and restarts 14-day expiry. Cancellation does not delete accounts/profiles. Used/expired/replaced/cancelled landing has generic guidance and no usable form. No raw bearer link in admin feedback; submitted is not inbox delivered. |
| Request composition | Mentor summary; support type; one short message; Send | Active requester with complete profile; duplicate pending prevented; no chat. |
| Requester requests (Phase 4) | Mentor/support/status/time; Cancel while pending | Pending/accepted/declined/expired/cancelled; 7-day reminder and 14-day unanswered expiry. Accepted mentor contact card with current required email/optional phone; both accounts must be active. |
| Mentor requests (Phase 4) | Requester profile, support type, short message; Accept/Decline; optional mentor note | Private participant/admin access and restored request mail/timers. Accepted requester contact card with current required email/optional phone for the receiving mentor only; both accounts must be active; no public contact exposure. |
| Admin management | Implemented mentor review/onboarding, emailed invitation/activation administration, mentor taxonomies, identity-checked account assistance and audit history | Authorized administrator only. Hide requires a mentor-facing explanation; Show profile removes that restriction without creating consent. Opportunities/general moderation in Phase 5; reporting in Phase 6. |

```mermaid
flowchart TD
    Home --> Mentors[Public mentor list]
    Home --> Opportunities[Published opportunities]
    Mentors --> Detail[Mentor detail without contacts]
    Detail --> Account[Login / self-register with consent]
    Account --> Profile[Complete student or startup profile]
    Profile --> Compose[One mentorship request message]
    Compose --> Pending[Pending request]
    Pending --> Accept[Accept]
    Pending --> Decline[Decline]
    Pending --> Cancel[Requester cancels]
    Accept --> Contacts[Private counterpart email and optional phone]
    Contacts --> Active{Both accounts active?}
    Active -->|Yes| Current[Show current profile contact values]
    Active -->|No| Denied[Contact access denied]
```

On narrow screens, controls stack in reading order; filters remain labelled and operable by keyboard; important status/action text stays visible. Each destructive or terminal transition gives feedback and prevents duplicate submission. Accept/cancel races must be resolved atomically by backend policies, not by button visibility.

## Phase 2 profile interaction
One Save profile action preserves valid drafts. A completion notice lists missing required fields with links to their inputs. Empty taxonomy allows saving progress and explains that categories are being prepared. Private contact email is required; biography/phone/website follow the model optionality rules.

## Implemented mentor interaction (Phase 3)

The account page at `/account/mentor-profile` implements the grouped one-Save journey in `resources/views/account/mentor-profile.blade.php`. Required fields are full name, organization, job title, biography, active expertise/domain/support choices, contact email and availability; phone is optional. Available is the initial value. Privacy-terms acceptance for account creation and public-display consent are distinct. Public consent explains the professional fields that may be shown and that contact email/phone remain private. Admin-created data requires the mentor's explicit check/correction acknowledgement.

```mermaid
flowchart TD
    Self[Self-register and confirm email] --> Save[Complete profile and give public consent, then Save]
    Save --> Pending[Pending review, editable]
    Pending --> Approve[Administrator approves latest version]
    Pending --> Changes[Changes requested with explanation]
    Changes --> Save
    Pending --> Reject[Rejected, private updates allowed]
    Reject --> Reopen[Administrator explicitly reopens review]
    Reopen --> Save
    Invite[Emailed 14-day invitation] --> Recipient[New account setup or exact existing mentor login and acceptance]
    Recipient --> Finish[Check and complete profile, give consent, Save]
    Create[Administrator creates draft with name/email] --> Activate[Emailed 14-day activation, password and privacy acceptance]
    Activate --> Check[Mentor checks/corrects and acknowledges supplied data]
    Check --> Finish
    Finish --> Preapproved[Original administrator approval applies]
    Approve --> Gates{All current publication gates pass?}
    Preapproved --> Gates
    Gates --> Eligible[Eligible public projection for Phase 4]
```

Publication checks current active/verified mentor identity, approval, completeness, current versioned consent, absence of administrator hide and admin-created acknowledgement. It allowlists professional fields/active taxonomy ids and labels; contact/login email, phone, internal notes, review/hide explanations, audit fields and credentials remain private. External vetting is recorded, not performed in the platform. Approval, sending/consuming a credential and consent actions cannot silently supply another missing gate.

Validation focuses an accessible linked summary and retains non-secret input. A stale save shows Reload profile and explains that unsaved input was not merged. Independent consent withdrawal remains accessible even when an approved candidate is incomplete. Request changes and hiding show their mentor-facing explanations separately from private notes; hiding sends no separate email. Transport failure leaves saved state readable with recovery guidance, and `submitted` explicitly means mail-server acceptance, not inbox delivery. Original administrator authorization and the mentor who performs acceptance/completion remain separately attributed in audit history.

Automated evidence is recorded in `.planning/phases/03-mentor-onboarding-and-consent/03-10-SUMMARY.md` and `03-11-SUMMARY.md`: integrated server/race/local SMTP checks and all 41 browser criteria at 390/768/1280 pixels passed, with zero uncaught JavaScript errors. Private screenshots remain referenced in the browser summary. This does not claim Phase 3 external inbox proof, human UAT sign-off, a delivered public directory or production readiness.
