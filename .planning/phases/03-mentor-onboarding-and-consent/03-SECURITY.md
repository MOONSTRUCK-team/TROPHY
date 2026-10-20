---
phase: "03"
slug: mentor-onboarding-and-consent
status: verified
threats_open: 0
threats_total: 25
threats_closed: 25
asvs_level: 1
register_authored_at_plan_time: true
created: "2026-10-20"
---

# Phase 3 — Security

ASVS L1 verification of the authored register:24 slice threats and one shared package-install threat. All planned mitigations were found in source and corroborated by passing behavioral evidence. This is the workflow's authored-register L1 short-circuit; no deeper specialist audit is claimed.

## Trust Boundaries

Private owner/admin commands; credential email/anonymous redemption; public allowlisted projection; encrypted database queue/local SMTP; isolated fixture/process/browser artifacts; operator documentation.

## Threat Register

| Threat ID | Category | Component | Severity | Disposition | Planned mitigation | Implementation/test evidence | Status |
|---|---|---|---|---|---|---|---|
| T-03-01 | Elevation of privilege | SaveMentorProfile | high | mitigate | Reload active owner/current session under User/profile locks; guard lifecycle fields; test cross-owner denial. | SaveMentorProfile.php; MentorProfileTest | closed |
| T-03-02 | Information disclosure | mentor account page | high | mitigate | Private middleware and owner-only profile load; no public serialization. | MentorProfileController.php; PrivateAccountResponse; MentorProfileTest | closed |
| T-03-SC | Tampering | package installs | high | mitigate | No new package install; preserve lockfiles. | Original Phase03 slices added no dependencies. Separately authorized runtime commit 9a0064d raises PHP platform to ^8.5; composer.lock package names, versions and source references are unchanged. Browser tooling still resolves installed packages only. | closed |
| T-03-03 | Tampering | profile taxonomy sync | medium | mitigate | Validate active IDs, unique pivots and sync in locked transaction. | SaveMentorProfile.php taxonomy shared locks and unique pivots; MentorProfileTest | closed |
| T-03-04 | Elevation of privilege | MentorTaxonomies | high | mitigate | Fresh active-admin authorization in page and service mutations. | ManageMentorTaxonomy.php fresh administrator check; MentorProfileTest | closed |
| T-03-05 | Tampering | consent/save race | high | mitigate | Owner locks and expected versions; explicit race coverage in Plan 10. | SetMentorConsent.php/SaveMentorProfile.php versions; MentorConcurrencyTest | closed |
| T-03-06 | Information disclosure | public projection | high | mitigate | Explicit allowlist and negative leakage tests. | MentorPublication.php explicit projection; MentorPublicationTest | closed |
| T-03-07 | Tampering | ReviewMentorProfile | high | mitigate | Fresh authorization, locks, exact version and completeness. | ReviewMentorProfile.php locked current version; MentorReviewTest | closed |
| T-03-08 | Information disclosure | mentor outcome mail | high | mitigate | Separate typed encrypted job, escaped templates and current recipient recheck. | SendMentorMail.php encrypted typed jobs and escaped outcome; MentorMailDeliveryTest | closed |
| T-03-09 | Tampering | review/hide transitions | high | mitigate | Fresh admin, exact version, separate state fields and stale rejection. | ReviewMentorProfile.php/ManageMentorVisibility.php; MentorReviewTest | closed |
| T-03-10 | Information disclosure | messages/mail | high | mitigate | Separate message/internal note, escaped surfaces and recipient recheck. | Separate mentor_message/note and escaped templates; MentorReviewTest/MentorMailDeliveryTest | closed |
| T-03-11 | Spoofing | invitation credential | high | mitigate | Secure hash/generation/recipient/purpose/expiry binding; no plaintext metadata. | ManageMentorInvitation.php random digest/recipient/generation/expiry; MentorInvitationTest | closed |
| T-03-12 | Information disclosure | landing/mail | high | mitigate | Encrypted job, private headers and generic terminal screens. | Private credential headers and encrypted job/proof cookie; MentorInvitationTest | closed |
| T-03-13 | Spoofing | AcceptMentorInvitation | high | mitigate | Hash/generation/recipient/purpose binding and exact-email login branch. | AcceptMentorInvitation.php fixed identity and one-use locks; MentorInvitationTest/MentorConcurrencyTest | closed |
| T-03-14 | Elevation of privilege | existing account | high | mitigate | Active Mentor only; preserve password/role; rejected barrier. | AcceptMentorInvitation.php exact active Mentor; password/history regression tests | closed |
| T-03-15 | Elevation of privilege | CreateMentorAccount | high | mitigate | Fresh admin, normalized uniqueness, fixed Invited/Mentor and no conversion. | CreateMentorAccount.php fresh admin/normalized uniqueness/Invited role; MentorActivationTest | closed |
| T-03-16 | Repudiation | creation attribution | high | mitigate | Immutable creator/activation references; no mentor-action claim. | AdminActionLog immutable events and creator/performer; MentorActivationTest | closed |
| T-03-17 | Spoofing | ActivateMentorAccount | high | mitigate | Bound hash/purpose/generation/recipient and one-time lock. | ActivateMentorAccount.php bound one-time credential; MentorActivationTest/MentorConcurrencyTest | closed |
| T-03-18 | Repudiation | delayed preapproval | high | mitigate | Creator authorizer, mentor performer, version/credential references. | SaveMentorProfile.php creator/performer/issuance attribution; MentorActivationTest | closed |
| T-03-19 | Tampering | concurrency suite | high | mitigate | trophy_testing assertion, committed fixtures, barriers/timeouts and exact invariants. | Guarded committed bounded worker fixtures;14 passing MentorConcurrencyTest scenarios | closed |
| T-03-20 | Information disclosure | SMTP captures | high | mitigate | Reserved recipients, redacted errors and run-owned cleanup. | Owned loopback reserved-test MIME capture, sanitized failures and narrow cleanup; real SMTP test passed | closed |
| T-03-21 | Tampering | browser fixture | high | mitigate | Hard test DB/env assertion and random-prefix cleanup. | mentor-browser-fixture.php env/database assertions and random-prefix cleanup; smoke/full passed | closed |
| T-03-22 | Information disclosure | screenshots/errors | high | mitigate | Private run-owned paths and URL/token redaction. | Private0700 directories/0600 screenshots and redacted runner errors; full passed | closed |
| T-03-23 | Information disclosure | operations docs | high | mitigate | No secrets/token URLs; reference private config only. | Four documentation files scanned for credential patterns; no token URLs/secrets | closed |
| T-03-24 | Repudiation | status/readiness claims | medium | mitigate | Exact queued/submitted terminology and Phase 6 obligations. | Docs separate submitted/inbox and Phase6 production obligations; content checks passed | closed |

