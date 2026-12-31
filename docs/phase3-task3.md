# Task 3 — verified webhook intake and finalization
Requires Task 2. Public sandbox-only POST /api/v1/webhooks/payments/{stripe|paypal|razorpay}.
Stripe uses official SDK signature/timestamp check over raw bytes; PayPal verifies on the fixed
sandbox API with configured webhook ID; Razorpay uses raw-body HMAC and event ID. Configure
provider sandbox webhooks and verify delivery. Only supported payment lifecycle notices enter
the inbox; no raw payload/PII retention. Unique provider/account/event ID, same ID conflicting
hash rejected. Acknowledge after durable receipt. Signature failures return 400; disabled 503.
Run scheduler and queue worker (timeout 90; queue retry_after greater than 90). The scheduled
dispatch command polls due rows. Job lease and bounded backoff/review preserve failed events.
A crash before provider ID is persisted is not auto-linked from untrusted payload.
Reconcile fetches authoritative provider order/capture, exact IDs, reference, currency/amount,
sandbox account; no webhook or browser-supplied amounts. Finalization locks order/attempt and
sorted inventory rows, consumes each held item once and commits payment/order/outbox together.
Expired or late captured payments enter review without fulfillment; pending provider orders
retain holds until confirmed cancellation or manual resolution. Cancellation confirmation releases.
Stripe payment_intent succeeded, PayPal COMPLETED with a single COMPLETED capture, Razorpay paid
with a single captured full-amount unrefunded payment. No multiple capture/partial payments.
Outbox is durable; consumption/fulfillment is Task 4. Sandbox paid orders excluded from revenue.
Tests: php artisan test --filter=Phase3WebhookTest; full suite. Provider calls mocked;
actual sandbox credentials, endpoints and callbacks must be tested separately. Do not deploy live.
