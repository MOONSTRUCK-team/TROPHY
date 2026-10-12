# Extracted requirements

**Latest restoration — 2026-10-12:** The user restores original email and mentorship reminder/expiry scope. Phase 2.1 CONTEXT.md supersedes the older deferral notice below. MAIL and REQ-07 implementation belong to their owning future phases; do not treat original source extraction or historical completion as verified live delivery.

**Active scope override — 2026-10-09:** The source-derived entries below preserve the original PDF/2026-10-06 decisions. For current implementation, `.planning/REQUIREMENTS.md` and `docs/communication-scope.md` take precedence: all live email and 7-day mentorship reminders/14-day mentorship expiry are deferred; users self-register without emailed verification; admins handle recovery and manually share 14-day mentor links; platform views show notifications and accepted-only current email/optional phone cards while both accounts are active. Do not implement conflicting source delivery/timer requirements or label local capture as live verification.

Primary source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf (v1.1, 21 September 2026). Requirements below are grouped for readability. Source priorities are retained except for the three conflicts resolved by the user on 2026-10-06: operational reports, request timers, and admin approval notifications are Must.

## REQ-public-access
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.1; pp. 5, 15
- description: Visitors can browse home, mentor directory, mentor profiles, and opportunities without an account; use mentor filters; contact email and phone are never public. Request CTA prompts visitor login or student/startup registration.
- acceptance: Visitors can browse home, mentor directory, mentor profiles, and opportunities without an account; use mentor filters; contact email and phone are never public. Request CTA prompts visitor login or student/startup registration.
- scope: public-access; source priority: Must

## REQ-authentication
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.2; p. 5
- description: Email/password registration, role choice (student/startup/mentor), unique email, email confirmation, login/logout, password reset, and privacy/consent acceptance; administrator functions restricted to administrators.
- acceptance: Email/password registration, role choice (student/startup/mentor), unique email, email confirmation, login/logout, password reset, and privacy/consent acceptance; administrator functions restricted to administrators.
- scope: authentication; source priority: Must

## REQ-student-profile
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.3; p. 5
- description: Editable full name, email, institution/organization, study area/interest, biography, location, and goals; complete profile required before requests.
- acceptance: Editable full name, email, institution/organization, study area/interest, biography, location, and goals; complete profile required before requests.
- scope: student-profile; source priority: Must

## REQ-startup-profile
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.4; p. 6
- description: Editable person name/email/role/location; startup name/description/domain/stage/year founded/team size/optional website/support needed. Stages: idea, prototype, early market, growth. Complete profile required before requests.
- acceptance: Editable person name/email/role/location; startup name/description/domain/stage/year founded/team size/optional website/support needed. Stages: idea, prototype, early market, growth. Complete profile required before requests.
- scope: startup-profile; source priority: Must

## REQ-profile-completeness
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.3–3.4; pp. 5–6
- description: Show student and startup profile completeness.
- acceptance: Show student and startup profile completeness.
- scope: profile-completeness; source priority: Should

## REQ-mentor-profile
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.5; p. 6
- description: Editable name, organization, job title, biography, expertise, industry/domain, support types, contact email, availability; public display requires consent.
- acceptance: Editable name, organization, job title, biography, expertise, industry/domain, support types, contact email, availability; public display requires consent.
- scope: mentor-profile; source priority: Must

## REQ-mentor-availability
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.5; p. 6
- description: Available, limited, or not accepting requests; hide request button when not accepting.
- acceptance: Available, limited, or not accepting requests; hide request button when not accepting.
- scope: mentor-availability; source priority: Must

## REQ-mentor-self-registration
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.6, 4.1; pp. 6–7, 9–10
- description: Verified email and completed consenting profile submitted as pending and hidden. Admin records approve/reject, optional internal note, actor and time; notify mentor of result; approved profile becomes public.
- acceptance: Verified email and completed consenting profile submitted as pending and hidden. Admin records approve/reject, optional internal note, actor and time; notify mentor of result; approved profile becomes public.
- scope: mentor-self-registration; source priority: Must

## REQ-mentor-invitation
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.6, 4.2; pp. 6–7, 10
- description: Admin sends name/email/optional personal note and personal 14-day registration link; email fixed on registration; expert sets password, completes profile, consents; auto-approve with inviting admin recorded as approver. Track sent/accepted/expired/cancelled; resend/cancel supported.
- acceptance: Admin sends name/email/optional personal note and personal 14-day registration link; email fixed on registration; expert sets password, completes profile, consents; auto-approve with inviting admin recorded as approver. Track sent/accepted/expired/cancelled; resend/cancel supported.
- scope: mentor-invitation; source priority: Must

