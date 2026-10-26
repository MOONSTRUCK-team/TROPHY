# Public and account wireframes

Active communication scope: `communication-scope.md` (2026-10-12 restoration supersedes the earlier email/timer deferral). Accounts/email, mentor onboarding and requests are implemented through Phase 4; opportunities, moderation, Categories, request oversight and Activity history are implemented in Phase 5. Reports/export and production sender/domain/DNS/EU-processing evidence remain Phase 6. Shared shell: TROPHY header, public navigation, account entry, skip link, constrained content, clear primary action, footer. English first; Serbian deferred.

| Screen | Main content and actions | States/access |
|---|---|---|
| Home | Short introduction; Find a mentor / Explore opportunities; local sample mentors/opportunities or production Upcoming opportunities | Clearly marked fictional local/testing samples; production opportunities project the three soonest current published records with truthful empty states. No measured popularity claim. |
| Mentor list | Explicit Search; keyword and multiselect expertise/domain/support; result count; simple mentor cards and stable pagination | Current public eligibility only; Search requires every selected category within and across groups. Clear/reapply and empty/no-match states. No contacts on cards. |
| Mentor detail | Name, organization/job title, biography, taxonomies, availability; Request mentorship | No contacts publicly. Anonymous sign-in entry; incomplete profile completion entry; unavailable mentor disables new requests. |
| Opportunity list | Explicit Search with shared category dropdown, inclusive from/to dates and Include past; whole-card title/category/summary/source/event-date-or-deadline links; count and pagination | Guest access; default upcoming by Belgrade local day, date/id ascending; included past follows upcoming in reverse date order. Draft choices leave results unchanged; Search resets page; clear/no-match states retain recovery. |
| Opportunity detail | Full escaped description, category, source, Belgrade event date/deadline and labelled external website link | Past published details remain accessible directly; drafts/archives are 404. HTTP(S) destination opens with noopener/noreferrer. No private notes/reasons or individual click tracking. |
| Login | Email/password; emailed password recovery; administrator fallback help; registration link | Validation, rate limit, uniform recovery guidance; no account enumeration. |
| Register | Individual role selection student/startup/mentor; email/password; required privacy consent | Queued email confirmation and resend; editing before verification, confirmed email required for mentor review submission. Unique fixed-role account; administrators cannot self-select. No shared startup account. |
| Student profile | Full name, institution, interest, biography, location, goals; required private contact email and optional phone; Save | Draft/incomplete vs complete; request gate clearly explains missing fields. |
| Startup profile | Representative name/role/location; startup name/description/domain/stage/year/team/site/support needed; required private contact email and optional phone; Save | Individual account; validated completeness; no organization member management. |
| Mentor self-onboarding | One grouped page: professional details, expertise/support, private contacts, availability and public consent; **Save profile** | Valid drafts before email confirmation. Complete, verified, consenting and unhidden eligible Save enters review automatically. Pending edits remain pending; Request changes shows explanation and returns through eligible Save. Rejected profiles need explicit administrator Reopen review. |
| Mentor invitation | Fixed email and purpose/expiry; new recipient sets password/accepts privacy terms; existing mentor logs in then Accept invitation; complete profile and choose public consent | Emailed, single-use, generation-bound 14-day credential. New recipient can finish later after login; existing account/password preserved. Preselected approval applies on eligible Save using original administrator; rejection must be reopened first. Acceptance alone does not publish. |
| Admin-added mentor activation | Administrator starts with name/email, optionally more data; recipient sets password/accepts privacy terms, checks/corrects supplied profile, acknowledges it and gives public consent | Emailed, single-use 14-day credential. Invited account/private draft until activation; activation alone does not publish. Mentor completion/acknowledgement/consent and eligible Save apply original administrator approval. |
| Mentor publication/consent | Independent Withdraw public-display consent / Give public-display consent; separate account, approval, consent, hide and availability guidance | Withdrawal works despite invalid unsaved form data. Approved valid edits publish immediately when eligible; incomplete approved edits retain the prior complete version. Consent restoration never overrides administrator hiding. Not accepting requests affects Phase 4 new requests separately. |
| Mentor review | Separate full page with preserved list/filter/page return; latest saved profile and reviewed version; Approve / Request changes / Reject; Message to mentor separate from Internal note | Active administrators only. Changes require a mentor-facing explanation. Stale decision requires reload. Rejection requires explicit confirmation; Reopen review is an administrator action. Outcome email and durable account status remain separate. |
| Mentor credential administration | Send invitation / Create mentor and send activation; lifecycle beside queued/submitted/failed/cancelled transport; confirmed Send new link / Cancel unused link | Replacement invalidates old generations and restarts 14-day expiry. Cancellation does not delete accounts/profiles. Used/expired/replaced/cancelled landing has generic guidance and no usable form. No raw bearer link in admin feedback; submitted is not inbox delivered. |
| Request composition | Native modal on mentor profile: identity, support type, one message up to 2000 characters, Send request | Active verified complete requester only; duplicate pending prevented. Success remains in modal with My requests and Close; no automatic navigation or chat. |
| Requester requests | Mentor/support/status/time; Cancel while pending | Pending/accepted/declined/expired/cancelled; 7-day reminder and 14-day unanswered expiry. Accepted mentor contact card with current required email/optional phone; both accounts must be active. |
| Mentor incoming requests | Native modal over incoming list: private requester profile, support, original message, Accept/Decline and optional decline explanation | Private participant/admin access and restored request mail/timers. Accepted requester contact card with current required email/optional phone for the receiving mentor only; both accounts must be active; no public contact exposure. |
| Admin management | Distinct Mentors, Users, Opportunities, Mentorship requests, Categories and Activity history; identity-checked Account assistance | Fresh active administrator/current credential version required on render and actions. Review/invitation/create remain within Mentors. Reports/export remain Phase 6. |
| Admin Opportunities | Required plain-text content fields, category, Belgrade datetime and safe URL; Save draft; distinct Publish confirmation; published Save; title/status Search | Private draft until confirmed immediate Publish; first publication time retained. Reason-bearing Archive from draft/published; separate confirmed restore to recorded origin. Archived-only permanent deletion requires new internal reason and exact current title; retained history remains visible. Stale content offers Reload. |
| Admin Users | All-role name/login-email Search, role/status dropdowns, honest current completeness; separate Deactivate/Restore confirmation | Reasons are private and required for deactivation. Other sessions end immediately; restoration needs fresh login and preserves mentor gates/profiles/requests. No self-deactivation or last-operator removal. Login does not reveal disabled-account existence; account middleware gives generic support guidance. |
| Admin Mentorship requests | Status/participant Search; full `/admin/mentorship-request-detail/{request}` page with original message, stored decisions/facts and timeline; context-preserving Back link | Dedicated read-only view across all five states, including overdue pending. No expiry-on-read, participant actions, contacts or mail controls. Missing facts labelled honestly. |
| Admin Categories | Existing `/admin/mentor-taxonomies` page with expertise, industry/domain and support sections; add/rename/activate/deactivate and independent pages | Retirement retains saved relationships and historical labels while stopping new selection/completeness/filter eligibility. Fixed opportunity categories have no competing taxonomy editor. |
| Admin Activity history | Actor/action/target search, action and inclusive-date filters; exact Belgrade times/offset; selected event details | Private required reason, optional note and mentor-facing explanation have separate labels. Deleted targets use retained title/facts. Read-only, no event editing/deletion. |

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

