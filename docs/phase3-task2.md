# Phase 3 Task 2 — sandbox gateway initialization
Apply after revised Task 1 on main 771db3a. New owner/session/CSRF-scoped POST
/api/v1/checkout/orders/{order}/payment uses the immutable checkout amount and provider choice.
POST /api/v1/checkout/orders/{order}/paypal/capture uses only the persisted PayPal order ID.
Both require local/testing, CHECKOUT_ATOMIC_SANDBOX, CHECKOUT_TEST_RULES and
PAYMENTS_SANDBOX_ENABLED=true; all three default false. No live keys; Stripe/Razorpay key
prefixes checked, PayPal fixed sandbox host. Set dedicated test credentials and stable account
labels in .env, never commit secrets. Use Stripe test Payment Element, PayPal sandbox JS SDK,
or Razorpay test Checkout with the returned session; UI integration is deferred.
Stripe and PayPal receive stable provider idempotency identifiers. Razorpay receipt is a
correlation identifier, not an idempotency guarantee. Local order lock claims the attempt,
remote calls happen outside transactions, uncertain outcomes are blocked from blind retries.
Client session encrypted at rest and owner-only no-store response; never log secrets.
Legacy URLs stay disabled and no callback or capture response marks an order paid.
Provider-created holds stay reserved until authoritative resolution; unknown initialization
without provider ID requires manual reconciliation. Gateway configuration errors before a
remote call may conservatively leave an uncertain attempt. No payable production totals.
Run php artisan test --filter=Phase3GatewayTest and all tests; HTTP calls are faked.
