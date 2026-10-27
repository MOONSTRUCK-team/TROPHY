# Laravel Cloud

Deploy with the project's [official Laravel Cloud skill](../.agents/skills/deploying-to-cloud/SKILL.md) and `./vendor/bin/cloud`. The CLI is a development dependency; Resend is a production dependency. Run `composer install` locally to get both. Boost is optional and is not required for this deployment.

## One-time account steps

1. Sign in to Laravel Cloud, connect the consortium's GitHub repository, and authenticate the local CLI with `./vendor/bin/cloud auth -n`.
2. Connect a Resend account in Cloud's organisation settings and verify a sending domain. Choose Ireland for EU sending. The domain owner adds the DNS records Cloud provides. This OAuth/domain verification step is currently dashboard-only; the CLI can attach email after verification.
3. Give the deployment agent the Cloud organisation, target environment, approved EU region/compute budget, final URL and real support address. Keep credentials out of chat and Git.

Then ask: **“Use the deploying-to-cloud skill to configure and deploy TROPHY from chore/laravel-cloud using docs/laravel-cloud.md.”** The installed skill becomes available for discovery on the next turn.

## Settings for the deployment agent

Use CLI help before each operation; discover resource IDs rather than guessing them. Read/select the application and environment before making changes. Use the existing app if there is one. New resources incur charges: establish the region and compute budget before creating them.

| Setting | Value |
|---|---|
| Git branch | `chore/laravel-cloud` until merged; switch to `main` after merge |
| PHP | 8.5; actual runtime must satisfy Composer's 8.5.12 minimum |
| Node | 22, patched current release (at least 22.12) |
| Database | PostgreSQL 18, same EU region as compute; confirm availability with `database:types` |
| Build command | `bash scripts/cloud-build.sh` |
| Deploy command | `bash scripts/cloud-deploy.sh` |
| Octane | Disabled |
| Sessions/cache/queue | `database`; no Valkey resource needed |
| Replicas | Start with one; keep scale-to-zero disabled for the existing persistent queue worker |
| Scheduler | Enable on the app cluster; Cloud invokes `schedule:run` every minute |
| Mail | Attach Resend using a verified sender; Cloud injects its key and mail settings |

Use `.env.cloud.example` for non-secret application settings, replacing `APP_URL` and `TROPHY_SUPPORT_EMAIL`. Cloud supplies `APP_KEY` and attached PostgreSQL credentials. Preserve the key on subsequent deployments. Do not copy `.env` from this computer, or override injected database/mail variables with local defaults. Keep `FOUNDATION_PROBE_SCHEDULE=false`.

Configure one Cloud-managed background worker using the existing database connection and both queues:

```sh
php artisan queue:work database --queue=account-mail,default --sleep=1 --tries=3 --timeout=30
```

Use `background-process:create` (type `worker` or the equivalent custom command), and enable the scheduler with `instance:update`. Inspect existing processes before creating a duplicate. Cloud manages process restarts: do not add queue restarts, cron or Supervisor setup to the deployment. The present app does not store user uploads, so no object-storage bucket is required. Persistent accounts, sessions, jobs and cache live in PostgreSQL. Logs go to stderr. Laravel already recognises Cloud's trusted proxy environment.

Configure the environment and its resources before the first deployment; avoid a convenience `ship` flow that deploys before the required environment/worker settings have been set. After every deployment, run `deploy:monitor`, then check `/up`, login, queue health and scheduler execution. Provision the first administrator with the existing `trophy:create-admin` command through a private operator session; never seed demo users in production.

## Domain and email

The initial `.laravel.cloud` URL can be used for smoke checks. For the final website address, use `domain:create`, have the DNS owner add the returned records, then use `domain:verify`; Cloud provisions HTTPS. Set `APP_URL` to that final HTTPS address and redeploy before issuing real invitation/reset links.

Use a verified sender such as `noreply@notifications.example.org`. Resend's integration injects `MAIL_MAILER=resend`, `RESEND_API_KEY`, `MAIL_FROM_ADDRESS` and `MAIL_FROM_NAME`. Remove any custom `MAIL_MAILER=log`/`smtp` override before attaching it. Existing mail jobs and templates work with the installed SDK. Resend is billed separately; an Ireland sending region is not a guarantee that every provider operation stays in the EU—review the provider arrangements already required by the handoff.

A monitored support mailbox remains separate from automated sending. Test actual verification, recovery and invitation delivery to an agreed inbox after launch configuration.

The remaining backup/restore, monitoring and handover checks are in [deployment-handoff.md](deployment-handoff.md). This branch prepares deployment; it does not claim a live launch.

Sources: [Cloud skill](https://github.com/laravel/agent-skills/tree/main/laravel-cloud/skills/deploying-to-cloud), [Cloud email](https://laravel.com/cloud/docs/resources/email), [workers](https://laravel.com/cloud/docs/workers), [scheduler](https://laravel.com/cloud/docs/scheduled-tasks), [domains](https://laravel.com/cloud/docs/domains).
