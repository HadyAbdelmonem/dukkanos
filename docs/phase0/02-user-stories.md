# Phase 0 — Refined MVP User Stories, Workflows, and Edge Cases

| Field | Value |
|---|---|
| Document | `docs/phase0/02-user-stories.md` |
| Phase | Phase 0 — Discovery & decisions |
| Date | 2026-12-01 |
| Status | Draft — for owner approval at the Phase 0 gate |
| Sources | `DukkanOS_ROADMAP_v3.4.2.md` (esp. §0, §2, §6, Phases 1–16, Appendix E), `DukkanOS_TECHNICAL_BASELINE_v1.0.md`, `00_AI_AGENT_RULES.md` |
| Scope note | "MVP" here means the pilot scope that reaches the Alpha Pilot gate after Phase 9, plus the reporting and hardening phases (10–12) that make it V1-commercial. Conditional modules (Phase 13–16 items and Section 6 deferred features) are listed as out of MVP scope unless the owner pulls them forward. |

## How to read this document

- **Personas** are the roles defined by the roadmap (Owner, Manager,
  Cashier, Accountant, Warehouse staff) plus the walk-in customer as
  an actor. A real person may hold more than one role; the system
  must enforce permissions per role, never per person.
- Each story is written as: *As a [persona], I want [capability] so
  that [outcome].* Acceptance criteria are stated as observable,
  testable conditions and are tied to roadmap feature IDs (F-IDs) and,
  where they exist, Appendix E acceptance IDs (E-IDs).
- **Workflows** describe the happy path plus the failure branches
  that must be handled. **Edge cases** are the adversarial conditions
  from Roadmap §0.5 that each feature's tests must cover.
- Nothing in this document adds scope to the roadmap. Where a story
  needs a decision the roadmap leaves open, it is marked
  **OPEN — owner/accountant/legal decision required** with the
  decision-maker named.

## 1. Personas

| Persona | Who they are | What they care about most | System access |
|---|---|---|---|
| **Owner** | Owns the business; ultimately accountable for money, stock, and compliance | True cash position per account, profit, who did what, no unexplained differences | All data in their business; 2FA enforced by default; approves high-value actions; receives daily digest |
| **Manager** | Runs the shop day to day; approves exceptions | Fast approvals, visible variances, staff accountability | Branch-scoped management; approves discounts, transfers, reversals above thresholds; cannot approve their own actions where maker-checker applies |
| **Cashier** | Sells at the POS, takes money, closes the drawer | Speed at the till, no ambiguous totals, a drawer count that matches | POS and their assigned cashbox only; cannot see other accounts' balances, costs, or profit; cannot bypass price floors or discount limits |
| **Accountant** | Reviews postings, reconciles, closes periods, prepares tax data | Every number reconciles to a journal; nothing is silently rewritten | Read/write on accounting, journals, reconciliations, period close; no ability to post unreviewed corrections outside the reversal workflow |
| **Warehouse staff** | Receives, counts, transfers, and picks stock | Stock numbers that match the shelves; clear receiving instructions | Warehouse-scoped stock operations; no access to cash accounts, prices beyond what picking needs, or profit |
| **Walk-in customer** (actor) | Buys without an account | A correct receipt, correct change, a return that works | No system login. Represented in the system by the restricted system walk-in customer (no credit — F5.3). |
| **Registered customer / supplier** (actor) | Buys/sells on credit terms | Correct statement, correct aging, correct prices | No system login in the pilot. Their data is managed by staff; statements are shared as PDF/WhatsApp links. |

Cross-cutting persona rules (apply to every story):

- A user sees only their own business (tenant), their assigned
  branch(es), warehouse(s), and cash account(s). Attempting to open
  another tenant's record by URL, search, export, or linked-record
  panel must be denied without revealing whether the record exists
  (E2.3, E2.6, E5.19).
- Every sensitive change records who, what, when, and before/after
  values in the audit log (F2.6). The audit log itself cannot be
  edited or deleted by an application user.
- All screens exist in Arabic (RTL, default) and English (LTR), with
  locale-correct numbers, dates, and currency (EGP default).

## 2. User stories by persona

### 2.1 Owner

