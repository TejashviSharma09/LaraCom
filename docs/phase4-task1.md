# Phase 4 Task 1 — domain events, listeners and observers

Base: 746e0689feb63c0cc676e4ed0c13476807cab979 (Phase 3 Tasks 2–4).
This is a local-effects sandbox foundation, not live payment, fulfillment, mail or tax invoicing.

## Event topology

| Domain event | Authoritative producer | Stable operation key | Local effects |
|---|---|---|---|
| OrderPaid | ReconcilePayment after verified capture, stock consumption and paid transition; links existing commerce_outbox event | order-paid:{order_id} | invoice_snapshot, receipt intent, audit |
| OrderShipped | FulfillSandboxOrder after authorized pending -> fulfilled transition | order-shipped:{order_id} | simulated shipment intent, audit |
| InventoryLow | ApplyInventoryMovement after available stock crosses from >5 to <=5 | inventory-low:{movement_id} | inventory-team alert intent, audit |
| UserRegistered | CreateRegisteredUser shared by public/staff/local CLI/social registration | user-registered:{user_id} | audit; Laravel's existing verification event is separate |

No event from a rejected transition, a late payment in review, a repeated operation, or social login/link of an existing user. Initial low-stock openings and movements remaining below threshold are not new crossings. The threshold is a teaching default, not a runtime merchant setting; Phase 4 Task 6 will provide typed settings. Availability is on_hand minus reserved, so holding stock can trigger the alert; a sale consuming a hold does not double-trigger. Direct database changes, factories, legacy data and seeders do not manufacture domain events.

The financial transaction writes the existing Phase 3 commerce_outbox row plus a linked generic domain_outbox row. Existing laracom:consume-commerce-outbox keeps its independent fulfillment consumer and published_at marker. New events are forward-only; no historical paid or fulfilled order is backfilled automatically (including existing published Phase 3 records). A separate reviewed replay/backfill is needed if history must be projected.

Action -> same DB transaction: business state + outbox -> commit -> scheduler/CLI relay -> typed event -> synchronous local listeners -> effects + processed_at in one new transaction.

The relay locks a domain_outbox row; unique event_key prevents producer duplicates and unique (outbox_id, channel, recipient_key) prevents duplicate local effects. A row lock is shared between independent workers on MySQL; scheduler's withoutOverlapping is only an optimization. Listeners intentionally use synchronous dispatch under the relay transaction, not ShouldQueue or ShouldDispatchAfterCommit: the *producer* cannot emit external effects before commit, and all local effects must roll back together if any listener fails. Use the relay only as an independent command, never from a business action or uncommitted transaction. No assumption of global ordering between different outbox rows; dependencies must use durable state. External service delivery cannot use that DB transaction guarantee.

OrderPaid invoice uses the original Phase 3 immutable order/payment pricing snapshot (minor units, synthetic tax/shipping). It is a JSON artifact in domain_effects, marked sandbox, not a legal invoice or PDF. Historical capture facts remain even after refund; the payment/refund ledger is still authoritative. Receipt and shipment rows are pending_delivery intents (never sent); later Tasks 2 and 7 must add authorized delivery workers and separate provider outcomes. Recipient keys are logical order IDs or internal inventory-team rather than email addresses. Delivery must check current authorization/preferences and use provider idempotency plus reconciliation for ambiguous responses. Never blindly retry external writes. No secrets, email addresses, tokens or provider IDs in the new event payloads.

## Observer and cache invalidation

CatalogObserver handles ordinary Product and ProductVariant saves/deletes. CatalogInvalidation registers DB::afterCommit so rollback cannot invalidate. SaveProduct explicitly calls it for bulk pivot sync. Bulk query-builder or SQL paths bypass Eloquent observers: after an authorized, validated bulk write, explicitly call CatalogInvalidation::afterCommit() in the same transaction. The marker laracom:catalog:revision is a reserved cache invalidation signal; no public reads rely on cache until Task 3, which must cover all taxonomy/media/translations and inventory dependencies, TTL and outage behavior. Cache failure logs a redacted warning and does not undo a committed product mutation. Nothing critical to stock or payment lives in the observer.

Framework Registered is delivered after outer commit for verification (best-effort, logged on failure, existing verified session resend endpoint remains). This is separate from UserRegistered's durable audit; no new email provider is configured.

## Operations

Apply migration before new code handles traffic. Keep all sandbox guards as previously configured. Run:

    php artisan migrate
    php artisan event:list
    php artisan schedule:list
    php artisan laracom:relay-domain-events

The relay processes up to 100 eligible rows in ID order each invocation; scheduler runs every minute. When flags are off, order events stay pending; non-payment events can still be processed. Failure rolls back local effects, logs redacted event ID and exception type, sets retry delay (30, 60, 120, 240 seconds, then terminal failure on fifth failed attempt). Terminal failed_at requires explicit operator review. No automatic destructive retry/reset/pruning. Inspect pending/failed locally from a trusted CLI; fix code/data before reviewed requeue; preserve event identity. Do not delete financial facts.

    php artisan tinker
    App\Models\DomainOutbox::whereNull('processed_at')->count();
    App\Models\DomainOutbox::whereNotNull('failed_at')->get(['id','event_type','attempts','failed_at']);
    App\Models\DomainEffect::selectRaw('channel, status, count(*) as total')->groupBy('channel','status')->get();

Existing Phase 3 scheduler and worker remain enabled on disposable sandbox. This relay does not need queue worker itself. Task 2 transitions delivery to queue jobs; Task 3 adds caching; Tasks 4/5 introduce Horizon and stronger worker/scheduler operations.

## Tests

    php artisan test --filter=Phase4DomainEventsTest
    php artisan test

The feature suite covers paid rollback, replay/duplicate effect, mutable product price versus historical invoice, simulated shipment, listener failure with backoff, sandbox guard, late capture review, stock threshold crossings and replay, local/social registration and auth verification, rollback, model and bulk cache paths, bounded terminal failure. The existing Phase 3 real MySQL payment contention script now also competes two relay processes after refund and requires a single set of local effects. Run it only on approved disposable MySQL test DB:

    php scripts/phase3-payment-concurrency.php --confirm-disposable

See apply/validation handover for actual executed tests and pending gates. No production activation or payment behavior changes are intended. Do not revert the new tables after events exist; take a verified backup and use a forward migration.
