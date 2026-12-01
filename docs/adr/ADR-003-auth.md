# ADR-003 — Authentication, sessions, and TOTP 2FA

- **Status:** Approved — Phase 0 gate, 1 Dec 2026 (owner: Hady Abdelmonem)
- **Date:** 2026-12-01
- **Deciders:** Owner (approver); senior product engineer / architect (author)
- **Roadmap references:** Roadmap §2 (Auth), F2.1, F2.2, F2.6, §6 Q14/Q19; Baseline §2, §10
- **Related ADRs:** ADR-002 (tenancy), ADR-005 (hosting), ADR-012 (backups/restore)

## Context

DukkanOS holds money, stock, and customer data for a real shop, used by
several staff roles (Owner, Manager, Cashier, Accountant, Warehouse) from
more than one device. Authentication must be Laravel session auth for the
Inertia application (Roadmap §2; Baseline §2), with rate-limited login,
password reset, TOTP two-factor authentication, session management, and a
security-event log. 2FA is enforced for the Owner role by default. No
separate API authentication is introduced until an API client/integration
actually exists (Baseline §2).

## Decision

1. **Session authentication.** Laravel session-based web authentication for
   the Inertia application. Secure cookie settings, HTTPS-only in production
   (ADR-005). No token/API auth in the pilot.
2. **Login controls.** Rate-limited login (throttling on repeated failures),
   password reset with expiring, single-use tokens, and a security-event log
   covering login, failed login, password reset, session revocation, and
   2FA events (F2.1).
3. **Password policy.** Passwords are hashed with Laravel's default hasher;
   never implemented from scratch (Baseline §10). Minimum-length and
   reset-expiry rules follow Laravel defaults unless the owner sets a
   stricter policy at the Phase 0 gate.
4. **TOTP 2FA.** Time-based one-time passwords: enrol, verify, reject
   incorrect/expired codes, single-use recovery codes, revoke/re-enrol.
   Enforced for the **Owner role by default** (configurable setting, F2.2).
   Recovery must never expose the TOTP secret. Production restore and other
   owner-only destructive operations also require 2FA (ADR-012).
5. **Session management.** Users can list their active sessions and revoke
   any of them; logout invalidates the session; a revoked session cannot
   continue using protected endpoints (E2.1).
6. **Roles are authorisation, not authentication.** Roles/permissions,
   branch/warehouse/cash-account scopes, and maker-checker approval live in
   F2.4/F2.9 and ADR-002; this ADR covers only proving identity and
   protecting the session. Never rely on hiding a UI button as security.

## Consequences

- **Positive:** one well-understood auth mechanism for the whole Inertia
  app; 2FA on the Owner account protects the highest-privilege identity,
  which is also the account that can approve restores, close periods, and
  change approval thresholds.
- **Positive:** session revocation gives the owner a real response to a lost
  or stolen device — essential for a multi-device shop (F1.7).
- **Negative / cost:** staff must enrol in TOTP (an authenticator app);
  account recovery for a lost 2FA device needs a documented, owner-approved
  procedure — it must not become an informal backdoor. Recovery codes are
  the supported path; any manual 2FA reset is itself an audited,
  permissioned operation.
- **Constraint:** password-reset and 2FA flows are rate-limited and audited
  like login, so they cannot be abused for enumeration or brute force
  (Baseline §10).

## Alternatives considered

- **Sanctum / token API auth from day one** — deferred, not rejected.
  Baseline §2 allows separate API authentication only when an API client or
  integration is actually introduced (Phase 16, F16.7). Building it in the
  pilot would add a second auth surface to secure and test.
- **Social / OAuth login** — rejected for the pilot. Staff accounts are
  business accounts; external identity providers add dependency and account-
  recovery risk with no pilot requirement.
- **Passkeys / WebAuthn** — considered and deferred to the backlog. TOTP is
  the roadmap's specified mechanism; passkeys can be evaluated in Phase 16
  if the owner wants them.
- **2FA optional for everyone** — rejected. Owner enforcement is a fixed
  roadmap default (F2.2); relaxing it needs an ADR and owner approval.

## Security / privacy / cost implications

- Highest-value targets are the Owner account and any account with payment
  reversal, transfer approval, or period-close permission. TOTP + session
  revocation + security-event log are the mitigations; the E2.1/E2.2 test
  pack proves them.
- Never log passwords, TOTP secrets, recovery codes, or tokens. Never store
  a TOTP secret where the browser or logs can read it (Baseline §10).
- No additional cost: TOTP uses the user's own authenticator app; no SMS
  provider is required (and SMS 2FA is not adopted — it is weaker and
  adds a vendor dependency).

## Migration / rollback

- Greenfield: auth tables, 2FA columns, and session handling are part of the
  Phase 2 migrations. No migration of an existing user base exists.
- If 2FA enforcement must be relaxed for a specific owner (for example a
  lost device with no recovery codes), that is a permissioned, audited,
  owner-approved manual procedure — never a code change that disables
  enforcement globally, and never a silent one.

## Tests / evidence required

- E2.1: valid/invalid login, throttling, password-reset expiry/reuse,
  session listing/revocation, logout invalidation, security-event audit.
- E2.2: TOTP enrol, verify, reject incorrect/expired codes, consume each
  recovery code once, revoke/re-enrol, enforce Owner 2FA per the setting.
- E2.8 (audit): 2FA and session events are immutable audit records.
- Phase 12: rate limits, IDOR, and tenant/branch/account isolation re-tested
  under the security review (F12.9, E12.7).

## Conflicts / questions

- **2FA recovery procedure.** The roadmap requires recovery codes and
  forbids exposing the secret, but the exact owner-approved manual reset
  procedure for a lost device + lost recovery codes is not specified.
  Status: **OPEN — owner decision required at Phase 0 gate** (who may
  perform it, what evidence is required, and how it is audited).
- **Password policy strictness.** Laravel defaults are adopted unless the
  owner sets a stricter policy. Status: **OPEN — owner decision required
  at Phase 0 gate** (confirm defaults, or set length/complexity/rotation).

## Approval status

Proposed — awaiting owner approval at Phase 0 gate. Not approved.
