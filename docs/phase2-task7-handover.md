# Phase 2 Task 7 — exit and compatibility

Base reviewed: e2b5af9a4543b66666cc63f9f42281b4ebf9ac4e (Task 1 + updated Composer locks).
Latest CI run 52758006731: frontend passes; both backend installations fail because
lcobucci/jwt 5.7.2 requires PHP 8.4+ but workflow runs 8.3.38; audit remains red (48 advisories, 10 packages).
Do not waive audits or bypass PHP platform checks. Choose supported PHP version deliberately:
if keep 8.3, resolve with composer platform.php 8.3 on remediation branch and audit/install/test;
if upgrade to 8.4, set declared minimum, runtime/docker/CI and lock resolution consistently, audit and
test. No generated dependency lock in this patch; tests remain blocked until remediation.

## Database exit
1. Backup, restore private MySQL snapshot, run pre-change Phase 2 Task 1 audit; save counts/hashes.
2. Apply patches one by one and migrate only disposable data. Run each new and prior suite. Phase2UpgradeRehearsalTest applies the actual Phase 2 migrations and backfill to a separate populated SQLite Phase 1 snapshot and compares legacy hashes; real MySQL upgrade rehearsal remains required.
3. Preview default variant backfill; approve exact price/SKU mapping; apply safely on quiescent copy.
   Re-run and verify zero unexpected changes. Explicitly review and transition each legacy product;
   establish opening movement from approved count. Do not infer old stock, owner, payment or variant.
4. Preserve product/financial legacy hash for unchanged columns; expected product lifecycle/catalog
   edits may change product timestamps; document approved differences vs accidental changes.
5. Run laracom:phase2-audit --confirm-snapshot and laracom:phase2-exit --confirm-snapshot.
   Exit report checks baseline, unreviewed catalog, missing default, unknown published stock, ledger
   sum vs projection, active holds vs reserved and variant price/currency.
6. Capture MySQL EXPLAIN/query evidence and compare before/after (record dataset/runtime/cache).
7. Run php scripts/phase2-inventory-concurrency.php --confirm-disposable with APP_ENV=testing,
   MySQL database EXACTLY laracom_test or laracom_phase2_test, dedicated database and credentials.
   Script creates persistent fixtures; NEVER point at any real schema. Two PHP child processes
   attempt competing -7 corrections to opening 10; one commits, other rejects; projection and
   ledger must close at 3. It is included in existing MySQL CI job. SQLite cannot prove MySQL locks.
8. Verify SQLite/MySQL all tests, HTTP cookie/CSRF smoke, npm ci/build, audit locked dependencies.
   Run staging browser workflows/manual SPA visibility, actual provider/mail and HTTPS checks.
9. No production deployment until gate passes. Down migrations drop newly added commerce data;
   use tested backup restoration/forward repairs rather than blind rollback on a populated DB.

## Handover
Task 2 taxonomy/lifecycle, Task 3 SKU/media/translations, Task 4 inventory and internal reservations,
Task 5 carts/address/variant pricing/estimates, Task 6 query budget/EXPLAIN, Task 7 reconciliation/CI.
Original legacy routes stay; new staff and cart APIs versioned. SPA only staff catalog visibility,
publish/archive changed; variant/media/taxonomy/cart/inventory management is API-level, not full UI.
Phase 1 security gate is still red. No runtime execution of new patches in assistant environment
(PHP/Composer/MySQL unavailable). No claim of measured p95 or successful concurrency run.
Phase 3 prerequisites: payment provider contracts, atomic order + multi-variant hold orchestration,
trusted final totals with complete immutable shipping/tax/discount snapshots, coupon redemption,
verified webhook/idempotency, expiry/payment race handling, consumption and refunds, reconciliation,
secure guest order capability. Old payment URLs continue returning 503. Do not treat draft orders as paid.
