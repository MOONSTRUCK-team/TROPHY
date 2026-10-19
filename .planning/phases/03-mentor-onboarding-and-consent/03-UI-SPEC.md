---
phase: "03"
slug: mentor-onboarding-and-consent
status: approved
reviewed_at: "2026-10-19T13:42:43Z"
shadcn_initialized: false
preset: none
created: "2026-10-19"
---

# Phase 03 — UI Design Contract

Canonical visual and interaction requirements for MENT-01–11 and MAIL-01/02. This contract preserves the established interface and all 16 locked decisions; it does not certify implementation or accessibility conformance. Independent checker passed all seven dimensions. The user confirmed the proposed element types and recorded state behaviors; all 41 applicable probe items are explicitly resolved in 03-UI-COVERAGE.json.

## Sources and Scope

Authoritative inputs: `03-CONTEXT.md` D-01–D-16; `03-RESEARCH.md` including its resolved open questions; `03-PATTERNS.md`; `03-01-PLAN.md` through `03-12-PLAN.md`; ROADMAP/REQUIREMENTS; `docs/ui-direction.md`; and Phase 02's approved UI-SPEC. Source inspection included the current mentor/requester forms, form-feedback/layout/navigation components, verification/mail views, public/admin CSS, AccountAssistance and AdminPanelProvider.

All existing discussion answers remain authoritative. Exact copy and native-control arrangement below are implementation defaults within those answers. The grouped page is the user's D-03 selection. Older wireframes' separate Submit, manual mentor-link handoff and no-email wording are superseded. Deliver private onboarding/review/publication readiness here; public directory/search/profile pages and request workflows remain Phase 4. General moderation/reporting and production sender/privacy/support approval stay in their owning phases.

## Design System

| Property | Value |
|---|---|
| Tool | none — inherited manual Blade/Livewire interface and existing Filament administration |
| Preset | not applicable |
| Component library | Existing installed Filament 5 for administration; native labelled HTML form controls and current Blade components for account/credential pages |
| Icon library | Existing Filament icon assets only where already available; account actions use text labels and require no new icon package |
| Font | Existing system sans-serif stack from `resources/css/app.css`; no remote font |
| Existing shell | `x-layout`, `x-form-feedback`, Livewire public navigation, `.account-panel`, `.account-form`, `.completion-notice`, `.form-status`, `.form-errors`, `.field-error`, `.button` |
| Admin shell | Existing Filament Page, `x-filament-panels::page`, `x-filament::button` and installed admin theme; follow AccountAssistance's form/feedback structure |

Detection: repository `package.json` and Composer dependencies establish Laravel/Blade/Livewire with Vite as the asset bundler, not a React/Next frontend. No `components.json` or project skill directories were found. The shadcn initialization/registry gate is therefore not applicable. Preserve the Phase 02 Tool: none contract; do not install or introduce a component library. Package component inventory is omitted under that template rule; the source-backed reuse references above are not a package export allowlist.

## Spacing Scale

| Token | Value | Usage |
|---|---|---|
| xs | 4px | Compact inline/icon separation |
| sm | 8px | Label/control spacing, checkbox gaps |
| md | 16px | Paragraphs, feedback padding, related controls |
| lg | 24px | Form margins, mobile panel padding, section breaks |
| xl | 32px | Desktop panel padding, major grouped-field separation |
| 2xl | 48px | Account panel top margin |
| 3xl | 64px | Account panel bottom margin |

Source: Phase 02 contract and the final account CSS overrides. Minimum control height is 44px, including the clickable label area of checkbox choices; this is an accessibility size, not a new spacing token. Keep the existing shared header/footer geometry and public shell gutters. New phase-specific spacing uses the scale above.

## Typography

| Role | Size | Weight | Line height |
|---|---|---|---|
| Label / field error | 14px | 600 for labels; 400 for errors/help | 1.5 |
| Body / status explanation | 16px | 400 | 1.6 |
| Section heading | 24px | 600 | 1.2 |
| Page heading | 32px | 600 | 1.2 |

