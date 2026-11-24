#!/usr/bin/env bash
# Container entrypoint. Heroku sets DYNO to "web.1", "worker.1", "release.NNN" or "run.NNN".
set -euo pipefail
cd /var/www/html

export PORT="${PORT:-8080}"

# The public domain is canonical even if the platform's APP_URL still names its Heroku hostname.
# Set TROPHY_PUBLIC_URL explicitly when running this image for another deployment.
export APP_URL="${TROPHY_PUBLIC_URL:-https://trophy-fon.moonstruck.io}"

# Heroku Postgres provides DATABASE_URL; Laravel reads DB_URL.
if [ -z "${DB_URL:-}" ] && [ -n "${DATABASE_URL:-}" ]; then
    export DB_URL="$DATABASE_URL"
fi

# Config is cached at boot (not build) because it depends on Heroku config vars.
php artisan config:cache --no-interaction >/dev/null

# Explicit command (e.g. `heroku run bash`, `heroku run php artisan trophy:create-admin`).
if [ "$#" -gt 0 ]; then
    exec "$@"
fi

role="${DYNO:-web}"
role="${role%%.*}"

case "$role" in
    web)
        exec apache2-foreground
        ;;
    worker)
        # Queue worker and the every-minute scheduler share one dyno; if either exits,
        # exit the dyno so Heroku restarts both.
        php artisan queue:work database --queue=account-mail,default --sleep=1 --tries=3 --timeout=30 &
        php artisan schedule:work &
        trap 'kill -TERM $(jobs -p) 2>/dev/null; wait' TERM INT
        set +e
        wait -n
        status=$?
        kill -TERM $(jobs -p) 2>/dev/null
        wait
        exit "$status"
        ;;
    release)
        exec php artisan migrate --force --no-interaction
        ;;
    *)
        echo "Unknown process type: $role" >&2
        exit 1
        ;;
esac
