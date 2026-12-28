# LaraCom Phase 1 — Tasks 2–7 consolidated implementation

Base: main 44a6328563cf1f45c88d46fe3301869cb14dc7e5. Apply this cumulative patch INSTEAD OF the earlier standalone Task 2 patch to that baseline.

## Scope and decisions

| Task | Implementation |
| --- | --- |
| 2 Authentication | First-party session + Sanctum; web middleware and mandatory CSRF; login/regeneration/logout; password broker, signed email verification, strong password rules, throttles, database-session and Passport credential revocation on password/email changes. Passport retained for future third-party OAuth2 APIs (30-minute access tokens, 30-day refresh/personal tokens); no browser bearer tokens. |
| 3 Authorization | Immutable system role keys; Customer without staff permissions; Admin privileged only through explicit policies, not a global Gate bypass. Admin accounts provisioned through trusted CLI; cannot create, promote, edit or delete an administrator via staff CRUD. Custom roles limited to explicit catalogue/order permissions. Per-resource policies and owner-scoped order queries. Role updates use transactional sync. |
| 4 Social OAuth | Stateful Socialite authorization-code flow; one short-lived provider/purpose/actor context, single-use state, PKCE for supported Google/GitHub drivers. Provider subject hashed and uniquely scoped by provider; authenticated, verified local account with current-password confirmation is needed to link/unlink. No auto-link by email; no bearer/provider tokens stored or placed in URLs. Google/LinkedIn verified claim and GitHub verified primary email may permit new Customer account; Facebook or unverified/missing email requires pre-existing verified local account and explicit linking. Email verification remains independent. Administrator social linking/sign-in is disabled. |
| 5 API security | Validated Form Requests, bound models, API Resources, explicit policies, bounded lists/items, upload MIME/size/dimensions, separate public upload disk, credentialed CORS with explicit origins, trusted hosts, throttles, CSV formula neutralization, no unsafe checkout endpoints. Laravel 401/403/404/422/429 errors; resource success data envelopes. |
| 6 Architecture | CartPricing contract bound to DatabaseCartPricing; CartItem/PricedCartLine/CartQuote/PendingOrderData DTOs; immutable integer money, OrderStatus/SocialProvider/PermissionName enums, CreatePendingOrder/ResolveSocialAccount/SaveRole/RevokeCredentials actions, domain exceptions mapped to 422/409, policies and request classes. No unnecessary payment manager, generic repository or gateway abstractions before Phase 3. |
| 7 Checkout containment | Real server quote, bounded quantities, batch DB pricing, currency fixed to catalogue USD, transactional pending order and immutable item snapshots, per-customer idempotency key/fingerprint and DB unique constraint. Only verified signed-in owners can create pending orders. Payment execution disabled with 503 for all 5 legacy endpoints. No unauthenticated order creation, no paid transition, no fulfillment. Revenue excludes pending and all legacy unverifiable orders. |

## Preflight before migrating

Back up the database and verify the current branch matches the baseline. Do not apply this after applying the old Task 2 patch without reconciling the diff. Never run migrate:fresh against real data.

Run these queries against the existing database BEFORE applying migrations:

    SELECT LOWER(TRIM(name)), COUNT(*) FROM roles GROUP BY LOWER(TRIM(name)) HAVING COUNT(*) > 1;
    SELECT LOWER(TRIM(name)), COUNT(*) FROM permissions GROUP BY LOWER(TRIM(name)) HAVING COUNT(*) > 1;
    SELECT LOWER(TRIM(email)), COUNT(*) FROM users GROUP BY LOWER(TRIM(email)) HAVING COUNT(*) > 1;

Investigate and reconcile duplicates explicitly. No automatic merging of account/role identities. Duplicate identical pivot rows are deduplicated. Existing passwords equal to the old fallback password will not authenticate; request a reset. Accounts with NULL passwords get unique random unknown hashes and can recover through a verified mailbox.

The migrations revoke OLD Passport access/refresh tokens, delete database sessions and reset links, add email verification, normalize email spellings, remove excess seeded Viewer/Editor permissions, reserve Admin/Customer system keys and mark existing orders legacy_unverified. No owner or paid state is inferred from old order emails/prices. Legacy social columns remain UNTRUSTED and are not imported; existing users must re-authenticate and explicitly relink. Social-only accounts with a fake/inaccessible email need a separately verified support recovery process. Review existing administrator membership before exposure. These credential/data-security changes are intentionally not reversible just by rolling back migrations.

## Apply

    git apply --check LaraCom-phase1-tasks2-7.patch
    git apply LaraCom-phase1-tasks2-7.patch
    composer install
    php artisan optimize:clear
    php artisan migrate
    php artisan storage:link
    npm ci
    npm run build

