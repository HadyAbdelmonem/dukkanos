# ADR-006 — Posting transactions and lock ordering (mandatory Phase 0 ADR)

- **Status:** Approved — Phase 0 gate, 1 Dec 2026 (owner: Hady Abdelmonem)
- **Amendment (F6.9, 2 Dec 2026):** the retry bound is **3 attempts total**, decided at the Phase 0 gate; the central lock-order registry is `app/Shared/Concurrency/LockOrder.php`, the retry helper is `app/Shared/Concurrency/DeadlockRetry.php`, and the stock-balance locker is `app/Modules/Inventory/Support/StockBalanceLocker.php`.
- **Date:** 2026-12-01
- **Deciders:** Owner (approver); senior product engineer / architect (author); qualified accountant reviewer (posting-matrix review, Roadmap §6 Q14)
- **Roadmap references:** Roadmap §2 (Posting, Idempotency, Lock ordering & retries, Phase 0 ADR 1), §4.3 scenario 11, F4.4, F4.8, F5.6–F5.8, F6.9; Baseline §5, §15
- **Related ADRs:** ADR-001 (stack), ADR-002 (tenancy), ADR-007 (idempotency), ADR-008 (unit snapshots), ADR-012 (backups)

## Context

Every money or stock operation in DukkanOS is a posting: a sale, purchase,
return, transfer, payment, adjustment, or count must update the document,
its lines, stock movements, balances, payment allocations, and the journal
entry together — or not at all. Two cashiers can sell the last unit at the
same moment; two outflows can race against one account's overdraft limit; a
retry after a timeout must not double-post. The roadmap therefore fixes: one
DB transaction per posting, a `PostingService` that validates balanced
journals, a documented lock order per posting family, whole-transaction
retry on deadlock with the same idempotency key, and no remote calls while
holding locks. This ADR is the mandatory Phase 0 ADR 1 that defines that
policy. It is an application-level policy derived from each flow — not an
arbitrary universal list (Roadmap §2).

## Decision

### 1. One transaction, all-or-nothing

Each posting runs in a single database transaction containing, as applicable:
document + lines + stock movements + stock/cash balances + payment
allocations + journal entry. Any failure rolls back everything; no partial
document, movement, allocation, balance projection, or journal survives
(Appendix E, E.0 item 6). Posted documents are immutable; corrections use
the reversal/adjustment workflow, never silent overwrites or hard deletes
(Roadmap §4.4).

### 2. PostingService — the only posting seam

All financial/stock postings go through a central `PostingService`
(or equivalently named application service):

- Validates total debits equal total credits at base-currency precision;
  rejects unbalanced, zero-only, invalid-side, invalid-account, or
  invalid-period entries, leaving no partial journal (E4.2).
- Validates the accounting period is open and every account is active and
  usable for its role (E4.4).
- Validates the posting matrix (F4.8): the exact Dr/Cr rule for the movement/
  payment type, as reviewed by the accountant (Roadmap §6 Q14).
- Enforces idempotency per source: one source document produces exactly one
  source-linked journal; repeats return the original result or a clear
  conflict (E4.3; ADR-007).
- Applies the roadmap's rounding rules: per-line rounding to 2 decimals
  half-up; invoice total equals the sum of rounded lines; tax per line
  (Roadmap §2). A posting whose lines do not sum to the invoice total, or
  whose journal does not balance, is rejected.

### 3. Lock ordering — centralised policy, per posting family

Lock acquisition order is defined per posting family in one central
implementation convention (a single lock-order registry/policy module that
every posting action uses — no family invents its own order inline). Rules:

- **Rows of the same type are always locked in one ascending pass over a
  stable composite key.** Never lock the same table in two passes with
  different orders inside one transaction.
- **Lock only what the posting touches, and lock it once.** Use
  `SELECT ... FOR UPDATE` on the rows to be changed, or atomic conditional
  updates that fail cleanly when the condition (e.g. sufficient stock,
  overdraft limit) no longer holds.
