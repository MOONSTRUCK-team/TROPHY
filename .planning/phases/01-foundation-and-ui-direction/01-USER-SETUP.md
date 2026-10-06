# Phase 1 live email setup

Pending checkpoint 01-03-03. Local implementation, tests, PostgreSQL queue, real worker and SMTP capture already pass.

1. Select EU-processing SMTP provider and confirm regional configuration/processing terms.
2. Identify TROPHY sending domain and authorized domain owner. Configure provider-required SPF/DKIM and appropriate DMARC; record safe verification evidence.
3. Put MAIL_HOST, MAIL_PORT, MAIL_SCHEME, MAIL_USERNAME, MAIL_PASSWORD, MAIL_REQUIRE_TLS=true, MAIL_FROM_ADDRESS and MAIL_FROM_NAME in private environment only. Never paste secrets into chat or commit them.
4. Designate an authorized test inbox and explicitly authorize one live delivery check.
5. Follow docs/email-operations.md live command and isolated worker; recipient confirms receipt and sender authentication. Record safe evidence, no secrets or raw personal headers.

FOUND-04, plan 01-03 and Phase 1 remain pending until live verification. Re-run $gsd-execute-phase 1 after setup; resume the checkpoint rather than rebuilding tasks 1–2.
