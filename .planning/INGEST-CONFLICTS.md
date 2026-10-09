## Conflict Detection Report

**2026-10-09 scope override:** The resolved source conflicts below record the 2026-10-06 ingestion. Current REQUIREMENTS.md and docs/communication-scope.md supersede live email and request timers: all live email and both request timers deferred; notifications use private platform views. Reports and approval/consent rules remain required.

### BLOCKERS (0)

### WARNINGS (0)

### INFO (6)

[INFO] Resolved by user: operational reports are Must
  Found: PDF §3.12 marks reports Should while §10 requires reports for completion.
  Note: User confirmed reports are Must on 2026-10-06; all listed reports, date filtering and CSV export are required for MVP.
  source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §§3.12, 10; User clarification (2026-10-06)

[INFO] Resolved by user: request timers are Must
  Found: PDF §3.8 marks reminders and expiry Should while §4.4 requires both.
  Note: User confirmed 7-day reminders and 14-day expiry are Must on 2026-10-06; expiry notification remains required.
  source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §§3.8, 3.9, 4.4; User clarification (2026-10-06)

[INFO] Resolved by user: admin approval notifications are Must
  Found: PDF §3.9 marks admin notification Should while §4.1 requires it.
  Note: User confirmed pending-mentor admin notifications are Must on 2026-10-06.
  source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §§3.9, 4.1; User clarification (2026-10-06)

[INFO] Keyword search has an explicit higher-priority requirement
  Found: §3.7 lists search Should, but §3.1 explicitly requires visitor search and §10 requires mentors found through search.
  Note: Preserve search as required; the public-access Must and completion criterion directly specify it.
  source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §§3.1, 3.7, 10

[INFO] Product source takes precedence over reference-site scope
  Found: User specified the PDF as main document and the public website as UI reference.
  Note: Website project KPIs, WordPress plugins and site navigation do not add platform features or replace the proposed Laravel stack.
  source: User instruction (2026-10-06); TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §§1, 6, 7; https://trophy.fon.bg.ac.rs/

[INFO] Exact design and implementation details remain open
  Found: PDF calls the data model initial and the stack proposed; retention and performance measurement conditions are not defined. Site HTML/CSS were inspected without a rendered screenshot.
  Note: Keep these as development/design questions; no ADRs, unknown classifications or cross-reference cycles found.
  source: TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §§5, 5.4, 6, 8; https://trophy.fon.bg.ac.rs/
