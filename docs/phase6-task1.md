# Production container architecture
Separate immutable app and web targets, shared public and private storage volumes, persistent Passport keys, MySQL and durable Redis with no published ports, distinct evictable catalog cache. App, worker and scheduler run as www-data; nginx runs as nginx. Only loopback port 8080 is published. Docker host access is root-equivalent; do not share it with untrusted accounts. Runtime secrets live outside the build context. No live checkout or payment enabled; existing sandbox guard remains unchanged.

From repository root, copy the two production *.env.example files to matching *.env names, chmod 600, generate unique base64 APP_KEY (32 random bytes) and separate hex passwords with openssl rand -hex 32. Match DB, Redis passwords in both files. Never print compose config with resolved secrets. For loopback-only smoke set APP_URL=http://localhost:8080, SESSION_SECURE_COOKIE=false, CORS_ALLOWED_ORIGINS and SANCTUM_STATEFUL_DOMAINS accordingly; restore secure values before TLS deployment.

```sh
docker build -f Dockerfile.production --target app -t laracom-app:local .
docker build -f Dockerfile.production --target web -t laracom-web:local .
dc() { docker compose --env-file deploy/production/compose.env -f compose.production.yml "$@"; }
dc config --quiet
dc up -d db redis redis-cache
dc run --rm app php artisan migrate --force
dc up -d
dc exec -T app php artisan laracom:ready
curl -fsS http://localhost:8080/up
curl -fsS http://localhost:8080/ >/dev/null
dc exec -T worker php artisan horizon:status
dc exec -T scheduler php artisan schedule:list
```
Initialize Passport only if machine integration is required; use the persistent keys directory, never regenerate existing keys. Copy existing keys securely before migrating prior environments. Mount volumes are initialized from image directories; verify uid 33 owns PHP storage before starting services. Back up before any migration. Do NOT use down -v on data-bearing systems. MySQL runtime uses a non-root application account; trigger migration requires the audited server option, revisit a separate migration-only account for actual production. Images use supported version-series tags; CI records final digests. No deployment or build is asserted until run.
