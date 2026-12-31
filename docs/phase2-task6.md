# Task 6 — database query performance
Adds composite indexes for actual brand/product price and owner/order/item access shapes; SKU unique
index already exists. Verify optimizer use and duplicate FK prefix indexes before removing anything.
Catalog sort allowlist newest/price_asc/price_desc with ID tie-breaker, bounded offset pagination,
preserved filter links. Price list order is legacy/simple product display price, not cheapest option.
Relations are eager loaded for product list/detail and order list/detail; order lines stable by ID.
Run tests with Phase2QueryBudgetTest: compare 1 and 15 results, query-count limits independent of row count.
On private snapshot run:
php artisan laracom:commerce-query-evidence --confirm-snapshot --user-id=1 --brand-id=1 --samples=30
Record JSON locally (dataset counts, p50/p95 warm query timings, EXPLAIN plans); choose representative IDs.
No p95 figures are claimed without executing on user hardware/engine. Capture MySQL version, dataset,
hardware, cold/warm status, before/after outputs and compare query plans. EXPLAIN isn't execution proof.
Use eager loading, SQL filters/aggregates instead of accessors querying DB; lazyById for bounded exports,
map/keyBy/groupBy in pricing, SQL sum for ledger reconciliation. Locking and deadlock retry do not imply
idempotency; real MySQL contention test in Task 7. No artificial cache where invalidation is unresolved.
