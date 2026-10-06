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