| ID | Story | Acceptance criteria | F-IDs / E-IDs |
|---|---|---|---|
| US-OWN-01 | As the Owner, I want to see each cash account separately (cashbox, bank, InstaPay, Vodafone Cash, card clearing, custody) with its own balance, so that I never mistake a wallet balance for cash in the drawer. | Dashboard and Accounts & Vaults pages list every account individually with opening balance, inflows, outflows, expected balance, and last reconciliation date; no screen collapses accounts into one total. | F9.1, F10.1 / E9.1, E10.1 |
| US-OWN-02 | As the Owner, I want a daily digest (email + WhatsApp-ready text) of sales, collections by method/account, expenses, balances, alerts, and top exceptions, so that I know the state of the shop without opening every report. | Digest totals match the underlying ledgers for the same period; per-recipient schedule respected; WhatsApp text is share-ready text only, never claimed as delivered. | F10.7 / E10.8 |
| US-OWN-03 | As the Owner, I want to approve or reject high-value actions (large payouts, transfers, reversals, adjustments) with a reason, so that no single employee can move large money alone. | Maker cannot self-approve where policy forbids; approval records approver, reason, and timestamp; threshold changes are audited. | F2.9, F5.8 / E2.7, E5.16 |
| US-OWN-04 | As the Owner, I want an hourly, encrypted, restorable backup with a visible restore-point history, so that a disaster costs at most one hour of data. | One recoverable restore point per hour per tenant; missed runs are visible with catch-up and alert; staging restore verified before any production restore; restore requires Owner/support + 2FA and creates a pre-restore backup. | F12.11 / E12.9–E12.21 |
| US-OWN-05 | As the Owner, I want to see who cancelled invoices, overrode prices, gave big discounts, or returned goods without an invoice, so that abuse is visible. | Anti-fraud reports list each exception with drill-down to the audit trail; suspicion scoring is informational only and triggers no automated punishment. | F10.6 / E10.7 |
| US-OWN-06 | As the Owner, I want the trial balance to balance and every sub-ledger to tie to its GL control account, so that the accountant can sign off V1. | Trial balance debits equal credits; inventory, receivables, payables, advances, cheques, custody, and every cash account reconcile to GL; discrepancies are detected and fixed only via reviewed reversal/adjustment documents. | F11.1, F11.3 / E11.1, E11.3–E11.5 |
| US-OWN-07 | As the Owner, I want to open the shop's data from any authorised device and see the same records, so that the shop is not tied to one laptop. | Records created on Device A appear on Device B after sign-in with no file transfer; browser storage holds no authoritative balances or secrets. | F1.7 / E1.7, E1.9 |

### 2.2 Manager

| ID | Story | Acceptance criteria | F-IDs / E-IDs |
|---|---|---|---|
| US-MGR-01 | As the Manager, I want to approve a discount or below-cost sale above the cashier's limit from the till (PIN or approver login), so that the sale is not blocked while the customer waits. | Approval captures approver, reason, and timestamp; unauthorised approval is rejected; cashier cannot bypass via a crafted request or client-side edit. | F8.5, F8.7 / E8.6, E8.7 |
| US-MGR-02 | As the Manager, I want to review and approve stock counts, adjustments, and transfers, so that stock corrections are controlled. | Count variance requires review and approval before applying; applying twice cannot duplicate the adjustment; partial counts leave uncounted items unchanged. | F6.4, F6.6 / E6.3, E6.5 |
| US-MGR-03 | As the Manager, I want to see overdue customers, broken promises to pay, and the collections worklist, so that credit is chased systematically. | Worklist sorted by amount/age with branch and salesperson filters; promise-to-pay, call log, and broken-promise flag recorded; reminder history visible per customer. | F9.6 / E9.9 |
| US-MGR-04 | As the Manager, I want to confirm a cashier handover by counting the drawer myself, so that responsibility for the cash is unambiguous. | Handover records both cashiers and both counts with timestamps; prior closes are immutable and visible. | F9.2 / E9.3 |
| US-MGR-05 | As the Manager, I want to create and track supplier RMAs (defective goods sent back), so that faulty stock does not sit in quarantine forgotten. | RMA lifecycle Draft → Logged → Sent → Replaced/Credited/Repaired/Rejected → Closed; aging report and alert when open beyond N days; each outcome posts the correct stock and journal effect. | F7.7 / E7.8 |
| US-MGR-06 | As the Manager, I want to see low-stock, out-of-stock, and fast-moving items with a suggested purchase list grouped by supplier, so that ordering is one click. | Suggested list covers items below minimum stock and projected run-out; one click creates a draft purchase order grouped by default supplier. | F7.8 |

### 2.3 Cashier

