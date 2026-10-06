---
phase: 01-foundation-and-ui-direction
plan: "02"
subsystem: ui
tags: [blade, livewire, tailwind, accessibility]
requires: [{phase: "01-01", provides: Laravel runtime}]
provides: [English ranked sample homepage, responsive public navigation, downstream wireframes]
affects: [accounts, mentors, opportunities]
tech-stack: {added: [], patterns: [public field projection, production fixture gating]}
key-files:
  created: [app/Support/HomepagePreview.php, app/Livewire/PublicNavigation.php, docs/wireframes.md]
  modified: [resources/views/home.blade.php, resources/css/app.css, routes/web.php]
key-decisions: [System fonts avoid external build downloads, stable numeric fixture tie-break]
patterns-established: [Controller to public-safe preview service to Blade cards]
requirements-completed: [FOUND-01]
coverage:
  - id: D1
    description: English homepage with both ranked sample sections and safe production empty states
    requirement: FOUND-01
    verification: [{kind: integration, ref: tests/Feature/FoundationHomepageTest.php, status: pass}]
    human_judgment: false
  - id: D2
    description: Responsive navigation at mobile tablet and desktop widths
    verification: [{kind: automated_ui, ref: Chromium at 390/768/1280 with toggle Escape focus and skip-link checks, status: pass}]
    human_judgment: false
  - id: D3
    description: Clean TROPHY-colored interface and future journey wireframes
    verification: [{kind: manual_procedural, ref: docs/ui-direction.md and docs/wireframes.md plus inspected screenshots, status: pass}]
    human_judgment: true
    rationale: User aesthetic and journey acceptance needs human review.
metrics: {tasks: 2, task_commits: 4}
duration: 15min
completed: 2026-10-06
status: complete
---

# Ranked homepage and responsive navigation

**English homepage presents ranked fictional mentors/opportunities with TROPHY colors and working responsive navigation.**

## Accomplishments

D-01 through D-07 implemented: clean magenta/slate shell; descending mock requests/clicks; stable ties; English first, Serbian deferred; homepage includes both sections. Public field projection and environment gating prevent private fixture fields or invented production activity. Four named preview routes return honest availability messages. Wireframes cover public discovery, accounts/profiles, three mentor paths and request states.

## Task Commits

| Task | RED test commit | Implementation commit |
|---|---|---|
| 01-02-01 ranked samples/privacy | 0f19f32 | 16deb59 |
| 01-02-02 navigation/UI/wireframes | 3188961 | 460affb |

## Verification

- FoundationHomepageTest initially failed 4 cases before samples existed; after implementation passed. Navigation tests initially failed on missing routes/component, then passed.
- Final suite: 6 tests, 38 assertions passed, including ordering with unsorted inputs/ties, private-field absence, production disabled samples, empty states and navigation toggles.
- npm run build passed; system-font build no longer fetches skeleton fonts.
- Real headless Chromium: 390/768/1280px passed both sections and no horizontal overflow. 390/768 toggle expanded state, Escape close and focus return passed. Skip link first keyboard focus passed; no browser page errors.
- Screenshots inspected at desktop/mobile. Safe temporary evidence: /private/tmp/trophy-home-{390,768,1280}.png; browser check script /private/tmp/trophy-browser/check.cjs. Temporary Playwright installation is outside the repository and not a runtime dependency.
- git diff --check passed.

## Deviations and Issues

Removed unused remote skeleton font download and used system fonts for reproducible/offline builds. This touches vite.config.js outside the declared UI file list; justified by the build DNS failure and font choice. Browser tooling was absent, so a temporary Playwright 1.58.2 installation used an existing cached Chromium binary. Inline execution per skill adapter; no independent agent/UI-SPEC certification claimed.

## User Setup Required

None for this plan. Preview server runs at http://127.0.0.1:8000.

## Next Plan Readiness

Homepage is ready for user review and future domain repository integration. Real ranking windows, directory filters and account workflows remain downstream scope.

## Self-Check: PASSED

Key files exist, all task commits reachable on main, tests/build/browser checks passed. Sample cards do not promise unavailable detail actions.