Exactly four account-content sizes and two weights, inherited from Phase 02. Preserve existing brand wordmark, public hero and installed Filament styling. New custom admin form content follows these roles rather than restyling the Filament shell. Use weight 600 for short status labels; no all-caps paragraphs or additional display scale.

## Color

| Role | Value | Usage |
|---|---|---|
| Dominant (60%) | #FFFFFF | Page and form background |
| Secondary (30%) | #FAF9FB | Status/completion panels and grouped supporting surfaces |
| Accent (10%) | #C3317D | Primary form/action buttons and existing active-choice treatment |
| Destructive / error emphasis | #A52667 | Existing error text/border and explicitly labelled terminal-action confirmation |
| Text / supporting text / borders | #2F3742 / #59616C / #E5E4E8 | Body text, help text, separators |

Accent reserved for primary Save/invitation/activation actions, the currently selected principal admin action, inherited active navigation/choice borders, and focus indication via the existing darker #A52667 variant. Existing text links retain #A52667. Secondary actions use neutral surfaces with text labels. Status is always written in words; color never distinguishes approval, hiding, consent or transport by itself. Retain existing error/status surfaces and Filament theme semantics; introduce no new phase palette. The 60/30/10 values describe visual balance, not additional status colors.

## Layout and Interaction Contract

### Mentor profile and consent

Use the existing 700px maximum-width account panel inside the 1180px shell. Reading order: page title, feedback, review/public-display/completeness status, verification guidance, grouped form, Save profile, independent consent control. Use one vertical page with these groups and visible section headings (D-03):

| Group | Fields and behavior |
|---|---|
| Professional details | Full name, Organization, Job title, Biography; all required for completeness |
| Expertise and support | Expertise areas, Industry/domain, Support offered; each permits multiple active choices and requires at least one for completeness. Use labelled native checkbox groups with fieldset/legend and stable ordered choices; reuse IndustryDomain data. |
| Contact details and availability | Contact email (private, initially login email), Phone (optional, private), Availability. Availability is public professional information despite its position beside contact controls; default Available, with Limited and Not accepting requests. Login email is not changed here. |
| Public-display consent | Explicit initially unchecked consent, its scope/help, and applicable administrator-created profile acknowledgement; no consent inferred from approval, a password or activation |

Keep labels visible. Explain required-for-completeness versus optional Phone without browser-required rules preventing a valid initial partial Save. Retain valid non-secret input after errors and use the server's field limits with matching maxlength/help. Missing fields are a semantic list of links to the input or focusable fieldset. Empty catalogs show the documented guidance and permit progress saving; one or many choices retain the same layout. Do not invent production taxonomy labels. Previously selected inactive choices remain identifiable as unavailable, cannot be newly chosen, and receive explicit validation guidance where they prevent completeness; never silently replace a saved choice.

One primary **Save profile** action persists a valid initial draft. A complete, verified, consenting eligible self-registration/reopened/changes-requested save enters review automatically (D-02). Pending edits stay Pending and describe the latest saved data; approved valid complete edits retain approval and take effect without another review (D-08/D-13). Rejected saves do not submit; administrator hiding is independent. Approved incomplete edits return named errors and retain the existing saved complete profile, name and taxonomy values (D-16). Make clear which edits were not saved; do not replace the valid saved profile with the failed candidate.

Consent withdrawal is a separate, clearly labelled minimal form/action, outside the profile form's required-field validation. Apply immediately with inline feedback and no confirmation obstacle, even if unsaved edits are incomplete. Giving consent again is explicit; apply to the current persisted profile with its current version and all other eligibility gates. Neither operation clears administrator hiding. Do not combine privacy-terms acceptance with public-display consent. An administrator-created mentor additionally acknowledges checking/correcting the supplied profile; that acknowledgement is separate from consent and publication still requires completeness (D-11).