| ID | Story | Acceptance criteria | F-IDs / E-IDs |
|---|---|---|---|
| US-CSH-01 | As the Cashier, I want to scan a barcode or type a few Arabic letters and get the right product instantly, so that the queue moves. | Barcode lookup under 50 ms; Arabic search p95 under 200 ms on 50,000 products; ranking exact barcode > exact SKU > alias/name prefix > name contains; a failed scan never adds a wrong product. | F3.4, F8.2 / E3.7, E3.8, E8.3 |
| US-CSH-02 | As the Cashier, I want to sell cable by the metre from a specific roll and see the remaining length, so that I never sell more than the roll holds. | POS selects a roll, validates requested length against remaining length, deducts exactly (100 m − 15 m = 85 m remaining); concurrent cuts cannot oversell the remnant; scrap/damage/returns are explicit entries. | F6.12 / E6.13 |
| US-CSH-03 | As the Cashier, I want to take a split payment (cash + InstaPay + Vodafone Cash) and have each part land in the right account, so that the drawer and the wallets reconcile separately. | Each payment split shows and records its destination account; wallet receipts never default silently into the physical cashbox; receipt shows method, amount, and masked account name per split. | F8.2, F5.6 / E5.1, E8.4, E8.5 |
| US-CSH-04 | As the Cashier, I want to hold a cart, open another, and come back to the first, so that an interrupted sale is not lost. | Multiple open carts and held carts persist per cashier; switching carts never mixes lines, customers, or payments. | F8.2 / E8.3 |
| US-CSH-05 | As the Cashier, I want the system to stop me selling below cost or below the price floor, or to ask a manager, so that I cannot accidentally (or deliberately) sell at a loss. | Below-cost and price-floor controls follow the business setting (allow / warn / block / manager approval); discount limits per role are enforced server-side. | F8.5 / E8.6, E8.7 |
| US-CSH-06 | As the Cashier, I want to open my drawer with a float, count it blind at close, and hand it over, so that shortages are found the same day. | Session tracks float, movements, safe drops, and payouts; blind count hides the expected amount where configured; variance is calculated, reviewed, and routed per the shortage policy; handover needs the incoming cashier's own count. | F9.2 / E9.1–E9.3 |
| US-CSH-07 | As the Cashier, I want a scanned scale barcode to price weighed goods correctly, so that I do not have to type weights or prices. | Weight barcode sets quantity from the barcode; price barcode locks the line total to the exact barcode price and derives quantity by rounding; invalid codes return a clear error and add nothing. | F3.10, F8.2 / E3.13, E8.3 |
| US-CSH-08 | As the Cashier, I want to process a return linked to the original invoice and refund from the right account, so that the customer is refunded correctly and stock comes back at the right cost. | Returnable quantity is enforced; linked return restocks at the original sale-line cost snapshot; refund requires an explicit source account or customer credit (no invented cash outflow). | F8.9 / E8.13, E8.15 |

### 2.4 Accountant

| ID | Story | Acceptance criteria | F-IDs / E-IDs |
|---|---|---|---|
| US-ACC-01 | As the Accountant, I want a chart of accounts with an Egyptian-friendly template and a validated mapping from system roles to GL accounts, so that every posting lands on the right account. | Default template seeds without duplicates; mappings reject inactive, incompatible, or cross-business accounts; no hard-coded account IDs in code. | F4.1, F4.2 / E4.1 |
| US-ACC-02 | As the Accountant, I want every posting to go through one PostingService that rejects unbalanced entries, closed periods, and duplicate sources, so that the ledger can never be corrupted by a single screen. | Journal entries balance exactly at base-currency precision; duplicate source posting creates exactly one journal; reversal is a linked, balanced entry and the original stays immutable. | F4.4, F4.5 / E4.2–E4.5 |
| US-ACC-03 | As the Accountant, I want a documented posting matrix for every movement and payment type, so that I can review and sign the Dr/Cr rules before the pilot. | Matrix covers sale, return, purchase, payment, receipt, expense, transfer, advance, cheque state, custody, and refund; transfers are P&L neutral and fees are separate expenses. | F4.8 / E4.7 |
| US-ACC-04 | As the Accountant, I want to reconcile every sub-ledger against GL and drill into any discrepancy, so that month-end close is evidence, not trust. | Reconciliation centre covers inventory, receivables, payables, advances, cheques, custody, and every cash account; injected discrepancies (missing/duplicate posting, orphan allocation, wrong branch/currency) are detected and linked to source. | F11.3 / E11.3–E11.5 |
| US-ACC-05 | As the Accountant, I want to close and reopen periods with audit, and to run year-end closing entries exactly once, so that backdated changes are controlled. | Closed period rejects unauthorised posting/reversal/backdating; reopen needs permission, reason, and audit; year-end entries are idempotent on retry. | F11.2 / E11.6 |
| US-ACC-06 | As the Accountant, I want opening balances entered once through a wizard that produces one balanced opening entry, so that go-live starts clean. | Opening cash, bank, wallet, customer, supplier, and stock balances reconcile; re-running the wizard cannot duplicate balances; corrections use reversal/re-entry only. | F4.6 / E4.6 |
| US-ACC-07 | As the Accountant, I want tax configuration (rates, effective dates, tax classes, inclusive/exclusive) to be data, not code, so that a rate change never rewrites posted history. | Rate changes apply by effective date; posted documents keep their original tax calculation; VAT input/output reconcile to GL. | F3.9, F13.1 / E3.12, E13.1–E13.2 |

