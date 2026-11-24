# Heroku (Docker) deployment

TROPHY is one server-rendered Laravel app: the "frontend" (Blade/Livewire/Filament + Vite assets) is served by the same process, so it is a single Heroku app plus Heroku Postgres. The image is built from `Dockerfile` and pushed with `scripts/heroku-deploy.sh`.

One image, three process types (selected by `docker/start.sh` from `$DYNO`):

| Process | Runs |
|---|---|
| `web` | Apache + PHP 8.5 on `$PORT` |
| `worker` | `queue:work database --queue=account-mail,default` **and** `schedule:work` (minute scheduler) |
| `release` | `php artisan migrate --force` before each release goes live |

## One-time setup

```sh
heroku create <app> --stack container --region eu
heroku addons:create heroku-postgresql:<plan> --app <app>
heroku config:set --app <app> \
  APP_KEY="base64:$(openssl rand -base64 32)" \
  APP_URL=https://trophy-fon.moonstruck.io \
  TRUSTED_PROXIES='*' DB_SSLMODE=require \
  SESSION_DRIVER=database SESSION_SECURE_COOKIE=true CACHE_STORE=database QUEUE_CONNECTION=database \
  LOG_LEVEL=warning FOUNDATION_PROBE_SCHEDULE=false \
  MAIL_MAILER=resend RESEND_API_KEY=<secret> MAIL_FROM_ADDRESS=<verified-sender> MAIL_FROM_NAME=TROPHY \
  TROPHY_SUPPORT_EMAIL=<support-address>
heroku container:login
```

`APP_KEY` is generated once and must be preserved. `DATABASE_URL` comes from the Postgres add-on and is mapped to `DB_URL` at boot. Config is cached at container start, so `heroku config:set` takes effect on the restart it triggers.

The container sets `APP_URL` to `https://trophy-fon.moonstruck.io` before caching
configuration, overriding a stale Heroku-hostname `APP_URL`. Set `TROPHY_PUBLIC_URL`
to the public HTTPS origin when reusing this image for a different deployment.
Production URL generation also uses this configured origin for web requests and
background workers, including freshly generated signed verification links. Existing
emails cannot be edited; request a new confirmation/reset message rather than
rewriting the hostname of a signed link.

## Deploy

Every push/merge to `main` builds and releases automatically via [.github/workflows/heroku-deploy.yml](../.github/workflows/heroku-deploy.yml) (repository secret `HEROKU_API_KEY`; also runnable manually from the Actions tab). Manual deploy from a machine:

```sh
HEROKU_APP=<app> bash scripts/heroku-deploy.sh
heroku ps:scale web=1 worker=1 --app <app>   # first time only
heroku run php artisan trophy:create-admin --app <app>   # first time only, interactive
```

The script builds for `linux/amd64` (required on Apple Silicon), pushes `web`, `worker` and `release`, and runs `heroku container:release web worker release`.

## Domain

```sh
heroku domains:add trophy-fon.moonstruck.io --app <app>
heroku certs:auto:enable --app <app>
```

Point `trophy-fon` as a CNAME to the DNS target Heroku prints. If the DNS is on Cloudflare, use "DNS only" until Heroku ACM issues the certificate; if proxied afterwards, use SSL mode Full (strict).

## Checks after deploy

`heroku releases` (release phase succeeded), `heroku ps` (web and worker up), `/up`, public pages, `/admin/login`, `heroku logs --tail --dyno worker` shows `trophy:archive-expired-opportunities` each minute, then registration/recovery mail to an agreed inbox. Remaining backup/monitoring obligations are in [deployment-handoff.md](deployment-handoff.md).
