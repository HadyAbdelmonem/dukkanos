# ADR-004 — Private file storage and attachments

- **Status:** Approved — Phase 0 gate, 1 Dec 2026 (owner: Hady Abdelmonem)
- **Date:** 2026-12-01
- **Deciders:** Owner (approver); senior product engineer / architect (author)
- **Roadmap references:** Roadmap §2 (Files), F2.7, F12.4, Appendix C item 4; Baseline §2, §10
- **Related ADRs:** ADR-002 (tenancy), ADR-005 (hosting), ADR-012 (backups — attachment manifest)

## Context

DukkanOS stores attachments that are business evidence: supplier invoice
photos/PDFs, payment receipts, expense receipts, cheque photos, RMA photos,
and custody settlement receipts. They must be private, tenant-scoped, served
only to authorised users, and restorable together with the database
(ADR-012). Files must never be reachable by guessing a public URL, and must
never contain secrets.

## Decision

1. **Private storage only.** All uploaded files live in private storage
   (local private disk in development/Docker; the server/cloud private
   object location in production — never a public web path). Files are
   served through an authorised controller, never by direct URL.
2. **Signed, expiring URLs.** Downloads use signed URLs with a short expiry.
   A signed URL that has expired, or that is used by a user without
   permission on the owning record, is denied (E2.9).
3. **Allowlist validation.** Type and size are validated by content, not by
   extension alone: images and PDFs for the documented attachment kinds,
   with a per-kind size limit set in Phase 2 (F2.7) and recorded in the
   feature ledger. Disallowed types, oversized files, and malformed files
   are rejected before storage.
4. **Tenant-scoped polymorphic attachments.** One `attachments` table,
   polymorphically linked to its owning record (invoice, payment, expense,
   cheque, RMA, custody settlement, …), always carrying `business_id` and
   resolved through the same tenant scope and policies as its owner
   (ADR-002). Cross-tenant download is denied without leaking existence.
5. **Soft-delete only.** Deleted attachments are soft-deleted, never hard-
   deleted, so the audit trail and any linked financial evidence survive.
   Upload and delete actions are audited (F2.7).
6. **No secrets in files.** Never store wallet PINs, bank passwords, card
   CVV, full card numbers, OAuth tokens, or encryption keys in uploaded
   files or in file metadata/logs. A receipt photo that happens to show a
   sensitive value is handled by the same access rules as any attachment —
   it is never rendered in a public or shared context.
7. **Backup coherence.** The attachment store is part of the hourly backup
   manifest (ADR-012): a restore must reproduce the DB snapshot and its
   attachments as one consistent point, with no broken media links.

## Consequences

- **Positive:** attachments are evidence, not a leak vector — private by
  default, authorised per record, auditable, and restorable with the data
  they evidence.
- **Positive:** one attachment service is reused by every module
  (purchases, payments, transfers, expenses, cheques, RMA), instead of each
  module inventing its own upload handling.
- **Negative / cost:** every download passes through the application, so
  large files and high download volume cost application throughput; signed
  URLs keep the cost bounded, and no streaming optimisation is needed for
  pilot volumes. If a module later needs direct object-storage downloads,
  that is a new ADR, not a quiet change.
- **Constraint:** the file store must live on server infrastructure
  (ADR-005). Files on a cashier's laptop or phone are never the
  authoritative copy.

## Alternatives considered

- **Public disk with obfuscated filenames** — rejected. Obscurity is not
  authorisation; a shared link would expose another tenant's evidence.
- **Storing files as database blobs** — rejected. It bloats the database,
  hurts backup/restore performance (ADR-012), and complicates the
  attachment manifest.
- **Direct cloud URLs without an application check** — rejected for the
  pilot. Authorisation must be enforced per record and per user
  (ADR-002); a direct URL bypasses it.
- **Client-side-only validation** — rejected. Validation is server-side by
  content/size/type; client checks are UX only.

## Security / privacy / cost implications

- Upload abuse is a real attack surface: validate content, cap size,
  scan/reject malformed files, rate-limit uploads, and never execute
  uploaded content. Phase 12 re-tests upload hardening (F12.9, E12.7).
- Attachment metadata (filenames, MIME types) is tenant data and is never
  logged with file contents or secrets.
- Cost is storage volume on the private store; retention follows the same
  backup retention as the database (ADR-012). No per-file public CDN cost
  in the pilot.

## Migration / rollback

- Greenfield: the `attachments` table, private disk configuration, and
  signed-URL controller are built in Phase 2 (F2.7).
- If the production storage location must change, migrate by copying objects
  and re-verifying the manifest + checksums (ADR-012) before switching the
  disk configuration; keep the old location read-only until the first
  verified backup on the new location succeeds.

## Tests / evidence required

- E2.9: reject disallowed types/sizes and malformed files; private storage;
  signed-URL expiry; cross-tenant and unauthorised download blocked;
  upload/delete audited; deleted attachments soft-deleted.
- E12.3: attachment UI on purchases, payments, transfers, expenses,
  cheques, and RMA — permission and tenant checks at every entry point.
- E12.12 (snapshot consistency): a restore reproduces DB + attachment
  manifest as one consistent point.

## Conflicts / questions

- **Per-kind size limits and allowed types.** The roadmap fixes the
  mechanism (allowlist, private, signed URLs) but not the per-kind limits.
  Status: **OPEN — owner decision required at Phase 0 gate** (confirm the
  limit per kind, e.g. receipt photos vs supplier-invoice PDFs, with the
  Phase 2 implementation).
- **Production private-store location.** Local Docker uses the private disk;
  the production location is the same server/cloud private store as
  ADR-005. The exact production object location is decided with the hosting
  provider (ADR-005). No conflict; recorded for traceability.

## Approval status

Proposed — awaiting owner approval at Phase 0 gate. Not approved.
