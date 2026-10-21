---
phase: "04"
slug: "mentor-discovery-and-mentorship-requests"
status: validated
nyquist_compliant: true
wave_0_complete: true
created: "2026-10-20"
---

# Phase 04 — Validation Strategy

User-approved lean verification policy: targeted behavior checks while implementing; one complete regression at phase end; no repeated full-suite runs per task/wave unless a new failure or relevant change justifies them. Required authorization, privacy, PostgreSQL concurrency, SMTP and exact-deadline behavior remain covered.

## Test Infrastructure

| Property | Value |
|---|---|
| Framework | Existing PHPUnit 12, Laravel HTTP/Livewire tests, PostgreSQL process races and owned local SMTP capture |
| Config | `phpunit.xml`; actual database must be `trophy_testing`; never reset development |
| Quick run | `php artisan test --compact --filter=<affected class or method>` |
| Full suite | `php vendor/bin/phpunit --colors=never --fail-on-empty-test-suite --fail-on-skipped --fail-on-incomplete` |
| Runtime | PHP 8.5, PostgreSQL 18; no Redis or dependency installation needed |
| Estimated duration | Prior full suite ~75 seconds; new targeted durations unmeasured and recorded during execution |

## Sampling Rate

- After an implementation task: the affected behavior/class tests; repeat only for changed behavior or meaningful failures.
- After a wave: new/affected checks and required gates; reuse still-current passing evidence for unchanged surfaces.
- Once before phase completion/UAT: full suite green, relevant asset build/formatting checks, and one focused browser journey.
- User-requested efficiency supersedes the generic template's repeated full-suite-per-wave sampling. It does not waive privacy, authorization, concurrency or timer checks.

## Per-Task Verification Map

These rows map every behavior-bearing task to its focused check and globally unique threat references. Each mapped file now exists and its checks passed in the final 328-test suite or guarded browser journey; summaries retain focused evidence.