### Review and minimum taxonomy administration

Keep existing Filament navigation and add the planned Mentor reviews, Mentor invitations, Create mentor and minimum Mentor taxonomies entries. Each page has one heading, short purpose guidance, feedback, then its form/list. Do not build a new dashboard or evaluation system.

Review list shows name, organization, review status, last update and a labelled Review profile action. Review detail renders every reviewed field and taxonomy membership together with the captured version/updated time, completeness, independent consent/hide status and decision history with administrator/time. Private contacts are labelled private and appear only within this authorized view. Distinguish “Message to mentor” from “Internal note (administrators only).” Require a message for Request changes and Hide profile; do not make an explanation mandatory for Reject when no such requirement was selected (D-05–D-08/D-15).

Expose Approve, Request changes and Reject only in eligible review states; approve cannot proceed with incomplete current data. Reject uses an explicit confirmation identifying the mentor and explaining the reopen requirement. Reopen review is available for rejected profiles and only permits a later eligible mentor Save; it neither approves nor publishes. Hide profile requires its mentor-facing explanation and explicit named confirmation; Show profile removes only the hide overlay and must describe any remaining publication blockers. Hiding has no dedicated email. Stale/competing decisions show the documented conflict and Reload profile action; require re-reading the refreshed snapshot before a new decision. Never silently apply a decision to changed content.

Minimum taxonomy administration supplies add/rename/activate/deactivate for the planned expertise/support catalogs and reuses IndustryDomain. Display label and Active/Inactive state. Deactivation explains that the choice stops being offered for new selection; do not delete relationships or add general moderation. Forms use explicit Save category / Activate category / Deactivate category labels, inline field errors and the same admin loading/feedback rules.

### Invitation, administrator creation and activation

Administrator invitation form: Full name, fixed Email, Internal note (optional), **Send invitation**. Administrator creation: Full name and fixed Email are sufficient; additional valid profile fields are optional and grouped consistently, followed by **Create mentor and send activation**. Administrators cannot supply a mentor password or consent. Creation stays Invited/private until the mentor acts (D-11).

Invitation/activation lists distinguish purpose, recipient, lifecycle, expiry and email transport in separate labelled fields/columns. Lifecycle labels: Awaiting acceptance / Awaiting activation, Accepted / Activated, Expired, Cancelled as appropriate. Email labels: Queued, Submitted to mail server, Failed, Cancelled (obsolete). Display expiry with a readable date/time and timezone and explain the single-use 14-day lifetime. A send failure preserves the credential/domain state and all saved progress.

Duplicate open issuance points the administrator to the existing record and its explicit resend/regenerate action. An existing mentor identity is reused via sign-in; wrong-role or inactive/suspended identity gets an admin-only explanation, without conversion or reactivation. A rejected profile requires **Reopen review** before inviting (D-07/D-09/D-12). Admin-created duplicate email is refused and points to the existing account/invitation path rather than creating a second identity.

**Resend invitation / Regenerate activation link** explicitly warns that every previous link stops working and the new link is valid for 14 days. Require an explicit named confirmation; keep cancellation distinct. **Cancel invitation / Cancel activation** identifies recipient and prevents unused-link redemption, without implying deletion of an existing account. Accepted/activated records remain history; present no action that resets a completed mentor's password.

Valid recipient landing uses the existing account shell, a fixed non-editable email, purpose guidance and expiry. New invite: password/confirmation, distinct privacy-terms acceptance and **Create mentor account**; profile completion and public consent may follow after login (D-10). Existing mentor: **Log in to accept invitation**, then **Accept invitation** for the exact-email account; no password setup/reset controls. Wrong signed-in identity gets sign-out/sign-in guidance. Admin-created activation: password/confirmation, distinct privacy acceptance and **Activate mentor account**, followed by the grouped profile to check/complete data and consent. Consuming the link alone does not publish. A return after successful consumption offers Log in; expired/cancelled/used/invalid links use generic unavailable-link guidance without disclosing another account's state. Save progress remains available after interrupted onboarding.

