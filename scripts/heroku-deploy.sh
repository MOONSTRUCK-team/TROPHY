#!/usr/bin/env bash
# Build the production image once, push it as web/worker/release and release it on Heroku.
# Usage: HEROKU_APP=<app-name> bash scripts/heroku-deploy.sh
# Requires: docker (buildx), heroku CLI, and `heroku container:login` done once.
set -euo pipefail
cd "$(dirname "$0")/.."

app="${HEROKU_APP:?Set HEROKU_APP to the Heroku app name}"
registry="registry.heroku.com/${app}"
rev="$(git rev-parse --short HEAD)"

if [ -n "$(git status --porcelain)" ]; then
    echo "Warning: working tree has uncommitted changes; they will be included in the image." >&2
fi

# Heroku dynos are linux/amd64; build explicitly for that platform (needed on Apple Silicon).
docker buildx build --platform linux/amd64 --provenance=false \
    -t "${registry}/web" -t "${registry}/worker" -t "${registry}/release" \
    --label "org.opencontainers.image.revision=${rev}" \
    --load .

# Heroku's registry occasionally drops a blob upload (EOF); retry each push.
for process in web worker release; do
    for attempt in 1 2 3; do
        docker push "${registry}/${process}" && break
        [ "$attempt" = 3 ] && exit 1
        echo "Push of ${process} failed, retrying..." >&2 && sleep 5
    done
done

# The release image runs `php artisan migrate --force` before web/worker are switched over.
heroku container:release web worker release --app "$app"

echo "Released ${rev} to ${app}. Check: heroku releases --app ${app} && heroku ps --app ${app}"
