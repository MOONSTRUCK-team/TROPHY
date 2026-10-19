# Phase 3: Mentor onboarding and consent - Context

**Gathered:** 2026-10-19
**Status:** Ready for planning

<domain>
## Phase Boundary

Deliver mentor profiles and all three joining paths: self-registration with external vetting recorded by an administrator, administrator invitations, and administrator-created profiles followed by mentor activation. Provide consent-controlled publication, mentor availability, administration of review/invitations/hiding, and restored mentor/admin notification emails.

Requirements: MENT-01–11, MAIL-01 and MAIL-02. The user selected the conditional MENT-11 request-changes feature for delivery; retain its source Should classification while planning it explicitly. Phase 2.1 account email is complete and is a dependency, not work to repeat.

Public mentor directory/search and mentorship requests belong to Phase 4. Opportunity administration and general moderation/reporting remain in their owning phases. Phase 3 must establish and verify the publication predicate without claiming Phase 4 discovery is delivered.
</domain>

<decisions>
## Implementation Decisions

### Carried-forward scope and constraints

- Initial interface is English and reuses the existing TROPHY account shell/design.
- Accounts belong to individuals, have one unique normalized email and fixed roles. No role switching or duplicate accounts; do not convert student/startup accounts through a mentor invitation.
- The 2026-10-12 email restoration supersedes older no-email statements in Phase 1/2 context, data-model and wireframe documents. Phase 3 owns invitation/activation/approval/rejection/change-request and administrator notification mail. Preserve private platform status alongside mail.
- Self-registered mentors may save progress before email verification but must be verified before review submission. Reuse the localized EmailVerificationPolicy; preserve account activity and credential safeguards.
- Invitation and activation links are fixed-email, single-use and valid for 14 days. Regeneration/resend invalidates old credentials; cancellation prevents redemption. Track invitation lifecycle separately from queued/submitted/failed transport status.
- Invited mentors follow the preselected approval path; record the inviting administrator as approver. Admin-created profiles stay hidden until the mentor activates, checks/completes the data and gives consent. Approval alone never creates consent.
- Public visibility requires an active account, approved complete profile and explicit current public-display consent; administrator hiding remains authoritative. Contact email/phone and internal notes are never public. Availability choices remain Available, Limited and Not accepting requests; the last prevents new requests in Phase 4.
- External vetting remains outside the platform. Record decisions, administrator and time; do not build an evaluation system.
- SMTP/provider/sender remain configurable. Mailgun US sandbox is test evidence only; production verified domain/DNS and EU-processing evidence remain Phase 6. No new external send is authorized by this discussion.

### Profile completion

- **D-01:** Require full name, organization, job title, biography, expertise areas, industry/domain, support offered, private contact email and availability before the profile is complete. Phone remains optional. Incomplete initial drafts may be saved.
- **D-02:** Use one Save profile action. Saving a complete, email-verified profile with public-display consent automatically submits it for review; no separate Submit for approval action. This applies to eligible self-registration/reopened/change-request review states, never as a bypass of rejection or administrator hiding. Existing pending saves stay pending, and approved saves preserve approval.
- **D-03:** Use one page with grouped professional details, expertise/support, contact details and consent.
- **D-04:** Initial availability defaults to Available; mentors can change it to Limited or Not accepting requests.

### Review and resubmission

- **D-05:** Administrators can Approve, Request changes or Reject. Deliver the request-changes feature in this phase.
- **D-06:** Request changes requires a mentor-facing explanation visible in the account and notification email. Keep internal notes separate and private.
- **D-07:** Rejected profiles may be resubmitted only after an administrator explicitly reopens them. The user initially selected automatic resubmission, then corrected the answer to administrator permission; the correction governs.
- **D-08:** Pending profiles remain editable. Valid saves keep the profile Pending, and administrators review the latest version. Planning must ensure an administrator decision applies to the version actually reviewed rather than silently approving conflicting newer edits.

### Invitation and activation edge cases

