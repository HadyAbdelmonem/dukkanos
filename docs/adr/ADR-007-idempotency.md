# ADR-007 — Idempotency and canonical request hash (mandatory Phase 0 ADR)

- **Status:** Approved — Phase 0 gate, 1 Dec 2026 (owner: Hady Abdelmonem)
- **Date:** 2026-12-01
- **Deciders:** Owner (approver); senior product engineer / architect (author)
- **Roadmap references:** Roadmap §2 (Idempotency, Phase 0 ADR 2), F4.4, F5.6, F8.3; Baseline §5, §15
- **Related ADRs:** ADR-006 (posting/locks), ADR-002 (tenancy), ADR-005 (hosting)

## Context

In a real shop, requests are retried: a cashier double-clicks submit, the
network drops after the server commits but before the client sees the
response, a queue worker retries a job, two browser tabs submit the same
sale. Without idempotency, each retry can create a second invoice, a second
payment, or a second journal — duplicated money. The roadmap therefore
requires a unique `idempotency_key` on all posting/payment endpoints, a
persisted canonical `request_hash`, replay of the stored outcome for the
same key + same payload, and HTTP 409 for the same key + different payload.
This ADR is the mandatory Phase 0 ADR 2.

## Decision

1. **Scope.** Every posting/payment endpoint carries an idempotency key:
   sales, purchases, returns, payments/receipts, transfers, expenses,
   adjustments, and any other endpoint that creates a financial or stock
   posting. Read-only endpoints do not need one.
2. **Key uniqueness.** The key is unique scoped by **tenant + operation
   type + key** (and actor/client scope where appropriate). Enforced by a
   database unique constraint on
   `(business_id, operation_type, idempotency_key)` — plus actor/client
   scope columns where the operation requires them — so concurrency safety
   comes from the database, not from application-level check-then-insert
   (which races).
3. **Canonical request hash.** For each key, persist a canonical
   `request_hash`: a SHA-256 hash of the canonical JSON of the operation's
   business payload (sorted keys, decimal values as strings at fixed
   precision, no volatile fields such as timestamps or client-generated
   nonces). The hash is computed server-side from the validated payload,
   never trusted from the client.
4. **Replay semantics.**
   - Same key + same canonical payload → return the **stored outcome**
     (stored result/status, document reference) without executing the
     operation again.
   - Same key + different payload → **HTTP 409 Conflict**, and no second
     posting is created.
   - Concurrent duplicate requests race safely: exactly one wins the unique
     insert and executes; the other waits for, then replays, the stored
     outcome (or receives 409 if its payload differs).
5. **What is stored.** Store: key, scope, `request_hash`, operation type,
   status, stored outcome (document/journal references and summary result),
   actor, timestamps. Do **not** store sensitive payload data in raw form:
   no passwords, PINs, card data, tokens, or secrets — the hash stands in
   for the payload. The stored outcome must contain no sensitive values
   either.
6. **Client contract.** Clients (POS, forms) generate one key per logical
   operation (UUID v4 or equivalent) and reuse it on every retry of that
   operation — including after a network timeout and after a page reload of
   a pending submission. A new logical operation always gets a new key.
   Double-clicking submit reuses the same key.
7. **Duplicate references.** A duplicate external/payment reference follows
   the configured behaviour: warning or hard block (F5.6). The idempotency
   mechanism and the reference check are separate controls; both must pass.
8. **Retention.** Idempotency records are retained for a defined period and
   then purged by a scheduled job; purging an idempotency record never
   deletes or alters the posted document or journal it refers to. The
   retention period is an open item below.

## Consequences

- **Positive:** retries become safe by construction. The network-loss
  scenarios (E1.8) and the duplicate-request scenarios (E5.9, E2E-D) have
  one mechanism to test instead of per-feature ad-hoc fixes.
- **Positive:** the stored outcome gives the client a trustworthy answer
  after a timeout — "it posted, here is the document" — instead of a
  guess that leads the cashier to submit again.
- **Negative / cost:** every posting endpoint needs key generation,
  canonicalisation, and replay handling; canonicalisation must be exact
  (decimal strings, sorted keys) or two identical payloads will hash
  differently and replay will fail. That canonicalisation is unit-tested.
- **Constraint:** idempotency protects the operation, not the business
  rule. A second, different sale for the same customer is a different
  operation with a different key and posts normally — correctly.

## Alternatives considered

- **Client-side double-submit prevention only (disable the button)** —
  rejected. It stops one double-click, not a network retry, a queue retry,
  or two tabs.
- **Unique constraint on the business document number alone** — rejected
  as the sole mechanism. It prevents duplicate numbers but cannot
  distinguish "same operation retried" (replay the outcome) from "different
  operation that collided" (409), and it gives the client no stored outcome.
- **No persisted hash; compare full stored payloads** — rejected. Storing
  full payloads retains sensitive data and costs storage; a hash gives the
  same comparison with a fixed-size, non-sensitive record.
- **Idempotency key scoped globally (no tenant/operation scope)** — rejected.
  A key must not collide across businesses or operation types; the scope is
  part of the uniqueness, per the roadmap.

## Security / privacy / cost implications

- The unique constraint is the concurrency control; without it, two
  simultaneous identical requests can both pass an application check and
  double-post. This is a financial-integrity control, tested under
  concurrency (E5.21).
- Storing only the hash (never raw sensitive payload) keeps idempotency
  records out of the secret-handling problem (Baseline §10). The
  `request_hash` itself is not exposed unnecessarily (E5.21).
- Cost is one small table + one unique index per posting family, and a
  scheduled purge job. Negligible infrastructure cost.

## Migration / rollback

- Greenfield: the idempotency table and the per-endpoint key handling are
  built with Phase 4 (F4.4) and adopted by every posting endpoint from
  Phase 5 onward. Endpoints built before Phase 4 must not invent their own
  duplicate protection.
- If the canonicalisation rules must change (for example a new field joins
  the canonical payload), the change is versioned: old hashes keep their
  replay semantics, new operations use the new canonical form, and the
  change is recorded in this ADR. Never rewrite stored hashes.

## Tests / evidence required

- E5.21: same key + same payload returns the original result; same key +
  different payload (or different operation scope) returns HTTP 409 and no
  second posting; concurrent requests race safely; stored hash is not
  exposed unnecessarily.
- E5.9: double-click, HTTP retry, queue retry, duplicated key, and parallel
  receipt requests cannot duplicate a payment, allocation, account
  movement, or journal.
- E4.3: same source posting submitted repeatedly and via concurrent workers
  commits exactly one source-linked journal.
- E2E-D and §4.3 scenario 11: retry with the same idempotency keys after
  concurrent operations confirms no second posting.
- Unit tests: canonicalisation is stable (same logical payload → same hash)
  across key order, decimal formatting (`"100.00"` vs `"100.0"`), and
  Arabic/Latin digit input.

## Conflicts / questions

- **Retention period.** The roadmap requires "a clear retention policy"
  without naming the duration. Proposed: **180 days** for idempotency
  records (posted documents and journals follow accounting retention and
  are never purged by this policy). Status: **OPEN — owner decision
  required at Phase 0 gate** (confirm 180 days or set another period).
- **Actor/client scope.** The roadmap adds actor/client scope "where
  appropriate". Which operations carry it is decided per endpoint in
  Phases 4–5 and recorded in `FEATURE_LEDGER.md`; the default is
  tenant + operation type + key. No conflict; recorded for traceability.

## Approval status

Proposed — awaiting owner approval at Phase 0 gate. Not approved.