| Task ID | Plan | Wave | Requirement | Threat Ref | Secure Behavior | Test Type | Automated Command | File Exists | Status |
|---|---|---|---|---|---|---|---|---|---|
| 04-01-01, 04-01-02 | 04-01 | 1 | DISC-01; D-01–D-04 | T-04-01, T-04-02 | Admin authorization, preserved workflows and return context, independent badges | feature | `php artisan test --compact --filter=MentorWorkspaceTest` | yes | passed |
| 04-02-01, 04-02-02 | 04-02 | 2 | DISC-01–DISC-05; D-05–D-08 | T-04-03, T-04-04 | Current public eligibility and allowlist, explicit Search, group semantics, safe selected-mentor continuation | feature | `php artisan test --compact --filter=MentorDiscoveryTest` | yes | passed |
| 04-03-01, 04-03-02 | 04-03 | 3 | DISC-04, REQ-01, REQ-02, REQ-06, REQ-08; D-09–D-10 | T-04-05, T-04-06, T-04-07 | Eligible submission, one pending pair, owner-only history/detail/cancel and in-place modal outcome | feature | `php artisan test --compact --filter=MentorshipRequestTest` | yes | passed |
| 04-04-01, 04-04-02 | 04-04 | 4 | REQ-03, REQ-04, REQ-06, REQ-08; D-11–D-12 | T-04-08, T-04-09, T-04-10 | Mentor-only decision, locked terminal transition, participant/admin message policy, platform-only decline note | feature | `php artisan test --compact --filter='MentorshipRequestTest|MentorshipPrivacyTest'` | yes | passed |
| 04-05-01 | 04-05 | 5 | REQ-05, REQ-08 | T-04-11, T-04-12 | Accepted active participants receive freshly resolved, role-labelled contact cards only | feature | `php artisan test --compact --filter=MentorshipPrivacyTest` | yes | passed |
| 04-06-01, 04-06-02 | 04-06 | 6 | REQ-05, MAIL-03, MAIL-04; D-13–D-14 | T-04-13, T-04-14, T-04-15 | Bound recipients, encrypted reference-only jobs, reachable bounded failed-enqueue recovery, fresh eligibility/contact checks and honest SMTP retry semantics | integration | `php artisan test --compact --filter=MentorshipMailTest` | yes | passed |
| 04-07-01, 04-07-02 | 04-07 | 7 | REQ-07, MAIL-04; D-15–D-16 | T-04-16, T-04-17 | Exact UTC day-7/day-14 bounds, expiry precedence, idempotent catch-up and bounded same-event enqueue recovery | integration | `php artisan test --compact --filter=MentorshipTimingTest` | yes | passed |
| 04-08-01 | 04-08 | 8 | REQ-02, REQ-03, REQ-06, REQ-07 | T-04-06, T-04-10, T-04-16, T-04-17, T-04-18 | PostgreSQL process races preserve one pending row and one terminal outcome | PostgreSQL process | `php artisan test --compact --filter='MentorshipConcurrencyTest|PhaseFourAcceptanceTest'` | yes | passed |
| 04-08-02 | 04-08 | 8 | REQ-05, MAIL-03, MAIL-04 | T-04-13, T-04-14, T-04-15, T-04-19 | Real local SMTP capture proves contents/recipients while stale jobs suppress delivery | local SMTP integration | `php artisan test --compact --filter='MentorshipMailTest|PhaseFourAcceptanceTest'` | yes | passed |
| 04-09-01 | 04-09 | 9 | DISC-01–DISC-05, REQ-01–REQ-08 | T-04-20 | One guarded browser journey proves public discovery through private accepted contacts | browser smoke | `node tests/Browser/run-phase-four-acceptance.cjs --smoke && node tests/Browser/run-phase-four-acceptance.cjs --full` | yes | passed |
| 04-09-02 | 04-09 | 9 | DISC-01–DISC-05, REQ-01–REQ-08, MAIL-03–MAIL-04 | T-04-01–T-04-21 | Phase-wide regression, format/build and generated-route drift gate | regression | `php vendor/bin/phpunit --colors=never --fail-on-empty-test-suite --fail-on-skipped --fail-on-incomplete` | yes | passed |

## Wave 0 Requirements

Existing test/tool infrastructure is sufficient. Create substantive test suites and any reused fixture helper within their owning implementation slices before verifying those slices; do not create empty placeholder tests. A focused guarded Phase04 browser runner must pin its own test database/server and clean only owned fixtures. No new framework installation, external mail or development database reset.

## Manual-Only Verifications

| Behavior | Requirement | Why Manual | Instructions |
|---|---|---|---|
| Admin tab/status/action clarity | D-01–04 | Comprehension is subjective | Judge waiting-review default, independent badges, review/back navigation |
| Card/filter usefulness and modal feedback | D-05–12 | Human reading/interaction judgment | One requester/mentor journey with keyboard/focus and narrow-screen check |

Automate authorization, contact privacy, duplicate state, mail contents and timer arithmetic; do not ask humans to repeat those checks.

## Validation Sign-Off

- [x] Final task/plan/wave and threat references mapped by planner
- [x] Every behavior task has a meaningful automated check or explicit dependency that creates its tests
- [x] No three consecutive implementation tasks without automated feedback
- [x] New suites/runner have owners and are created before use
- [x] No watch-mode commands
- [x] Targeted + phase-end full regression recorded during execution
- [x] `nyquist_compliant: true` set only after applicable validation

Approval: validated 2026-10-21. All 15 phase requirements have behavioral checks. Final full suite 328 tests/6350 assertions passed; first run exposed the fixed old navigation-test schema setup. Guarded browser desktop/390px and user screenshot pass are recorded in 04-09-SUMMARY.md. No new coverage gap found; no extra tests generated.

## Validation Audit

- Gaps found: 0
- Resolved: 0
- Escalated: 0
- Automated requirements: 15/15; subjective usability rows passed via user feedback.
