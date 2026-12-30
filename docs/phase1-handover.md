# LaraCom — Phase 1 handover and exit gate

## Review baseline

Repository: TejashviSharma09/LaraCom, main at `18fa9552994199ba9325b952d6315a0580cb1908`.
Tasks 2–7 are present on that revision; Task 8 is provided as a separate patch. The previous detailed implementation and migration notes are in `docs/phase1-tasks2-7.md`. No production data or remote branch was modified as part of Task 8.

## Phase 1 deliverables

| Task | Outcome |
|---|---|
| 1 — Audit | Original authentication, authorization, social identity, input validation and unsafe checkout/payment paths reviewed. |
| 2 — Authentication | First-party session/Sanctum, CSRF, strong password rules, verification/reset, throttling, credential revocation. |
| 3 — Authorization | Explicit policies, protected Admin/Customer roles, permission-scoped staff actions and owner-scoped orders. |
| 4 — OAuth | Stateful Socialite, expiring provider/purpose/actor context, explicit linking, verified email checks, no automatic linking or persisted provider tokens. |
| 5 — Validation | Form Requests, API Resources, bounded queries, upload restrictions, trusted hosts and CSV export protection. |
| 6 — Architecture | Actions, contracts, DTOs, enums, transaction boundaries, integer pricing and small controllers. |
| 7 — Checkout | Server-priced pending orders, per-customer replay protection, atomic order/item creation, legacy orders excluded from revenue, disabled unsafe payment routes. |
| 8 — Automated checks | Regression tests, SQLite/MySQL CI matrix, real HTTP CSRF/session smoke test, frontend build and dependency audits. Patch prepared; runtime results pending. |

## Task 8 changes

- `tests/Unit/MinorMoneyTest.php`: exact decimal-to-minor-unit conversion and invalid amounts (15 data cases).
- `tests/Feature/CredentialRevocationTest.php`: target-only Passport access/refresh token, reset token and database session invalidation.
- `tests/Feature/ProviderIdentityTest.php`: strict verification claims, verified-primary GitHub email, provider failures, context expiry/mismatch, actor binding, successful mocked link, replay and ownership isolation.
- `tests/Feature/TransactionRegressionTest.php`: checkout-key isolation across customers, injected second-item failure/rollback and retry, role/pivot atomicity under a foreign-key failure.
- `tests/Feature/ExampleTest.php`: isolate the backend page smoke from the Vite manifest.
- `scripts/phase1-http-smoke.py`: actual HTTP requests with independent cookie jars, missing/wrong/cross-session CSRF tokens, authenticated login/logout, anonymous isolation and disabled payment endpoints. No credentials beyond a disposable CI fixture; no live providers.
- `.github/workflows/phase1-verification.yml`: locked dependencies, PHP 8.3, SQLite and MySQL 8.4 runs, real HTTP smoke with a disposable database, Node 22 production build and Composer/npm audits. Runs on main pushes, pull requests or manually.

Baseline had 45 PHPUnit test methods including skeleton examples. Task 8 adds 13 methods, resulting in 58 methods (71 cases if all 15 money data-provider rows are counted separately). These are source counts, not successful test results.

## Apply and verify

From the repo root on the reviewed revision:

    git apply --check LaraCom-phase1-task8.patch
    git apply LaraCom-phase1-task8.patch
    composer install
    php artisan test
    npm ci
    npm run build
    composer audit --locked
    npm audit --audit-level=high

Use dedicated disposable databases for all test runs. Default PHPUnit configuration uses SQLite memory; the workflow overrides DB settings for its disposable MySQL database. Review both backend jobs and the frontend job in GitHub Actions after commit/push. Require the checks in branch protection when they are green. A failing audit is a gate failure, not evidence that the code is ready.

## Phase 1 exit checklist

- [ ] SQLite and MySQL suites green.
- [ ] Live HTTP session/CSRF smoke green; verify HTTPS Secure/HttpOnly/SameSite cookie flags on staging separately.
- [ ] React production build and dependency audits green.
- [ ] Existing data preflight and backup complete: duplicate role/permission/email reconciliation, admin membership audit, legacy order status review.
- [ ] Test real verification/reset email delivery, provider credentials/callbacks for Google/GitHub/Facebook/LinkedIn, denied consent and replay; mocked callback tests are not provider integration certification.
- [ ] Exercise parallel requests and failure/retry behavior against production-equivalent MySQL: this patch verifies transactions and serial idempotency, not contention or deadlock performance.
- [ ] Verify legacy login/session revocation, upload static serving and deployment hardening on staging.

At patch creation, static source review, YAML/Python parsing and git patch application checks were performed. PHP, Composer and Docker were unavailable in the execution environment; PHPUnit, MySQL services, live HTTP checks, frontend build and dependency audits have not been executed. GitHub Actions check results will be available after the user pushes. **Implementation complete for this patch; release gate not passed.**

## Next phase — Catalog and inventory

After the exit gate passes, start Phase 2 with relational catalog design (categories, brands, variants/SKUs, constraints and indexes), inventory/stock movements, reservations and expiry, catalog query/API performance, and admin workflows with policy/transaction tests. Keep pending-order snapshots stable. Do not enable payment processing or treat legacy orders as paid. Phase 3 should cover immutable payable orders, provider strategy/manager integration, verified webhooks, provider idempotency, concurrency, reconciliation and refunds.
