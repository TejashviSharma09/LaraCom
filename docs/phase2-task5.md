# Task 5 — cart, address, quote
Session/web/CSRF cart API: GET /cart, PUT/DELETE /cart/items/{variant}, POST /cart/merge and /cart/quote
(all under /api/v1). Guest token generated server-side, only hash stored in DB; not accepted from request.
One cart per authenticated user; first authenticated mutation or explicit POST merge after session login merges atomically. GET is read-only.
Merge clips to max 20 and current available stock and caps 50 lines; adjustment array explicitly reports
reductions. Old token tombstoned after merge; logout invalidates session. No guest order creation.
Cart variants require known available inventory. Guest/cart quote does not hold stock. Cart estimate
returns integer subtotal, line discount/tax, shipping and total; one coupon, starts/ends, usage cap,
min subtotal, fixed cents or percentage basis points; discount allocated by ascending variant ID
sequentially (policy v1); per-line half-up tax. No redemption on quote. Test-only pickup/test_shipping
rules require checkout.phase2_test_rules=true in local/testing; production rules unconfigured and
payable=false, not a claim of tax compliance. Staff coupon create/list/archive APIs.
Saved address owner-scoped US ZIP/country example only; original shipping_address string supported.
Order/quote accepts product_id OR variant_id per line. Legacy product-only fingerprint remains unchanged;
new variant identifiers use tagged fingerprint. Product-ID path accepts unambiguous default; explicit
variant path requires stock. Order saves variant/SKU/name/unit price and validated address snapshot;
legacy pending order does not apply cart estimate discounts/tax/shipping or reserve stock. Payment
remains disabled; payable quote and redemption orchestration are Phase 3. APIs ready for SPA integration,
not full cart checkout React redesign. Test Phase2CartTest and old test suite.
