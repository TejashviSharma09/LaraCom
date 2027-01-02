#!/usr/bin/env bash
# Only runs against newly generated throwaway project and passwords.
set -euo pipefail
cd "$(dirname "$0")/../.."
tmp=$(mktemp -d)
project="laracom-ci-${RANDOM}-$$"
dc() { docker compose -p "$project" --env-file "$tmp/compose.env" -f compose.production.yml "$@"; }
cleanup() { dc down -v --remove-orphans >/dev/null 2>&1 || true; rm -rf "$tmp"; }
trap cleanup EXIT
umask 077
db=$(openssl rand -hex 24)
root=$(openssl rand -hex 24)
redis=$(openssl rand -hex 24)
cache=$(openssl rand -hex 24)
cp deploy/production/app.env.example "$tmp/app.env"
sed -i "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|;s|^APP_URL=.*|APP_URL=http://localhost:18080|;s|^SESSION_SECURE_COOKIE=.*|SESSION_SECURE_COOKIE=false|;s|^DB_PASSWORD=.*|DB_PASSWORD=$db|;s|^REDIS_PASSWORD=.*|REDIS_PASSWORD=$redis|;s|^REDIS_CACHE_PASSWORD=.*|REDIS_CACHE_PASSWORD=$cache|" "$tmp/app.env"
cat > "$tmp/compose.env" <<ENV
APP_IMAGE=laracom-app:ci
WEB_IMAGE=laracom-web:ci
APP_ENV_FILE=$tmp/app.env
HTTP_PORT=18080
DB_PASSWORD=$db
DB_ROOT_PASSWORD=$root
REDIS_PASSWORD=$redis
REDIS_CACHE_PASSWORD=$cache
ENV
dc config --quiet
dc up -d --wait db redis redis-cache
dc run --rm app php artisan migrate --force
dc up -d --wait --wait-timeout 120
for i in {1..30}; do
  if curl -fsS http://localhost:18080/up >/dev/null; then break; fi
  sleep 2
done
curl -fsS http://localhost:18080/up
curl -fsS http://localhost:18080/ | grep -q '/build/assets/'
curl -fsS http://localhost:18080/api/v1/products >/dev/null
dc exec -T app php artisan laracom:ready
dc exec -T worker php artisan horizon:status
dc exec -T scheduler php artisan schedule:list
test "$(curl -s -o /dev/null -w '%{http_code}' http://localhost:18080/api/v1/nonexistent)" = 404
test "$(curl -s -o /dev/null -w '%{http_code}' http://localhost:18080/.env)" = 404
