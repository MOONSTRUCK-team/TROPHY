---
phase: "04"
slug: mentor-discovery-and-mentorship-requests
status: verified
threats_open: 0
asvs_level: 1
register_authored_at_plan_time: true
created: "2026-10-21"
---
# Phase 04 — Security

ASVS L1 verification of the authored plan register. This verifies specified mitigations; it is not a penetration test or production compliance claim. All 22 unique authored references (21 numbered plus shared supply-chain control) are accounted for.

## Trust Boundaries

Public discovery exposes allowlisted professional fields. Authenticated private requests require fresh audience/credential checks; contacts require accepted active participants. Transactional mutations, queue references and SMTP cross separate state/transport boundaries. Test fixtures may touch only trophy_testing and owned private artifacts. Production sender/domain/DNS/EU evidence remains Phase 6.

## Threat Register

| Threat ID | Category | Component | Severity | Disposition | Evidence | Status |
|---|---|---|---|---|---|---|
| T-04-01 | Spoofing / Elevation of privilege | MentorReviews and MentorReview | high | mitigate | MentorReviews/MentorReview fresh authorization and credential checks; MentorWorkspaceTest negative HTTP/Livewire cases. | closed |
| T-04-02 | Tampering | review return/filter/version state | medium | mitigate | MentorReview locked profile/version and allowlisted return context; MentorWorkspaceTest full-page/stale return cases. | closed |
| T-04-SC | Tampering | package installs | high | mitigate | No dependency/browser installation; existing vendor/node_modules/Chromium used. Lockfiles unchanged by phase task work. | closed |
| T-04-03 | Information disclosure | directory/detail responses | high | mitigate | MentorDirectory SQL eligibility plus MentorPublication allowlist; MentorDiscoveryTest private-field and eligibility matrix. | closed |
| T-04-04 | Tampering / Spoofing | filters and selected mentor continuation | medium | mitigate | MentorDirectoryController active filter validation/literal query binding and MentorContinuation named routes; MentorDiscoveryTest malformed filters/continuation. | closed |
| T-04-05 | Spoofing / Elevation of privilege | create/cancel services | high | mitigate | Create/CancelMentorshipRequest fresh identity and relationship checks under MentorshipRequestContext locks; MentorshipRequestTest. | closed |
| T-04-06 | Tampering | duplicate and terminal request state | high | mitigate | mentorship_requests_one_pending_pair partial index, immutable identity/status guard and canonical locks; MentorshipConcurrencyTest duplicate/terminal races. | closed |
| T-04-07 | Information disclosure | requester history/detail/modal | high | mitigate | Owner-scoped history and projection; private response headers/escaped Blade; MentorshipRequestTest and PhaseFourInterfaceTest stale flashed-message case. | closed |
| T-04-08 | Spoofing / Elevation of privilege | incoming/detail/decision actions | high | mitigate | DecideMentorshipRequest and projection fresh caller/credential/receiving-mentor checks; MentorshipPrivacyTest direct denial cases. | closed |
| T-04-09 | Information disclosure | requester projection and decline note | high | mitigate | Explicit noncontact profile array and escaped Blade output; MentorshipPrivacyTest checks profile/message policy and optional note. | closed |
| T-04-10 | Tampering | accept/decline/cancel/expiry | high | mitigate | Expiry-first locked pending decisions and unique event reservation; MentorshipConcurrencyTest competing actions. | closed |
| T-04-11 | Information disclosure | AcceptedContactCard | high | mitigate | AcceptedContactCard current participant/status/account checks; MentorshipPrivacyTest denies admins/inactive/nonaccepted and login fallback. | closed |
| T-04-12 | Tampering / Information disclosure | concurrent account/contact changes | high | mitigate | Shared ordered user/profile/request locks and fresh current fields; MentorshipConcurrencyTest contact update vs accepted delivery. | closed |
| T-04-13 | Information disclosure | SendMentorshipRequestMail | high | mitigate | ShouldBeEncrypted reference-only SendMentorshipRequestMail, fail-closed delivery transport allowlist and fresh delivery guards; MentorshipMailTest queue payload/content and stale-recipient checks. | closed |
| T-04-14 | Repudiation / Tampering | event replay and attempt status | high | mitigate | Unique event_key/recipient, queued/submitted guards and atomic reserve; duplicate SMTP workers and exact family counts. | closed |
| T-04-15 | Information disclosure / Denial of service | enqueue/SMTP/provider failure | medium | mitigate | Three enqueue attempts with saved failure stage/backoff, zero-attempt committed-reservation recovery, three worker tries, savepoint queue insert and sanitized exceptions; real enqueue recovery/SQL fault tests. | closed |
| T-04-16 | Tampering | deadline transitions and HTTP actions | high | mitigate | ProcessDueMentorshipRequests microsecond UTC candidates and expireIfDue before decisions; MentorshipTimingTest exact -1us/equal boundaries. | closed |
| T-04-17 | Repudiation / Denial of service | repeated sweeps/jobs/recovery | high | mitigate | Bounded limit 1–100, expiry-first catch-up, overlap lock, idempotent event keys and same-event recovery; timing/concurrency/mail tests. | closed |
| T-04-18 | Tampering / Denial of service | process-race fixtures | high | mitigate | mentorship-race-worker pre/post-bootstrap test DB guards, random committed ownership and bounded processes/barriers; concurrency tests. | closed |
| T-04-19 | Information disclosure | SMTP capture and worker output | high | mitigate | Reserved loopback SMTP recipients, private owned captures, sanitized class-only worker output and scoped cleanup; real SMTP test. | closed |
| T-04-20 | Tampering / Information disclosure | browser fixture/runner | high | mitigate | Browser fixture pre/post-bootstrap DB/mail/queue guard, private owned manifest before writes, bounded isolated server/browser and dependency-order cleanup; smoke/full passed. | closed |
| T-04-21 | Repudiation | docs/evidence wording | low | accept | Reviewed docs retain at-least-once SMTP, no inbox/contact permanence/WCAG/production claim; human screenshot pass is scoped only. | closed |

## Accepted Risks Log

| Threat | Rationale | Authority | Date |
|---|---|---|---|
| T-04-21 | Evidence wording remains a low-risk procedural review; docs retain tested boundaries and explicitly defer external/production/accessibility certification. | Accepted disposition authored in 04-09-PLAN.md | 2026-10-21 |

SMTP at-least-once replay after transport acceptance/status-commit failure is an explicit system contract, not exactly-once delivery. Already submitted contact mail cannot be retracted. Retention/erasure policy and production infrastructure remain their owning governance/launch work.

## Security Audit

- Threats found: 22
- Closed: 22
- Open: 0
- Depth: ASVS L1 authored-register evidence review; canonical services, schema and negative/process/SMTP/browser evidence inspected.

## Sign-Off

- [x] Every authored threat has a disposition and evidence.
- [x] Accepted low-risk wording review recorded.
- [x] No open blocking threats; status verified.

Post-review correction: code review exposed a missing request-worker transport allowlist (CR-01) and unreachable zero-attempt reservation recovery (WR-01). Both received genuine failing regression tests in 198dc9d before the source fix. Their final validation and commit are recorded in 04-REVIEW-DISPOSITION.md; this register must be read with that ledger.
