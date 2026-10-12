---
phase: "01"
slug: foundation-and-ui-direction
status: verified
threats_open: 0
asvs_level: 1
register_authored_at_plan_time: true
created: "2026-10-09"
---

# Phase 01 — Security

Verified inline under the Codex skill adapter. This is a check of the four planned foundation threats, not a certification of future account/request features or deployed production infrastructure.

## Trust Boundaries

| Boundary | Data/control |
|---|---|
| Public HTTP → homepage service → Blade | Allowlisted public sample fields; no contact/message values; production samples disabled |
| Public HTTP → administration | No Filament panel registered; /admin and /admin/login return 404 |
| Console → persisted probe queue → loopback SMTP | Explicit authorized reserved recipient; local/testing guard; isolated foundation-probes queue |
| Private environment/capture → repository | .env and private capture MIME ignored and not tracked |

## Threat Register

| Threat ID | Category | Component | Severity | Disposition | Mitigation and evidence | Status |
|---|---|---|---|---|---|---|
| T-01-01 | Information disclosure / tampering | Scaffold and private configuration | high | mitigate | Git history/source preservation; .env/private MIME ignored and untracked; no source PDF changes | closed |
| T-01-02 | Elevation of privilege | Admin and future authorization | high | mitigate | FoundationBootTest admin routes 404; no panel provider; model/communication contracts specify roles, consent and accepted contact access | closed |
| T-01-03 | Information disclosure / spoofing | Public homepage samples | high | mitigate | HomepagePreview allowlist; FoundationHomepageTest private email/phone/message exclusions, forced production sample denial and honest empty states | closed |
| T-01-04 | Information disclosure / abuse | Diagnostic mail and scheduler | high | mitigate | FoundationMailTest explicit authorization, reserved recipients, no public sender, production guard and opt-in scheduling; real loopback console/scheduled delivery; no credentials in Git | closed |

## Accepted Risks Log

No accepted risks. Live EU sender/provider/DNS/inbox verification is deferred scope, not an accepted unmitigated foundation threat. Diagnostic --live remains an explicit console-only future tool requiring credentials/TLS/authorization; no business flow uses it and no live send occurred.

## Audit Trail

| Date | Total | Closed | Open | Scope |
|---|---|---|---|---|
| 2026-10-09 | 4 | 4 | 0 | Planned foundation register, ASVS L1 depth; source inspection, behavioral tests and local integration |

## Sign-Off

- [x] All planned threats have a mitigation disposition and evidence.
- [x] No blocking threat remains; threats_open is zero.
- [x] Private environment and captured messages remain ignored.
- [x] status is verified; no future domain/production security claim.
