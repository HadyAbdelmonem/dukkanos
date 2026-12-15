# ADR-011 — Opening balances and import (mandatory Phase 0 ADR)

- **Status:** Approved — Phase 0 gate, 1 Dec 2026 (owner: Hady Abdelmonem)
- **Date:** 2026-12-01
- **Deciders:** Owner (approver); senior product engineer / architect (author); qualified accountant reviewer (opening snapshot, chart of accounts, cutoff)
- **Roadmap references:** Roadmap §2 (Phase 0 ADR 6, Backup before risky data changes), §6 Q15, §6.1, F3.7, F4.6, F6.3; Baseline §8, §15
- **Related ADRs:** ADR-006 (posting/locks), ADR-007 (idempotency), ADR-012 (backups)

## Context

Go-live starts from the shop's real position: existing stock with costs,
cash/bank/wallet balances, customer balances, and supplier balances. That
opening position must enter the system once, correctly, and reconciled —
never by silent assumptions, and never twice. Imports in general (products,
opening data) must be previewed, validated row by row, and never partially
applied in silence. This ADR is the mandatory Phase 0 ADR 6.

## Decision

1. **Source.** Opening data comes from Excel/CSV import using a provided
   template with Arabic headers (Roadmap §6 Q15), plus the first-run wizard
   (F2.8) for the initial business/branch/warehouse/cashbox. No opening
   data is typed directly into the database, and no import runs on
   undocumented assumptions.
2. **Import contract (applies to opening data and to product import, F3.7).**
   - Template first, then upload, then **preview** (mapping shown, rows
     validated) — only then confirm.
   - Row-level error report: every rejected row names its row, field, and
     reason; valid rows are not silently mixed with invalid ones.
   - Duplicate decisions are explicit per run: skip / update / create —
     chosen by the user at preview time, never defaulted silently.
   - Chunked transaction strategy: a chunk either applies fully or not at
     all; an interrupted import leaves no silent partial import.
   - Filtered exports and imports enforce permission checks (tenant,
     branch, account scope — ADR-002).
3. **Opening snapshot.** The approved go-live opening snapshot is a
   recorded artefact: source files, mapping, cutoff date, and the
   reconciliation that proves it. It covers stock (quantities + costs),
   cash, bank, wallets, customers, suppliers, and other balances. The
   snapshot's provenance (where each number came from) is recorded, and the
   pilot's opening balances are reconciled and approved before live posting
   (Alpha Pilot Gate, prerequisite 7).
4. **One balanced opening entry.** Opening balances post as one balanced
   opening journal entry via `PostingService` (F4.6, ADR-006): stock to
   Inventory, cash/bank/wallets to their control accounts, customers to
   Receivables, suppliers to Payables, and the balance to Opening Balance
   Equity. The entry balances or it does not post.
5. **Cutoff date.** All opening balances are dated to one explicit cutoff
   date. Documents after the cutoff are live postings; documents before it
   belong to the old system and are not re-posted. The cutoff date is an
   open item below.
6. **Rounding.** Opening amounts follow the same rules as live postings:
   money `DECIMAL(18,4)` storage, 2-decimal display, per-line half-up
   rounding; the sum of opening lines must tie exactly to the opening entry
   total. A rounding difference is a reconciliation break, not something to
   absorb silently.
7. **Duplicate prevention.** Re-running the opening wizard or re-importing
   the opening file cannot duplicate balances: the opening entry is
   idempotent per source (ADR-007) and the wizard refuses a second run
   (E2.10, E4.6, E6.2). Correction after go-live requires an explicit
   reversal/re-entry, never a second opening entry and never a direct
   balance overwrite.
8. **Reconciliation before go-live.** Product codes, quantities, costs,
   customer/supplier balances, and account opening balances are reconciled
   against the source (old system / physical count / bank statement) before
   live posting starts. Any unresolved difference is a recorded blocker,
   not a rounding adjustment.
