---
phase: 04-mentor-discovery-and-mentorship-requests
plan: "02"
subsystem: discovery
tags: [blade, postgresql, search, privacy, authentication]
requires:
  - phase: 04-01
    provides: Mentor administration workspace
provides:
  - Public eligible mentor directory and full allowlisted profiles
  - Explicit keyword and multi-category filters with stable pagination
  - Selected mentor continuation through login, registration, profile completion and verification
affects: [mentorship-requests]
actuals:
  tasks: 2
  commits: 4
tech-stack:
  added: []
  patterns: [SQL candidate eligibility, Fresh array-only public projection, Explicit GET search]
key-files:
  created:
    - app/Services/Mentors/MentorDirectory.php
    - app/Http/Controllers/MentorDirectoryController.php
    - resources/views/mentors/index.blade.php
    - resources/views/mentors/show.blade.php
    - tests/Feature/MentorDiscoveryTest.php
  modified:
    - app/Services/Mentors/MentorPublication.php
    - app/Support/SafeAccountDestination.php
    - app/Http/Controllers/Auth/LoginController.php
    - app/Http/Controllers/Auth/VerificationController.php
    - routes/web.php
    - resources/css/app.css
    - resources/views/components/mentor-card.blade.php
key-decisions:
  - Expertise requires every selected ID; industry and support use OR within their group, AND across groups (planner default).
  - Directory orders by full name then ID, 12 results per page; Search omits page and resets pagination.
requirements-completed: [DISC-01, DISC-02, DISC-03, DISC-04, DISC-05]
coverage:
  - id: D1
    description: Public eligibility, private-field exclusion, explicit filter semantics and safe mentor continuation
    verification:
      - kind: integration
        ref: tests/Feature/MentorDiscoveryTest.php
        status: pass
    human_judgment: false
  - id: D2
    description: Card and filter usefulness in the inherited responsive design
    verification: []
    human_judgment: true
    rationale: Visual usefulness and clarity remain phase-end human UAT.
status: complete
completed: 2026-10-21
---
# Phase 04 Plan 02 — Public mentor discovery

**Real public mentor cards and profiles use current eligibility, explicit search and safe account continuation.**

## Accomplishments

- Replaced `/mentors` preview with named `mentors.index` and `mentors.show` routes. Updated all first-party links, navigation and the old preview expectation; public URL stays `/mentors`.
- SQL candidate eligibility precedes pagination, with a final locked fresh allowlisted projection for each result/detail. Hidden, withdrawn/outdated consent, inactive/unverified, incomplete and unchecked administrator-created mentors stay private. Not-accepting mentors remain visible without a request CTA.
- GET Search applies literal case-insensitive public-field keywords, multiple active taxonomy IDs, ALL expertise, OR industry/support and AND between groups. Clear removes applied state, controls do not auto-apply, pagination retains safe applied state and ties use ID.
- Selected mentor survives registration, profile completion and email verification; ordinary login and validated invitation-priority flows retain their existing behavior. Continuation checks current publication and active current requester identity.

## Task Commits

| Task | RED | GREEN |
|---|---|---|
| 04-02-01 public directory/profile | 8354b0e | 48b9916 |
| 04-02-02 search and continuation | 44ac330 | 6b72ef6 |

## Verification

- Tracer plus affected public navigation: 12 tests / 122 assertions passed.
- Final discovery/account/registration/student-profile/invitation-continuation selection: 32 tests / 284 assertions passed (including 14 discovery tests).
- RED evidence was genuine missing mentor / missing literal-filter behavior on existing HTTP routes, received RED_EVIDENCE_OK and semantic inspection before implementation. Raw local records: `.planning/tmp/tdd/04-02-01-red.{json,xml}` and `04-02-02-red.{json,xml}`.
- Build passed; Pint fixed only imports/qualified class names in new test coverage. No dependency installation or full regression.

## Deviations from Plan

Updated homepage/navigation/SafeAccountDestination references and FoundationHomepageTest to the new canonical route name. A duplicate same-path route alias was rejected by focused tests and removed before commit; first-party links now consistently use mentors.index. This avoids route-cache drift.

## Issues Encountered

None.

## Next Phase Readiness

Request submission can attach its modal to the public profile. No request persistence or delivery claim is made by this plan. Composed browser and final human checks remain Plan 09/phase verification.

## Self-Check: PASSED

All created files exist, four scoped commits are reachable, and focused behavior checks and build pass.
