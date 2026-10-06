# Public and account wireframes

These describe future journeys; only home and honest preview destinations are implemented in Phase 1. Shared shell: TROPHY header, public navigation, account entry, skip link, constrained content, clear primary action, footer. English first; Serbian deferred.

| Screen | Main content and actions | States/access |
|---|---|---|
| Home | Short introduction; Find a mentor / Explore opportunities; popular mentors; popular opportunities | Clearly marked local samples; truthful production empty states. Production popularity definitions refined in Phases 4/5. |
| Mentor list | Search, expertise/domain/support filters, availability; result count; mentor cards; pagination | Approved consenting active mentors only; loading/error/no matches; preserve filter state. No contacts on cards. |
| Mentor detail | Name, organization/job title, biography, taxonomies, availability; Request mentorship | No contacts publicly. Anonymous sign-in entry; incomplete profile completion entry; unavailable mentor disables new requests. |
| Opportunity list | Category/date filters; title/category/summary/deadline cards; pagination | Published only; empty/no-match states. |
| Opportunity detail | Description, category, source, deadline; labelled external link | Safe links; archived/unpublished unavailable to public. Click metrics aggregate without individual visitor tracking. |
| Login | Email/password; password reset; registration link | Validation, rate limit, verification reminder; no account enumeration. |
| Register | Individual role selection student/startup/mentor; email/password; required consent | Email verification step; administrators cannot self-select. No shared startup account. |
| Student profile | Full name, institution, interest, biography, location, goals; Save | Draft/incomplete vs complete; request gate clearly explains missing fields. |
| Startup profile | Representative name/role/location; startup name/description/domain/stage/year/team/site/support needed; Save | Individual account; validated completeness; no organization member management. |
| Mentor self-onboarding | Personal/professional details, expertise/domains/support, private contact, availability, public consent; Submit for approval | Draft → pending → approved/rejected; external vetting recorded by admin. Approval alone does not publish without consent. |
| Mentor invitation | Fixed email and personal note; set password; complete mentor profile; public consent | Signed/token expiry at 14 days; accepted/expired/cancelled screens; preselected auto-approval path. |
| Admin-added mentor activation | Fixed account email; password setup; profile review; public consent | 14-day activation; hidden until consent and activation requirements satisfied. |
| Request composition | Mentor summary; support type; one short message; Send | Verified requester with complete profile; duplicate pending prevented; no chat. |
| Requester requests | Mentor/support/status/time; Cancel while pending | Pending/accepted/declined/expired/cancelled; accepted contact exchange; clear terminal states. |
| Mentor requests | Requester profile, support type, short message; Accept/Decline; optional mentor note | Private participant/admin access; 7-day reminder and 14-day expiry. Accepted contacts exchanged by email; no public contact exposure. |
| Admin management | Mentor approval/onboarding, opportunities, taxonomies, users, audit history | Authorized administrator only. Reporting in Phase 6. |

```mermaid
flowchart TD
    Home --> Mentors[Public mentor list]
    Home --> Opportunities[Published opportunities]
    Mentors --> Detail[Mentor detail without contacts]
    Detail --> Account[Login / register / verify email]
    Account --> Profile[Complete student or startup profile]
    Profile --> Compose[One mentorship request message]
    Compose --> Pending[Pending request]
    Pending --> Accept[Accept]
    Pending --> Decline[Decline]
    Pending --> Cancel[Requester cancels]
    Pending --> Expire[14-day expiry]
    Accept --> Contacts[Email contact exchange]
```

On narrow screens, controls stack in reading order; filters remain labelled and operable by keyboard; important status/action text stays visible. Each destructive or terminal transition gives feedback and prevents duplicate submission. Accept/cancel/expiry races must be resolved atomically by backend policies, not by button visibility.
