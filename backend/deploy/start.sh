#!/bin/sh
# Start command of the Vercel container. Two values come from the project settings: DATABASE_URL and APP_SECRET.
# Everything else has a default here, and any of them can be overridden in the project settings.
set -eu
cd /app

secret="${APP_SECRET:-}"
PROBLEM=""
[ -n "${DB_URL:-${DATABASE_URL:-}}" ] || PROBLEM="DATABASE_URL দেওয়া নেই।"
if [ -z "$secret" ]; then
  PROBLEM="APP_SECRET দেওয়া নেই। $PROBLEM"
elif [ "${#secret}" -lt 32 ]; then
  PROBLEM="APP_SECRET ৩২ অক্ষরের কম। $PROBLEM"
fi
if [ -n "$PROBLEM" ]; then
  # Stopping here would only show Vercel's own error page, so say what is missing instead.
  echo "Set DATABASE_URL and an APP_SECRET of at least 32 characters in the project settings, then redeploy." >&2
  export PROBLEM
  exec frankenphp run --config /app/deploy/Caddyfile.problem --adapter caddyfile
fi
export APP_KEY="${APP_KEY:-base64:$(php -r 'echo base64_encode(hash("sha256", "app:".getenv("APP_SECRET"), true));')}"
# frontend/lib/server.ts works out the same key
export INTERNAL_API_KEY="${INTERNAL_API_KEY:-$(php -r 'echo hash("sha256", "internal:".getenv("APP_SECRET"));')}"

site="${NEXT_PUBLIC_SITE_URL:-https://${VERCEL_PROJECT_PRODUCTION_URL:-${VERCEL_URL:-localhost}}}"
export APP_URL="${APP_URL:-$site}" FRONTEND_URL="${FRONTEND_URL:-$site}"

export DB_CONNECTION=mysql DB_URL="${DB_URL:-${DATABASE_URL:-}}"
export MYSQL_ATTR_SSL_CA="${MYSQL_ATTR_SSL_CA:-/etc/ssl/certs/ca-certificates.crt}"

export APP_ENV="${APP_ENV:-production}" APP_DEBUG="${APP_DEBUG:-false}" WEB_SETUP="${WEB_SETUP:-true}"
export LOG_CHANNEL="${LOG_CHANNEL:-stderr}" LOG_LEVEL="${LOG_LEVEL:-info}"
export SESSION_DRIVER="${SESSION_DRIVER:-database}" SESSION_LIFETIME="${SESSION_LIFETIME:-10080}" SESSION_ENCRYPT="${SESSION_ENCRYPT:-true}" SESSION_SECURE_COOKIE="${SESSION_SECURE_COOKIE:-true}"
export CACHE_STORE="${CACHE_STORE:-database}" QUEUE_CONNECTION="${QUEUE_CONNECTION:-sync}" MAIL_MAILER="${MAIL_MAILER:-log}"
export TRUSTED_PROXIES="${TRUSTED_PROXIES:-REMOTE_ADDR}"

# The container's disk is wiped at any time, so files are only accepted with a bucket.
if [ -n "${AWS_BUCKET:-}" ]; then
  export MEDIA_DISK="${MEDIA_DISK:-s3}" PRIVATE_DISK="${PRIVATE_DISK:-s3}"
else
  export FILE_UPLOADS=false
fi

exec frankenphp run --config /app/deploy/Caddyfile --adapter caddyfile
