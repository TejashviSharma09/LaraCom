# Task 4 — sandbox refunds, reconciliation, cancellation, fulfillment
Requires Tasks 1–3. All remote operations remain sandbox-only; no pricing or live activation.
POST /api/v1/staff/orders/{order}/refunds (verified manage_refunds permission or administrator)
takes operation_key UUID, amount_minor positive integer, reason (max 200). The DB order and
attempt locks serialize refund budget reservation; pending, successful and uncertain refunds
count towards the limit. Identical key returns prior result, conflicting key is rejected.
Provider mutation outside transaction; Stripe/PayPal idempotency headers, Razorpay receipt only.
No automatic mutation retry. A known remote refund ID is persisted before local effects;
unknown ID requires staff review in the provider dashboard. Only verified full refund changes
the order to refunded; partial refunds leave order paid but fulfillment blocked. Reviewed late
captures can be refunded; a confirmed full late refund releases the held stock. Consumed stock
is never restocked merely because of a refund; returns workflow is separately required.
POST /api/v1/checkout/orders/{order}/cancel owner-only, unstarted local checkout only;
remote/in-flight/unknown orders must reconcile first. GET /api/v1/checkout/orders/{order}/payment
owner-only status and refund summaries; no sensitive provider secrets.
Durable local outbox consumer creates exactly one sandbox fulfillment record for verified paid
orders; POST /api/v1/staff/orders/{order}/fulfill requires manage_fulfillment and a paid order,
consumed reservations, no unresolved/successful refund. This is a simulation record, NOT shipment.
Commands:
- laracom:process-payment-events: durable webhook inbox -> queue jobs.
- laracom:reconcile-payments: bounded read-only provider polling for known pending IDs,
  warns on unknown IDs; never retries remote writes.
- laracom:consume-commerce-outbox: idempotent local fulfillment projection.
- laracom:payments-audit --confirm-snapshot: local/testing review report; no remote API.
- laracom:expire-checkouts: only unstarted holds; ready/unknown remote attempts conservatively held.
Use DB_QUEUE_RETRY_AFTER=120 (or Redis 120), queue worker --timeout=90 and scheduler.
Run php artisan test --filter=Phase3OperationsTest, all tests and MySQL contention.
No real sandbox API calls executed by patch author. Unknown identifiers, disputes/chargebacks,
provider-side refunds outside the app, multi-capture/retry attempts, production tax/shipping/coupons,
guest checkout, UI widgets and real shipping remain manual/deferred. Do not use real money.
Never use live credentials or weaken gates. Do not reverse migrations after payment/refund activity.
