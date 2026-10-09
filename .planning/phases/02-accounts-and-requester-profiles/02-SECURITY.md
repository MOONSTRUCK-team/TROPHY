---
phase: "02"
slug: accounts-and-requester-profiles
status: verified
threats_open: 0
asvs_level: 1
register_authored_at_plan_time: true
created: "2026-10-09"
---
# Phase 2 — Security

Inline ASVS L1 review of all four authored threat models, concrete source boundaries and passing tests; no independent auditor claim.

## Trust boundaries
Public registration never permits administrator role; private profiles resolve through the authenticated owner; administrator actions require active-admin service authorization and identity confirmation; recovery URLs bind random hashed tokens to active target accounts. Credential changes serialize on the same user row and commit revocation/audit together. Persistent Filament/Livewire auth middleware checks active status and credential version.

## Threat register

| Threat ID | Severity | Disposition | Mitigation and evidence | Status |
|---|---|---|---|---|
| T-02-01 | high | mitigate | Public role allowlist, hashed passwords, explicit consent; AccountRegistrationTest | closed |
| T-02-02 | high | mitigate | Normalized unique DB email index, throttled generic login, active/version guards, internal destination allowlist; AccountAccessTest and concurrent registration | closed |
| T-02-03 | high | mitigate | Owner-scoped validated profile updates, fresh data completion and version recheck under lock; RequesterEligibilityTest | closed |
| T-02-04 | medium | mitigate | Draft supplied-value validation, escaped private forms, public projection excludes contacts; Student/StartupProfileTest | closed |
| T-02-05 | high | mitigate | Fresh active-admin authorization, required identity check, optional bounded note and append-only audit; AdminAccountAssistanceTest | closed |
| T-02-06 | high | mitigate | Target row lock, atomic hashed-token consume, credential-version/remember/session/reset revocation; real-cookie and two-process tests | closed |
| T-02-07 | high | mitigate | Hash-only storage, no token in audit or validation flash, private issuer display, no-store/no-referrer on valid and error paths; RecoverySecurityTest; proxy log handling documented | closed |
| T-02-08 | high | mitigate | Current password rechecked under user lock, preserve-current mode regenerates session and removes foreign sessions/tokens; CredentialSessionsTest and two browser contexts | closed |
| T-02-09 | high | mitigate | Identity-checked active admin, normalized unique email constraint, transaction rollback, independent contact/role preservation and audit; AdminEmailChangeTest and mixed registration/correction race | closed |

## Accepted risks
No accepted application threat. Production reverse-proxy URL redaction and disabling diagnostic request recording are operator deployment requirements described in docs/account-operations.md; production hosting was not part of this local phase execution. No security certification is implied.

## Sign-off
Nine authored threats mitigated; zero blocking threats open. Browser found and verified correction of duplicated persistent session middleware. No automatic email delivery, public recovery issuer, fixed provisioned real credentials, role conversion, or email verification fabrication.

## Security Audit 2026-10-09

| Metric | Count |
|---|---|
| Threats found | 9 |
| Closed | 9 |
| Open | 0 |
