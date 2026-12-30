#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

# The account's default PHP and Node are older than this app needs. Node's path is the one the
# app renders with, so the browser installed below is the one it looks for.
PHP=/usr/local/php84/bin/php
NODE=$(sed -n 's/^REFINERY_RENDERER_NODE_BINARY=//p' .env | tr -d "\"'")
[ -x "$NODE" ] || { echo "Set REFINERY_RENDERER_NODE_BINARY in .env to Node 22's full path" >&2; exit 1; }
PATH="$(dirname "$NODE"):$PATH"
export PATH

git pull --ff-only origin main
$PHP /usr/local/bin/composer install --no-dev --optimize-autoloader --no-interaction
npm ci --no-audit --no-fund
npm run build
# Downloads only when Playwright's version changed.
npx playwright install chromium

$PHP artisan migrate --force
# No db:seed: the seeders create a sample user and reset the adapters' settings.
$PHP artisan config:cache
$PHP artisan route:cache
$PHP artisan view:cache
$PHP artisan queue:restart
