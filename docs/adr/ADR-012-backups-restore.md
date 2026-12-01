# ADR-012 — Hourly backups, restore, and disaster recovery (mandatory Phase 0 ADR)

- **Status:** Approved — Phase 0 gate, 1 Dec 2026 (owner: Hady Abdelmonem)
- **Date:** 2026-12-01
- **Deciders:** Owner (approver); senior product engineer / architect (author)
- **Roadmap references:** Roadmap §2 (Backup before risky data changes, Phase 0 ADR 7), F12.11, F12.12, Alpha Pilot Gate prerequisite 1; Baseline §15
- **Related ADRs:** ADR-005 (hosting), ADR-004 (file storage — attachment manifest), ADR-006 (posting — restore consistency), ADR-002 (tenancy — tenant isolation of backups)

## Context

A shop's money and stock live in this system. Losing an hour of postings —
or discovering the backup cannot be restored — is a business-ending event,
not an IT inconvenience. The roadmap therefore requires one recoverable
restore point every hour per enabled tenant (RPO ≤ 1 hour), encrypted,
tenant-isolated, checksum-verified, with a practised restore path, and it
makes hourly backup + a successful restore drill a prerequisite of the
Alpha Pilot. Google Drive backup is separately gated by Google's written
consent and stays disabled until that gate passes. This ADR is the mandatory
Phase 0 ADR 7.

## Decision

1. **Cadence and RPO.** One recoverable restore point **every hour** per
   enabled tenant under normal operation. Recovery-point objective:
   **RPO ≤ 1 hour**. A missed run is never displayed as successful.
2. **No overlap, no silent skip.** The hourly scheduler uses distributed
   locks and idempotency keys (ADR-007) so workers never overlap or
   silently skip an hour. A missed run during downtime triggers an
   immediate catch-up job and an alert, and the delay/gap is recorded and
   visible (E12.10, E12.11). Manual "Backup now" is also supported. Pausing
   backups requires an explicit RPO warning and an audit-log entry.
3. **Consistent snapshot.** Each restore point is a transaction-consistent
   database snapshot **plus an attachment manifest** (ADR-004), so a
   restore reproduces the DB and its files as one consistent point with no
   broken media links (E12.12). Sessions, caches, OAuth secrets, and raw
   encryption keys are excluded from backups.
4. **Encryption and key separation.** Backups are **encrypted before
   upload** with unique tenant-scoped data-encryption keys. Key management
   / key-wrapping (KMS) is kept **separate from the backup objects**; key
   material is never stored beside backup objects, and never in the
   browser or logs (E12.13). A tenant's keys decrypt only that tenant's
   backups.
5. **Integrity.** Backups are compressed and checksum-verified **before and
   after upload**. A backup is not marked successful until upload,
   verification, and manifest persistence have all finished (E12.14).
   Tampering with or removing a backup object or attachment is detected by
   checksum/manifest, not discovered at restore time.
6. **Retention.** Default retention: **24 hourly, 30 daily, 12 monthly**
   restore points (configurable within limits). Retention never deletes the
   newest known-good point and never breaks an incremental chain. History
   shows intended/actual times, status, size, checksum, age of latest
   backup, gap in minutes, and consecutive failure count (F12.11).
7. **Approved destination: provider object storage.** Hourly backups run on
   the approved provider's object storage (ADR-005). The destination, its
   region, and its access credentials are recorded in the deployment
   runbook; credentials are least-privilege and secret-managed (Baseline §10).
8. **Staging restore first.** Every production restore is preceded by a
   staging restore of the selected point with schema, tenant, attachment,
   and sample record verification (stock / payment / GL / manifest /
   reconciliation) before production restore is offered (E12.18).
9. **Production restore safeguards.** Production restore requires:
   authorised Owner/support **plus 2FA**; a restore preview showing the
   RPO gap and affected records; creation of a fresh pre-restore backup;
   a read-only maintenance lock on the tenant; an atomic / blue-green
   restore; post-restore integrity checks; and **automatic rollback on
   failure** (E12.19, E12.20). MVP restore granularity is a full tenant
   snapshot.
10. **Independent DR copy.** A provider-controlled offsite disaster-recovery
    copy is maintained independently of any customer-connected storage,
    with portable tenant export support (F12.11).
11. **Google Drive connector: DISABLED.** The per-customer Google Drive
    backup connector (F12.12) stays **feature-flagged / disabled** until
    Google's express prior written consent for automated app-data backups
    to Drive, and the required OAuth/security verification, are documented.
    Until then, hourly backups run on the approved provider object storage
    with manual tenant download. A successful object-storage backup must
    never be described as Google Drive integration success (E12.22).
    After approval (if ever), Drive lifecycle rules apply (E12.23): each
    business connects its own account/folder (`DukkanOS Backups/<Business
    Name>/`) with narrowest OAuth scopes, server-side encrypted tokens,
    test-upload verification, health/quota monitoring, and clean
    disconnect/revocation preserving the customer's own Drive files.
12. **Failure handling.** Provider failures (OAuth revocation/expiry, wrong
    scope, deleted destination, quota exhaustion, rate limit, network
    interruption) produce a clear failure status, retry/backoff, alert, and
    audit record — never a false success (E12.16).

## Consequences

- **Positive:** the pilot can survive database loss, a bad migration, or a
  bad restore attempt — with a practised path back, not a hope.
