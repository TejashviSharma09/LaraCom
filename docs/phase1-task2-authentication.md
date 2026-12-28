# Phase 1 / Task 2 — Authentication

Base: upstream main at 44a6328563cf1f45c88d46fe3301869cb14dc7e5.

## Design

- First-party SPA uses Laravel's web middleware, session cookie and CSRF token; the protected API routes authenticate with Sanctum's web guard. The web group is applied explicitly so that CSRF does not depend on an Origin/Referer heuristic. Do not also add Sanctum's statefulApi middleware to these same routes.
- Axios obtains the CSRF cookie from /sanctum/csrf-cookie before login, registration, logout and recovery. The XSRF token is not the session credential. No browser bearer tokens remain.
- Passport stays installed for future dedicated third-party OAuth2 routes; LaraCom's current browser routes do not accept Passport bearer tokens. Configure 30 minute access, 30 day refresh and 30 day personal access token expiration. No new Passport issuing UI is introduced.
- Register assigns the server-selected Customer role with zero permissions. No numeric role fallback. Remove the ID=1 Gate bypass. Temporarily restrict user/role mutations and permission listing to Admin and reserve Admin/Customer role names. Task 3 will replace broad Gates with policies and explicit permission granularity.
- Legacy Socialite endpoints deliberately return 503. Task 4 will restore them with state and safe account linking. Existing social-only users can recover via password reset if they control a real email address; otherwise use a verified support process.
- Add email_verified_at and remember_token through an additive migration. Existing users are not automatically verified. Legacy tokens and existing database sessions are revoked in the migration. The credential invalidation is intentional and cannot be undone by rollback.
- Passwords use 12+ characters with a 72-byte bcrypt bound, Laravel's password broker, hashed storage, current-password confirmation for sensitive edits, signed email verification and per-IP/per-email throttling. The old default password is rejected on login; affected users must reset it. Other existing weak passwords need an explicit review.
- Password and email changes revoke Passport credentials and database sessions; the current session is invalidated. The supported production session driver is database (do not switch to file/Redis without a corresponding invalidation design). Password reset uses the Laravel broker; concurrent reset races and distributed revocation guarantees are not exhaustively tested here.
- Existing public order/payment routes are unchanged except removal of the duplicate order-store declaration. Their critical integrity issues remain; disable live checkout until Task 7. This patch alone does not make the store production-ready.

## Apply and configure

Back up the database first; migration logs out all clients, revokes existing tokens and requires email re-verification. Review existing administrators and role memberships for legacy unauthorized accounts before making the service public. Never use migrate:fresh against existing data.

    git apply --check LaraCom-phase1-task2.patch
    git apply LaraCom-phase1-task2.patch
    composer install
    php artisan optimize:clear
    php artisan migrate
    npm ci
    npm run build

Set APP_URL to the actual browser-facing backend origin and enable HTTPS in production. Use SESSION_DRIVER=database, SESSION_SECURE_COOKIE=true, SESSION_HTTP_ONLY=true, SESSION_SAME_SITE=lax, APP_DEBUG=false and a real authenticated mail transport. Set CORS_ALLOWED_ORIGINS as a comma-separated explicit list (no wildcard). For same-origin development, match the exact scheme/host/port used in the browser (e.g. http://127.0.0.1:8000); use the corresponding APP_URL. For future cross-subdomain first-party apps configure cookies and origins deliberately, and test with real browsers.

Use a trusted terminal to create an administrator if one is not already available:

    php artisan laracom:create-admin admin@example.com

The password is prompted without echo. Use a real mailbox; verify the link before opening admin. Never seed production with sample users.

## Tests and manual verification

    php artisan test --filter=AuthenticationTest
    php artisan test
    php artisan route:list --path=api/v1 -v
    npm run build

Run the regression suite on both SQLite and the production-equivalent MySQL configuration. Test actual browser GET /sanctum/csrf-cookie -> POST /api/v1/login -> GET /api/v1/user -> POST /api/v1/logout. Test absence of a CSRF token on a state-changing browser request (expect 419); Laravel bypasses CSRF checks in default feature tests. Verify cookie flags on HTTPS and that a legacy bearer or jwt cookie alone cannot authenticate. Verify a real email reset link, expiration/invalid signature, session invalidation on a second browser, and that user and role mutation endpoints reject non-admins. Password reset tests use the array mail transport/notification fakes. Check that no token appears in localStorage, URL or login response. Test production-like proxy and host settings.

## Deferred

Task 3: fine-grained authorization policies, ownership, role/permission constraints, role update atomicity and protected admin lifecycle.
Task 4: safe OAuth state, provider identity storage and verified-email linking.
Task 7: checkout containment, server-side pricing and provider payment verification.
Non-database sessions, MFA and external Passport client onboarding are outside this task.

Validation at generation: patch applicability and whitespace checks; full PHP/Composer and browser builds/tests were not executable in the available workspace.
