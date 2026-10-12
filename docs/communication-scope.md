# Communication and account scope

The 2026-10-12 decision restores initial PDF email and request timer scope and supersedes the 2026-10-09 deferral. Historical Phase 2 evidence remains valid for its earlier scope.

Phase 2.1 implements registration confirmation/resend, configurable SMTP, encrypted database jobs and normal self-service 60-minute emailed recovery. Identity-checked audited manual recovery remains a 48-hour fallback using a separate token repository. Replacement/reset/correction invalidate recovery credentials; successful reset revokes all sessions and remember credentials. No verification is fabricated or backfilled. Fresh-launch accounts may log in and save profiles before confirmation. Requests and mentor review submission require active verified eligible accounts plus existing role, profile and consent conditions. Changing that policy is localized in EmailVerificationPolicy.

Delivery attempts distinguish queued, SMTP-submitted, failed and obsolete/cancelled. Submitted is not inbox delivery. Authenticated confirmation displays its own status/retry. Anonymous recovery uses identical responses and help for active/missing/inactive/throttled addresses and has no public attempt lookup. Accounts and saved progress survive mail failures. No raw credentials, SMTP secrets or token links belong in logs or committed documents.

Phase 3 implements all three mentor joining paths, invitation/activation/approval/rejection/change-request and administrator notification emails. Invited/admin-created mentor links retain 14-day validity, binding, cancellation and single-use safeguards. No added administrator approval for student/startup accounts.

Phase 4 implements request/decision emails, accepted private-contact disclosure, 7-day unanswered reminders and 14-day automatic expiry. Pending/declined participants cannot obtain contact details. Accepted cards retain active-account checks. Email disclosure cannot be retracted once received; preserve original privacy boundaries and decide exact implementation in Phase 4.

Mailgun sandbox uses only the specifically authorized test inbox with its accepted dashboard invitation. Private SMTP credentials, actual domain region and sender are operator inputs. Real verification/recovery inbox receipt and link consumption remain a Phase 2.1 checkpoint. Production verified domain/DNS, unrestricted recipients, real support contact and original EU-processing evidence remain Phase 6 launch requirements. Local capture and sandbox evidence do not prove production compliance. No automatic historical notification replay.