- **Keep transactions short.** Compute, validate, and call no external
  service before opening the transaction or while holding locks; see §5.
- **The order below is a per-flow policy.** It is derived from what each
  flow actually writes. It is explicitly NOT a universal list such as
  "cash accounts always before stock" — a family that does not touch cash
  accounts locks no cash rows at all, and the relative order inside a family
  follows that family's write order.

Proposed per-family acquisition order (rows of the same table in stable
ascending composite-key order within each step):

| Posting family | Acquisition order (proposed) |
|---|---|
| Sales (F8) | (1) document sequence row → (2) `stock_balances` rows, ascending (business, warehouse, product, variant) → (3) customer row (credit limit / overdue check) → (4) `cash_accounts` rows, ascending account id (payment splits) → (5) journal insert (insert-only, no lock) |
| Purchase (F7) | (1) document sequence row → (2) supplier row → (3) `stock_balances` rows, ascending (business, warehouse, product, variant) → (4) `cash_accounts` rows, ascending account id (if paid) → (5) journal insert |
| Returns — sales/purchase (F7.5, F8.9) | (1) document sequence row → (2) original document lines, ascending line id (returnable-quantity validation) → (3) `stock_balances` rows, ascending composite key → (4) customer/supplier row → (5) `cash_accounts` rows, ascending account id (refund/payment) → (6) journal insert |
| Stock transfer (F6.5) | (1) document sequence row → (2) `stock_balances` rows for source and destination in ONE ascending pass over the union of composite keys (never source-pass then destination-pass) → (3) journal insert |
| Cash / payment, incl. internal transfer (F5.6, F5.8) | (1) document sequence row → (2) `cash_accounts` rows, ascending account id (outflow and inflow legs covered by the single ascending pass) → (3) invoice/allocation rows, ascending invoice id → (4) journal insert |
| Stock count / adjustment (F6.4, F6.6) | (1) document sequence row → (2) `stock_balances` rows, ascending composite key → (3) journal insert |

Cross-family consistency is achieved because every family locks rows of the
same table in the same ascending key order, and no family locks a table in
two different orders. If a new posting family is added, its order is added
to the central registry and reviewed against this rule before implementation.

### 4. Deadlock and lock-timeout handling

- On a recognised deadlock/serialization failure, retry the **entire
  transaction** a bounded number of times with jitter — proposed bound: **3
  attempts total** — preserving the **same idempotency key** (ADR-007).
  Never retry partial work, never retry with a new key, and never retry
  non-idempotent external side effects inside the transaction.
- Lock timeout is handled separately from deadlock: it is surfaced as a
  clear conflict/retryable error to the caller, and it is never assumed
  that a partial rollback is equivalent to a full rollback (Roadmap §2).
- If retries are exhausted, the operation fails cleanly with no partial
  posting, and the failure is logged with the idempotency key so a safe
  retry can be distinguished from a duplicate.

### 5. No remote calls while holding locks

Never call a remote API (payment provider, e-invoice, messaging, Drive)
inside a DB transaction or a row-lock window. Reliable external delivery
uses an outbox or post-commit queued pattern (Baseline §5): commit first,
then dispatch the queued job with the same idempotency key. InstaPay /
Vodafone Cash entries are manual staff entries in any case (Roadmap
Appendix D) — no provider call exists to make.

### 6. Concurrency invariants this policy must uphold

- At most one sale succeeds for the last unit when negative stock is
  disabled; the loser gets a clear conflict and no partial posting (E6.10).
- Two simultaneous outflows cannot both pass by reading the same stale
  balance when their combined amount breaches the overdraft limit (E5.13).
- Duplicate requests (double-click, HTTP retry, queue retry) with the same
  idempotency key produce one posting (ADR-007; E5.9, E5.21).
- A failure injected after any internal write but before commit rolls back
  the whole posting (E.0 item 6; E7.9).

## Consequences

