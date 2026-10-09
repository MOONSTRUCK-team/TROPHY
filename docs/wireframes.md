# Public and account wireframes

Active communication scope: `communication-scope.md` (user override 2026-10-09). These describe future journeys; only home and honest preview destinations are implemented in Phase 1. Shared shell: TROPHY header, public navigation, account entry, skip link, constrained content, clear primary action, footer. English first; Serbian deferred.

| Screen | Main content and actions | States/access |
|---|---|---|
| Home | Short introduction; Find a mentor / Explore opportunities; popular mentors; popular opportunities | Clearly marked local samples; truthful production empty states. Production popularity definitions refined in Phases 4/5. |
| Mentor list | Search, expertise/domain/support filters, availability; result count; mentor cards; pagination | Approved consenting active mentors only; loading/error/no matches; preserve filter state. No contacts on cards. |
| Mentor detail | Name, organization/job title, biography, taxonomies, availability; Request mentorship | No contacts publicly. Anonymous sign-in entry; incomplete profile completion entry; unavailable mentor disables new requests. |
| Opportunity list | Category/date filters; title/category/summary/deadline cards; pagination | Published only; empty/no-match states. |
| Opportunity detail | Description, category, source, deadline; labelled external link | Safe links; archived/unpublished unavailable to public. Click metrics aggregate without individual visitor tracking. |
| Login | Email/password; Contact administrator for password recovery; registration link | Validation, rate limit, admin-assisted recovery guidance; no account enumeration. |
| Register | Individual role selection student/startup/mentor; email/password; required consent | No emailed verification step; consent and unique email retained; administrators cannot self-select. No shared startup account. |
| Student profile | Full name, institution, interest, biography, location, goals; required private contact email and optional phone; Save | Draft/incomplete vs complete; request gate clearly explains missing fields. |
| Startup profile | Representative name/role/location; startup name/description/domain/stage/year/team/site/support needed; required private contact email and optional phone; Save | Individual account; validated completeness; no organization member management. |
| Mentor self-onboarding | Personal/professional details, expertise/domains/support, required private contact email/optional phone, availability, public consent; Submit for approval | Draft → pending → approved/rejected; external vetting recorded by admin. Approval alone does not publish without consent. |
| Mentor invitation | Fixed email and personal note; set password; complete mentor profile; public consent | Admin copies/shares fixed-email single-use link manually; token expiry at 14 days; accepted/expired/cancelled screens; preselected auto-approval path. |
| Admin-added mentor activation | Fixed account email; password setup; profile review; public consent | Admin copies/shares single-use 14-day activation link manually; hidden until consent and activation requirements satisfied. |
| Request composition | Mentor summary; support type; one short message; Send | Active requester with complete profile; duplicate pending prevented; no chat. |
| Requester requests | Mentor/support/status/time; Cancel while pending | Pending/accepted/declined/cancelled; accepted mentor contact card with current required email/optional phone; no automatic expiry; both accounts must be active. |
| Mentor requests | Requester profile, support type, short message; Accept/Decline; optional mentor note | Private participant/admin request access; no reminder or automatic request expiry. Accepted requester contact card with current required email/optional phone for the receiving mentor only; both accounts must be active; no public contact exposure. |
| Admin management | Mentor approval/onboarding, manual invitation/activation link handoff, opportunities, taxonomies, users, identity-checked password recovery, audit history | Authorized administrator only. Reporting in Phase 6. |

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
