# Release evidence and portfolio
Copy deploy/production/release-gate/evidence.example.json to a private evidence directory and fill with specific CI run URLs, signed reviewer reports, benchmark/restore/alerts results and architecture documentation. Run python3 deploy/production/release-gate/check.py <file>. The checker rejects missing evidence and live-commerce authorization; it cannot independently verify the truth of external reports. Staging only. Actual commercial launch requires separately approved real merchant accounts, verified legal/tax/shipping/consent policies, pricing currency design and a production checkout implementation. Do not flip APP_ENV or bypass guards.

## Architecture
```mermaid
flowchart LR
 Browser --> TLS[Host TLS ingress]
 TLS --> Web[Nginx static / front controller]
 Web --> FPM[Laravel PHP FPM]
 FPM --> MySQL[(MySQL orders / inbox / outbox)]
 FPM --> Queue[(Durable Redis / coordination)]
 FPM --> Cache[(Evictable catalog Redis)]
 Worker[Horizon worker] --> Queue
 Scheduler[Single scheduler] --> MySQL
 Worker --> MySQL
 Worker --> Files[(Private files)]
 FPM --> Files
 FPM --> Public[(Public media)]
 Web --> Public
 MySQL --> Backup[Encrypted offsite backup]
 Files --> Backup
 Public --> Backup
```
```mermaid
erDiagram
 PRODUCT ||--o{ PRODUCT_VARIANT : has
 PRODUCT_VARIANT ||--|| INVENTORY : tracks
 PRODUCT_VARIANT ||--o{ RESERVATION : holds
 ORDER ||--o{ ORDER_ITEM : snapshots
 ORDER ||--o| PAYMENT_ATTEMPT : owns
 PAYMENT_ATTEMPT ||--o{ PAYMENT_REFUND : records
 ORDER ||--o{ COMMERCE_OUTBOX : emits
```
Checkout sequence: quote from server -> atomic order/reservation/idempotency key -> provider initialization sandbox -> signature-verified webhook or reconciliation -> paid/review -> durable event -> worker effect -> fulfillment/refund via authorization. A provider return is not payment proof. Architecture decision records: single monolith/process separation; same-origin React SPA and session CSRF; separate cache/coordination; immutable images and additive schema rollback; encrypted offsite restore. Existing Phase 1–5 docs describe API contracts; formal complete OpenAPI generation remains to be verified, not claimed.

## Demonstration plan
1. Private staging: secure login, verified staff access, publish product/variant, adjust inventory, catalog search, locale change, anonymous/customer admin denial; checkout intentionally disabled.
2. Dedicated disposable local sandbox: quote, duplicate checkout key, single order/attempt, signed duplicate webhook, fulfillment and partial refund, queue retry, reconciliation, C3 revenue view. Do not use live cards/accounts.
3. Show SQLite/MySQL/Redis and frontend CI, image digest and SBOM, deploy/rollback recording, aggregate telemetry, load curves, backup restore checks.
4. Explain tradeoffs and failures honestly. Score security/authorization 20%, data integrity 15%, payments/concurrency 20%, architecture 15%, frontend 10%, testing 10%, ops 10%, each 0–10 based on evidence. 8.5/10 is a learning target, not measured commercial experience.

Handover record: start/end git SHA, changed paths, server specs/cost, CI links, environment flags, measured latency/throughput/errors, RPO/RTO, blocked provider features, security findings, reviewer and release decision. No readiness claim until all verified.
