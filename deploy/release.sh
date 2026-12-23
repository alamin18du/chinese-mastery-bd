#!/usr/bin/env bash
# Install or update on the server. The API must be running, because the website build reads content from it.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT/backend"
composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan db:seed --force          # adds missing base data only, never overwrites
php artisan storage:link --force
php artisan config:cache && php artisan route:cache
php artisan queue:restart
cd "$ROOT/frontend"
npm ci
npm run build
rm -rf .next/standalone/public .next/standalone/.next/static
cp -r public .next/standalone/public
cp -r .next/static .next/standalone/.next/static
echo "Done. Now restart the website: supervisorctl restart cmbd-web"
