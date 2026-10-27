#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."

# Cloud runs this before switching traffic and restarts workers itself.
php artisan migrate --force --no-interaction
