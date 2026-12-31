# Task 4 — Inventory and reservation boundary
Migrate; adjust_inventory is a new permission (admin has authority; assign explicitly to staff).
No inventory rows are manufactured; staff must post opening count (including an explicit zero).
POST /api/v1/catalog/inventory/{variant}/adjust: UUID operation_key, signed delta, reason opening/receipt/correction,
note required for correction. Inventory projection and immutable movement committed under locks in one transaction.
Same operation+payload returns existing movement, different payload fails. Lock order order->variant->inventory->reservation;
product-price paths lock product->variant->inventory. Multi-variant orchestration must sort variant IDs in Phase 3.
MySQL checks and SQLite triggers enforce stock/reservation bounds. Product detail exposes availability enum only.
New explicitly published products need known sufficient stock for product quotes; temporary legacy NULL status path remains
compatible with old Phase 1 advisory pending orders, not an assertion of availability. No automatic reservation or payment.
Internal hold/release/expiry primitives require a pending order and matching variant snapshot; consume belongs to verified
Phase 3 finalization (atomic -qty on_hand and -qty reserved, append movement, mark consumed); never consume via public API.
Phase 3 must coordinate expiration with verified capture/reconciliation and multi-line rollback.
Run Phase2InventoryTest plus prior suite in SQLite/MySQL. Real concurrent MySQL proof required before release; see Task 7.
Ledger model blocks Eloquent updates/deletes; DB users and raw SQL can still mutate, restrict privileges and audit separately.
