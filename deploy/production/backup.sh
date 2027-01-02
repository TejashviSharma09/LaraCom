#!/usr/bin/env bash
# Explicit maintenance window. Encrypt with age recipient, never a private key.
set -euo pipefail
cd "$(dirname "$0")/../.."
umask 077
: "${AGE_RECIPIENT:?Set verified offsite age public recipient}"
: "${BACKUP_DIR:?Set secure external backup directory}"
[[ "${CONFIRM_MAINTENANCE:-}" == yes ]] || { echo 'Maintenance confirmation required'; exit 1; }
command -v age >/dev/null
mkdir -p "$BACKUP_DIR" deploy/production/releases
exec 9>deploy/production/releases/deploy.lock
flock -n 9
temp=$(mktemp -d)
archive="$BACKUP_DIR/laracom-$(date -u +%Y%m%dT%H%M%SZ).tar.age"
[[ ! -e "$archive" ]]
dc() { docker compose --env-file deploy/production/compose.env -f compose.production.yml "$@"; }
stopped=0
cleanup() {
  result=$?
  if [[ "$stopped" == 1 ]]; then dc up -d app worker scheduler web >/dev/null || result=1; fi
  rm -rf "$temp"
  rm -f "$archive.partial"
  exit "$result"
}
trap cleanup EXIT
# Only invoke against running staging stack with known good configuration.
for service in app web worker scheduler; do
  dc ps --status running --services | grep -qx "$service"
done
stopped=1
dc stop web scheduler worker app
dc exec -T db sh -ec 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysqldump --single-transaction --no-tablespaces --set-gtid-purged=OFF --triggers -u "$MYSQL_USER" "$MYSQL_DATABASE"' > "$temp/mysql.sql"
test -s "$temp/mysql.sql"
dc run --rm -T --no-deps app tar -C /var/www/html/storage -cf - app/private app/public keys > "$temp/storage.tar"
test -s "$temp/storage.tar"
dc exec -T db sh -ec 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysql -N -u "$MYSQL_USER" "$MYSQL_DATABASE" -e "SELECT (SELECT COUNT(*) FROM products),(SELECT COUNT(*) FROM orders),(SELECT COUNT(*) FROM payment_attempts),(SELECT COUNT(*) FROM payment_refunds)"' > "$temp/counts.tsv"
(cd "$temp"; sha256sum mysql.sql storage.tar counts.tsv > SHA256SUMS)
tar -C "$temp" -cf - mysql.sql storage.tar counts.tsv SHA256SUMS | age -r "$AGE_RECIPIENT" -o "$archive.partial"
mv "$archive.partial" "$archive"
sha256sum "$archive" > "$archive.sha256"
dc up -d app worker scheduler web
stopped=0
echo "Encrypted backup created: $archive"
# Offsite copy explicitly enabled via a preconfigured restricted rclone remote.
if [[ -n "${OFFSITE_REMOTE:-}" ]]; then
  rclone copyto "$archive" "$OFFSITE_REMOTE/$(basename "$archive")"
  rclone copyto "$archive.sha256" "$OFFSITE_REMOTE/$(basename "$archive").sha256"
else
  echo 'Offsite transfer not configured; backup gate remains pending.'
fi
