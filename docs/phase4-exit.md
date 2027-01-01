# Phase 4 exit — asynchronous commerce and integrations

## Release checklist

* Apply Tasks 1–9 in order; install locked Composer dependencies and migrate an isolated database.
* Run the entire PHP test suite with SQLite and MySQL; run existing contention rehearsals on disposable MySQL and the new Redis rehearsal. CI includes all these checks, dependency audits and frontend build.
* Redis queue and coordination must use a persistent, non-evicting dedicated instance; the disposable catalog cache may use a separate evicting instance. Set `CACHE_STORE=redis_coordination` and `RATE_LIMIT_STORE=redis_coordination` with `CATALOG_CACHE_STORE=redis`. Do not flush shared Redis. Provide unique environment-specific prefixes and secure connectivity.
* Run one scheduler, or enable shared scheduler locks only when every replica uses the same coordination store. Run workers for payments, notifications/default, imports/exports/reports; use either Horizon or queue workers, not both on the same queues unintentionally. Keep retry_after above worker timeout.
* Inspect `laracom:ops-status --fail-on-backlog`, `schedule:list`, queue failed jobs, and Horizon (verified administrator, opt-in). Review pending or uncertain deliveries and failed transfers before retry; do not blindly replay provider calls.
* Use shared private storage for exports on every web/worker instance. Download authorization and expiry apply; monitor orphan files after worker crashes and storage failures.
* Keep checkout/payment and notifications disabled outside local/testing. Use only explicitly allowlisted test recipients, test provider credentials and a dedicated random OTP key. Validate consent, template approval, signed callbacks and delivery reconciliation in provider sandbox; no actual sends in automated tests.
* Keep the external API disabled until explicitly enrolling a confidential machine client and provisioning keys. Only catalog:read is allowed, no user delegation. Revoke compromised access tokens/clients and remove them from enrollment.
* Roll back via a reviewed release commit and compatible schema/data strategy; back up before migration. Do not reset or fresh-migrate a real database, or delete queue data.

## Functional boundaries

Draft CSV product import (1 MB / 1,000 data rows), private order-metadata CSV export (10,000 rows), JSON sandbox invoice artifact and receipt intent — not a fiscal PDF invoice, full financial reporting or bulk catalog editor. Cache is bounded TTL with best-effort after-commit invalidation, not a transactional availability or inventory source. Settings are typed, allowlisted and versioned; translated app-facing notices and locale selection do not translate arbitrary merchant content. OAuth uses client credentials; browser authorization code/PKCE is deliberately deferred pending a third-party delegated use case; first-party Sanctum/session remains. SMS OTP and WhatsApp/email are sandbox-only; uncertain sends need operator reconciliation. No production readiness or provider certification is asserted.

## Disposable Redis rehearsal

CI runs `scripts/phase4-redis-rehearsal.php --confirm-disposable` with an isolated SQLite database, Redis prefix, and sandbox flags. It checks shared rate limiting, cache invalidation across processes, an actual Redis worker consuming a two-job invoice/receipt chain, and replay safety. It does not run Horizon itself or benchmark throughput. Use the CI step as the exact environment template, never a production database or broker.
