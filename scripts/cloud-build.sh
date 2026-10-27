#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."

composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
composer check-platform-reqs --no-dev
npm ci
npm run build
php artisan config:cache
php artisan view:cache
