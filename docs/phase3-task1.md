# Phase 3 Task 1 — Atomic checkout foundation (sandbox-only)

Base: main a7eedd669dc2a79c7f47dbeffb557ffb878d6cb9 plus the dependency-remediation patch.
Phase 2 Tasks 1–7 are present. Historical CI run 52959436692 failed both backend jobs:
lcobucci/jwt 5.7.2 requires PHP 8.4+ and the audit reported 48 advisories.
The remediation aligns PHP 8.4, updates the lock and repairs two test expectations.
Verified locally with PHP 8.4.29 and Composer 2.11.4: audit clear, 90 baseline SQLite tests
and 96 tests including Task 1 pass. The repository is still **not** release-ready until
real MySQL, updated CI and manual gates pass. Never ignore platform requirements or suppress audits.
Restore a real MySQL snapshot, verify schema/audit/exit, upgrade, query/EXPLAIN and contention
evidence as described in docs/phase2-task7-handover.md before closing Phase 2.

## Boundary and decisions
New verified-owner POST /api/v1/checkout/orders uses existing web/session/CSRF and throttle.
Old POST /api/v1/orders remains a legacy non-payable draft path without stock holds; its orders
cannot be used by the new endpoint as an atomic order. Old payment endpoints still return 503.
New checkout requires explicit published, active variants and known available stock. Neither
guest checkout nor coupons are enabled; no production tax/shipping rules exist. The new path
is disabled by default, and ONLY works in local/testing with both sandbox and synthetic rule
flags enabled. No account secrets, gateway SDK calls, provider objects, real tax or payable
orders. Real taxes/coupons/shipping, guest access, gateway contracts, provider account identity,
webhooks and reconciliation must be finished before any production activation. This task is a
transactional foundation, not a full production checkout release.

## API and persistence
Example JSON for POST /api/v1/checkout/orders:
```json
{
  "items": [{"variant_id": 1, "quantity": 2}],
  "checkout_key": "d9a0184c-43ab-4cc5-a47d-2f8d0a491864",
  "first_name": "Demo",
  "last_name": "Customer",
  "shipping_address": "Example address",
  "shipping_method": "pickup",
  "gateway": "stripe"
}
```
Use an actual published, stocked variant ID. Alternatively provide owned address_id instead
of shipping_address. gateway is stripe/paypal/razorpay; shipping_method pickup/test_shipping.
Session and verified email required; use the existing SPA session plus X-XSRF-TOKEN (or
X-CSRF-TOKEN) and Accept: application/json. Client cannot submit unit prices or status.
The request payload is explicit; existing session cart is neither implicitly trusted nor
cleared. New creations return 201; identical retry 200, different payload with same key 409,
another outstanding atomic order 409, malformed or insufficient stock 422, missing owned
address 404, guest 401, unverified 403, disabled 503 (after validation).
Response data.order has persisted item prices; data.payment_attempt has stable local UUID,
gateway, sandbox environment, amount/currency/status; data.pricing contains immutable
server-generated per-line and aggregate amounts including taxes, shipping, zero discount,
rule version and tax status. All amounts integer USD minor units; payable=false. Test tax is
5% rounded per line, synthetic shipping 500 or pickup 0. Never charge these totals.
Replay returns the original snapshot even if the address, catalog, price or stock changes.
Use a fresh UUID for a genuinely new checkout; retain the key through expiry. Existing unique
(user_id, checkout_key) is the database boundary shared with the legacy create operation;
operation marker is also included in the fingerprint to reject cross-operation reuse.
No TTL deletion/reuse: successful order keys live with the order history; 15-minute TTL applies
only to holds, not deduplication. A rolled-back request creates no key/rows and may retry.
Deletion of customer identity follows the existing order ownership/anonymization behavior.

## Transaction and transitions
1. Lock verified owner row (serializes same-principal order creation); lookup key under lock.
2. Resolve owned address and normalize item order. Price using existing CartPricing with
   explicit published-only filtering. Lock products, variants and inventories in ordered
   queries, then maintain ascending variant order when creating individual holds.
