# Backup, recovery and security runbook
Training objectives RPO 24h/RTO 4h, not measured guarantees. Daily encrypted DB/private/public/Passport-key backup with controlled maintenance; use real backup/replication/PITR strategy before accepting live payments. Backups use protected temporary plaintext (restrict filesystem, encrypted host disk) and age public-key encryption; private key stays separate from VPS. Configure restricted offsite rclone destination, immutable/retention policy (e.g. 7 daily, 4 weekly, 12 monthly subject to privacy requirements), verify remote download and decrypt. Back up APP_KEY, runtime env, provider account recovery and deployment manifests separately in secure secret management; do not embed them in DB archive or commit. Redis durable queue is not part of this backup: pending durable outbox/inbox replay and provider reconciliation must be demonstrated; do not assume every Redis-only job recoverable.

```sh
CONFIRM_MAINTENANCE=yes AGE_RECIPIENT=age1... BACKUP_DIR=/secure/backups OFFSITE_REMOTE=approved:laracom bash deploy/production/backup.sh
RESTORE_PROJECT=laracom-restore-drill01 RESTORE_ENV=/secure/restore.env AGE_IDENTITY=/secure/recovery.agekey CONFIRM_DISPOSABLE=yes bash deploy/production/restore-rehearsal.sh /secure/backups/<archive>.tar.age
```
Use separate runtime env with disabled providers, same APP_KEY for encrypted fields, new DB/Redis credentials and immutable source images. Restore script refuses existing projects/volumes and never publishes web, starts workers/scheduler or touches original DB. Verify private invoice/export read, public image hashes, sampled encrypted data, order/payment/refund amounts and provider reconciliation separately. Record observed RPO/RTO, checks, backup timestamp, owner and restore evidence. Never restore over active captured payments. Archive may carry personal data; retain least privilege and deletion policy.

| Incident | Immediate action | Verify/recovery |
|---|---|---|
| Failed deploy/migration | Stop new traffic, inspect schema and logs, preserve database | compatible prior digest or forward fix; reconcile payments |
| Queue stale | Check Horizon, worker logs, failed jobs, heartbeat | replay only durable idempotent events; review unknown money state |
| Redis down | stop unsafe operations; restore coordination/durable service | queue and cache separately healthy, no bypass of limits |
| Late/missing webhook | inspect inbox and provider reference via authenticated provider dashboard | verified event/reconciliation, no blind retry |
| TLS expiry | renew certificate and validate ingress | HTTPS, cookie flags, renewal test |
| Leaked secret | revoke provider token, rotate affected credential, restrict access and notify owner | audit access, test new secret, reconcile payment state; APP_KEY rotation requires migration of encrypted fields |
| Data loss | preserve source, isolate restore, confirm RPO and approval | count/invariants, files and provider reconciliation, explicit cutover |

Security review: review RBAC/policies and cross-account tests; OAuth state/redirect and CSRF; webhook signatures/replay; refund audit; upload MIME and execution denial; dependency scan and SBOM; no public Horizon/DB/Redis or debug pages. Review SQL error logs and access retention, trusted proxy headers, CSP, backup secret access, recovery contacts and incident communication. For each incident document severity, owner, time detected, impact, action, verification and follow-up. Never include customer payloads in evidence.