- **Positive:** postings are provably atomic and deadlock-resistant by
  construction; the reconciliation invariants (ledger == balances ==
  GL) hold under concurrency, not just in single-user tests.
- **Positive:** one central lock-order registry makes the policy reviewable
  and testable; a new family cannot silently introduce a new order.
- **Negative / cost:** every posting action must be written through the
  central convention — more discipline, more concurrency tests, and slower
  feature authoring than "just save the models". That cost is the point:
  it is what makes a commercial accounting system trustworthy.
- **Negative / cost:** strict ordering can serialise contended hot rows
  (e.g. the main cashbox during a rush). Transactions are kept short to
  bound this, and any contention is measured (Baseline §9) rather than
  guessed at.

## Alternatives considered

- **Optimistic locking only (version columns, retry on conflict)** —
  rejected as the sole mechanism for money/stock. It detects conflicts but
  does not give the atomic conditional guarantees (last unit, overdraft
  limit) that the acceptance pack requires; it may be used additionally
  inside a transaction, never instead of row locks.
- **A single global lock / serialised queue for all postings** — rejected.
  It would guarantee correctness but serialise the whole shop (all
  branches, all cashiers) through one lock — unacceptable throughput and a
  single point of contention.
- **No locks; rely on unique constraints + reconciliation** — rejected.
  Unique constraints cannot enforce "quantity still available" or "balance
  still sufficient"; reconciliation would find the damage after the money
  moved.
- **One universal lock order for all families** — rejected by the roadmap
  itself: the order is an application-level policy per flow, and a universal
  list can be wrong for a flow that does not touch a given resource.

## Security / privacy / cost implications

- Locking is a correctness control, not a privacy control; it does not
  change data visibility (ADR-002 governs that). It does bound a real
  abuse vector: racing two requests to oversell stock or overdraw an
  account.
- Cost is engineering time and concurrency-test runtime. No infrastructure
  cost: row locks are a MySQL 8.4 feature, no Redis lock service is
  required for correctness (Redis stays optional, ADR-001).

## Migration / rollback

- Greenfield: the `PostingService`, lock-order registry, and per-family
  orders are built with Phase 4 (F4.4) and applied by Phases 5–9; earlier
  phases must not invent their own posting paths.
- If a lock order proves wrong under load or in a deadlock incident, change
  it only via an ADR amendment: update the registry and this ADR together,
  re-run the full concurrency suite (E6.10, E2E-D, §4.3 scenario 11), and
  record the incident. Never change lock order in a feature PR.

## Tests / evidence required

- E4.2 (journal balance invariant), E4.3 (idempotent source posting),
  E4.4 (period/account controls), E6.9 (reservations), E6.10 (concurrent
  last unit), E5.13 (overdraft race), E5.21 (request fingerprint).
- Section 4.3 scenario 11: concurrent last-unit sales, concurrent outflows
  against the overdraft limit, duplicate-request retry, same-key /
  different-payload 409, consistent lock ordering, injected deadlock
  retried once safely with no duplicate posting, mid-post failure rollback.
- E2E-D: concurrent stock + payment operation end to end.
- Every posting family must have a deadlock-injection test proving the
  whole-transaction retry with the same idempotency key produces exactly one
  posting.

## Conflicts / questions

- **Retry bound.** Decided at the Phase 0 gate: **3 attempts total**
  (`LockOrder::MAX_ATTEMPTS`). Recorded here by the F6.9 amendment,
  2 Dec 2026.
- **Per-family orders are proposed, not proven.** The orders above are the
  Phase 0 policy; they are validated by the concurrency tests listed above
  during Phases 4–6. If a test shows a different order is required, this ADR
  is amended — the tests, not an opinion, decide. No conflict with the
  roadmap; recorded so the gate understands the status.

## Approval status

Approved at the Phase 0 gate, 1 Dec 2026. Amended 2 Dec 2026 (F6.9:
retry bound decided, registry location recorded).