3. Persist pending order and line snapshots, create held reservations via existing
   ReservationService and inventory ledger, then persist one sandbox payment attempt.
4. Commit as a unit, retry deadlocks bounded to 3. A failure after any hold rolls back
   all order/attempt/reservation/ledger/projection writes. Never call a remote system inside.
5. Each hold and the order share a 15-minute expiry. Scheduler or manual command expires
   due orders once in an order-locked transaction, releases held stock and marks attempt
   and order expired. Replays return existing state and never extend the expiry.
   If scheduler is delayed, stock stays conservatively held until cleanup; no new atomic
   checkout allowed for that owner until cleanup. DB locks/state, not scheduler lock, enforce correctness.

Order / payment / reservation matrix:
- legacy_unverified or legacy pending draft / no attempt / none: not eligible.
- pending_payment / created sandbox / held: expiry allowed only when due; no payment transition.
- expired / expired / expired: terminal for this task, replay read-only.
- paid / future verified payment states / consumed: forbidden in current implementation;
  later task must reconcile late/unknown provider success, refund or manual review before
  consumption; never silently fulfill or auto-release a live/in-flight payment.
Existing reservation primitive remains internal; expiration verifies holds against order lines.
The unique attempt order FK is intentionally one attempt per order in Task 1; later retry
policy may require a migration to multiple attempts with one active attempt constraint.

## Development setup and tests
Use a clean branch and disposable local database, not real or normal development data.
Back up and restore on a private copy before any migration of existing data.
After resolving dependency lock/platform policy:
```bash
composer install --no-interaction --prefer-dist
composer check-platform-reqs
composer audit --locked
php artisan config:clear
php artisan migrate
php artisan route:list --path=api/v1/checkout
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= DB_FOREIGN_KEYS=true php artisan test --filter=Phase3AtomicCheckoutTest
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= DB_FOREIGN_KEYS=true php artisan test
```
Set CHECKOUT_ATOMIC_SANDBOX=true and CHECKOUT_TEST_RULES=true in a **disposable local**
.env only when ready to exercise the endpoint manually; php artisan config:clear.
Use php artisan schedule:work or the manual expiry command below:
```bash
php artisan laracom:expire-checkouts
php artisan schedule:list
```
Feature tests enable flags locally; tests need not change .env. To validate real locking, create
a separate MySQL DB named laracom_phase3_test and dedicated scoped user. With APP_ENV=testing,
DB_CONNECTION=mysql, DB_DATABASE=laracom_phase3_test and safe DB_HOST/DB_PORT/credentials,
DB_URL empty, run php artisan test and php artisan migrate (after tests, if needed), then:
```bash
php scripts/phase3-checkout-concurrency.php --confirm-disposable
```
Script creates persistent testing fixtures (two parallel processes, stock race and same-key
race). It is wired into MySQL CI. Do not run on live data. Verify successful expiry, ledger vs
projection, snapshots and that all legacy payment endpoints remain disabled.
Expected: one of two 7-unit orders wins against 10 stock; two same-user same-key requests
succeed with exactly one order, attempt and hold. Feature tests cover server pricing, reordered
lines, payload conflict, insufficient second item, injected late rollback, idempotent expiry,
auth/ownership/payload rejection, and legacy separation.
Run Phase 2 audit and exit on reviewed snapshot, all CI jobs and npm audit/build.
The revised Task 1 test resets cached authentication guards when switching identities
inside an in-process feature test; production authorization is unchanged. The full suite
passed on SQLite: 96 tests, 471 assertions. MySQL and Docker were not exercised here;
the real concurrent checkout and final CI gates remain mandatory.

Migration adds nullable checkout_expires_at and attempts; no historical backfill or mutation.
Do not reverse after generating attempts/holds: rollback would lose attempt metadata and
leave holds on historical orders. Disable feature flags first, reconcile and expire sandbox
holds, then restore a verified backup or design a forward migration.
