# Phase 2 gate review (1 Dec 2026)

**Roadmap gate (line 199): "tenant + role + account-permission +
2FA tests pass."** All nine features F2.1–F2.9 are Done and
pushed. This document is the evidence for the owner's gate
decision. **The gate is NOT passed until the owner says so.**

## 1. Acceptance cases

| Case | Verdict | Proven by |
|---|---|---|
| E2.1 Authentication controls | **Verified** | F2.1: login/logout, reset (60-min tokens), sessions list/revoke (remember-token rotation proven), throttling 5/60s, security-event audit. |
| E2.2 TOTP | **Verified** | F2.2: in-house RFC 6238 (all six Appendix B vectors match), ±1 window + replay guard, 8 recovery codes, Owner enforced by default, challenge throttle. |
| E2.3 Tenant isolation matrix | **Verified** | F2.3 (3 tests) + re-verified at F2.5 with the global scope as a second layer: foreign routes 404, identical 404 for foreign vs nonexistent ids. |
| E2.4 Tenant input tampering | **Verified** | F2.5 (8 tampering tests): payload `business_id`/branch/warehouse/account/owner ids are ignored or rejected; the server derives the tenant. |
| E2.5 Role and scope matrix | **Verified** | F2.4 (templates + scope mechanism) + F2.9 (end-to-end drawer check through REAL cash accounts; branch-scoped Manager sees only their branch's accounts). |
| E2.6 Account-data leakage | **Verified** | F2.9: list contains only viewable accounts, per-row balance hiding, detail 403 (same business) / 404 (cross-tenant). |
| E2.7 Maker-checker | **Verified at service + rules-UI level** | F2.9: threshold per action, maker ≠ checker when the rule says so, reason + approver + timestamp + audit on every decision. The end-to-end transfer approval completes at F5.8 (no transfer exists yet). |
| E2.8 Audit immutability | **Verified** | F2.6: no write routes (405), UPDATED_AT null, reversal leaves both rows; escaping proven twice (Inertia JSON_HEX_TAG + Vitest). |
| E2.9 Attachments | **Verified** | F2.7: per-kind limits (images 5 MB, PDF 10 MB), malformed-file rejection, private storage + 30-min signed URLs, soft delete + audit. |
| E2.10 First-run wizard | **Verified** | F2.8: full flow end-to-end, no duplicates on reopen, resume after the 2FA enrollment it triggers. |

## 2. Verification numbers (final, 1 Dec 2026, sqlite)

- **Pest: 273 passed (1654 assertions). Vitest: 13 passed.**
- **Pint: PASS 250 files. PHPStan level 6: [OK]. ESLint: clean.
  Prettier: pass. vue-tsc: clean. `npm run build`: 1.85s.**
- **`migrate:fresh --seed`: clean** (26 migrations). Live serve
  smoke: `/` 200, `/login` 200, `/businesses` guest 302,
  `/health` 200, `/setup` guest 302.
- **Deliberate-failure proofs:** one per feature (weakening the
  guard fails its test; restoring passes it). Last: dropping
  the branch dimension from the cash-account scope failed the
  branch-scoped manager test.
- **GitHub:** 7 snapshots, latest `dae901ae` (400 files),
  local HEAD `6804eb0`. Favicon excluded by decision; no `.env`
  or secret tracked.

## 3. What the gate does NOT cover (honest gaps)

- **Real MySQL 8.4 verification is PENDING** for F2.2–F2.9
  (sqlite only). Route: F1.3 CI (MySQL 8.4 service DB) or the
  owner's Windows machine / VPS in F1.7. Owner decision
  1 Dec 2026 14:35: do NOT reinstall mysql-server on the build
  VM.
- **F1.3 CI itself is pending** (needs the owner's go-ahead —
  the E1.2 break-proof pushes deliberately-broken snapshots to
  main). E1.1 Docker half is also open (owner's laptop/VPS).
- **E2.7 end-to-end** (a real transfer through approval)
  completes at F5.8. The F2.9 workflow permissions
  (receipt/payment, transfer, reversal, reconcile, export,
  payment-method settings, backup) are defined in the catalog
  and enforced by their features (F5.5/F5.6/F5.8/F5.9/F12.11).
  Account create/update/archive UI arrives with F5.4.
- **2FA residual risk** (F2.2 plan §9.1 item 6): a stolen live
  session can view the enroll page and enroll 2FA, locking the
  owner out. Recovery is a future admin reset; password reset
  does NOT bypass 2FA by design.

## 4. Decisions — ALL DECIDED (owner, 1 Dec 2026 ~16:47 EET)

1. **The gate itself: APPROVED.** Phase 2 is closed; Phase 3
   starts at F3.1. Recorded in PROJECT_STATUS.md §29.
2. **Password policy: APPROVED as proposed** (min 8, letters +
   numbers). Closed; `PasswordPolicy` already implements it.
3. **ADR-014: APPROVED.** Project-owned role model confirmed;
   the ADR status line records the explicit approval.
4. **Accountant reviewer: remains TBD.** Hady names the
   accountant before Phase 4 starts (Phase 4 entry blocker).
5. **F1.3 CI go-ahead: APPROVED.** CI is set up and run now,
   including the E1.2 deliberate-failure proof on a temporary
   branch (main stays green).

## 5. What Phase 3 starts with (if the gate passes)

F3.1 Core catalog (categories/brands/products) → F3.2 units &
conversions → F3.3 pricing → F3.4 Arabic search (with the
ADR-009 engine benchmark) → … → F3.12 cable-roll tracking
foundation (pilot scope) → F3.13 promotion rules (conditional).
13 features (F3.1–F3.13), one F-ID at a time, same as Phase 2.