### 2.5 Warehouse staff

| ID | Story | Acceptance criteria | F-IDs / E-IDs |
|---|---|---|---|
| US-WHS-01 | As Warehouse staff, I want to receive a purchase partially, see what is still outstanding, and receive the rest later, so that partial deliveries are normal. | Partial receipts update stock and payable for received goods only; duplicate receipt cannot add stock twice; receipt can trigger barcode-label printing. | F7.3 / E7.3 |
| US-WHS-02 | As Warehouse staff, I want to transfer stock between warehouses only as a paired dispatch and receipt, so that stock is never created or lost in transit. | No destination receipt exists without a source dispatch; partial receipt, damaged/quarantined quantities, cancellation, and reversal preserve movement history. | F6.5 / E6.4 |
| US-WHS-03 | As Warehouse staff, I want to count stock against a snapshot, review variances, and apply only the approved adjustment, so that counts are trustworthy. | Snapshot → count → variance review → approve → apply; repeated apply cannot duplicate; partial counts do not change uncounted items. | F6.6 / E6.5 |
| US-WHS-04 | As Warehouse staff, I want an item card for any product showing every movement and the running balance, so that I can answer "where did it go?" in seconds. | Item card filters by product, warehouse, date, movement type, and source; running quantity and valuation match the stock ledger; each row drills to source and journal. | F6.11 / E6.12 |
| US-WHS-05 | As Warehouse staff, I want defective items moved to quarantine when an RMA is logged, and back to sellable only on repair or replacement, so that bad stock is never sold by mistake. | RMA logging moves stock to quarantine/defective warehouse; each RMA outcome (replaced/credited/repaired/rejected) applies the documented stock effect. | F7.7 / E7.8 |

### 2.6 Walk-in customer (actor — no login)

| ID | Story | Acceptance criteria | F-IDs / E-IDs |
|---|---|---|---|
| US-WLK-01 | As a walk-in customer, I want a correct printed receipt (Arabic, 80 mm or A4) showing what I bought, what I paid, and how, so that I can check it at the till. | Receipt totals match the invoice; split methods and masked account names shown; tax/discount detail present; print preview before printing. | F12.2 / E12.2 |
| US-WLK-02 | As a walk-in customer, I want to return goods with my invoice and be refunded, so that a faulty item does not become my loss. | Linked return validates returnable quantity, reverses revenue/discount/tax/COGS, and refunds from the explicit source account or as customer credit. | F8.9 / E8.13 |
| US-WLK-03 | As a walk-in customer, I want a warranty card for a covered product, so that a later claim is traceable. | Basic warranty registration links customer, invoice, product, serial/lot where available, coverage dates, and terms; claim status is trackable. | F8.15 / E8.19 |

## 3. Core workflows and edge cases by module

### 3.1 Catalog, units, pricing, Arabic search (Phase 3)

**Workflow W-CAT-1 — Add a product and sell it in two units.**
Owner/Manager creates a category and brand, then a product with base
unit "piece" and selling unit "carton = 24 pieces". Prices are set per
unit and per price list: piece price and carton price are independent
numbers (the carton price is not computed as 24 × piece price; the
conversion may only suggest a default). A barcode is attached at
product, variant, and unit level. The cashier sells 1 carton; the
system posts 24 base units, prices from the carton price for the
customer's price list, and snapshots unit, entered quantity,
conversion factor, and base quantity on the line.

Edge cases: changing the piece price must not overwrite the carton
price (E3.3); changing a conversion factor afterwards must not rewrite
posted lines (E3.15); fractional quantities must round-trip exactly
within configured precision (E3.2); duplicate products are detected by
normalised name/barcode/SKU and merged only with confirmation, an
alias redirect, and explicit stock movements — never by rewriting
posted history (E3.9); bulk price updates show a preview that exactly
equals the applied result, apply atomically, and are undone only by a
new audited reversal (E3.5, E3.6).

