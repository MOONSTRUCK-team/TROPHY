---
phase: "01"
slug: "foundation-and-ui-direction"
status: draft
nyquist_compliant: false
wave_0_complete: false
created: "2026-10-06"
---

# Phase 01 — Validation Strategy

## Test Infrastructure

- Framework: generated Laravel PHPUnit setup; compatible version resolved during execution.
- Config: phpunit.xml (created by 01-01).
- Quick: `php artisan test --compact --filter=Foundation`
- Full: `php artisan test --compact && npm run build`
- Runtime: not measured; target feedback budget 60 seconds.
- Prerequisites: PHP 8.3+, Composer, PostgreSQL test database, Node/npm; local SMTP capture for integration probe.

## Sampling Rate

Run task-specific automated checks after each task and the full check after each wave. No watch mode. Before phase verification, full suite must pass and manual checks must have evidence.

## Per-Task Verification Map

| Task ID | Wave | Requirement | Threat Ref | Secure Behavior | Automated Command | File Exists | Status |
|---------|------|-------------|------------|-----------------|-------------------|-------------|--------|
| 01-01-01 | 1 | FOUND-03 | T-01-01 | Preserve repository; keep admin unavailable | composer check-platform-reqs && php artisan test --compact --filter=FoundationBoot | No; created in task | Pending |
| 01-01-02 | 1 | FOUND-02 | T-01-02 | Document consent/access constraints | php artisan test --compact --filter=FoundationBoot | Depends on prior task | Pending |
| 01-02-01 | 2 | FOUND-01 | T-01-03 | Public fixtures contain no contacts | php artisan test --compact --filter=FoundationHomepage | No; created in task | Pending |
| 01-02-02 | 2 | FOUND-01 | T-01-03 | Accessible navigation and honest preview | php artisan test --compact --filter=FoundationHomepage && npm run build | Depends on prior task | Pending |
| 01-03-01 | 2 | FOUND-04 | T-01-04 | Console-only mail, no real recipient default | php artisan test --compact --filter=FoundationMail | No; created in task | Pending |
| 01-03-02 | 2 | FOUND-04 | T-01-04 | Local scheduled probe restricted to local/testing | php artisan test --compact --filter=FoundationMail && php artisan schedule:list | Depends on prior task | Pending |
| 01-03-03 | 2 | FOUND-04 | T-01-04 | Designated test inbox; verified sender | Manual human verification checkpoint | External prerequisites | Pending |

## Wave 0 Requirements

- [ ] PHP/Composer/PostgreSQL prerequisites available.
- [ ] phpunit.xml and FoundationBootTest created by first tracer task.
- [ ] FoundationHomepageTest created by 01-02 first task before expansion.
- [ ] FoundationMailTest created by 01-03 first task before expansion.
- [ ] Local SMTP capture documented and available before delivery probe.

## Manual-Only Verifications

- Homepage and navigation at 390/768/1280px; keyboard focus; similar brand colors and readable contrast.
- Wireframes show required public/account journeys without implementing later workflows.
- Documented schema covers every source entity/relationship/state.
- Persist a queue job, drain with a real worker, inspect SMTP capture; fake dispatch alone is insufficient.
- For live delivery: designated inbox, TROPHY sender, verified DNS records, EU provider configuration; record receipt and safe diagnostic evidence, no secrets.

## Validation Sign-Off

All checks remain pending until execution. Planning checks validate the contract, not product behavior. `nyquist_compliant` and `wave_0_complete` remain false until real coverage/infrastructure are verified.
