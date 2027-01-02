#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
env_file="${1:-deploy/production/compose.env}"
test -r "$env_file"
dc() { docker compose -f compose.production.yml --env-file "$env_file" "$@"; }
dc config --quiet
# Verify app environment without printing values.
dc run --rm --no-deps app php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$ok = in_array($app->environment(), ["staging","production"], true)
    && !config("app.debug")
    && str_starts_with(config("app.url"), "https://")
    && config("session.secure")
    && config("session.http_only")
    && config("database.default") === "mysql"
    && config("database.connections.mysql.host") === "db"
    && config("database.connections.mysql.database") === "laracom"
    && config("queue.default") === "redis"
    && config("cache.default") === "redis_coordination"
    && config("database.redis.default.host") === "redis"
    && config("database.redis.cache.host") === "redis-cache"
    && config("horizon.enabled")
    && config("app.key")
    && !config("checkout.atomic_sandbox")
    && !config("checkout.phase2_test_rules")
    && !config("commerce_notifications.enabled")
    && !config("payments.sandbox_enabled");
exit($ok ? 0 : 1);'
echo "Runtime configuration preflight passed."
