# P17-ADR-06 — Subdomain transport

- **Status:** Accepted in principle — Phase 17 records the decision; the transport itself is Phase 18 and is **not** built in Phase 17. Which transport is live must be recorded in `PROJECT_STATUS.md` at the Phase 18 gate (decision Q-1).
- **Date:** 2026-12-13

## Context

Each shop gets its own address: a real subdomain (wildcard DNS + wildcard TLS) or a path prefix (`/s/<subdomain>`). The current hosting plan may not offer wildcard TLS.

## Decision

Subdomain when the host supports wildcard TLS on the plan; otherwise the path prefix ships first behind the same middleware contract, and the ADR/status record which one is live. The middleware reads a resolved slug from either source, so switching later is a config change, not a rewrite.

Phase 17 only stores `businesses.subdomain` (unique, lowercase, 3–30 chars, `[a-z0-9-]`, reserved-word list, generated when not supplied). It does not resolve tenants by subdomain, does not read the `Host` header, and does not change post-login landing — all Phase 18.

## Consequences

Shops created in Phase 17 already carry their slug, so Phase 18 needs no backfill for them. Legacy shops have a null subdomain until assigned.
