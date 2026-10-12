# TROPHY ingestion synthesis

**Active scope override — 2026-10-09:** The source-derived entries below preserve the original PDF/2026-10-06 decisions. For current implementation, `.planning/REQUIREMENTS.md` and `docs/communication-scope.md` take precedence: all live email and 7-day mentorship reminders/14-day mentorship expiry are deferred; users self-register without emailed verification; admins handle recovery and manually share 14-day mentor links; platform views show notifications and accepted-only current email/optional phone cards while both accounts are active. Do not implement conflicting source delivery/timer requirements or label local capture as live verification.

Mode: new-project bootstrap completed; user approved scaffold creation on 2026-10-06. User approved source classification on 2026-10-06. Work performed inline under the skill's Codex spawn restriction; no subagents were used.

## Sources and authority
- 1 PRD: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf, v1.1, prepared by Moonstruck, dated 21 September 2026; all 15 pages extracted using macOS PDFKit. Primary source per user.
- 1 DOC: https://trophy.fon.bg.ac.rs/ and linked page/style evidence, captured in sources/ui-reference.md; supporting UI context per user.
- 0 ADRs, 0 standalone SPECs, 0 UNKNOWN. PRD includes initial data model and proposed implementation choices.
- 0 ADR-locked decisions. Source authority is explicitly set by user; Laravel and other technologies are proposals, not locked architecture.
- 35 grouped requirement entries in requirements.md, including optional extras, exclusions, and the user-specified UI reference. Must/Should/Could and user-confirmed priority overrides remain attached to source entries; these are not 35 uniformly mandatory features.
- 7 constraint groups: 4 nfr, 3 schema; no API-contract/protocol constraints.
- 4 context topics; explicit source sections and page references retained.
- Cross-reference graph has no document cycles; source references point to internal sections and supporting external pages.

## Product intent
Individual students and startup representatives discover validated mentors and opportunities; administrators curate content and record external vetting. Public browsing is open. All three mentor onboarding routes, consent before visibility, mentor accept/decline, and acceptance-gated contact exchange are core. Email is required infrastructure. No chat/social feed/payments/AI/calendar booking/shared organization accounts/researcher role.

## Conflicts
0 blockers, 0 unresolved competing variants, 6 informational entries. See ../INGEST-CONFLICTS.md. User confirmed operational reports, 7-day reminders/14-day expiry, and admin approval notifications are all Must on 2026-10-06. Routing approved on 2026-10-06; all four destination files created.

## Created roadmap
Derived from PDF §9; phase numbering is a derived planning structure, not a source statement:
1. Foundation: confirm scope, model, backlog, reference-based wireframes and technical setup.
2. Accounts: registration/confirmation/reset/roles and student/startup profiles.
3. Mentor onboarding: profiles, self-registration review, invitations, admin creation and consent.
4. Discovery and mentorship: public directory/filters/search, request lifecycle, notifications/contact exchange and required 7-day reminders/14-day expiry.
5. Opportunities and administration: public opportunities, publication tools, taxonomies, user moderation and audit scope.
6. Reporting and launch: required operational reports, QA/UAT, performance/accessibility/privacy verification, deployment and handover.

Developer-facing acceptance can derive from PDF §10; numeric usage targets are absent. Target runtime is a web application (PDF §§1, 6, 8); Laravel stack is proposed, exact versions/provider choices unresolved.

## Artifacts
- requirements.md — grouped source requirements and priorities
- decisions.md — no ADR-locked decisions; user source authority
- constraints.md — proposed stack, initial schema/statuses and NFRs
- context.md — product, delivery, reference and open details
- sources/product-summary-v1.1.txt — page-marked full PDF extraction
- sources/ui-reference.md — reference routes/styles and inspection limitations
- classifications/ — source type metadata

PROJECT.md, REQUIREMENTS.md, ROADMAP.md and STATE.md were created after explicit user routing approval. Final requirements split grouped extraction into 62 checkable entries: 56 Must and 6 planned conditional Should, all mapped to exactly one of 6 phases. Could extras remain outside MVP commitment. Phase 1 is ready to plan. No implementation has started.
