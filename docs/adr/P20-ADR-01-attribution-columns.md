# P20-ADR-01 — Attribution columns: creator, poster, confirmer

- **Status:** Accepted — implemented in Phase 20 (Platform Roadmap v1, F20.1–F20.9, Appendix C; P-9/P-10/P-11, P17-ADR-07/08).
- **Date:** 2026-12-13

## Context

Documents carried only `created_by` (plus `salesperson_id` on sales
documents). The poster was provable only through `audit_logs`, the
two by-cashier reports read different columns, and `approved_by`
existed on payments/cash movements but was never written.

## Decision

Three facts, never one overloaded field:

1. **`created_by`** — who drafted/recorded the document (existing).
2. **`posted_by`** — who made it effective. Added (nullable FK to
   `users`, indexed, plus `posted_at` where the table had none and
   `posted_by_backfilled_at`) to every document with a
   posting/making-effective step: sales invoices, purchase
   invoices, quotations (sent), sales orders (confirmed), sales
   returns, purchase returns, payments, expenses (accrual
   recognised at creation), stock adjustments, journal entries,
   cash account movements, purchase receipts, consignment
   receipts (received) and returns, landed-cost documents and
   owner transactions. The last four are real posting documents
   Appendix C omitted; they are included so the inventory is
   complete. Internal transfers (created/approved/dispatched/
   received already complete), stock movements (derived from their
   document), stock transfers and purchase orders
   (created/approved/…) and all line/split rows (inherit the
   document) get no new poster column, per Appendix C.
3. **Money confirmer** — reuses the existing **`approved_by`**
   column where it exists (payments, cash movements, stock
   adjustments, internal transfers, purchase orders, stock
   transfers); no `confirmed_by` column is added. `approved_at`
   is added beside it. Payments and cash movements are confirmed
   at recording time, so creator = poster = confirmer there,
   stamped in one write. A sales invoice's "collected by" is read
   from the allocated payment's `approved_by` and shown in the
   invoice's attribution block; `payment_splits` inherits the
   payment's attribution.

**Server-set only (P-10).** `HasDocumentAttribution` stamps
`posted_by` from the authenticated user in the same write as the
status transition into an effective status (so POS, consignment,
exchange, fulfilment and any future posting path are covered, and
a failed posting rolls the stamp back). Created-already-effective
documents stamp creator = poster. The columns are not
mass-assignable, and `RejectAttributionPayload` middleware rejects
(422) any write payload carrying `created_by`, `posted_by`,
`confirmed_by`, `approved_by` (or the other actor fields, nested,
camelCase or `_id`-suffixed) instead of sanitising it. The
salesperson remains a legitimate selectable field — it is not
attribution. The HMAC-signed e-invoice webhook is exempt.

**Backfill (P17-ADR-07).** Existing effective documents get
`posted_by = created_by` stamped in `posted_by_backfilled_at`;
drafts and cancelled documents stay null; reversed documents
(were posted, then reversed) are backfilled. Payments/cash
movements backfill `approved_by`/`approved_at` from
`created_by`/`created_at`. The migration audits once per business
with per-table counts and is reversible (`down()` drops the
columns). Screens label a backfilled poster "inferred" and never
present it as observed.

**Visibility (P-11, P17-ADR-08).** One attribution block
(`AttributionPresenter` + `AttributionBlock.vue`) on every document
screen above, in the audit document view (with the who-did-what
timeline), and in by-user reports — each report names the column
it groups by in its header and note (`sales_by_cashier` relabelled
to `created_by`, new `sales_by_poster` reads `posted_by`,
`receipts_by_cashier` names the movement `created_by`, plus one
by-user report per Appendix C document type). Attribution is
**never** on a printed/PDF document: print templates keep showing
the salesperson only, and the screen block carries `no-print`.
Report exports are reports, not documents, so by-user names appear
there by design (F20.6). Anyone who can already see the document's
payment information sees the block; no new disclosure, and names
resolve from the user record after a member is removed (role shown
as of now, null when no longer a member).

**Agreement.** Screen, audit view and reports all read the same
row through the same presenter/names. Posting, confirming and
cancelling write audit entries naming actor, document and
before/after status (internal-transfer and stock-adjustment audit
entries were missing and are added). `php artisan
attribution:check` (F20.9) is the read-only consistency script.

## Inventory (all document types)

| Document | Creator | Poster | Confirmer / other actors | Screen | Report column | Print |
|---|---|---|---|---|---|---|
| Sales invoice | created_by | posted_by | collected-by from payment approved_by; cancelled_by; salesperson (not attribution) | block | sales_by_cashier=created_by, sales_by_poster=posted_by | salesperson only |
| Purchase invoice | created_by | posted_by | cancelled_by | block | purchases_by_user=posted_by | none |
| Quotation | created_by | posted_by (sent) | salesperson | block | quotations_by_user=posted_by | none |
| Sales order | created_by | posted_by (confirmed) | salesperson | block | sales_orders_by_user=posted_by | none |
| Sales / purchase return | created_by | posted_by | — | block | returns_by_user=posted_by | none |
| Payment | created_by | posted_by | approved_by (confirmer) + approved_at | block | payments_by_confirmer=approved_by | none |
| Expense | created_by | posted_by (recognised) | cancelled_by; payout via movement | block | expenses_by_user=posted_by | none |
| Stock adjustment | created_by | posted_by | approved_by, reversed_by | list block | stock_adjustments_by_user=posted_by | none |
| Journal entry | created_by | posted_by | reversed_by_id is the reversal entry, not a user | block | journal_by_user=posted_by | none |
| Cash account movement | created_by | posted_by | approved_by (confirmer) | ledger block | receipts_by_cashier / cash_by_user = movement created_by | none (no-print) |
| Internal transfer | created_by | — (complete) | approved_by, dispatched_by, received_by | block | transfers_by_user=created_by | none |
| Purchase order | created_by | — | approved_by | block | — (screen/audit) | none |
| Purchase receipt | created_by | posted_by | — | block | — (screen/audit) | none |
| Stock transfer / count | created_by | — | approved/dispatched/received; reviewed/applied | audit view | — | none |
| Consignment receipt / return | created_by | posted_by (received/posted) | — | block | — (screen/audit) | none |
| Landed-cost document | created_by | posted_by | — | block | — (screen/audit) | none |
| Owner transaction | created_by | posted_by | reversed_by | block | — (screen/audit) | none |
| Stock movement | created_by | derived | — | via document / item card | stock_movements_by_user=created_by | none |
| Payment split / lines | inherit | inherit | inherit | via payment/document | via payment/document | none |

## Consequences

A document that becomes effective without `posted_by` is a defect
the consistency script flags. Historical posters are explicitly
inferred. Quotations/sales orders record the sender/confirmer as
poster (F20.1 lists both tables; Q-8's creator-only default is
superseded by that explicit column set, since send/confirm are
real making-effective acts in this code).