Do not re-seed production with demo users. Provision initial admin from a trusted terminal if needed:

    php artisan laracom:create-admin admin@example.com

Enter a real secure password interactively, then verify email. Create regular staff and assign limited roles from admin. Users with old role ID 1 are not automatically administrators; only the reserved Admin role key grants policy-defined admin actions.

## Environment

Use HTTPS in production: APP_DEBUG=false, APP_URL=https://your-domain, SESSION_DRIVER=database, SESSION_SECURE_COOKIE=true, SESSION_HTTP_ONLY=true, SESSION_SAME_SITE=lax, CORS_ALLOWED_ORIGINS as explicit frontend origins, real mail configuration. Shared cache must support rate limiting and atomic locks (database/Redis); the supported session driver is database, on the application database for coordinated revocation. Configure trusted reverse proxies at deployment so scheme/IP are correct. Do not use the old JWT cookie middleware or accept Passport tokens on first-party web routes.

For each OAuth app register the exact callback: APP_URL/api/v1/auth/google/callback (or github, facebook, linkedin-openid). Set the provider-specific client ID/secret in .env. Keep secrets outside source and logs. Test with actual providers, issuer/app settings, and registered redirect URIs. No independent raw ID-token decoding is done: Socialite exchanges the code with the provider and reads its authenticated userinfo. PKCE is enabled on supported Google/GitHub drivers when available; other confidential server flows still require state and authenticated code exchange. Facebook is link-only for new sign-ins. Strongly prefer real mail verification; no fabricated social email addresses.

Ensure the /storage path serves static assets only and cannot execute scripts; storage uploads are random-name raster images, never SVG/PHP. Existing images under the old public directories remain untouched. New uploads use storage/app/public/products via symlink. Product image HTTPS URLs are browser-only and not server-fetched. Existing image URLs can remain unchanged when editing other fields.

## Checkout contract

- POST /api/v1/checkout/quote: public, throttled, items = [{product_id, quantity}], returns integer unit/line/total cents from the database. No persistence.
- POST /api/v1/orders: first-party verified session + CSRF, checkout_key UUID, shipping names/address, items only. Email/user id/price/status/currency are server-owned. Returns pending_payment order, not paid. Same key and same payload returns existing order; mismatch returns 409. UI does not call a payment provider.
- GET /api/v1/user/orders: always own orders. GET /api/v1/orders: owners see only own, staff with view_orders may see all. Detail hides unauthorized records with 404; export needs both view_orders and export_orders. Legacy orders are staff-only unless ownership is independently reconciled in a later phase.
- Live Stripe, PayPal and Razorpay endpoints intentionally return 503. No hidden payment completion route.
- Pending orders do not reserve stock, charge, calculate tax/shipping, authorize or fulfill anything. Price snapshot is the USD catalogue subtotal. Idempotency is draft-specific, not payment idempotency; production concurrency and failures must be exercised using MySQL. Draft cleanup and inventory are deferred.

## Validation

    php artisan route:list --path=api/v1 -v
    php artisan test --filter=AuthenticationTest
    php artisan test --filter=AuthorizationAndCatalogTest
    php artisan test --filter=SocialAuthenticationTest
    php artisan test --filter=CheckoutIntegrityTest
    php artisan test
    npm run build

Verify with SQLite and production-equivalent MySQL. Manually exercise actual CSRF (missing token => 419; normal browser session succeeds), HTTPS cookie flags, revoked credential behavior, account reset links/signed email verification, actual OAuth callbacks for each configured provider including denied/mismatched state and conflicting identity, upload serving behavior, role permissions and customer isolation, duplicate checkout submission under concurrent requests, role sync rollback and payment 503. Feature tests use mocks/fakes for provider/notification/storage behavior and do not substitute for live integration testing.

Validation during patch creation: exact fetched baseline applicability, whitespace checks, Babel syntax parse of all 12 JS/JSX source files present in the inspected checkout. PHP/Composer are unavailable; PHP tests have NOT been executed. Offline frontend dependency installation failed due to a missing cached package, so build/runtime validation remains pending.

## Deferred

Task 8 full automated testing/reliability gate (including real OAuth and cross-browser CSRF, dependency scans, parallel MySQL, deployment config). Phase 2 catalog/inventory, Phase 3 provider-specific payment state machine, immutable payable order, amount/currency verification, signed webhooks, replay defenses, transaction reconciliation, refunds, shipping/taxes, stock locks, queues, gateway strategies and manager. No production readiness claim before those gates. Existing public assets, old orders, role assignments and recovery issues require operator review.
