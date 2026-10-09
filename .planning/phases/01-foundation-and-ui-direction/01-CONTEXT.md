# Phase 1: Foundation and UI direction - Context

**Gathered:** 2026-10-06
**Status:** Ready for planning

<domain>
## Phase Boundary

Deliver the public application homepage and shared navigation, reference-based UI direction/wireframes, documented initial data model and runnable technical/email foundation. Phase requirements: FOUND-01, FOUND-02, FOUND-03, FOUND-04.

Phase 1 previews mentors and opportunities with mock content. Working authentication, curated directory workflows, mentorship requests and opportunity administration remain assigned to subsequent roadmap phases.
</domain>

<decisions>
## Scope amendment — 2026-10-09

User-confirmed quick task 261009-e3w supersedes the original live sender checkpoint. FOUND-04 now requires the verified local queue/scheduler/SMTP capture only; provider/DNS/inbox proof is deferred, not passed. Phase 1 verification remains. Future account/onboarding/request changes are assigned to Phases 2/3/4 in REQUIREMENTS.md and docs/communication-scope.md; no future domain workflow is claimed implemented here.

## Implementation Decisions

### Reference-based application interface
- **D-01:** Build a cleaner application interface using colors similar to the TROPHY reference website. Adapt the brand to a usable application; do not reproduce its project-information layout as the homepage.

### Homepage discovery
- **D-02:** The homepage features mentors with the most mentorship requests.
- **D-03:** The homepage features opportunities with the most clicks.
- **D-04:** Use mock mentors, opportunities and popularity values for the initial homepage preview because the platform initially has no activity. Mock counts demonstrate intended ordering; they are not measured user activity.

### Language
- **D-05:** Deliver the interface in English first.
- **D-06:** Add Serbian only later if needed; Serbian localization is not part of Phase 1.

### First working preview
- **D-07:** The first working preview is a homepage showing both mentors and opportunities, alongside the shared navigation required by FOUND-01.

### the agent's Discretion
No additional design choices were explicitly delegated by the user. Exact card layout, spacing, section size and typography are still unspecified and may be proposed during UI design/planning within the cleaner-interface and similar-color direction. Do not describe those proposals as user-confirmed decisions.
</decisions>

<canonical_refs>
## Canonical References

Downstream agents must read these before planning or implementation.

### Scope and confirmed priorities
- `docs/communication-scope.md` — 2026-10-09 confirmed email/timer/account/contact override.
- `.planning/quick/261009-e3w-defer-all-live-email-and-request-timers-/261009-e3w-CONTEXT.md` — user answers and phase ownership.
- `.planning/ROADMAP.md` — Phase 1 boundary, requirements, success criteria and later phase ownership.
- `.planning/REQUIREMENTS.md` — FOUND-01 through FOUND-04; source priorities and confirmed Must overrides.
- `.planning/PROJECT.md` — product intent, individual-account rules, exclusions and proposed architecture.
- `.planning/INGEST-CONFLICTS.md` — resolved source priority conflicts.
- `TROPHY_Networking_Platform_Product_Summary_v1.1.pdf` — primary product document, especially §§3, 5, 6, 8–10.
- `.planning/intel/sources/product-summary-v1.1.txt` — page-marked extraction of all 15 PDF pages.
- `.planning/intel/constraints.md` — initial schema, state values, proposed stack, operations and privacy boundaries.

### UI reference
- `.planning/intel/sources/ui-reference.md` — source URLs and verified HTML/CSS declarations, plus inspection limitations.
- External reference URL: https://trophy.fon.bg.ac.rs/ — user-designated brand reference; local evidence is in the full relative path above.
</canonical_refs>

<code_context>
## Existing Code Insights

### Reusable Assets
- No application source code, components or image assets exist yet.
- Local PDF extraction and reference-style evidence can guide foundation design without repeating ingestion.

### Established Patterns
- GSD project/requirements/roadmap/state documents and source-linked intel exist.
- Laravel, Filament, Blade/Livewire, Tailwind CSS and PostgreSQL remain the PDF's proposed starting architecture, not a user-confirmed or ADR-locked stack.

### Integration Points
- Future public home/layout/navigation should connect to mentor, opportunity and account destinations.
- Mock homepage data should have a clear replacement path for later approved/published content and production aggregate popularity values.
- Do not expose private contact details or request messages through preview cards.
</code_context>

<specifics>
## Specific Ideas

- Cleaner application UI with TROPHY-like magenta/slate coloring. Observed reference declarations include primary #C3317D and secondary #2F3742; these are starting evidence, not an exact finalized palette.
- Show popular mentors and opportunities on the homepage using mock data at first.
- English is the initial language.
- No public numeric popularity badges, ranking time window, tie-breaking rule or click-count measurement method was specified. Do not imply these details were approved.
</specifics>

<deferred>
## Deferred Ideas

- Serbian localization — consider only if needed later; no committed implementation phase.
- Production ranking measurements — mentor request aggregation belongs with the real request flow in Phase 4; opportunity click aggregation belongs with real opportunity browsing in Phase 5. These are follow-up design inputs, not implemented by this Phase 1 preview.
- Define request-count eligibility/statuses, ranking time window, tie-breaking and click-count semantics when replacing mock data. Preserve anonymous aggregate visitor measurement from the PDF; do not add individual visitor tracking.
- The original discussion made no changes to later phases; the 2026-10-09 scope amendment now updates their email/timer/contact requirements as recorded above.
</deferred>

---

*Phase: 01-foundation-and-ui-direction*
*Context gathered: 2026-10-06*