### Email and durable private status

Use existing plain, readable email templates, TROPHY identity, a short event description and the private destination link. Invitation/activation mail includes its purpose, fixed recipient, single-use 14-day expiry and instruction to use the newest message. Review outcome mail carries the decision; Request changes includes the exact escaped mentor-facing explanation and Save profile guidance. Pending-review administrator mail directs the administrator to the private review page, where the latest content must be inspected. Internal notes/private contact fields are excluded from mail bodies and public content. No new inbox/notification-center UI is required: persisted account/admin status supplies the private platform notification.

Mail failure never erases a saved decision/profile. Show owned attempt status where relevant; terminal invitation/activation failure offers the explicit fresh-link resend action. Submitted always means accepted by the mail server, never delivered/read. Hide explanation is account-only. No transport secrets, raw credential URLs or provider diagnostics appear in public feedback; credential-bearing links occur only in their intended email flow. Test mail uses existing local capture; production delivery readiness is outside this contract.

## Copywriting Contract

Use English and the following copy; interpolate only escaped values. State badges/labels and explanatory text remain separate so multiple blockers can coexist.

| Element | Copy |
|---|---|
| Primary profile CTA | Save profile |
| Automatic review guidance | Saving a complete profile with confirmed email and public-display consent sends it for review automatically. |
| Empty/incomplete profile heading | Your profile is incomplete. |
| Empty/incomplete profile body | Add the following to complete your profile. You can save your progress now. |
| Empty catalog | Categories are being prepared. You can save your progress now. |
| Complete profile | Your profile is complete. |
| Initial/private draft | Draft — your profile is private. |
| Saved draft | Your progress is saved. Your profile remains private. |
| Verification blocker | Confirm your email before your profile can enter review. You can save your progress now. |
| Pending | Pending review — your profile is private. You can keep editing; administrators review your latest saved profile. |
| Changes requested | Changes requested. Read the administrator's message, update your profile and select Save profile to return it for review when complete. |
| Rejected | Your profile was rejected. An administrator must reopen review before you can submit it again. You can still save private updates. |
| Reopened | Review reopened. Complete your profile, confirm your email and give public-display consent, then select Save profile. |
| Approved readiness | Approved. Public display is enabled when your profile is complete, your account is active and no administrator restriction applies. |
| Approved update | Your profile is saved. Your approval remains valid. |
| Admin-hidden | An administrator has hidden your profile. Reason: {mentor-facing explanation}. Saving or changing consent will not remove this restriction. |
| Public-display consent label | I agree to public display of my mentor profile. |
| Consent scope | Your name, organization, job title, biography, expertise, industry/domain, support offered and availability may be displayed publicly. Your contact email and phone remain private. You can withdraw this consent at any time. |
| Contact help | Your contact email and phone stay private. After a mentorship request is accepted, they are shared with that participant while both accounts are active. Your login email stays unchanged. |
| Availability help | Not accepting requests prevents new mentorship requests; it does not withdraw public-display consent. |
| Mentor data acknowledgement | I have checked and corrected the profile information supplied for me. |
| Consent actions | Withdraw public-display consent / Give public-display consent |
| Withdrawal success | Public-display consent withdrawn. Your profile is no longer eligible for public display. |
| Consent restoration | Public-display consent recorded. Any remaining approval, completeness or administrator restriction still applies. |
| Approved incomplete edit | Your changes were not saved. Complete the following fields to update an approved profile. Your previously saved profile is unchanged. You can still withdraw public-display consent below. |
| Form validation | Please correct the following fields. |
| Save/load failure | We could not save or load this page. Please try again. Your previously saved profile is unchanged. |
| Stale profile save | Your profile changed since this page opened. Reload your profile before saving again. Your changes were not saved. |
| Stale review | This profile changed after you opened it. Reload the profile and review the latest information before deciding. |
| Review empty heading/body | No profiles await review. / New submissions will appear here when they are ready for review. |
| Invitation empty heading/body | No invitations yet. / Send an invitation to invite a mentor. |
| Activation empty heading/body | No activations yet. / Create a mentor with a name and email to send an activation link. |
| Admin taxonomy empty | No categories yet. Add a category to make it available for profile completion. |
| Review message labels | Message to mentor / Internal note (administrators only) |
| Review confirmation | Reject profile for {name}? The mentor cannot resubmit until an administrator reopens review. / Confirm rejection |
| Hide confirmation | Hide profile for {name}? The mentor will see your explanation. Public display stays blocked until an administrator removes this restriction. / Confirm hide |
| Show/reopen actions | Show profile / Reopen review |
| Invitation/creation CTAs | Send invitation / Create mentor and send activation |
| Existing open credential | An open invitation or activation already exists for this recipient. Open its record to resend or regenerate the link. |
| Rejected invitation blocker | Reopen this mentor's review before sending an invitation. |
| Existing identity blocker | This email already belongs to an account. Open that account to use the available mentor invitation or assistance options. |
| New recipient CTA/help | Create mentor account / Set your password now. You can save your profile and finish it later. Your profile stays private until all publication requirements are met. |
| Existing mentor CTA/help | Log in to accept invitation / Use the mentor account with this invitation's email. Your password stays unchanged. |
| Existing acceptance CTA | Accept invitation |
| Activation CTA/help | Activate mentor account / Set your password, then check and complete your profile and choose whether to give public-display consent. |
| Unavailable link heading/body | This link is unavailable. / It may have expired, been replaced, been cancelled or already been used. If you have completed setup, log in. Otherwise, contact the administrator for a new link. |
| Regeneration confirmation | Send a new link to {email}? All previous links stop working. The new link works once within 14 days. / Send new link |
| Cancellation confirmation | Cancel the unused link for {email}? It will no longer work. Existing accounts and saved profiles are not deleted. / Confirm cancellation |
| Mail queued | Email queued for sending. |
| Mail submitted | Email submitted to the mail server. This does not confirm inbox delivery. |
| Mail failed | We could not queue or submit this email. Saved progress and decisions remain available. Use the available resend action or contact the administrator. |
| Mail obsolete | This email is obsolete and was not sent. Use the current status or newest link. |
| Admin list load failure | We could not load this list. Try again. |