9. **Backup before the risky step.** Before the go-live import and before
   any destructive/irreversible production migration or mass data change:
   a verified backup/restore point, a staged rehearsal, a rollback plan,
   and explicit owner approval (Roadmap §2; ADR-012).

## Consequences

- **Positive:** go-live starts from a proven position; the first day's
  sales reconcile because the opening position reconciled.
- **Positive:** the preview + row-error contract makes import failures
  visible and fixable by the owner, instead of discovering a missing
  product or a wrong balance weeks later.
- **Negative / cost:** go-live preparation is real work — counts, bank
  statements, supplier/customer balance lists, and a rehearsal import.
  The schedule must contain it; it cannot be compressed into the launch
  morning.
- **Constraint:** after go-live, "fix the opening balance" is a formal
  reversal workflow with audit, not an edit.

## Alternatives considered

- **Direct database load of opening balances** — rejected. It bypasses
  validation, preview, audit, and the balanced-entry rule, and it cannot
  be rehearsed or rolled back cleanly.
- **Opening balances as editable "starting balance" fields on each record,
  with no journal** — rejected. Balances would not tie to the general
  ledger, and the trial balance would not balance at go-live.
- **Silent partial import (import the good rows, drop the bad ones)** —
  rejected. It is explicitly forbidden (F3.7); the owner must see and
  decide on every rejected row.
- **Multiple opening entries over several days** — rejected as the default.
  One cutoff, one balanced entry, one approved snapshot. Later corrections
  are reversals, not additional openings.

## Security / privacy / cost implications

- Import files contain the shop's real commercial data (supplier costs,
  customer balances). They are handled as private attachments (ADR-004),
  never emailed around or stored outside the private store, and never used
  as test fixtures (Baseline §8: never use real business/financial data in
  test fixtures).
- Import is permissioned and audited; an import run records who, when,
  what file, what mapping, and what was applied/rejected.
- Cost is staff time for counting and reconciliation, plus one rehearsal
  import. No additional infrastructure.

## Migration / rollback

- Greenfield: the import wizards (F3.7), opening-balances wizard (F4.6),
  and opening-stock flow (F6.3) are built in Phases 3–4–6; the go-live
  import itself is a production operation, rehearsed in staging first.
- Rollback of a go-live import: reverse the opening entry through the
  documented reversal workflow (F4.5) and restore from the pre-import
  backup point (ADR-012) if the import corrupted live data. The rollback
  is rehearsed, not invented on the day.

## Tests / evidence required

- E4.6: opening cash, bank, wallet, customer, supplier, and stock balances
  post as one balanced entry; re-running the wizard cannot duplicate
  balances; correction requires explicit reversal/re-entry.
- E6.2: opening stock records quantity and cost, creates the inventory
  journal, reconciles to inventory GL; re-running import/wizard cannot
  duplicate opening stock.
- E2.10: first-run wizard completes setup without creating duplicate
  system records on reopen.
- E3.10: valid/invalid rows, duplicate skip/update/create choices, Arabic
  template, chunk boundaries, large import, interrupted import, row-level
  error report; no silent partial import or permission-bypassing export.
- Go-live evidence: the approved opening snapshot document itself, with
  source files, mapping, cutoff date, and reconciliation sign-off by the
  owner and the accountant.

## Conflicts / questions

- **Cutoff date.** Not fixed by the roadmap; it is a Phase 0 confirmation
  (§6.1). Status: **OPEN — owner + accountant decision required at
  Phase 0 gate.**
- **Opening template columns.** The Arabic-header template is a Phase 3
  deliverable (F3.7); its exact columns are confirmed with the owner and
  accountant at Phase 0 so the shop can prepare its data early. Status:
  **OPEN — owner + accountant decision required at Phase 0 gate.**
- **Accountant review.** The opening snapshot, chart of accounts, and
  posting matrix require review by a named independent accountant/
  bookkeeper (§6 Q14) before pilot and before Phase 11/12 sign-off.
  Status: **OPEN — owner to name the reviewer at the Phase 0 gate.**

## Approval status

Proposed — awaiting owner approval at Phase 0 gate. Not approved.
