# Phase 5 — React SPA exit

Base reviewed: remote main 5ac1b5e3d49c517f0a158724a0a8921da92075e4 (Phase 4 Tasks 1–9, push CI successful). This track replaces the React SPA incrementally; it does not implement the separate Blade or Next.js tracks.

## Design and boundaries
- Strict TypeScript, modular route-level lazy loading, Zod runtime response checks, same-origin Axios client with stateful Laravel sessions and CSRF.
- TanStack Query caches server state; server variant cart, price and stock remain authoritative. No localStorage tokens or cart. Login rotates the session on the backend and merges guest items. OAuth accounts may use the explicit merge control.
- Account data is keyed by authenticated principal and refetched; sign-in/out use full navigation to avoid carrying another user's cache into the next session.
- React Hook Form/Zod login and registration, accessible forms, status/errors. Catalog locale (en/hi/fr), localized server text and money formatting; settings and preferred locale. Not a complete translation of every UI string.
- Atomic checkout requires a verified account. Guest browsing/cart are supported; guest payments intentionally remain unavailable. Checkout uses synthetic test rules, server-generated amount, stable UUID for replay, local order recovery. No live payment. Stripe Elements, PayPal SDK, Razorpay Checkout initiate/confirm only within Phase 3 sandbox constraints. Paid status exclusively from the verified backend. Card credentials are never handled by LaraCom.
- Admin modules show allowed operations. Laravel policy checks are still authoritative. Catalog/variant/state/taxonomy/media/translation/inventory, CSV transfers, orders/refunds/fulfillment, settings and role assignment. Protected system roles and admins cannot be modified in UI.
- C3 analytics uses UTC order creation cohorts, bounded to 90 days, USD, separate sandbox/live environments, confirmed attempt states and successful refunds. Not cash settlement/accounting or actual revenue when sandbox selected. Top product counts are grouped by the snapshot title (not revenue).
- Explicit history routes, API 404 never swallowed by SPA, route cache verified. Phase 6 is required for full production deployment.

## Tests
PHP regression suite and fixture browser tests must use a disposable database. Browser fixture script requires local SQLite basename laracom-phase5-browser.sqlite, explicit confirmation, disabled payment and notification providers. No actual provider credentials or real customer data allowed. CI retains MySQL/Redis verification and adds TS/lint/Vitest/build and real-browser local Laravel smoke.

## Remaining release gates
Provider SDK sandbox credentials and end-to-end real signed callbacks for all three gateways; real OTP/social sandbox runs; MySQL/Redis/Horizon and fresh CI on the applied commits; complete end-to-end accessibility and device audit; production observability and deployment (Phase 6). No real payment or production capability is asserted. Full guest checkout, full interface translation, and additional markets/currencies require separately designed backend/product work.