- **D-09:** When inviting someone who already has a mentor account, reuse it: they sign in and accept the invitation. Do not create another account or reset their password. Apply the invitation's pre-approved joining path subject to the explicit rejected-profile reopening rule.
- **D-10:** A newly invited mentor may set a password, save progress and finish the profile later after logging in. Keep the profile hidden until all required data and public consent are complete.
- **D-11:** For administrator-created mentors, name and email are enough to start and send activation. Administrators may enter additional profile data but need not fill every core field first. The mentor checks/completes all required fields and gives consent before publication.
- **D-12:** An invitation does not implicitly reopen an existing rejected profile. Require the administrator to reopen first, then invite.

### Publication and later edits

- **D-13:** Valid edits to an approved public profile publish immediately without another review; approval remains valid. Administrators retain the ability to hide.
- **D-14:** Withdrawing public-display consent removes visibility immediately. Giving consent again restores visibility automatically only while the account is active, the profile remains approved/complete and no administrator hide applies. Consent toggles never override administrator hiding.
- **D-15:** Administrator hiding requires a mentor-facing explanation displayed in the account. Internal administrator notes stay private. No separate hide-email behavior was selected.
- **D-16:** Reject an approved mentor's incomplete profile save, explain missing fields and retain the existing complete profile. Do not persist incomplete edits or hide that valid profile as a side effect. Preserve the independent ability to withdraw consent; required-field validation must not trap a mentor in public visibility.

### Agent's Discretion and Planning Responsibilities

No product decision was explicitly delegated as “you decide.” Technical choices, schema/state representation, validation limits, exact layout details, secure credential storage, concurrency control, mail idempotency and regression strategy are planning/research responsibilities within these decisions.

Keep initial draft saving distinct from approved-profile editing. Automatic submission must remain state-aware: ordinary pending/approved saves are not new review requests, and rejected/administrator-hidden profiles cannot reopen through a save or invitation. A later consent action must preserve any administrator hide.

Resolve safe behavior for duplicate invitations, inactive/suspended existing accounts, interrupted activation and stale review screens without inventing role changes, resetting existing credentials or bypassing consent/rejection. Use the existing account/mail safeguards and document any remaining material product ambiguity rather than silently overriding a locked decision.
</decisions>

<canonical_refs>
## Canonical References

**Downstream agents MUST read these before planning or implementing.**

### Current scope and product source

- `.planning/phases/03-mentor-onboarding-and-consent/03-CONTEXT.md` — these Phase 3 decisions; supersedes older provisional mentor-flow details where different.
- `.planning/ROADMAP.md` — Phase 3 goal, success criteria and Phase 4/5/6 boundaries.
- `.planning/REQUIREMENTS.md` — MENT-01–11 and MAIL-01/02, restored email ownership and privacy rules.
- `.planning/PROJECT.md` — individual accounts, fixed roles, scope exclusions and confirmed stack.
- `.planning/intel/sources/product-summary-v1.1.txt` — local extracted source, especially §§3.5–3.6, 3.9, 4.1–4.3 and 5. Original PDF is absent from this checkout; use the extraction.
- `docs/communication-scope.md` — restored email/timer scope and private contact boundaries.
- `docs/data-model.md` — provisional MentorProfile/MentorInvitation taxonomy, approval and visibility contracts; older no-email/manual-link/request-timer statements are superseded by current scope.
- `docs/wireframes.md` — mentor/admin journeys; older manual invitation/no-verification wording is superseded.
- `docs/ui-direction.md` — established TROPHY/English visual direction.

### Dependencies and operations

- `.planning/phases/02-accounts-and-requester-profiles/02-CONTEXT.md` — unchanged role/profile/identity-check decisions; email deferral is superseded.
- `.planning/phases/02-accounts-and-requester-profiles/02-UI-SPEC.md` — inherited account form, copy, accessibility, typography and spacing contract.
- `.planning/phases/02.1-email-infrastructure-and-account-email-workflows/02.1-CONTEXT.md` — restored email, verification policy, private configuration and lifetime decisions.
- `.planning/phases/02.1-email-infrastructure-and-account-email-workflows/02.1-VERIFICATION.md` — verified account mail and security dependency evidence.
- `docs/email-operations.md` — queue/SMTP operation, honest delivery statuses, sandbox limits and production obligations.
- `docs/account-operations.md` — existing identity-checked administrator assistance and credential revocation.

