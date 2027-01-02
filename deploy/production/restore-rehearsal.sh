#!/usr/bin/env bash
# Only a never-used restore-specific Compose project; web/worker/scheduler never started.
set -euo pipefail
cd "$(dirname "$0")/../.."
umask 077
: "${RESTORE_PROJECT:?Set unique laracom-restore-* name}"
: "${RESTORE_ENV:?Set separate restricted compose env with disposable credentials and same release digest}"
: "${AGE_IDENTITY:?Set private key path outside repo}"
[[ "$RESTORE_PROJECT" =~ ^laracom-restore-[a-z0-9-]+$ && "${CONFIRM_DISPOSABLE:-}" == yes ]]
[[ "$(realpath "$RESTORE_ENV")" != "$(realpath deploy/production/compose.env)" ]]
archive="$(realpath "${1:?Encrypted backup}")"
temp=$(mktemp -d)
trap 'rm -rf "$temp"' EXIT
dc() { docker compose -p "$RESTORE_PROJECT" --env-file "$RESTORE_ENV" -f compose.production.yml "$@"; }
[[ -z "$(docker ps -aq --filter "label=com.docker.compose.project=$RESTORE_PROJECT")" ]]
[[ -z "$(docker volume ls -q --filter "label=com.docker.compose.project=$RESTORE_PROJECT")" ]]
start=$(date +%s)
# Backup must be from trusted own source. Reject archives with unexpected members.
age -d -i "$AGE_IDENTITY" "$archive" > "$temp/backup.tar"
[[ "$(tar -tf "$temp/backup.tar" | sort | paste -sd, -)" == "SHA256SUMS,counts.tsv,mysql.sql,storage.tar" ]]
tar -xf "$temp/backup.tar" -C "$temp" --no-same-owner --no-same-permissions
(cd "$temp"; sha256sum -c SHA256SUMS)
# Storage tar must contain only files under the three expected directories, no symlinks or traversal.
python3 - "$temp/storage.tar" <<'PY'
import sys, tarfile
from pathlib import PurePosixPath
with tarfile.open(sys.argv[1]) as t:
    for m in t:
        p=PurePosixPath(m.name)
        if p.is_absolute() or '..' in p.parts or not (m.isfile() or m.isdir()) or not any(m.name==s or m.name.startswith(s+'/') for s in ('app/private','app/public','keys')):
            raise SystemExit('Unsafe archive member')
PY
# Verify disposable profile before any DB import; no provider or external DB connection.
dc run --rm -T --no-deps app php -r '
require "vendor/autoload.php";
$app=require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
exit($app->environment("staging") && !config("app.debug")
    && config("database.default")==="mysql"
    && config("database.connections.mysql.host")==="db"
    && config("database.connections.mysql.database")==="laracom"
    && !config("payments.sandbox_enabled") && !config("checkout.atomic_sandbox")
    && !config("commerce_notifications.enabled") ? 0 : 1);'
dc up -d --wait db redis redis-cache
dc exec -T db sh -ec 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysql -u "$MYSQL_USER" "$MYSQL_DATABASE"' < "$temp/mysql.sql"
dc run --rm -T --no-deps app tar -C /var/www/html/storage -xf - --no-same-owner < "$temp/storage.tar"
dc exec -T db sh -ec 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysql -N -u "$MYSQL_USER" "$MYSQL_DATABASE" -e "SELECT (SELECT COUNT(*) FROM products),(SELECT COUNT(*) FROM orders),(SELECT COUNT(*) FROM payment_attempts),(SELECT COUNT(*) FROM payment_refunds)"' > "$temp/restored.tsv"
diff -u "$temp/counts.tsv" "$temp/restored.tsv"
dc run --rm -T app php artisan laracom:ready
dc exec -T db sh -ec 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysql -N -u "$MYSQL_USER" "$MYSQL_DATABASE" -e "SELECT COUNT(*) FROM inventories WHERE reserved > on_hand OR reserved < 0 OR on_hand < 0" ' | grep -qx 0
echo "Restore checks passed in $(($(date +%s)-start)) seconds; keep isolated for manual encrypted-data/file and payment reconciliation checks."
echo "After operator verification, delete ONLY disposable project with docker compose -p $RESTORE_PROJECT --env-file <restore-env> -f compose.production.yml down -v."
