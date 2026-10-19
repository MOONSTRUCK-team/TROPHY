---
phase: "03"
slug: mentor-onboarding-and-consent
status: draft
nyquist_compliant: false
wave_0_complete: false
created: "2026-10-19"
---

# Phase 3 — Validation Strategy

## Test Infrastructure

| Property | Value |
|---|---|
| Framework | Existing PHPUnit 12 / Laravel 13, PostgreSQL |
| Config | phpunit.xml, tests/TestCase.php |
| Test database | trophy_testing only; never migrate/reset development trophy for tests |
| Runtime | PHP 8.4 and Node 22; shell defaults must not be assumed |
| Quick run | /opt/homebrew/opt/php@8.4/bin/php artisan test --compact tests/Feature/MentorProfileTest.php (created by owning plan) |
| Full suite | /opt/homebrew/opt/php@8.4/bin/php artisan test --compact |
| Other checks | vendor/bin/pint --test; npm run build; git diff --check |
| Baseline | Prior phase 72 tests/550 assertions passed; no Phase 3 test result claimed |

## Sampling Rate

- After each task: its focused owning tests. Commands must fail on missing files, zero discovery or skipped-only runs.
- After each wave: full suite once, including prior account/email/profile regressions.
- Before UAT: full suite green, browser journeys at 390/768/1280, and real database/local SMTP evidence.
- Target focused feedback under 30 seconds; full suite ceiling 600 seconds. Separate race processes have bounded startup and execution deadlines.

## Per-Task Verification Map

Exact task ownership and execution waves. Every PHPUnit target uses `--fail-on-empty-test-suite --fail-on-skipped --fail-on-incomplete`; the shell propagates ordinary nonzero exits.

| Task ID | Wave | Requirements | Secure behavior | Exact automated target | Status |
|---|---:|---|---|---|---|
| 03-01-01 | 1 | MENT-01/02/04 | Fixed-owner private draft, grouped Save, active credential session | `MentorProfileTest.php --filter 'draft\|registration\|ownership\|availability'` | pending creation |
| 03-02-01 | 2 | MENT-01/02/04 | Complete verified consenting automatic pending; active unique taxonomies; fresh-admin catalog | `MentorProfileTest.php --filter 'complete\|pending\|taxonomy\|expertise\|support\|domain\|administrator'` | pending creation |
| 03-03-01 | 3 | MENT-03 | Independent withdraw/restore and allowlisted projection | `MentorPublicationTest.php --filter 'consent\|publication\|projection\|private'` | pending creation |
| 03-03-02 | 3 | MENT-01/03 | Approved complete edit; incomplete rollback; stale withdrawal protection | `MentorPublicationTest.php --filter 'approved\|incomplete\|pending\|rejected\|stale\|withdraw'` | pending creation |
| 03-04-01 | 4 | MENT-05, MAIL-01 | Exact-version approval; immutable audit; encrypted dedicated outcome | `MentorReviewTest.php`, `MentorMailDeliveryTest.php --filter 'approve\|version\|outcome\|encrypted\|recipient'` | pending creation |
| 03-05-01 | 5 | MENT-04/05/10/11, MAIL-01/02 | Explicit reopen, private messages, authoritative hide, event/recipient dedupe | `MentorReviewTest.php`, `MentorMailDeliveryTest.php --filter 'changes\|reject\|reopen\|hide\|pending\|deduplic\|stale'` | pending creation |
| 03-06-01 | 6 | MENT-06/08 | Fixed 14-day hashed invitation issuance, honest transport/lifecycle landing | `MentorInvitationTest.php --filter 'issue\|fixed\|fourteen\|landing\|mail\|transport'` | pending creation |
| 03-07-01 | 7 | MENT-07/08 | New/existing acceptance, credential preservation, rejection barrier and lifecycle races | `MentorInvitationTest.php`, `MentorConcurrencyTest.php --filter 'accept\|existing\|partial\|rejected\|inactive\|cancel\|regenerate\|redeem\|registration'` | pending creation |
| 03-08-01 | 8 | MENT-09 | Minimal hidden invited account and activation-purpose mail/landing | `MentorActivationTest.php --filter 'create\|name\|email\|invited\|hidden\|landing\|mail'` | pending creation |
| 03-09-01 | 9 | MENT-01/03/09 | Recipient-bound activation, mentor check/consent, creator/performer and activation races | `MentorActivationTest.php`, `MentorConcurrencyTest.php --filter 'activate\|complete\|checked\|consent\|creator\|performer\|resume\|regenerate\|concurrent'` | pending creation |
| 03-10-01 | 10 | MENT-01–11, MAIL-01/02 | trophy_testing integrated paths, all races and real database-worker/local SMTP | `PhaseThreeAcceptanceTest.php`, `MentorConcurrencyTest.php`, `MentorMailDeliveryTest.php` | pending creation |
| 03-11-01 | 11 | UI paths for MENT-01/03–11, MAIL-01/02 | Fast isolated fixture/runner/server smoke before full responsive journey | `run-phase-three-acceptance.cjs --smoke`, then `--full` | pending creation |
| 03-12-01 | 12 | Operational contract for MENT-01/03/05–11, MAIL-01/02 | Exact current behavior and later-phase boundaries; no secret/readiness overclaim | focused `rg` assertions plus `git diff --check` | pending update |

## Wave 0 Requirements

- Create proposed tests/factories and isolated browser fixtures in their owning vertical slices; no stub-only test is acceptance evidence.
- Reuse existing PHPUnit, local SMTP capture and PostgreSQL process-race helpers; no new framework installation required.
- Browser runner is external and was absent at planning start. Execution must resolve an installed Playwright/Chromium or explicitly install a bounded throwaway runner under /private/tmp before browser checks; record missing tooling as a blocker rather than success.
- Guard every external process and fixture against development database use; clean up only fixtures/captures created by that run.

## Required Race and Privacy Proof

- Competing redemption; cancel/regenerate vs redemption; new-user registration vs invitation acceptance.
- Pending save vs administrator approval of a captured version; conflicting administrator decisions.
- Withdraw consent vs stale form save; hiding vs renewed consent; duplicate completion/worker events.
- Assert no public contact/internal-note/credential leakage, no role conversion or existing password reset, no forged consent, no obsolete recipient/job delivery.
- Drain a real persisted mentor job to local reserved-.test SMTP and inspect MIME plus terminal attempt state; mail fakes alone are insufficient.

## Manual-Only Verification

Grouped form readability, focus/error announcements, status/review-conflict guidance and mentor-facing explanations receive final user UAT. Automated assertions still cover state, access, leakage, overflow and keyboard behavior. No new live sandbox email is authorized or required.

## Validation Sign-Off

- [ ] Final plans map every task to a specific automated command and failure condition.
- [ ] All 13 phase requirements and 16 decisions have behavioral coverage.
- [ ] Missing test references have an owning earlier/same tracer task.
- [ ] No watch mode, skipped-only acceptance or zero-discovery success.
- [ ] Required PostgreSQL races, local SMTP and browser checks passed during execution.

Approval: pending plan-check and implementation evidence. This strategy is not a claim of completed tests.
