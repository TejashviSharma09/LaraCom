# Phase 2 Task 1 — schema audit and migration contract

## Gate: reviewed 2026-12-30

Main: `357a7032ecc1d09c8f99e636666ecef8cc32fb9c`, parent `18fa9552994199ba9325b952d6315a0580cb1908`. Task 8 is applied. [Actions run 52752868574](https://github.com/TejashviSharma09/LaraCom/actions/runs/52752868574):
SQLite and MySQL 8.4 each passed 71 tests (243 assertions); live HTTP CSRF/session smoke passed;
npm install/build/audit passed. Composer audit failed in both backend jobs: 111 advisories across
19 packages (including framework, Symfony, JWT and HTTP libraries). Do not waive the audit.
The handover's staging HTTPS, actual OAuth/mail, legacy data, and real concurrent requests checks remain open.
No production data, branch, payment routes, or dependency locks are changed by this patch.

**Task scope:** read-only audit and deterministic dry-run plus design and tests. No Phase 2 DDL
or data backfill is applied. The plan below is a contract for Tasks 2–5, not a claim that those
tables already exist. Gate remains red even if this audit passes.

## Current migration inventory

| Migration(s) | Observed schema | Integrity and gap |
|---|---|---|
| 0001_01_01_000000 | users, password_reset_tokens, sessions | unique users.email; session user_id indexed but not FK; Phase 1 normalizes email |
| 0001_01_01_000001/000002 | cache/cache_locks; jobs/job_batches/failed_jobs | infrastructure only; no commerce references |
| 2026_10_06_010146 | personal_access_tokens | polymorphic token owner; unique token |
| 2026_10_14_132810–132813 | Passport access/refresh tokens, clients, device codes | legacy OAuth tables; no new payment/auth changes |
| 2026_10_15_132032 / 10_16_075346 | roles; users.role_id | required role FK, restrictive default delete |
| 2026_10_17_112100 | products | id PK; title/description/image/DECIMAL(8,2) required; timestamps nullable; no stock, SKU, status, taxonomy or currency column |
| 2026_10_18_121443 | orders | id PK; required first/last/email; timestamps nullable |
| 2026_10_18_121456 | order_items | required order_id FK (restrict/default); product_title, DECIMAL(8,2) price, unsigned integer quantity; no positive DB check |
| 2026_10_20_190608 / 190751 | permissions and role_permission | required role and permission FKs |
| 2026_11_16_024744 | legacy users provider_name/id/avatar nullable; nullable password | do not import unverified provider identity |
| 2026_12_28_120000 | email_verified_at, remember_token; revokes credentials | no reversal of old credentials |
| 2026_12_28_120100 | unique role/permission names, roles.system_key, role_permission pair | scopes and stable customer/admin |
| 2026_12_28_120150 | normalized email and password reconciliation | irreversible cleanup |
| 2026_12_28_120200 | social_accounts | required user FK cascade; unique provider+subject and user+provider |
| 2026_12_28_120300 | orders.user_id nullable FK SET NULL, status indexed default legacy_unverified, currency/total_minor/address/key/fingerprint nullable; unique user_id+checkout_key; order_items.product_id nullable FK SET NULL and unit_price_minor nullable | historical ownership and payment deliberately unknown; MySQL permits repeated NULLs in composite unique; pending required fields currently enforced in app |

Actual server version, live counts, indexes, column nullability, FK rules and migration names
are collected by the audit on your snapshot, not assumed from source. MySQL 8.4 is the CI
engine; MariaDB compatibility and production version have not been verified. Inspect metadata
for exact column types/collations and delete rules before writing DDL. Infrastructure rows are
not scanned by this audit. It covers commerce plus identity/RBAC schema metadata/counts.

### Existing application contracts

- `App\Models\Product` has decimal:2 cast; ProductController lists by descending id and supports hard delete.
  Task 2 must introduce archive semantics before new dependent catalog rows can be exposed.
- `App\Contracts\CartPricing::quote` is implemented by DatabaseCartPricing, which reads products by id,
  sorts locks, validates 1–50 distinct items and 1–20 quantities, and calls MinorMoney::fromDecimal.
- CreatePendingOrder locks the verified user, scopes checkout key by owner, compares fingerprint,
  locks/reprices products, writes USD pending order and snapshots title, price, unit_price_minor and quantity atomically.
- Order::getTotalAttribute uses total_minor when available, otherwise legacy floating display only.
  OrderStatus: legacy_unverified, pending_payment, paid (reserved for verified Phase 3 transition).
- ProductFactory makes positive prices but uses random names/images; OrderFactory defaults to legacy status,
  OrderItemFactory has no product FK by default. OrderSeeder exists but is NOT called by DatabaseSeeder.
  Tests use explicit legacy and real verified checkout fixtures.
- Existing quote is advisory; checkout is verified-user only. No guest orders and no working payment endpoints.

## Target ERD (future; Mermaid)

```mermaid
erDiagram
    USERS ||--o{ ADDRESSES : owns
    USERS o|--o{ CARTS : owns
    USERS o|--o{ ORDERS : owns
    BRANDS o|--o{ PRODUCTS : brands
    CATEGORIES o|--o{ CATEGORIES : parent
    PRODUCTS ||--o{ PRODUCT_CATEGORY : mapped
    CATEGORIES ||--o{ PRODUCT_CATEGORY : mapped
    PRODUCTS ||--o{ PRODUCT_VARIANTS : has
    PRODUCTS ||--o{ PRODUCT_MEDIA : has
    PRODUCTS ||--o{ PRODUCT_TRANSLATIONS : localized
    CATEGORIES ||--o{ CATEGORY_TRANSLATIONS : localized
    ATTRIBUTES ||--o{ ATTRIBUTE_OPTIONS : allows
    PRODUCT_VARIANTS ||--o{ VARIANT_OPTIONS : selected
    ATTRIBUTE_OPTIONS ||--o{ VARIANT_OPTIONS : selected
    PRODUCT_VARIANTS ||--o| INVENTORIES : stocked
    INVENTORIES ||--o{ INVENTORY_MOVEMENTS : records
    PRODUCT_VARIANTS ||--o{ RESERVATIONS : held
    ORDERS ||--o{ RESERVATIONS : reserves
    CARTS ||--o{ CART_ITEMS : contains
    PRODUCT_VARIANTS ||--o{ CART_ITEMS : selected
    ORDERS ||--o{ ORDER_ITEMS : contains
    PRODUCTS o|--o{ ORDER_ITEMS : legacy_ref
    PRODUCT_VARIANTS o|--o{ ORDER_ITEMS : variant_ref
    ORDERS ||--o{ PAYMENT_ATTEMPTS : attempts
    ORDERS ||--o{ PAYMENTS : settles
    PAYMENTS ||--o{ REFUNDS : reverses
```

Nullable user/order associations in the diagram preserve Phase 1 history; real guest order
access is deferred until a secure separate capability is designed in Phase 3. No nullable
ownership lookup by email. Inventory absence means unavailable, not known zero stock.

## Target invariants and deletion policy

| Entity | Constraints and indexing | Deletion |
|---|---|---|
| brands/categories | global unique canonical lower-case ASCII slug (separate namespace per table); name policy explicit; categories.parent_id nullable, index; prevent cycles in transactional lifecycle action | restrict if referenced; archive |
| products | nullable brand_id during expand; lifecycle draft/published/archived; published_at nullable; index (status,published_at,id); never reuse identifiers | archive existing sellable records; restrict future financial refs |
| product_category | unique(product_id,category_id); index(category_id,product_id) | cascade replaceable pivot only on approved unused parent deletion |
| product_variants | product_id required; unique immutable normalized ASCII SKU; canonical sorted option fingerprint unique(product_id,fingerprint); one empty combination default | archive, restrict financial/inventory references |
| attributes/options | unique attribute code; option unique(attribute_id,code); variant_options unique(variant_id,attribute_id) and composite FK(attribute_id,option_id) to option unique pair | restrict referenced definitions; replace only unused selections |
| media/translations | ordered media; unique(entity_id,locale), allowlisted locale and fallback; storage ownership; index(entity_id,position,id) | cascade metadata only for approved unused parent removal; async object cleanup after commit |
| inventories | unique variant_id; one location; missing row = unknown; explicit opening movement; on_hand and reserved integers, 0 <= reserved <= on_hand | restrict; preserve ledger |
| inventory_movements | immutable deltas, actor/reference/reason/correlation, unique operation key as defined per mutation; index(inventory_id,id) | restrict |
| reservations (P2 design/P3 orchestration) | order_id + variant_id unique, qty positive; status held/consumed/released/expired; index(status,expires_at,id) | preserve transitions; no incomplete public endpoint |
| carts/items | user or random hashed guest capability bound to session (exclusive); unique(cart_id,variant_id); 1–20 qty and max 50 lines; define one active cart via unique active key and transactional merge | cascade disposable cart lines; expire anonymous capabilities |
| addresses | user_id required; index(user_id,id); owner-only | customer can delete saved addresses; never delete checkout snapshot |
| orders/items | keep historical nullable FKs; add nullable variant_id and SKU/name/amount/discount/tax snapshots; new payable orders require complete snapshots and owner/capability; index orders(user_id,created_at,id) and item(order_id,id) | restrict financial rows; audited anonymization consistent with retention |
| payment_attempts/payments/refunds (P3) | separate provider IDs, unique idempotency/ref constraints, integer money, verified transitions and reconciliation, refund <= captured | restrict; no migration now |

DB checks where MySQL version supports enforcement; SQLite unsigned declaration alone is insufficient.
Application validation is also required. Cross-row totals, one active default, category cycles,
ledger consistency and reservation transitions need transactions plus tests, not just CHECKs.
UTC timestamps in application/database; timezone conversion only for presentation. Preserve old timestamps.
Use signed BIGINT with non-negative checks for money and quantity bounds, PHP 64-bit; unsigned
legacy columns stay unchanged. Normalize slugs/SKUs before validation, choose explicit collation
and reserve LEGACY-P namespace case-insensitively; do not reuse archived keys.

## Money and historical data

USD exponent 2 only; no FX. Current product price 0.01–999999.99 maps exactly to 1–99,999,999 cents.
Quantity 1–20, max 50 lines. Before shipping/tax, max line total 1,999,999,980 and cart subtotal
99,999,999,000 minor units; bound later shipping/tax separately and guard integer overflow.
Define subtotal = sum(unit_minor × quantity); discount = sum(line discounts) <= subtotal;
tax = sum(line tax) plus explicit shipping tax if enabled. Total = subtotal − discount + tax + shipping.
Line total = unit_minor × quantity − line_discount_minor + line_tax_minor. All components
nonnegative, currency same across quote/order/lines; deterministic rounding per policy.
Prefer integer arithmetic / exact rational rates with documented rounding; no browser price authority.
Shipping address snapshot must be copied from validated checkout, not mutable address FK alone.
Old orders keep existing status, total, nulls, title, product_id and original decimal display.
A legacy title/email/price match is never evidence of product, variant, owner, tax or payment.

## Expand → backfill → switch → contract

1. **Now (Task 1):** snapshot/backup, record SHA + migrations + MySQL version and audit counts/hashes.
   Reconcile missing constraints, invalid prices, inconsistent pending rows, suspicious paid history,
   collisions and orphan references manually. Treat report success as review input, not release signoff.
2. **Task 2:** additive brands/categories/pivot and nullable product lifecycle fields initially.
   Deploy compatible readers; do not silently publish old rows or unexpectedly hide the storefront.
   Review old catalog visibility and backfill reviewed publication status before switching public reads.
3. **Task 3:** create variants/options/media/translations with keys/indexes. Allocate reserved
   LEGACY-P{id} for exactly one default variant per approved existing product, using
   MinorMoney on decimal price. Backfill in bounded chunks with deterministic ordering,
   unique SKU and combination constraints, transactional conflict detection per chunk.
   Record actual product_id→variant_id in new variant rows; do not assume equal IDs.
   Reject any pre-existing SKU collision rather than overwrite; on reruns compare exact approved mapping
   and price, fail on drift. Dry-run mapping hash is a proposal, not actual variant mapping.
   Preserve old image until validated media storage is established. Do not modify order_items.variant_id for old rows.
4. **Task 4:** create inventory/movements/reservations. No fabricated opening balance or known-zero stock.
   Explicit count/opening adjustment required before a variant becomes available. Lock rows in ascending
   variant id, update projection and ledger within transaction. Do not enable consumption/finalization before P3.
5. **Task 5:** scoped carts and addresses; compatible server quote for unambiguous default variants,
   extend pricing with shipping/tax/discount only once approved rules exist. Old product API and SPA keep
   stable IDs and display fields. Dual-write only where an explicit authoritative source and reconciliation exist;
   freeze pricing writes during migration rehearsal/cutover if necessary.
6. **Before switch:** restore a private production-like MySQL snapshot; take pre-migration report.
   Apply Task 2/3/4/5 patches as individually approved; rehearse each actual migration and backfill,
   compare fixed legacy count/hash by table against pre-report with writers stopped, validate new mapping,
   stock, FKs and indexes independently. New rows may be expected, but existing financial projection must
   not change. Capture duration/locks/schema SQL, full test matrix, snapshot restore rehearsal.
7. **Switch:** release only after approval and green CI, with backup and rollback window. Retire legacy columns
   in a separate reviewed migration only after consumers migrate. Never treat down() as a backup.
   MySQL DDL auto-commits; rollback may require restore, replay approved changes and downtime.
   Once new dependencies/business writes exist, dropping tables can destroy data; prefer forward fixes.

### Compatibility matrix

| Existing caller/data | Before switch | After approved switch |
|---|---|---|
| public product list/detail | id,title,description,image,price unchanged | keep same resource fields; add variant availability; published only |
| product staff write | existing policy + bounded FormRequest | lifecycle/brand/category and variant writes authorized, archive rather than delete |
| quote product_id | Phase 1 server price & bounds | adapter only for unique default variant; ambiguous product rejected |
| authenticated order POST | same verified identity, checkout key/fingerprint | new snapshots/pricing and stock revalidation via P3 transaction; legacy key behavior stable |
| old order history | nullable owner/product refs, legacy display | leave rows and nulls intact; no guessed variants or owner |
| old payments | 503 routes | remain disabled until separately verified P3 integration |

## Run the audit and tests

See companion setup instructions. The audit is CLI-only and requires local/testing and explicit
snapshot confirmation. It reads fixed table names and emits only aggregate hashes, schema
metadata and counts, no individual customer records or proposed per-row SKU list. Keep report
private; hashes of business snapshots are not a replacement for backups or anonymization.
Run offline with writers stopped; a multi-query report is not a transactionally consistent snapshot
on an actively changing DB. Use a read-only DB account for the audit where possible.
Exit 0 = no automated blockers; exit 1 = blockers or execution failure. A successful report
does not certify payment, data provenance, schema performance or actual backfill. Review
pending items without a product manually (FK nullOnDelete preserves history).
Tests cover metadata, row preservation, repeatability, bad prices, pending totals, paid records,
guard, SKU preflight and a real historical Phase 1 migration on a dedicated SQLite in-memory DB.
Real MySQL upgrade against a production-like snapshot is a required follow-up, not a claimed result.