**Workflow W-CAT-2 — Arabic search at the till.**
Cashier types `لمبه`, `افياش`, `مفتاح`, or `32 امبير`. Normalisation
removes tashkeel/tatweel, unifies alef forms, maps `ى`→`ي` and `ة`→`ه`,
and converts Arabic-Indic digits to Western digits — identically at
index time and query time, on the search column only; the displayed
name is never altered. Multi-word queries match order-independently
(AND). Aliases (`فيشة` → `بريزة`) resolve. Ranking is exact barcode >
exact SKU > alias/name prefix > name contains > other fields.

Edge cases: short numeric tokens (`2.5`, `32`) that full-text
tokenisers handle poorly must still match (hybrid exact/prefix/token
strategy — see the search ADR); search must never leak another
tenant's catalog (E3.8); barcode scan lookup must stay under 50 ms
and search p95 under 200 ms at 50,000 products (E3.8).

**Workflow W-CAT-3 — Scale barcode.**
A weighed product's barcode encodes a weight or a price. The parser
is a pure, tested function: weight barcodes set quantity; price
barcodes lock the line total to the exact barcode price and derive
quantity as `round(line_total / unit_price, 3)`, absorbing sub-cent
variance so the scanned price never changes by ±0.01. Invalid prefix,
unknown item code, bad check digit, or malformed length returns a
clear error and adds nothing (E3.13).

### 3.2 Purchasing and supplier RMA (Phase 7)

**Workflow W-PUR-1 — Purchase order to paid invoice.**
Manager creates a purchase order, approves it, receives it partially,
then receives the remainder. Each receipt creates stock movements and
updates the moving weighted average cost. Freight/porter/handling is
allocated to line costs (default by value, optional by quantity) and
the allocated freight sums exactly to the source freight — no cent
lost or created (E7.4). The purchase invoice posts Dr Inventory (+VAT
input) / Cr Payables or Cash. Supplier payment may be immediate,
partial, or on credit, via the Phase 5 engine, split across
bank/cash/wallets.

Edge cases: duplicate posting of the same purchase creates one
payable/stock receipt/journal only (E7.9 — inject a failure after
stock receipt but before journal completion and assert total
rollback); return quantities above received/available-to-return are
rejected (E7.6); last-purchase-price intelligence must compare like
units and like currencies only, and must distinguish verified supplier
quotes from historic invoice prices (E7.7); a cost change may prompt
"update selling price to keep target margin?" but only through
price history (F7.6).

**Workflow W-PUR-2 — Supplier RMA.**
Warehouse logs a defective item (linked to the purchase invoice line
and, where applicable, the customer return that triggered it). Stock
moves to quarantine. Outcomes: Replaced → replacement stock-in;
Credited → supplier credit note reduces payable + journal; Repaired →
back to sellable; Rejected → return to customer, write off, or sell
as-is — each with reference, photos, and history. Open RMAs age and
alert after N days (E7.8).

### 3.3 Sales, POS, orders, deposits, returns (Phase 8)

**Workflow W-SAL-1 — Split-payment POS sale (the canonical scenario).**
A 5,000 EGP invoice is settled as 2,000 cash → Main Cashbox, 2,000
InstaPay → InstaPay Account, 1,000 Vodafone Cash → Vodafone Cash
Wallet. The server — never the client — recomputes prices, discounts,
tax, and totals. Exactly three destination movements exist, each
linked to the same payment/invoice context; the invoice paid total is
exactly 5,000 and the remaining is zero; the journal balances; the
printed receipt shows method, amount, and masked account name per
split (E5.1, E8.4, E8.5, E2E-B).

Edge cases: forged client price/discount/tax/total is recomputed or
rejected (E8.1); double-click, HTTP retry, and parallel submission
with the same idempotency key post once (E5.9, E5.21); invoice-level
discounts on tax-exclusive lines allocate pro-rata by net amount, on
tax-inclusive lines pro-rata by gross total, leftover cents to the
largest line, per-line rounding, and the sum of lines equals the
invoice total exactly — tested with odd-cent cases across many lines
and mixed tax classes (E8.2); below-cost and price-floor controls and
discount limits are enforced server-side (E8.6, E8.7); credit limits
and overdue blocks apply, with manager override audited; the walk-in
customer can never receive credit (E8.8); last-sale-price shown is
for that customer only (E8.9).

