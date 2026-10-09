---
phase: "02"
slug: accounts-and-requester-profiles
status: draft
nyquist_compliant: false
wave_0_complete: false
created: "2026-10-09"
---

# Phase 2 — Validation Strategy

## Test Infrastructure

Existing PHPUnit 12.5/Laravel on PostgreSQL trophy_testing (phpunit.xml). Quick run: php artisan test --compact --filter=Account. Full suite: php artisan test --compact. PHP 8.4 and Node 22 required. Prior Foundation suite 20 tests/94 assertions; no new phase tests have run during planning. Expected focused latency <30 seconds, full <60 seconds; measure during execution.

## Sampling Rate

After each task run its focused command below; after each wave run full PHPUnit and npm run build. Any failed/zero-discovery command blocks advancement. No three tasks without test feedback. All test files below are new and must be created by the same task before running its command; no phantom passing stubs.

## Per-Task Verification Map

| Task | Wave | Requirements | Threats | Secure behavior | Command | State |
|---|---|---|---|---|---|---|
| 02-01-01 | 1 | AUTH-01, AUTH-02, AUTH-03, AUTH-05, AUTH-06 | T-02-01, T-02-02 | A real student registers and reloads protected setup; consent/version/hash persist, email_verified_at stays null; duplicate/admin injections rejected; no business mail. | php artisan test --compact --filter='AccountRegistration' | pending; task creates test |
| 02-01-02 | 1 | AUTH-01, AUTH-02, AUTH-03, AUTH-05, AUTH-06 | T-02-01, T-02-02 | Startup/mentor registration routes correctly; mentor cannot use requester setup; login/logout secure; all protected requests reject stale/inactive sessions and admin role spoofing. | php artisan test --compact --filter='Account' | pending; task creates test |
| 02-02-01 | 2 | PROF-01, PROF-02, PROF-03, PROF-04 | T-02-03, T-02-04 | Student draft saves/reloads, missing-field guidance updates and actual required fields control eligibility; optional biography/phone do not block. | php artisan test --compact --filter='StudentProfile' | pending; task creates test |
| 02-02-02 | 2 | PROF-01, PROF-02, PROF-03, PROF-04 | T-02-03, T-02-04 | Both requester forms persist all scoped fields, completion indicator works and eligible/ineligible results match active account plus actual valid fields. | php artisan test --compact --filter='Profile|RequesterEligibility' | pending; task creates test |
| 02-03-01 | 3 | AUTH-04, AUTH-06 | T-02-05, T-02-06, T-02-07 | Admin creates one manual URL, user sets password and all old sessions/reset tokens cease working; no automated email or public token generator. | php artisan test --compact --filter='ManualPasswordRecovery|AdminAccountAssistance' | pending; task creates test |
| 02-03-02 | 3 | AUTH-04, AUTH-06 | T-02-05, T-02-06, T-02-07 | Support guidance works with/without config; expiry, regeneration and concurrent replay cannot bypass single-use semantics; token absent from audit/debug output. | php artisan test --compact --filter='Recovery' | pending; task creates test |
| 02-04-01 | 4 | AUTH-03, AUTH-04, AUTH-06, PROF-01, PROF-02, PROF-03, PROF-04 | T-02-08, T-02-09 | Current-password change retains current authenticated session while foreign sessions/remember token and issued recovery link are invalidated. | php artisan test --compact --filter='AccountSettings|CredentialSessions' | pending; task creates test |
| 02-04-02 | 4 | AUTH-03, AUTH-04, AUTH-06, PROF-01, PROF-02, PROF-03, PROF-04 | T-02-08, T-02-09 | Administrator email correction is audited and revokes credentials without changing private contact email; all Phase 2 workflows pass full suite/build/browser checks. | php artisan test --compact --filter='AdminEmailChange|PhaseTwoAcceptance' | pending; task creates test |

## Wave 0 Requirements

Existing framework/config suffices. Execution verifies PostgreSQL connection before work. Each task creates its own focused test file and fixtures before sampling; no separate scaffolding-only plan. Database-session and race tests explicitly override array session/test transaction behavior. Browser script is authored in 02-04-02 and uses temporary Playwright installation or execution-time dependency setup.

## Manual/Browser Verification

Inspect 390/768/1280 private account screens, role selection, missing-field/complete notices, keyboard focus/error summary and single-use admin URL display. Browser evidence may be collected by executor; no client approval assumed. Real support address and approved privacy-terms content remain operator launch inputs. Do not require live email.

## Sign-off

Draft only: execution must fill real test outcomes, runtime/latency and browser observations, then update validation status. nyquist_compliant remains false until verified. No planning-time assertion of passing implementation.