## Accepted Risks Log

No accepted risks. All25 authored threats were mitigated; no threat was silently accepted or transferred.

## Evidence and scope

Full server regression245 tests/4498 assertions passed; after shared feedback UI correction128 relevant PHP tests/2184 assertions passed.14 real PostgreSQL process races,6 typed encrypted mentor events through database workers/local SMTP, and41 UI criteria at390/768/1280 passed. See Plans10/11 summaries for commands and private artifacts. No external send or production DNS/domain/EU readiness is claimed. Human UAT/flagged edge classification remain separate.

## Security Audit Trail

| Audit Date | Threats Total | Closed | Blocking open | Run By |
|---|---:|---:|---:|---|
| 2026-10-20 |25|25|0|Orchestrator, authored-register ASVS L1 source/test verification|

## Sign-Off

- [x] Every threat has a mitigation disposition and source/test evidence.
- [x] No accepted risks.
- [x] threats_open:0 confirmed.
- [x] status:verified.

Approval: verified controls. Human experience acceptance is recorded in 03-UAT.md (14 manual passes, six automated passes); the separate admin-clarity improvement is scheduled first in Phase 04.

## Runtime and UAT evidence refresh — 2026-10-20

The active `verify:post` security hook remains ASVS L1 with an authored plan-time register: 25 unique threats, 25 closed, zero blocking open. The workflow's L1 short-circuit applies; no L2/L3 audit or new threat scan is claimed. Existing closed dispositions and the no-accepted-risks ledger are preserved.

Source checks retain locked owner/admin/version boundaries, recipient/purpose/generation checks, encrypted after-commit jobs, explicit public projection, and the fixture's environment/config/actual-database checks for `trophy_testing`. The runtime runner's only change is resolving `TROPHY_PHP` or `php`; its test-database guard, private artifacts and redacted diagnostics remain. `026b997` changes panel theme configuration only and preserves authentication, active-account, credential-version and private-response middleware.

The runtime-upgrade record `storage/app/private/runtime-upgrade-20261020T120218Z/upgrade-result.json` reports PHP 8.5.11/PostgreSQL 18.6, 257 tests/5185 assertions, 41 responsive browser criteria and a preserved development snapshot. These are reused results; the parent owns final regression after the light-mode change. The platform/lock diff has no added package or changed package version/reference; the phpdotenv source/dist repository URL changes with its existing version/reference retained. This audit installed nothing and sent no external email.

## Security Audit 2026-10-20

| Metric | Count |
|---|---|
| Threats found | 25 |
| Closed | 25 |
| Open | 0 |
