---
phase: "01"
slug: "foundation-and-ui-direction"
status: in-progress
nyquist_compliant: false
wave_0_complete: true
created: "2026-10-06"
---

# Phase 01 — Validation Strategy

## Test Infrastructure

- Framework: PHPUnit 12.5.38; tested on PHP 8.4.26.
- Config: phpunit.xml (created by 01-01).
- Quick: `php artisan test --compact --filter=Foundation`
- Full: `php artisan test --compact && npm run build`
- Runtime: full 19-test suite 510ms; frontend build 385ms on local development setup.
- Prerequisites: PHP 8.4+, Composer, PostgreSQL test database, Node 22/npm; local SMTP capture for integration probe.

## Sampling Rate

Run task-specific automated checks after each task and the full check after each wave. No watch mode. Before phase verification, full suite must pass and manual checks must have evidence.

## Per-Task Verification Map

| Task ID | Wave | Requirement | Threat Ref | Secure Behavior | Automated Command | File Exists | Status |
|---------|------|-------------|------------|-----------------|-------------------|-------------|--------|
| 01-01-01 | 1 | FOUND-03 | T-01-01 | Preserve repository; keep admin unavailable | composer check-platform-reqs && php artisan test --compact --filter=FoundationBoot | Yes | Passed |
| 01-01-02 | 1 | FOUND-02 | T-01-02 | Document consent/access constraints | php artisan test --compact --filter=FoundationBoot | Yes | Passed |
| 01-02-01 | 2 | FOUND-01 | T-01-03 | Public fixtures contain no contacts | php artisan test --compact --filter=FoundationHomepage | Yes | Passed |
| 01-02-02 | 2 | FOUND-01 | T-01-03 | Accessible navigation and honest preview | php artisan test --compact --filter=FoundationHomepage && npm run build | Yes | Passed |
| 01-03-01 | 2 | FOUND-04 | T-01-04 | Console-only mail, no real recipient default | php artisan test --compact --filter=FoundationMail | Yes | Passed |
| 01-03-02 | 2 | FOUND-04 | T-01-04 | Local scheduled probe restricted to local/testing | php artisan test --compact --filter=FoundationMail && php artisan schedule:list | Yes | Passed |
| 01-03-03 | 2 | FOUND-04 | T-01-04 | Designated test inbox; verified sender | Manual human verification checkpoint | External prerequisites | Pending |

## Wave 0 Requirements

- [x] PHP/Composer/PostgreSQL prerequisites available.
- [x] phpunit.xml and FoundationBootTest created by first tracer task.
- [x] FoundationHomepageTest created by 01-02 first task before expansion.
- [x] FoundationMailTest created by 01-03 first task before expansion.
- [x] Local SMTP capture documented and available before delivery probe.

## Manual-Only Verifications

- Homepage and navigation at 390/768/1280px; keyboard focus; similar brand colors and readable contrast.
- Wireframes show required public/account journeys without implementing later workflows.
- Documented schema covers every source entity/relationship/state.
- Persist a queue job, drain with a real worker, inspect SMTP capture; fake dispatch alone is insufficient.
- For live delivery: designated inbox, TROPHY sender, verified DNS records, EU provider configuration; record receipt and safe diagnostic evidence, no secrets.

## Validation Sign-Off

Local infrastructure and task checks passed: 19 tests/90 assertions, build, real PostgreSQL queue-worker-SMTP captures, browser widths/menu/keyboard and source-model inspection. Wave 0 is complete. Live sender task 01-03-03 remains pending. `nyquist_compliant` stays false until the phase-level validation audit after checkpoint completion; no certification is claimed. See per-plan summaries for evidence and the halted live-sender checkpoint.
