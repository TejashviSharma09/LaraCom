#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
dc() { docker compose --env-file deploy/production/compose.env -f compose.production.yml "$@"; }
dc exec -T app php artisan laracom:ready
dc exec -T app php artisan laracom:metrics --check
dc exec -T worker php artisan horizon:status
# Require external uptime/TLS probe as separate monitoring service.