**Workflow W-SAL-2 — Quotation → order → deposit → fulfilment.**
Manager issues a quotation (draft/sent/accepted/expired/rejected,
revision history preserved). The customer accepts; it converts to an
order without duplicating quantities, prices, or discounts. The
customer pays a deposit, recorded as a customer advance (liability)
into the selected receiving account — never as revenue. Stock may be
reserved with expiry (F6.8). Partial fulfilment creates invoices
that apply the deposit automatically; the outstanding advance and
order balance reconcile at each step (E8.11). Cancellation refunds
the deposit by default; any forfeiture/fee must be explicit,
permissioned, and documented — **OPEN — owner/accountant/legal
decision required** on the forfeiture policy (Roadmap §6 Q12).

**Workflow W-SAL-3 — Return and exchange.**
Linked return: returnable quantity is enforced; stock returns at the
original sale-line cost snapshot; revenue, discount, VAT, and COGS
reverse at that same cost. No-invoice return: permissioned, reason
required, flagged as an exception, restocked at the current average
cost (E8.13, E8.14). Exchange is a linked return plus a new sale;
each side's stock, payment/refund/extra collection, tax, and journals
are verified and the net due is exact (E8.15). Cancellation of a
posted invoice is by reversal with reason and permission ("Copy &
cancel"); posted lines are never edited or hard-deleted (E8.16).
Profit per invoice/line uses the cost snapshot and is visible only to
permitted roles (E8.17).

### 3.4 Payments, cash accounts, transfers (Phase 5)

**Workflow W-PAY-1 — One receipt, many invoices; many receipts, one invoice.**
A 3,000 receipt allocates 1,000 to invoice A and 2,000 to invoice B:
each invoice and the receipt show correct allocations, and the account
ledger has one 3,000 inflow, not duplicated inflows (E5.5). Partial
payments across dates and methods accumulate exactly; overpayment
retains the excess as unapplied customer credit (liability), never as
revenue, and is later allocated explicitly with audit (E5.4).
Reversal preserves the original payment/movement, creates a linked
reverse movement and journal, and recomputes paid/remaining and the
party statement (E5.10).

**Workflow W-PAY-2 — Internal transfer.**
Cashier/Manager transfers 1,000 from the physical cashbox to the
InstaPay wallet. The system creates atomic paired outflow/inflow legs
with equal amounts and zero P&L effect; a fee, if any, is a separate
expense movement/journal. In-transit transfers show the source
outflow and in-transit balance without overstating the destination
until receipt confirmation. Reversal reverses both legs (E5.14,
E5.15). Approval thresholds and maker-checker apply (E5.16).

**Workflow W-PAY-3 — Manual wallet entry honesty.**
InstaPay and Vodafone Cash are recorded as manual staff entries:
method, amount, receiving account, optional reference/receipt. The
status reads staff-entered/recorded — never "provider verified". No
gateway request is fabricated and no confirmation is invented
(E5.2, Appendix D). This is a product honesty rule, not a technical
limitation to work around.

Edge cases: allocation above the available payment, above the invoice
outstanding, or across a different business/currency without a
supported conversion flow is prevented (E5.8); two simultaneous
outflows cannot both pass an overdraft check by reading the same
stale balance (E5.13); a user who can see one account cannot infer
another account's balance through totals, search, exports, relation
panels, crafted IDs, or page props (E5.19); an account with posted
history cannot be deleted or have its branch/type changed
retroactively (E5.20).

### 3.5 Inventory, reservations, cable rolls (Phase 6)

**Workflow W-INV-1 — Stock ledger invariant.**
Every receipt, sale, return, adjustment, transfer, and reversal
creates a source-linked, append-only stock movement. On-hand quantity
equals the movement-derived balance; the `stock_balances` projection
matches the ledger; inventory valuation equals the Inventory GL
account. Drift is reported and repaired only through explicit
movements — never by silently overwriting the projection (E6.1,
E6.11).

**Workflow W-INV-2 — Cable-roll partial cut (pilot-critical).**
A 100 m roll is received (roll ID/barcode, warehouse, supplier
receipt, original length, remaining length, cost per metre, status).
POS sells 15 m: the roll shows 85 m remaining, the remnant stays
sellable at its exact remaining length, and roll identity survives a
warehouse transfer. A cut larger than the remaining length is
rejected. Scrap, damage, and returns are explicit waste/cost entries.
Concurrent cuts are row-locked so the remnant can never be oversold
(E6.13, E2E-A).

**Workflow W-INV-3 — Reservation vs availability.**
Available = on-hand − reserved. An order reserves stock with expiry;
expiry or cancellation releases the reservation exactly once. Parallel
checkouts cannot reserve or sell more than the available quantity.
With negative stock disallowed (the pilot default), two concurrent
sales of the last unit yield at most one success and a clear conflict
for the loser, with no partial posting (E6.9, E6.10). With negative
stock enabled (not the pilot default), cost is flagged provisional
and corrected at the next receipt via explicit entries (E6.8).

### 3.6 Cash, expenses, cheques, collections, day close (Phase 9)

**Workflow W-CSH-1 — Drawer session and blind close.**
Cashier opens a session with a float (optional denomination count),
works the day (sales, collections, safe drops, payouts), then closes
with a blind count where configured — the expected amount is hidden
from the cashier. Variance is calculated, reviewed, and approved, and
routed to business loss or employee receivable per the shortage
policy — never automatically to payroll deduction (E9.2). Handover
requires the incoming cashier's own count (E9.3). Physical drawer
counts never include InstaPay, Vodafone Cash, bank, or card-clearing
balances (E9.1).

**Workflow W-CSH-2 — Cheque lifecycle.**
A customer cheque is received (in hand) → deposited → collected, or
bounces. A bounce reverses the receipt, restores the receivable, and
optionally records a fee. Supplier cheques issued follow the mirror
flow, including endorsement to a supplier. Every transition has the
correct journal/account effect and a duplicate transition is blocked
(E9.8).

**Workflow W-CSH-3 — Expense accrual vs payment.**
An unpaid expense creates the expense/payable with zero cash outflow;
paying it later creates the movement once, from the explicitly
selected account. Recurring expenses generate exactly one occurrence
per due date even if scheduler workers overlap (E9.5, E9.6).

**Workflow W-CSH-4 — Day close.**
Day close summarises separately per account and payment method:
opening, sales receipts, collections, advances, supplier payments,
expenses, refunds, transfers in/out, drawings/other income, expected
close, actual counted/statement close, and variance. Transfers are
labelled non-revenue/non-expense. Every total drills down to its
source movements and invoices. Backdated posting after close needs
permission and creates audit evidence (E9.13, E9.14).

**Workflow W-CSH-5 — Custody and advances.**
Custody is issued to an employee, settled with expense receipts and
attachments, and the remaining balance is returned or carried; the
employee statement shows the full history. Advances follow a
repayment schedule. A shortage is charged to an employee receivable
only after documented investigation, reason, evidence, and authorised
approval — **OPEN — owner/legal decision required** on the exact
charging policy and its consistency with applicable labour law
(Roadmap §6 Q19).

### 3.7 Accounting core (Phase 4) — the workflow every other module depends on

**Workflow W-ACC-1 — One posting, all-or-nothing.**
A sale posts in a single database transaction: document + lines +
stock movements + balances + payment allocations + journal entry.
A failure injected after any internal write rolls the whole
transaction back — no partial document, movement, allocation, balance
projection, or journal survives (Appendix E E.0 rule 6). The journal
is idempotent per source: the same source submitted repeatedly or
concurrently creates exactly one journal (E4.3). Unbalanced, zero-only,
invalid-side, invalid-account, or closed-period entries are rejected
with no partial journal (E4.2, E4.4). Reversal creates a linked,
balanced reversal entry; the original is immutable (E4.5).

## 4. Hard edge cases — the adversarial checklist

Every feature's §0.5 adversarial review must cover at least these
patterns (mapped to the acceptance tests that prove them):

| # | Adversarial case | What must happen | Proof (E-ID) |
|---|---|---|---|
| 1 | Double-click / double-submit of a sale or payment | Exactly one posting; second request returns the stored outcome | E5.9, E5.21 |
| 2 | Same idempotency key, different payload | HTTP 409 Conflict; no second posting | E5.21 |
| 3 | Network loss after server commit, before client response | Safe retry returns the committed outcome; never shows an uncommitted operation as posted | E1.8 |
| 4 | Two cashiers sell the last unit at the same time | At most one succeeds (negative stock disallowed); loser gets a clear conflict; no partial posting | E6.10, E2E-D |
| 5 | Two concurrent outflows breach an account overdraft limit | Only the valid outflow(s) succeed; stale-balance reads cannot both pass | E5.13, E2E-D |
| 6 | Two concurrent cuts from the same cable roll | Remnant never goes negative; losing cut is rejected cleanly | E6.13 |
| 7 | Forged client price, discount, tax, or total | Server recomputes or rejects; client totals are previews only | E8.1 |
| 8 | Invoice-level discount with odd cents, mixed inclusive/exclusive tax, many lines | Pro-rata allocation, leftover cents to largest line, per-line rounding, sum of lines == invoice total exactly, journal balances | E8.2 |
| 9 | Price-embedded scale barcode | Line total locked to the exact barcode price; quantity derived by rounding; scanned price never drifts by ±0.01 | E3.13 |
| 10 | Return of a sale after the price/cost changed | Linked return uses the original sale-line cost snapshot; no-invoice return uses current average cost | E8.13, E8.14, E6.6 |
| 11 | Return quantity above what was sold/received | Rejected; no stock or journal effect | E7.6, E8.13 |
| 12 | Blind cash count with a shortage | Variance calculated, reviewed, approved; routed per policy; cashier cannot approve their own variance where prohibited | E9.2 |
| 13 | Wallet receipt posted to the wrong account (or defaulted to cashbox) | Impossible by design: destination account is visible and required on every payment split | E8.4 |
| 14 | Cheque bounces after the receipt was collected in reports | Receipt reversed, receivable restored, optional fee recorded, history preserved | E9.8 |
| 15 | Backdated entry after period close | Rejected unless permissioned; creates audit evidence | E8.16, E9.13, E11.6 |
| 16 | Cross-tenant ID in a URL, search, export, or linked panel | Denied without leaking whether the record exists | E2.3, E2.6, E5.19 |
| 17 | User without permission opens a protected screen or API | Denied at the server (policy), not merely by hiding a button | E2.5, E2.6 |
| 18 | Mid-post failure (power loss / injected fault) | Whole transaction rolls back; nothing partial survives | E.0 rule 6, E7.9 |
| 19 | Deadlock between two posting transactions | Whole transaction retried a bounded number of times with the same idempotency key; no duplicate posting | §4.3 scenario 11 |
| 20 | Arabic input with tashkeel, alef variants, `ة`/`ه`, Arabic-Indic digits | Matches the stored product; displayed name unchanged | Appendix B, E3.7 |
| 21 | Zero, negative, or huge quantity / amount | Rejected by validation with a clear message; no posting | E1.3, E3.2 |
| 22 | Document number collision under concurrency | Every committed number unique and correctly sequenced; rollback does not permanently consume a number unless the documented sequence policy requires it | E1.4 |
| 23 | Backup runs while transactions are posting | Snapshot is transaction-consistent; attachment manifest matches the DB snapshot; no broken media links after restore | E12.12 |
| 24 | Google Drive backup offered without approval | Feature-flagged/disabled; hourly backups run on approved provider object storage instead | E12.22 |

## 5. Out of MVP scope (conditional — see decisions document)

The following are **not** MVP stories. They are built only if the
owner confirms them, and then completely per their spec:

- Advanced multi-rule promotion engine (F3.13/F8.13) — basic line/
  invoice discounts and quantity breaks are in the MVP.
- Delivery and dispatch board (F8.14) — a simple delivery note/
  address/status may be recorded in the pilot only if confirmed in
  Phase 0 and fully tested.
- Full warranty/service tickets with diagnosis, technician workflow,
  parts/labour, and repair costing (F8.15 full scope) — basic
  warranty registration/card is in the MVP.
- Customer installments (F15.1), projects/BOQ (F15.2), consignment
  (F15.3) — Phase 15, conditional.
- Foreign currency and landed cost (Phase 14) — conditional on
  regular foreign-currency purchases.
- Full offline POS and multi-branch consolidation, HR/payroll,
  AI supplier-invoice import, SaaS (Phase 16).
- Google Drive automatic backup (F12.12) — gated until Google's
  written consent and OAuth/security verification are documented.

The full conditional-scope table, with the decision-maker for each
item, is in `docs/phase0/03-decisions-section2-section6.md`.

## 6. Conflicts / questions

1. **Deposit forfeiture policy (Roadmap §6 Q12).** The roadmap
   requires the policy to be explicit, permissioned, and reviewed
   for legal/accounting appropriateness, but does not set the
   amounts or conditions. **OPEN — owner/accountant/legal decision
   required** before Phase 8 deposit-cancellation work.
2. **Shortage charging (Roadmap §6 Q19).** The default is business
   loss pending review; employee receivable requires documented
   investigation and authorised approval. The exact evidentiary
   standard and approval chain are **OPEN — owner/legal decision
   required** before Phase 9.
3. **Scale barcodes (Roadmap §6 Q18).** The parser is specified
   (F3.10), but whether the pilot shop actually uses a scale is
   unconfirmed. The parser must be built and tested as a pure
   function regardless; the shop's actual barcode formats/devices
   are **OPEN — owner decision required** in Phase 0.
4. **No conflict was found** between these user stories and the
   roadmap. Stories are traceable to F-IDs and E-IDs; no story adds
   a feature the roadmap does not contain.