- **Positive:** hourly points plus a staging-first restore make the Alpha
  Pilot safe to run in parallel with the shop's existing system.
- **Negative / cost:** hourly encrypted snapshots + retention + an offsite
  DR copy cost storage and engineering (scheduler, locks, manifest,
  verification, restore drills). That cost is a fixed requirement, not an
  optimisation target.
- **Negative / cost:** production restore is deliberately heavyweight
  (2FA, preview, pre-restore backup, maintenance lock). Restores are rare
  and dangerous; the friction is the safety.
- **Constraint:** restores are full-tenant snapshots in the MVP. Finer
  granularity (single document, single table) is not promised.

## Alternatives considered

- **Daily backups only** — rejected. RPO would be up to 24 hours; the
  roadmap fixes RPO ≤ 1 hour and makes it an Alpha Pilot gate.
- **Unencrypted backups on the same host / beside the database** —
  rejected. A host compromise or a storage leak would expose every
  tenant's financial data, and keys beside objects are not separation.
- **Google Drive as the primary backup destination** — rejected until its
  release gate passes (see §11 above). Google's API Terms require express
  prior written consent for automated app-data backups to Drive.
- **Backup without the attachment manifest** — rejected. A database
  without its receipt/invoice files is not a consistent restore point.
- **Restore directly to production without staging** — rejected. Staging
  verification is what proves the point is recoverable before the live
  tenant is touched.

## Security / privacy / cost implications

- Backups are the most sensitive data store in the system: they contain
  every tenant's money, stock, customers, and suppliers. Encryption,
  tenant-scoped keys, key separation, and tenant isolation (E12.15) are
  the controls; an unauthorised operator/user must not be able to decrypt
  another tenant's backup.
- Access to restore is owner/support + 2FA, audited, and time-bounded in
  effect (maintenance lock). Support access rules follow F16.8 when the
  platform exists; in the pilot, support restore access is explicit,
  authorised, and audited per incident.
- Cost: object-storage volume for hourly/daily/monthly points + the DR
  copy. Retention bounds the cost; the newest known-good point is never
  deleted to save space.

## Migration / rollback

- Greenfield: the backup management centre (F12.11), hourly scheduler,
  retention, integrity verification, and restore workflow are built in
  Phase 12, with the Alpha minimum (hourly scheduler, retention, integrity
  verification, successful restore drill against approved provider object
  storage) pulled forward to the Alpha Pilot Gate.
- Rollback of a failed restore is automatic (E12.20): the system returns
  to the pre-restore state (the fresh pre-restore backup), restores service,
  records the full audit, and reports the actual outcome. A failed restore
  never leaves the tenant half-restored.
- If the backup provider must change, the migration is: configure the new
  destination, run and verify backups there, keep the old destination
  read-only until retention on the new one covers the required window, and
  record the change in this ADR. Never switch destinations without a
  verified backup on the new one.

## Tests / evidence required

- E12.9: hourly cadence — intended/actual time, status, latest successful
  point per enabled tenant; pause requires explicit RPO warning + audit.
- E12.10: missed-run catch-up after scheduler downtime; gap visible,
  alert raised, never shown as successful.
- E12.11: two workers for the same tenant/hour (and retry after timeout)
  produce exactly one accepted backup point.
- E12.12: snapshot consistency — records + attachments created during
  backup restore as one consistent point, no broken links.
- E12.13: encryption before upload, tenant key isolation, key material
  not beside objects, sessions/caches/secrets excluded.
- E12.14: tampered/removed backup object or attachment detected by
  checksum/manifest; backup not marked successful until upload,
  verification, and manifest persistence finish.
- E12.15: tenant isolation of destination, manifest, keys, restore.
- E12.16: provider failure handling (revocation, scope, deleted
  destination, quota, rate limit, interruption) — clear failure, retry/
  backoff, alert, audit, no false success.
- E12.17: retention — only eligible points deleted; required chains and
  newest known-good point preserved.
- E12.18: staging restore verification (schema, tenant, attachments,
  sample records, reconciliation).
- E12.19: production restore safeguards (2FA, preview, pre-restore backup,
  maintenance lock, atomic/blue-green, post-restore checks).
- E12.20: injected restore failure → automatic rollback, service restored,
  full audit, actual outcome reported.
- E12.21: recovery-point claim — normal operation recovers to the last
  successful hourly point (RPO ≤ 1 hour); downtime gaps reported, not hidden.
- E12.22: Google Drive remains disabled/feature-flagged until written
  approval is documented; object-storage fallback tested independently.
- E2E-E: backup, restore, and post-restore verification end to end.

## Conflicts / questions

- **Exact object-storage provider.** The roadmap fixes the destination
  class (approved provider object storage) but not the provider. Status:
  **OPEN — owner decision required at Phase 0 gate** (provider, region,
  and credentials recorded in the deployment runbook once chosen).
- **RTO target.** The roadmap fixes RPO (≤ 1 hour) but not a recovery-time
  objective. Status: **OPEN — owner decision required at Phase 0 gate**
  (RTO depends on provider restore speed and snapshot size; it is set from
  the first measured restore drill, not guessed now).
- **KMS arrangement.** Key-wrapping must be separate from backup objects,
  but the specific KMS/provider arrangement follows the hosting provider
  choice. Status: **OPEN — decided with the hosting provider at the
  Phase 0 gate, recorded here.**

## Approval status

Proposed — awaiting owner approval at Phase 0 gate. Not approved.
