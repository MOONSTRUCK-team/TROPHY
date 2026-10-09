# Future live email setup — deferred

User decision 2026-10-09 retired checkpoint 01-03-03. No live email is required for the current MVP or launch. Local queue/scheduler/SMTP capture satisfies revised FOUND-04; plan 01-03 is complete under that scope. Live delivery and sender authentication were not verified.

Resume `$gsd-execute-phase 1` for remaining phase-level verification, without rebuilding local mail infrastructure or requesting credentials. Accounts, manually shared mentor links, platform notifications and private accepted contact cards are specified in docs/communication-scope.md and assigned to later phases.

Only if live email is explicitly restored later:

1. Select an EU-processing SMTP provider and confirm regional processing terms/configuration.
2. Obtain TROPHY domain-owner access and provider-specific SPF/DKIM/DMARC evidence.
3. Configure private SMTP credentials/TLS/sender identity; never put secrets in planning files or chat.
4. Obtain a designated recipient and explicit external-send authorization.
5. Follow docs/email-operations.md to deliver one console probe through the isolated queue/worker and obtain safe authentication/receipt evidence.

This is conditional future setup, not a passing result or current execution gate. Restoring email does not automatically restore request timers.