No account/profile deletion is introduced. Rejection, hiding, cancellation and credential replacement use the explicit confirmations above. Request changes requires its explanation and explicitly named action. Consent withdrawal remains immediate and reversible without an added confirmation step.

## Accessibility, Responsive and Feedback Rules

Preserve the skip link, semantic main landmark, one h1, grouped h2/legends, labelled navigation, visible keyboard focus and Escape-to-close mobile navigation with focus returned to the menu control. The existing mobile navigation breakpoint is 800px; account padding becomes 24px below 620px. Forms remain vertical at 390/768/1280px. Buttons/action groups wrap and labels/messages use normal wrapping plus overflow-wrap for emails/URLs; no fixed-height clipping or ellipsis for explanations, consent or action text.

Associate field errors with inputs using aria-invalid/aria-describedby; the summary is role=alert, focusable and linked to invalid fields. On failed submission move focus to that summary; on successful action announce role=status without stealing focus. Missing-field links focus the named input/group. Preserve unsaved non-secret fields on ordinary validation errors; on a stale-version conflict retain them for reference without silently merging and offer explicit reload. Never retain password fields or raw credentials after a failed credential submission. Invalid-link views omit the unusable form.

Native browser navigation/submission supplies page loading feedback. Livewire actions disable the relevant pending action, expose aria-busy/status and display a verb-specific label (Saving profile…, Recording decision…, Sending invitation…, Activating account…, Withdrawing consent…). Avoid disabling unrelated consent withdrawal because profile data is invalid. Prevent double submission while pending; on failure re-enable the action and show recovery guidance. Lists keep their heading and show Loading profiles… / Loading invitations… during a fetch; never flash the empty state while loading. Menu loading keeps its toggle/expanded state coherent and recoverable if the update fails.

