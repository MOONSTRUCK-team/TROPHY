# Decisions

No ADRs supplied; 0 ADR-locked decisions. The PDF is a PRD with an initial model and proposed stack, not an accepted architecture decision record.

## Source authority and UI reference
- source: User instruction (2026-10-06)
- status: proposed
- decision: Treat TROPHY_Networking_Platform_Product_Summary_v1.1.pdf as primary product source and https://trophy.fon.bg.ac.rs/ as the UI reference; user explicitly established this authority. Proposed technology choices remain proposals.
- scope: ingestion source authority

## Resolved MVP priorities
- source: User clarification (2026-10-06); TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §§3.8, 3.9, 3.12, 4.1, 4.4, 10
- status: proposed
- decision: User-confirmed scope: operational reports, 7-day mentor reminders with 14-day request expiry, and pending-mentor admin notifications are Must for MVP. This resolves the three priority conflicts; authority is explicit user clarification, not an ADR.
- scope: operational-reports, request-timers, admin-approval-email

## Active communication scope override
- source: User clarification (2026-10-09), quick task 261009-e3w
- status: confirmed
- decision: Defer all live transactional email and both request timers; pending requests remain until accepted/declined/cancelled. Preserve self-registration/login without emailed confirmation, admin-assisted recovery, mentor approval/consent, and manually shared single-use 14-day mentor links. Use private platform notifications and accepted-only current required email/optional phone cards for each counterpart while both accounts are active. Email/timer restoration requires a new scope decision, not automatic launch enforcement.
- scope: foundation, accounts, mentor onboarding, contact exchange, notifications, timers, reporting, launch
- precedence: Supersedes the 2026-10-06 email/timer decisions and conflicting PDF delivery mechanisms; operational report priority and mentor approval rules remain. See ../../docs/communication-scope.md.
