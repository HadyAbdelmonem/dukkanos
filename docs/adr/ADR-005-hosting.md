# ADR-005 — Cloud hosting, local Docker Compose, deployment

- **Status:** Approved — Phase 0 gate, 1 Dec 2026 (owner: Hady Abdelmonem)
- **Date:** 2026-12-01
- **Deciders:** Owner (approver); senior product engineer / architect (author)
- **Roadmap references:** Roadmap §2 (Hosting model, Deployment), §6 Q16, F1.1, F1.7, F12.6; Baseline §2, §9, §10
- **Related ADRs:** ADR-001 (stack), ADR-002 (tenancy), ADR-004 (file storage), ADR-012 (backups/restore)

## Context

DukkanOS is a centrally cloud-hosted web application over HTTPS. The
authoritative database and private files live on server infrastructure, not
on a cashier's laptop or phone, and an authorised owner/employee must be able
to sign in from another supported device and see the same current business
data (F1.7). Local development uses Docker Compose. The shop's internet
reliability is assessed in Phase 0 (§6 Q16); full offline POS is Phase 16,
not the pilot.

## Decision

1. **Production: centrally cloud-hosted, HTTPS only.** One containerised
   Laravel application behind an HTTPS reverse proxy, one MySQL 8.4
   database, private file storage on server infrastructure (ADR-004).
   Secure cookies, secure headers, TLS everywhere; no HTTP production
   endpoint.
2. **Local development: Docker Compose.** Services: `app` (PHP 8.4 +
   Laravel), `mysql` (MySQL 8.4), `redis` (optional — introduced only when
   a measured requirement needs it, Baseline §2), and a mail catcher for
   development mail. `.env.example` documents every variable; `.env` is
   never committed.
3. **Browser is a thin client, never authoritative.** Local storage,
   IndexedDB, service-worker cache, or an offline cart must never become
   the authoritative financial or inventory store. Long-lived secrets, full
   OAuth refresh tokens, and authoritative ledger balances are never stored
   in the browser (F1.7; E1.9).
4. **Multi-device by construction.** All state lives server-side, so the
   mandatory device-switching test (create on Device A, verify on Device B
   with no manual file transfer) passes by architecture (E1.7).
5. **Network-loss behaviour.** Network loss must not produce silently
   duplicated or falsely posted operations: server-issued IDs, idempotency
   keys (ADR-007), and clear pending/failed states with safe retry (E1.8,
   E12.5). A transaction is never shown as posted until the server confirms it.
6. **Deployment and rollback (summary; detail in ADR-012).** Containerised
   deploy with a verified backup/restore point before any risky change
   (destructive migration, upgrade, restore, mass data change), a staged
   rehearsal where applicable, and a rollback plan (previous container
   image + restore from the pre-change backup point). Production hosting,
   database, file storage, backups, monitoring, TLS, and disaster recovery
   are documented as part of Phase 1 (F1.7), not improvised at first deploy.
7. **Least privilege.** Separate credentials for app, database, and backup
   access, each with the minimum privilege it needs (Baseline §10).

## Consequences

- **Positive:** one source of truth for money and stock; staff can move
  between devices without syncing files; backups and restores are
  server-side and tenant-scoped (ADR-012).
- **Positive:** local Docker Compose makes "fresh clone → running app with
  one documented command" (Phase 1 gate, E1.1) achievable and repeatable.
- **Negative / cost:** the shop depends on its internet connection for
  live operation. That is the roadmap's default (§6 Q16) and is mitigated
  by the network-outage safe procedure (F12.6) and — if Phase 0 assessment
  shows unreliable connectivity — an ADR comparing dual-ISP/4G backup and
  LAN/on-prem options. Full offline sync stays Phase 16 either way.
- **Constraint:** Redis is optional initially. Core business correctness
  must never depend on cache availability (Baseline §2).

## Alternatives considered

- **On-premise / LAN server in the shop** — not adopted as the default.
  It is evaluated by ADR only if the Phase 0 connectivity assessment
  (§6 Q16) shows the shop's internet is unreliable (F12.6). It would move
  backup, TLS, and disaster-recovery responsibility into the shop.
- **Database / files on the cashier's device, synced later** — rejected.
  It contradicts the hosting model, breaks the multi-device test, and makes
  authoritative balances depend on a device that can be lost or stolen.
- **Serverless / multi-service deployment** — rejected for the pilot. It
  conflicts with the modular-monolith decision (ADR-001) and with
  single-transaction posting (ADR-006).
- **HTTP internally with TLS only at the edge** — rejected as a stated
  default. TLS is end-to-end to the reverse proxy at minimum, and secure
  cookies/headers are enforced; any internal-plaintext exception needs a
  security review, not a quiet default.

## Security / privacy / cost implications

- TLS, secure cookies/headers, least-privilege credentials, and rate limits
  are baseline, not optional hardening (Baseline §10; F12.9).
- Hosting cost is one app container + one MySQL 8.4 database + object
  storage for backups (ADR-012). No per-branch server cost in the pilot.
- No customer data leaves the hosting boundary except through explicitly
  approved integrations (none in the pilot) and the owner's own backup
  destination.

## Migration / rollback

- Greenfield: Phase 1 establishes Docker Compose locally and documents the
  production hosting, deployment, and rollback procedure (F1.7).
- Rollback of a deploy: redeploy the previous container image; if a
  migration already ran, restore from the pre-deploy backup point
  (ADR-012) and record the incident. Never roll back by hand-editing
  production schema (Baseline §8).

## Tests / evidence required

- E1.1: from a clean clone, the documented setup command starts the app
  and its dependencies; fresh migration + seed complete with no undocumented
  manual steps.
- E1.7: device-switching test (Device A → Device B, same server records
  and balances, no manual file transfer).
- E1.8: network interruption before / during / after submit — safe retry,
  one operation or a clear pending/failed state, never a false "posted".
- E1.9: browser-storage inspection — no authoritative balances, ledger
  records, long-lived secrets, or OAuth refresh tokens in browser storage.
- E12.5: connectivity tolerance during cart editing and payment submission.

## Conflicts / questions

- **Exact production hosting provider.** The roadmap fixes the model
  (centrally cloud-hosted, containerised, HTTPS reverse proxy) but not the
  provider. Status: **OPEN — owner decision required at Phase 0 gate**
  (provider must support MySQL 8.4, S3-compatible object storage, TLS,
  hourly backups, and a documented region/latency/cost — see ADR-012).
- **Mail catcher choice.** Baseline F1.1 requires a mail catcher in Docker
  Compose without naming one. Proposed default: Mailpit. Status: **OPEN —
  owner decision required at Phase 0 gate** (Mailpit proposed; any
  equivalent is acceptable if recorded at scaffold).
- **Shop internet reliability (§6 Q16).** Assessed in Phase 0. If it is
  unreliable, the LAN/on-prem ADR (F12.6) is written before pilot
  deployment. Status: **OPEN — owner/accountant confirmation required at
  Phase 0 gate** (connectivity assessment result).

## Approval status

Proposed — awaiting owner approval at Phase 0 gate. Not approved.