## REQ-mentor-admin-creation
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.6, 4.3; pp. 6, 10
- description: Admin creates mentor account/profile; send 14-day activation link; expert sets password, reviews/corrects data and consents before public display; resend activation email if expired.
- acceptance: Admin creates mentor account/profile; send 14-day activation link; expert sets password, reviews/corrects data and consents before public display; resend activation email if expired.
- scope: mentor-admin-creation; source priority: Must

## REQ-mentor-moderation
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.6; p. 7
- description: Admin can hide any profile; only approved consenting mentors public; record approver/rejector and timestamp. Vetting stays outside platform.
- acceptance: Admin can hide any profile; only approved consenting mentors public; record approver/rejector and timestamp. Vetting stays outside platform.
- scope: mentor-moderation; source priority: Must

## REQ-mentor-change-request
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.6; p. 7
- description: Admin may request changes to a self-registered profile rather than reject it.
- acceptance: Admin may request changes to a self-registered profile rather than reject it.
- scope: mentor-change-request; source priority: Should

## REQ-mentor-directory
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.7; p. 7; §10 p. 15
- description: Public approved mentor cards show name, organization, expertise, support type, availability; filters by expertise/domain/support; full profile and keyword search. Keyword search marked Should in §3.7 but Must in §3.1 and completion criteria.
- acceptance: Public approved mentor cards show name, organization, expertise, support type, availability; filters by expertise/domain/support; full profile and keyword search. Keyword search marked Should in §3.7 but Must in §3.1 and completion criteria.
- scope: mentor-directory; source priority: Must; keyword search also required by completion criteria

## REQ-filter-controls
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.7; p. 7
- description: Quickly clear and reapply mentor filters.
- acceptance: Quickly clear and reapply mentor filters.
- scope: filter-controls; source priority: Should

## REQ-request-submission
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.8, 4.4; pp. 7–8, 10–11
- description: Student or startup representative with complete profile submits support type and single short message from mentor profile. No second pending request to same mentor; matching uses categories and chosen filters.
- acceptance: Student or startup representative with complete profile submits support type and single short message from mentor profile. No second pending request to same mentor; matching uses categories and chosen filters.
- scope: request-submission; source priority: Must

## REQ-request-decision
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.8, 4.4; pp. 7, 10–11
- description: Mentor sees incoming request and requester profile, then accepts or declines.
- acceptance: Mentor sees incoming request and requester profile, then accepts or declines.
- scope: request-decision; source priority: Must

## REQ-decline-note
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.8; p. 7
- description: Mentor can add short decline note.
- acceptance: Mentor can add short decline note.
- scope: decline-note; source priority: Should

## REQ-contact-exchange
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.8, 4.4; pp. 7, 11
- description: Only after acceptance, email each party the other's contact details; continue conversation outside platform. Declined requester notified and pointed to directory.
- acceptance: Only after acceptance, email each party the other's contact details; continue conversation outside platform. Declined requester notified and pointed to directory.
- scope: contact-exchange; source priority: Must

## REQ-request-history-cancellation
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.8; p. 7
- description: Requester sees request status and cancels pending request; preserve records/status for reporting.
- acceptance: Requester sees request status and cancels pending request; preserve records/status for reporting.
- scope: request-history-cancellation; source priority: Must

## REQ-request-timers
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.8, 4.4; pp. 7, 11; User clarification (2026-10-06)
- description: Pending requests trigger a reminder to the mentor after 7 days and expire after 14 days; notify the requester on expiry. Required for MVP per user clarification (2026-10-06).
- acceptance: Pending requests trigger a reminder to the mentor after 7 days and expire after 14 days; notify the requester on expiry. Required for MVP per user clarification (2026-10-06).
- scope: request-timers; effective priority: Must (user-confirmed; source table: Should)

## REQ-transactional-email
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.9; p. 8
- description: Confirmation/reset, invitation/activation, new request to mentor, accepted/declined/expired request to requester, approval/rejection to self-registered mentor; accepted requests share contacts.
- acceptance: Confirmation/reset, invitation/activation, new request to mentor, accepted/declined/expired request to requester, approval/rejection to self-registered mentor; accepted requests share contacts.
- scope: transactional-email; source priority: Must

## REQ-admin-approval-email
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.9, 4.1; pp. 8, 10; User clarification (2026-10-06)
- description: Notify administrators when a new self-registered mentor is waiting for approval. Required for MVP per user clarification (2026-10-06).
- acceptance: Notify administrators when a new self-registered mentor is waiting for approval. Required for MVP per user clarification (2026-10-06).
- scope: admin-approval-email; effective priority: Must (user-confirmed; source table: Should)

## REQ-opportunity-browsing
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.10; p. 8
- description: Public listing/details of published opportunities with funding/event/program categories; title, category, description, source, date/deadline, external link, status, publish date.
- acceptance: Public listing/details of published opportunities with funding/event/program categories; title, category, description, source, date/deadline, external link, status, publish date.
- scope: opportunity-browsing; source priority: Must

