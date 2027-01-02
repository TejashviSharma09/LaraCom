# Approval-gated CD and rollback
Manual pull-based CD on dedicated VPS (no self-hosted runner executing untrusted PRs). Download the successful main-push CI artifact, verify SHA and source run, authenticate to GHCR with read-only scoped credential on VPS. Review expand/backfill/contract migration and queued payload compatibility, sufficient disk, maintenance notice, and independently tested backup. Do not deploy destructive migrations. A single VPS has downtime.

```sh
export SCHEMA_COMPATIBLE=yes BACKUP_EVIDENCE=/secure/restore-report.txt
export SMOKE_URL=http://localhost:8080 SMOKE_HOST=staging.example.com
bash deploy/production/release.sh deploy /secure/ci-artifact
```
Script takes host release lock, pulls by digest and checks revision label, checks runtime flags, stops ingress and workers, migrates once under Laravel lock, recreates processes, verifies health/catalog/Horizon. No automatically restored DB. If smoke fails, inspect logs and readiness, stop web if unsafe, and decide forward fix or prior digest only after schema compatibility assessment:
```sh
bash deploy/production/release.sh rollback "deploy/production/releases/$(cat deploy/production/releases/previous)"
```
If first release fails there may be no previous manifest. Use the last known-good CI artifact. A failed release does not overwrite recorded current digest; inspect actual running images before any compose command. Retain config revision offline. Operator tests login, CSRF, catalog, cart, admin access, disabled checkout. External sandbox only in approved disposable environment. Never treat HTTP health as payment readiness. Reconcile in-flight provider state (verified webhook / provider lookup) after recovery; do not blindly charge/refund or restore older DB over captured payments. Existing sandbox flags are fail-closed; a separate production authorization/feature design is required before live commerce. Promotion requires manual approval and Phase 6 Task 8 evidence.