Automated evidence is recorded in `.planning/phases/03-mentor-onboarding-and-consent/03-10-SUMMARY.md` and `03-11-SUMMARY.md`: integrated server/race/local SMTP checks and all 41 browser criteria at 390/768/1280 pixels passed, with zero uncaught JavaScript errors. Private screenshots remain referenced in the browser summary. This does not claim Phase 3 external inbox proof, human UAT sign-off, Phase 4 evidence or production readiness.

## Implemented discovery and request interaction (Phase 4)

`/admin/mentor-reviews` is the Mentors workspace, initially Waiting for review. All mentors filters approval, public-display consent, administrator restriction, joining path, invitation/activation lifecycle and latest mentor mail independently. Invitations, Create mentor and Categories share workspace navigation. A Review profile link opens `/admin/mentor-review/{profile}` as a full page; Back to mentors preserves only validated list/filter/page context.

`/mentors` uses the homepage card language. Draft search/category changes leave results unchanged until Search; expertise requires every selected value. Empty choices and no matches explain recovery. `/mentors/{mentor}` shows only allowlisted professional fields and public categories. Guests retain the selected mentor through login/registration, profile completion and email confirmation; current eligibility is rechecked on return. A not-accepting mentor remains visible with no submission button.

The requester native dialog focuses support selection, contains forward/backward Tab, closes with Escape and returns focus to its trigger. Persisted submission confirms inside the dialog, with My requests and Close. `/mentorship-requests` holds all owner statuses and private details; only pending can be cancelled. `/mentorship-requests/incoming` opens the selected review in a native dialog with optional platform-only decline explanation. Decisions keep list page context, and closing returns to the originating row or heading fallback. Accepted cards show current counterpart profile contact values while both accounts remain active. Expired details explain the outcome and retain Explore mentors.

The guarded browser journey passed admin/discovery/request/acceptance/decline/expiry flows at 1280px and 390px, forward/backward Tab containment, Escape return, no horizontal overflow and no console/page errors. User reviewed the opened admin/request screenshots and replied `pass` on 2026-10-21. This is practical usability feedback; it does not certify full accessibility conformance, external mail receipt, contact permanence or a guaranteed mentor response.

## Implemented opportunity and administration interaction (Phase 5)

The guarded `tests/Browser/run-phase-five-acceptance.cjs --full` journey exercises the public and administrative rows above at 390, 768 and 1280 CSS pixels. It checks whole-card keyboard navigation, dropdown arrow/Escape focus return, confirmation focus/cancellation, required destructive reasons and independent exact-title deletion. Shared pagination shows numbered links at tablet/desktop and the page summary with Previous/Next on compact mobile layouts. Each width checks document overflow and browser errors.

Independent real database cookie sessions prove moderation revocation/fresh restoration. Owned stale/inactive operator fixtures prove denial before private admin views; request row/mail snapshots prove read-only inspection at overdue deadlines. Private screenshots are execution evidence in `05-08-SUMMARY.md`. Automated layout and focus checks do not replace human visual/UX judgment or certify WCAG conformance.
