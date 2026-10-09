# Account operations

Public registration chooses a fixed student/startup/mentor role, accepts privacy terms and creates an active account without sending email or marking its email verified. Requesters save private drafts immediately; mentor profile/approval work follows in Phase 3. Mentorship requests/contact cards follow in Phase 4.

Provision administrators using `php artisan trophy:create-admin`: the command prompts for name/email, a hidden confirmed password and privacy consent. It refuses existing email addresses and never converts requester roles.

Configure `TROPHY_SUPPORT_EMAIL` with the real support address before launch. The help page shows contact instructions; no public reset issuance or platform email is used. With no address configured, it honestly asks the user to contact the organization directly.

In `/admin/account-assistance`, find a user by current login email, check their identity outside the platform, tick identity confirmation and optionally write a short note. Create recovery link, copy it from the private page and share it directly. Each replacement invalidates the previous link. Links expire after 48 hours and work once, including concurrent attempts. Never paste links into tickets, screenshots or logs. The user chooses a password; the admin never sees it. Successful recovery revokes all sessions, remember credentials and reset tokens and returns the user to login.

Audit records store issuing administrator, target ID, action, optional note and UTC time. Completion references the issuance ID; its actor identifies the authorizing administrator, not a claim that the administrator chose the password. Audit records are append-only through the application model. Application tokens are stored hashed, excluded from validation flash input and served with no-store/no-referrer headers.

Operators must redact `/reset-password/<token>` paths and the `email` query from reverse-proxy access logs and disable request-body/URL diagnostics for recovery routes. Do not enable production APP_DEBUG or an external request recording service for private credential flows. The app does not configure a production reverse proxy. Client-approved privacy text and the real support address remain launch inputs.

Development taxonomy fixtures: `php artisan db:seed --class=IndustryDomainSeeder` is restricted to local/testing; production categories must be supplied by the operator. Full taxonomy administration follows in Phase 5.

Account settings at `/account/settings` require the current password and new password confirmation. Other database sessions, remember credentials and outstanding recovery links are revoked while the current session is regenerated and retained. Login email is read-only for users; private contact email is edited independently in requester profiles. Mentor contact editing follows in Phase 3.

Login email correction is available only through the same administrator identity check. It normalizes the new address, rejects collisions atomically, preserves role/status/consent/private contacts, removes any previous verification marker and revokes all old sessions, remember credentials and old/new reset tokens. An append-only audit records administrator, target and UTC time. There is no role-switch feature.

Composer post-autoload-dump republishes installed Filament assets; `php artisan filament:assets` is the manual equivalent. `npm run build` builds both public and administrator styles. Generated vendor assets stay ignored.

Browser acceptance: start a local test-database server on port 8002 with APP_ENV=testing, DB_DATABASE=trophy_testing, APP_URL=http://127.0.0.1:8002 and SESSION_DRIVER=database after migrating that test database. Run `php tests/Support/browser-fixture.php create /private/tmp/trophy-phase2-browser.json`, then `node tests/Browser/phase-two-acceptance.cjs`, then the same fixture helper with `cleanup`. PLAYWRIGHT_MODULE and CHROMIUM_PATH override the existing local runner locations; TROPHY_BROWSER_URL and TROPHY_BROWSER_FIXTURE override the base URL and fixture manifest. The fixture helper explicitly forces trophy_testing and cleanup selects only that run's random prefix. No public test routes or application Playwright dependency are added. Screenshots are local `/private/tmp/trophy-phase2-*.png` artifacts; fixture passwords/contact addresses are synthetic.
