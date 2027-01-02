#!/usr/bin/env bash
# Usage: release.sh deploy|rollback RELEASE_ARTIFACT_DIRECTORY
set -euo pipefail
cd "$(dirname "$0")/../.."
umask 077
mode="${1:?deploy or rollback}"
artifact="$(realpath "${2:?release artifact directory}")"
[[ "$mode" == deploy || "$mode" == rollback ]]
base=deploy/production
state="$base/releases"
mkdir -p "$state"
exec 9>"$state/deploy.lock"
flock -n 9 || { echo 'Deployment already running'; exit 1; }
# Require explicit compatibility and backup evidence; never auto-restore a database.
[[ "${SCHEMA_COMPATIBLE:-}" == yes && -s "${BACKUP_EVIDENCE:-/nonexistent}" ]] || {
  echo 'Review schema compatibility and provide tested backup evidence first.'; exit 1;
}
sha=$(<"$artifact/release.sha")
app=$(<"$artifact/app.digest")
web=$(<"$artifact/web.digest")
[[ "$sha" =~ ^[0-9a-f]{40}$ ]]
[[ "$app" =~ ^ghcr\.io/[a-z0-9_-]+/laracom-app@sha256:[0-9a-f]{64}$ ]]
[[ "$web" =~ ^ghcr\.io/[a-z0-9_-]+/laracom-web@sha256:[0-9a-f]{64}$ ]]
[[ "${app%/laracom-app*}" == "${web%/laracom-web*}" ]]
env="$base/compose.env"
test -r "$env"
export APP_IMAGE="$app" WEB_IMAGE="$web"
dc() { docker compose --env-file "$env" -f compose.production.yml "$@"; }
df -h .
dc config --quiet
dc pull app web
for image in "$app" "$web"; do
  [[ "$(docker image inspect --format '{{index .Config.Labels "org.opencontainers.image.revision"}}' "$image")" == "$sha" ]]
done
bash "$base/preflight.sh" "$env"
dc up -d --wait db redis redis-cache
# Stop accepting traffic; finish worker jobs before replacing code.
dc stop web scheduler worker app
if [[ "$mode" == deploy ]]; then
  if ! dc run --rm app php artisan migrate --force --isolated; then
    echo 'Migration failed. Keep ingress down; inspect schema and reconcile before forward fix/rollback.'; exit 1
  fi
fi
# If startup or smoke fails, stop ingress, scheduler and worker. Preserve the DB.
complete=0
release_cleanup() {
  rc=$?
  if [[ "$complete" == 0 ]]; then
    dc stop web scheduler worker || true
    echo 'Release not confirmed; ingress stopped. Review and use last recorded compatible digest.'
  fi
  exit "$rc"
}
trap release_cleanup EXIT
dc up -d --force-recreate --wait --wait-timeout 180 app web worker scheduler
# Explicit host argument comes from operator; do not print secrets.
: "${SMOKE_URL:?Set loopback URL, e.g. http://localhost:8080}"
: "${SMOKE_HOST:?Set configured APP_URL hostname}"
curl -fsS --max-time 15 -H "Host: $SMOKE_HOST" -H 'X-Forwarded-Proto: https' "$SMOKE_URL/up" >/dev/null
curl -fsS --max-time 15 -H "Host: $SMOKE_HOST" -H 'X-Forwarded-Proto: https' "$SMOKE_URL/api/v1/products" >/dev/null
dc exec -T app php artisan laracom:ready
dc exec -T worker php artisan horizon:status
# Only mark successful release after checks. Keep immutable manifests for rollback.
mkdir -p "$state/$sha"
if [[ "$artifact" != "$(realpath "$state/$sha")" ]]; then
  cp "$artifact"/{release.sha,app.digest,web.digest} "$state/$sha/"
fi
# Persist images so later compose invocations never accidentally revert to local tags.
python3 - "$env" "$app" "$web" <<'PY'
import os, sys, tempfile
p, a, w = sys.argv[1:]
with open(p) as f: lines = [x for x in f if not x.startswith(('APP_IMAGE=', 'WEB_IMAGE='))]
fd,tmp=tempfile.mkstemp(dir=os.path.dirname(p))
with os.fdopen(fd,'w') as f: f.writelines(lines + [f'\nAPP_IMAGE={a}\n',f'WEB_IMAGE={w}\n'])
os.replace(tmp,p)
PY
if [[ -f "$state/current" ]]; then cp "$state/current" "$state/previous"; fi
printf '%s\n' "$sha" > "$state/current.tmp"
mv "$state/current.tmp" "$state/current"
complete=1
echo "Release $sha passed basic health checks. Complete operator smoke gate."
