# Account operations

Public registration chooses a fixed student/startup/mentor role, accepts privacy terms and creates an active account without sending email or marking its email verified. Requesters save private drafts immediately; mentor profile/approval work follows in Phase 3. Mentorship requests/contact cards follow in Phase 4.

Provision administrators using `php artisan trophy:create-admin`: the command prompts for name/email, a hidden confirmed password and privacy consent. It refuses existing email addresses and never converts requester roles.

Configure `TROPHY_SUPPORT_EMAIL` with the real support address before launch. The help page shows contact instructions; no public reset issuance or platform email is used. With no address configured, it honestly asks the user to contact the organization directly.

In `/admin/account-assistance`, find a user by current login email, check their identity outside the platform, tick identity confirmation and optionally write a short note. Create recovery link, copy it from the private page and share it directly. Each replacement invalidates the previous link. Links expire after 48 hours and work once, including concurrent attempts. Never paste links into tickets, screenshots or logs. The user chooses a password; the admin never sees it. Successful recovery revokes all sessions, remember credentials and reset tokens and returns the user to login.

Audit records store issuing administrator, target ID, action, optional note and UTC time. Completion references the issuance ID; its actor identifies the authorizing administrator, not a claim that the administrator chose the password. Audit records are append-only through the application model. Application tokens are stored hashed, excluded from validation flash input and served with no-store/no-referrer headers.

Operators must redact `/reset-password/<token>` paths and the `email` query from reverse-proxy access logs and disable request-body/URL diagnostics for recovery routes. Do not enable production APP_DEBUG or an external request recording service for private credential flows. The app does not configure a production reverse proxy. Client-approved privacy text and the real support address remain launch inputs.

Development taxonomy fixtures: `php artisan db:seed --class=IndustryDomainSeeder` is restricted to local/testing; production categories must be supplied by the operator. Full taxonomy administration follows in Phase 5.