## REQ-opportunity-management
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.10; p. 8
- description: Admin creates, edits, publishes, archives, deletes opportunities.
- acceptance: Admin creates, edits, publishes, archives, deletes opportunities.
- scope: opportunity-management; source priority: Must

## REQ-opportunity-filters
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.10; p. 8
- description: Filter opportunities by category and date.
- acceptance: Filter opportunities by category and date.
- scope: opportunity-filters; source priority: Should

## REQ-administration
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.11; pp. 8–9
- description: Restricted panel manages users/status/completeness, mentor onboarding, opportunities, expertise/domain/support lists, all requests/status, user deactivation and content archive.
- acceptance: Restricted panel manages users/status/completeness, mentor onboarding, opportunities, expertise/domain/support lists, all requests/status, user deactivation and content archive.
- scope: administration; source priority: Must

## REQ-audit-log
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.11; p. 9
- description: Record key approvals, invitations, deactivations and opportunity publishing with administrator/action/target type/target ID/note/time.
- acceptance: Record key approvals, invitations, deactivations and opportunity publishing with administrator/action/target type/target ID/note/time.
- scope: audit-log; source priority: Should

## REQ-operational-reports
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.12, 1.5, 10; pp. 4, 9, 15; User clarification (2026-10-06)
- description: Required date-filtered CSV reports: users by role/activity/completeness; mentor paths/approval status/invitations; requests by requester type/status/expertise/support and average response time; opportunities/category/publication/deadlines; admin activity. Required for MVP per user clarification (2026-10-06).
- acceptance: Required date-filtered CSV reports: users by role/activity/completeness; mentor paths/approval status/invitations; requests by requester type/status/expertise/support and average response time; opportunities/category/publication/deadlines; admin activity. Required for MVP per user clarification (2026-10-06).
- scope: operational-reports; effective priority: Must (user-confirmed; source table: Should)

## REQ-responsive-accessibility
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §8, 10; pp. 14–15
- description: Simple first-time-user UI on desktop/tablet/mobile browsers; WCAG 2.1 AA principles where feasible for MVP.
- acceptance: Simple first-time-user UI on desktop/tablet/mobile browsers; WCAG 2.1 AA principles where feasible for MVP.
- scope: responsive-accessibility; source priority: General requirement

## REQ-performance
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §8; p. 14
- description: Mentor search, profile and opportunity lists load under 2 seconds in normal conditions. Measurement conditions unspecified.
- acceptance: Mentor search, profile and opportunity lists load under 2 seconds in normal conditions. Measurement conditions unspecified.
- scope: performance; source priority: General requirement

## REQ-personal-data
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §5.4, 8; pp. 12, 14
- description: Minimize data and restrict access; public mentor consent; contacts only for accepted requester; request message accessible only to requester, mentor and admins; retention period to be defined in governance notes; visitors measured only anonymously in aggregate; hash passwords.
- acceptance: Minimize data and restrict access; public mentor consent; contacts only for accepted requester; request message accessible only to requester, mentor and admins; retention period to be defined in governance notes; visitors measured only anonymously in aggregate; hash passwords.
- scope: personal-data; source priority: General requirement

## REQ-handover
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §6, 8; pp. 13–14
- description: Maintainable by small team; deployment notes, admin procedures including onboarding, data governance notes; private repository transferred to consortium.
- acceptance: Maintainable by small team; deployment notes, admin procedures including onboarding, data governance notes; private repository transferred to consortium.
- scope: handover; source priority: General requirement

## REQ-optional-extras
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §3.13; p. 9
- description: Bookmarks, simple chart dashboard, category/profile-overlap mentor suggestions only if core scope finished early; no AI matching.
- acceptance: Bookmarks, simple chart dashboard, category/profile-overlap mentor suggestions only if core scope finished early; no AI matching.
- scope: optional-extras; source priority: Could, outside MVP commitment

## REQ-scope-exclusions
- source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §7; pp. 13–14
- description: No shared organization accounts, researcher role, internal chat beyond request message, AI recommendations, calendar booking, CRM, payments/subscriptions, feed/forum.
- acceptance: No shared organization accounts, researcher role, internal chat beyond request message, AI recommendations, calendar booking, CRM, payments/subscriptions, feed/forum.
- scope: scope-exclusions; source priority: Excluded

## REQ-ui-reference
- source: User instruction (2026-10-06)
- description: Use https://trophy.fon.bg.ac.rs/ as UI reference; website is supporting design context, product scope comes from PDF.
- acceptance: Use https://trophy.fon.bg.ac.rs/ as UI reference; website is supporting design context, product scope comes from PDF.
- scope: ui-reference; source priority: User requirement
