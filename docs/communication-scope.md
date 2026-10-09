# Communication and account scope

User-confirmed change on 2026-10-09 supersedes the PDF's live-email and mentorship-timer requirements. This is the active contract for Phases 2–6; those domain workflows are not implemented by the Phase 1 homepage. See `.planning/REQUIREMENTS.md` for owning requirement IDs.

## Accounts and recovery — Phase 2

Users register themselves as students, startup representatives or mentors using a unique normalized email, password and required privacy consent. Email is the account identifier, but ownership is not verified by email in this scope. Do not fabricate `email_verified_at`, label addresses verified, or gate login/request eligibility on emailed confirmation. There is no added administrator approval step for student/startup registration. Existing mentor approval and profile-completeness requirements remain.

Login/logout, password hashing, role restrictions and rate limiting remain. Forgotten-password users contact an administrator through the operator's support channel; there is no automated reset email or public reset-link generator. Phase 2 must provide administrator-only recovery after identity checking, with recorded actor/time, secure password setup and invalidation of existing sessions/recovery credentials. Never log passwords or share an existing password; avoid revealing whether an account exists through a public recovery screen. A private, single-use recovery link shared by the administrator is an implementation option; detailed token lifetime and support-channel configuration are Phase 2 design work. Do not treat manual recovery as mentor approval.

Required private contact email and optional private phone are available for student, startup-representative and mentor profiles. Requesters initially use their account email as their contact email; mentors retain their designated contact email. Optional phone does not block profile completeness. Validate contact email before a profile is eligible for requests/acceptance. No phone is mandatory and no extra contact fields are introduced.

## Mentor onboarding and notifications — Phase 3

All three joining paths remain. Self-registered mentors complete their profile, consent and submit for external vetting recorded by administrators. Invited mentors retain the recorded inviter and automatic approval path. Administrator-created mentors remain hidden until activation/profile/consent conditions are met.

Administrators generate and copy fixed-email, opaque invitation/activation links and share them manually outside the platform. Preserve 14-day validity, hashed token storage, single-use acceptance, cancellation and expired-link regeneration; regeneration invalidates the old token. Never publish these links, log their plaintext tokens, or claim an email was sent. Record link creation/manual handoff instead of delivery. Admin views show pending mentors; mentor views show approval/rejection and any change request. No live email is sent.

## Requests and private contact cards — Phase 4

Eligible active student/startup accounts with complete profiles can submit one pending request per mentor. Existing consent, availability, approval and message access controls remain. Mentor views show incoming requests; requester views show pending/accepted/declined/cancelled states. Pending requests remain pending until mentor acceptance/decline or requester cancellation. Do not schedule a 7-day reminder, assign a 14-day request expiry, or send timer notifications. Invitation/activation expiry is a separate security rule and stays enabled.

Acceptance reveals a card containing the counterpart's required contact email and optional phone to each participant: mentor sees student/startup representative; requester sees mentor. Render current profile values on each authorized read, not an acceptance-time snapshot. Empty phone is omitted. Cards remain available while the request is accepted and both accounts are active; deactivation/suspension of either party denies access to both. Reactivation restores access if the request remains accepted. Hiding a mentor or changing availability affects discovery/new requests; existing accepted relationships retain access while both accounts remain active.

Server-side authorization must check the accepted relationship, requesting participant and both account statuses on every view/API/export. Public lists, public profiles, page source, serialized data, other users and pending/declined/cancelled/expired relationships receive no counterpart contact values. Protect cached private responses against cross-user disclosure and stale access after deactivation. Administrators retain separately authorized user-management access, not an automatic participant card privilege. Removing access cannot retract contact details previously viewed or copied.

Notifications are private platform status/unread indicators for new requests and acceptance/decline, and pending approval/approval decisions. No push service, polling frequency or notification center is mandated. Status changes and notification records should be persisted atomically/idempotently in the owning phases. Requesters can return to discovery after decline. Communicating outside the platform using the disclosed email/phone remains the intent; no internal chat is introduced.

## Reporting and launch — Phases 5–6

Preserve request response/cancellation times and state history. Do not synthesize expired requests or reminder deliveries; an existing expired report category may remain at zero. Report invitation links created/handed off and accepted/expired/cancelled, without equating manual handoff with email delivery. Account email remains unverified unless a future verification workflow supplies evidence. Admin recovery actions record actor/time without passwords/tokens. Launch acceptance covers private contact cards, account deactivation, manual recovery/link handoff and private status notifications; live SMTP/DNS is not a launch gate under this scope.

## Deferred email

Keep the tested queue/scheduler/local SMTP capture and SMTP configuration as reusable infrastructure. `MAIL_MAILER=log` remains the example default; no future business workflow may require or attempt live email in the current scope. Local diagnostics do not establish production delivery. Reintroducing email requires a new approved scope change covering confirmation/recovery, onboarding, notifications, contact disclosure, timer policy and EU sender/provider evidence. Do not automatically restore timers when enabling email, or deliver accumulated historical notifications without an explicit policy.

### Implemented Phase 2 account assistance
Public self-registration and login use passwords and recorded privacy consent; no email verification is fabricated. Password recovery and login email correction require an active administrator's identity check. Recovery links are manually shared, single-use and expire after 48 hours. Platform email dispatch remains absent. Password settings retain the current session and revoke others; administrator recovery/correction revoke all sessions. The 48-hour credential recovery lifetime does not re-enable the deferred 7-day/14-day mentorship rules.