No additional external specification or ADR was introduced by this discussion. DISCUSSION-LOG.md is an audit trail only, not an input for downstream planning.
</canonical_refs>

<code_context>
## Existing Code Insights

### Reusable Assets

- `app/Models/User.php` — normalized unique account identity, fixed roles, activity checks, credential version and verified-email state.
- `app/Actions/Accounts/RegisterAccount.php` — committed individual registration; requester profile setup exists, mentor profile persistence does not.
- `app/Services/Accounts/EmailVerificationPolicy.php` — active verified mentor submission policy.
- `app/Services/Accounts/AccountMailDelivery.php`, `app/Jobs/SendAccountMail.php` and `app/Models/AccountMailAttempt.php` — commit-aware encrypted account mail, owned metadata and finite retries. Reuse patterns carefully; the current worker only distinguishes account verification/recovery and must not be treated as a generic mentor-mail dispatcher without explicit extension.
- `app/Services/Accounts/CredentialRevocation.php` — shared locked credential/session invalidation.
- `app/Filament/Pages/AccountAssistance.php` and `app/Models/AdminActionLog.php` — existing protected administration and actor/time audit patterns.
- `resources/views/components/layout.blade.php`, `resources/views/components/form-feedback.blade.php` and `resources/css/app.css` — shared responsive form shell, feedback, focus and visual tokens.

### Established Patterns

Laravel 13, Filament 5, Livewire 4, Tailwind 4, PostgreSQL; recorded development baseline PHP 8.4 and Node 22. Database queue and cookie sessions; sensitive account responses use no-store and server-side active-account/credential checks.

Real database queue/local SMTP integration and PostgreSQL concurrency tests exist. Automated tests use trophy_testing and local capture, not the developer database or live sandbox. SMTP-submitted is not inbox-delivered. No codebase maps or packaged spike/sketch findings were present during scouting.

### Integration Points

- `app/Http/Controllers/AccountController.php` and `resources/views/account/mentor-welcome.blade.php` currently give mentors a placeholder welcome page. Replace with the Phase 3 profile/status journey.
- `routes/web.php` contains authenticated account and signed verification routes; add mentor onboarding/invitation/activation flows with their appropriate role/ownership boundaries.
- Existing Filament panel has account assistance only; add mentor review, invitation, creation and hiding surfaces within Phase 3.
- MentorProfile, MentorInvitation and expertise/support taxonomy implementations are not present yet. IndustryDomain already exists for startups; inspect and reuse it rather than creating a competing concept.
- Define the public visibility boundary now for later directory integration. Phase 4 consumes approved/consenting/active mentors and availability, without public contact leakage.
- The selected request-changes action and required mentor-facing messages must remain separate from private internal notes and decision audit fields.
</code_context>

<specifics>
## Specific Clarifications

- The user chose automatic review submission on a complete eligible save instead of a separate Submit button.
- The user corrected rejection handling to require administrator reopening; do not revive the earlier superseded answer.
- Administrator-created onboarding may start with only name/email, but mentor publication still requires complete data, activation and consent.
- Mentor edits do not trigger another approval cycle; invalid incomplete edits retain the prior complete version.
</specifics>

<deferred>
## Deferred Ideas

No new out-of-scope ideas were proposed during this discussion. Existing phase boundaries remain: directory/search/requests and request emails/timers in Phase 4; general moderation/opportunities in Phase 5; operational reports and production sender/domain/DNS/EU evidence in Phase 6. Role switching and Serbian localization remain outside the current commitment.
</deferred>

---

*Phase: 03-mentor-onboarding-and-consent*
*Context gathered: 2026-10-19*