Admin lists show full named actions. At narrow widths, stack the same labelled record fields or confine a wide table to its own labelled scroll region; never require horizontal scrolling of the whole document. A zero count uses the documented empty copy, one record renders one item, and many use the same ordered layout with installed/native pagination when needed. Do not truncate biography, required explanations, recipient email or review data; long lists/taxonomy groups grow vertically. No photographs/uploads/media surface, real-time feed, animation requirement or offline save promise is introduced. Standard failed-request feedback handles connectivity loss; do not show success before committed state is confirmed.

## UI Considerations

User confirmation: option 1 on 2026-10-19 accepts the proposed forms, lists, navigation, controls and static text, with the recorded state behaviors. The compiled probe resolves 41/41 applicable items explicitly, with no dismissals or unclassified items. Evidence remains future implementation verification. Full per-element report: `03-UI-COVERAGE.json`.

- **empty — resolved; verification: explicit:** Unfilled forms show honest defaults with no consent; empty taxonomy and admin lists show named guidance and the available next action; unavailable credentials render no usable form.
- **loading — resolved; verification: explicit:** Native navigation shows browser loading; Livewire actions expose scoped busy state and verb-specific pending labels, prevent duplicate submission, and never show empty-list or success feedback before committed results.
- **error — resolved; verification: explicit:** Failed actions show accessible summary/field errors and recovery guidance, retain non-secret input, require explicit reload after stale versions, and never let profile validation block independent consent withdrawal.
- **populated — resolved; verification: explicit:** Taxonomy and admin lists render actual ordered labelled records, complete review snapshots, named actions, and separate credential lifecycle and mail transport status.
- **partial — resolved; verification: explicit:** Valid partial drafts persist with named missing-field links; administrator-created profiles require mentor checking; incomplete approved candidates persist no changes and identify unsaved fields.
- **overflow — resolved; verification: explicit:** Content wraps or grows vertically; any wide admin table scrolls within its labelled region; navigation remains usable and the document has no horizontal overflow at 390, 768 and 1280 pixels.
- **zero-one-many — resolved; verification: explicit:** Zero records show the named empty or complete state, one renders one semantic item, and many render stable ordered items with pagination when needed, without blank bullets or fabricated counts.
- **long-text — resolved; verification: explicit:** Server field limits are enforced; textareas grow vertically, emails and URLs wrap, and consent, explanations and action labels remain readable without clipping; secret inputs are never repopulated.

## Registry Safety

| Registry / source | Blocks used | Safety gate |
|---|---|---|
| shadcn / third-party component registries | none | Not applicable — no shadcn initialization or fetched blocks; existing Tool: none contract retained, source inspected 2026-10-19. |
| Existing project/Composer components | Existing Blade account shell and installed Filament administration | Existing repository dependencies only; no new package or registry addition authorized by this contract. |

## Checker Sign-Off

- [x] Dimension 1 Copywriting: PASS
- [x] Dimension 2 Visuals: PASS
- [x] Dimension 3 Color: PASS
- [x] Dimension 4 Typography: PASS
- [x] Dimension 5 Spacing: PASS
- [x] Dimension 6 Registry Safety: PASS
- [x] Dimension 7 Inventory Provenance: PASS (Tool: none; package inventory omitted)

**Approval:** seven-dimension review passed; user-confirmed UI-state probe complete (41/41 explicit). Responsive/browser/assistive interaction and server privacy verification remain implementation acceptance work, including Plan 03-11 and end-of-phase UAT. No visual or accessibility verification is claimed by authoring this file.
