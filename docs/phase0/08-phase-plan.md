# Phase 0 — Realistic Phase Plan (Phases 0–16)

| Field | Value |
|---|---|
| Document | `docs/phase0/08-phase-plan.md` |
| Phase | Phase 0 — Discovery & decisions |
| Date | 2026-12-01 |
| Status | Draft — for owner approval at the Phase 0 gate |
| Sources | `DukkanOS_ROADMAP_v3.4.2.md` §3, §4, §6, Phases 0–16, Appendix E; `DukkanOS_TECHNICAL_BASELINE_v1.0.md` §16; `00_AI_AGENT_RULES.md` |
| How to read the sizes | Sizes are **rough relative sizing** (S / M / L / XL) for planning and sequencing only. They are **not** day counts and **not** commitments. Each phase is re-estimated at its own start, when its entry criteria are met and its dependencies are known. A phase that grows during implementation is split at feature boundaries (Roadmap §0.3) — never by thinning features. |
| Order rule | Phases run in roadmap order (0 → 16). Phases 13–15 and conditional features may be pulled earlier only if the owner confirms the need, and then only as complete modules (§7). No phase starts while the previous phase has failing tests or unverified acceptance items (Roadmap §0.2). |
| Gate rule | Every phase ends with the verification protocol in Roadmap §4.2 (full test suite, lint, type-check, build, `migrate:fresh` and migrate-on-existing-data, reconciliation checks, feature walk with evidence, diff self-review, regression check, verification report in `PROJECT_STATUS.md`) and **stops for owner approval**. No phase is passed solely because the UI looks complete. |

## 1. Plan at a glance

| Phase | Name | F-IDs (count) | Size | Depends on | Exit gate |
|---|---|---|---|---|---|
| 0 | Discovery & decisions | — (0 features; planning only) | M | Owner + specification package | Owner approves scope, ADRs, §6 defaults, F-ID audit, Phase 0 acceptance cases (E0.1–E0.4). **No application code.** |
| 1 | Repository, CI, app shell, cloud hosting model | F1.1–F1.7 (7) | M | Phase 0 gate; Composer/Docker/MySQL 8.4 available | Fresh clone → running app with one documented command; CI green; multi-device cloud model verified (E1.7). |
| 2 | Identity, business, branches, permissions, files | F2.1–F2.9 (9) | L | Phase 1 | Tenant + role + account-permission + 2FA tests pass (E2.1–E2.10). |
| 3 | Catalog, units, pricing, VAT basics, Arabic search | F3.1–F3.13 (13) | XL | Phase 2 (tenant/permissions); accountant input on tax classes | All features complete per §0.1; search benchmark met (p95 < 200 ms at 50,000 products; barcode < 50 ms). |
| 4 | Accounting core | F4.1–F4.8 (8) | L | Phase 2; named accountant reviews COA + posting matrix | Any module can post a balanced, source-traceable entry via `PostingService`. |
| 5 | Parties, cash accounts, payments & ledger engine | F5.1–F5.10 (10) | XL | Phase 4 (journals first — no rework) | Party statements reconcile with allocations; cash-account ledgers reconcile with movement sums and GL control accounts. |
| 6 | Warehouses, inventory, reservations | F6.1–F6.12 (12) | XL | Phases 4, 5 | Ledger-derived balance == balance table; inventory valuation == Inventory GL account. |
| 7 | Purchasing, RMA, supplier pricing | F7.1–F7.9 (9) | L | Phases 5, 6 | Payables sub-ledger == Payables GL; quarantine stock reconciles. |
| 8 | Sales, POS, orders & deposits, returns | F8.1–F8.15 (15) | XL | Phases 3, 5, 6, 7 | Stock, cash/wallet accounts, receivables, advances, and journals reconcile after every scenario. |
| 9 | Cash, expenses, cheques, collections, day close, custody | F9.1–F9.8 (8) | L | Phases 5, 8 | All cash/bank/wallet ledgers reconcile with movements and GL; cheque balances reconcile with GL; employee receivables reconcile with GL. |
| **Alpha Pilot** | **Shadow pilot in the real shop** | **Pull-forward list in §3** | **—** | **Phases 1–9 + pull-forwards** | **No unexplained financial or stock difference for 2 consecutive weeks; no open critical/high bug; feedback triaged.** |
| 10 | Reports, dashboard, alerts, anti-fraud, owner digest | F10.1–F10.7 (7) | L | Phases 5–9 (ledgers to report on) | Report totals reconcile with underlying ledgers. |
| 11 | Financial statements & period close | F11.1–F11.6 (6) | M | Phases 4, 5, 6, 9 | Trial balance balances; all sub-ledgers and cash/wallet accounts tie to journal lines. Qualified accountant review required before V1 sign-off. |
| 12 | UX hardening, printing, security, PDPL, hourly backups & DR | F12.1–F12.14 (14) | XL | Phases 1–11; legal review; backup provider selected | V1 commercial readiness: no critical/high security issues, all reconciliation tests pass, hourly backup & restore drill demonstrated, Google Drive gate respected, accountant sign-off, legal review completed, pilot checklist signed. |
| 13 | Withholding/stamp taxes & e-invoice | F13.1–F13.5 (5) | M | Phases 3, 8 (tax engine); ETA requirements verified; tax specialist review | Rate changes by effective date, rounding with tax, mixed-rate invoices, returns with tax, submission retry/idempotency. |
| 14 | Foreign currency & landed cost | F14.1–F14.6 (6) | M | Phases 4, 7; owner confirms regular FX purchases | Rate edge cases, partial settlements at different rates, revaluation reversal, landed-cost allocation rounding, trial balance still balanced. |
| 15 | Installments, projects/BOQ, consignment | F15.1–F15.3 (3) | M | Phases 5, 8; owner + accountant + legal confirmation per sub-module | Schedule math with rounding, late fees, BOQ progress, consignment settlement and returns. |
| 16 | Advanced modules & SaaS | F16.1–F16.7 (7) | XL | Pilot validation and real feedback; owner prioritisation | Per-module acceptance (E16.1–E16.9); SaaS tenant provisioning and API/webhook security pass. |
| **Total** | | **139 features** | | | |

Feature counts verified by extraction from
`DukkanOS_ROADMAP_v3.4.2.md`: 7 + 9 + 13 + 8 + 10 + 12 + 9 + 15 + 8
+ 7 + 6 + 14 + 5 + 6 + 3 + 7 = **139 unique F-IDs**.

## 2. Per-phase detail

### Phase 0 — Discovery & decisions (size M, no code)

- **F-IDs:** none — planning only.
- **Entry criteria:** specification package received (roadmap v3.4.2,
  technical baseline v1.0, agent rules); owner available to approve.
- **Work:** repository audit; refined user stories and edge cases;
  confirmation of §2 and §6; Mermaid ERD; Baseline §16 deliverables
  (versions, conventions, UI/validation/i18n strategy, quality
  commands, security/backup baseline, dependency register); 8
  mandatory Phase 0 ADRs plus core stack/tenancy/auth/file-storage/
  hosting ADRs; risk register; F-ID audit; `FEATURE_LEDGER.md`
  seeded with all 139 F-IDs (status: Not started) with Appendix E
  acceptance IDs; `PROJECT_STATUS.md` updated.
- **Exit gate:** owner approves scope and ADRs, §6 default decisions,
  unique F-ID audit, and Phase 0 acceptance cases E0.1–E0.4.
  **No application code is written in this phase.**
- **Key risks:** R-09 (no named accountant — Q14 is a Phase 0
  blocker for later gates), R-15 (conditional scope left ambiguous),
  R-12/R-13 (tax/PDPL treated as decided without a specialist).
- **Dependencies:** owner decisions in
  `docs/phase0/03-decisions-section2-section6.md` (§2, §3).

### Phase 1 — Repository, CI, app shell, cloud hosting model (size M)

- **F-IDs:** F1.1 Scaffold; F1.2 Quality tooling; F1.3 CI; F1.4 App
  shell; F1.5 Shared primitives (`Money`, `Quantity`, document
  numbers, audit helper, base Action conventions, test helpers);
  F1.6 Arabic text utilities (`ArabicNormalizer`); F1.7 Cloud-hosted
  application and multi-device access.
- **Entry criteria:** Phase 0 gate approved; Composer and Docker
  available on the scaffold machine; MySQL 8.4 image obtainable.
- **Exit gate:** fresh clone → running app with one documented
  command; CI green (backend tests, lint, static analysis, frontend
  tests, type-check, build, migrate fresh on test DB); multi-device
  cloud model verified (E1.7); CI proven to fail on a deliberately
  introduced failing test/lint/type error/build failure (E1.2).
- **Key risks:** R-10 (Windows Node v12 / missing tooling), R-11
  (MariaDB vs MySQL 8.4 — the gate must run on real MySQL 8.4),
  R-20 (secrets discipline from the first commit).
- **Acceptance:** E1.1–E1.9.

### Phase 2 — Identity, business, branches, permissions, files (size L)

- **F-IDs:** F2.1 Authentication; F2.2 TOTP 2FA; F2.3 Business &
  settings; F2.4 Membership & roles; F2.5 Tenant context; F2.6 Audit
  log; F2.7 Attachments service; F2.8 First-run wizard; F2.9
  Cash-account and payment-method permissions.
- **Entry criteria:** Phase 1 gate passed; pilot branch/users/devices
  named (or explicitly deferred with a date — see decisions doc
  §3 item 6.1-17).
- **Exit gate:** tenant + role + account-permission + 2FA tests pass;
  cross-tenant read/write denial on every resource; no account
  balance leakage through any surface.
- **Key risks:** R-05 (tenant leak), R-06 (account-scope leak),
  R-09 (role design without accountant/owner review of approval
  thresholds).
- **Acceptance:** E2.1–E2.10.

### Phase 3 — Catalog, units, pricing, VAT basics, Arabic search (size XL)

- **F-IDs:** F3.1 Core catalog; F3.2 Units & conversions; F3.3 Pricing
  control; F3.4 Arabic smart search; F3.5 Supplier product codes;
  F3.6 Duplicate detection & merge; F3.7 Import/export; F3.8 Barcode
  labels; F3.9 VAT basics; F3.10 Scale barcodes; F3.11 Product
  substitute/complementary relationships (data foundation); F3.12
  Cable-roll tracking foundation; F3.13 Promotion rules data
  foundation (conditional — data only, engine deferred).
- **Entry criteria:** Phase 2 gate passed; Search ADR and
  Unit-history snapshot ADR approved; accountant input on tax
  classes received (Q5/Q6 — engine can be built, tax activation
  needs the review).
- **Exit gate:** all features complete per §0.1; search benchmark met
  (p95 < 200 ms on 50,000 products; barcode lookup < 50 ms, measured
  on MySQL 8.4).
- **Key risks:** R-17 (Arabic search correctness/performance), R-11
  (MySQL vs MariaDB search behaviour), R-12 (tax rates), R-01
  (unit-price and rounding rules).
- **Acceptance:** E3.1–E3.16 (note: E3.15/E3.16 are listed before
  E3.1 in the roadmap's Appendix E ordering; all 16 apply).

### Phase 4 — Accounting core (size L)

- **F-IDs:** F4.1 Chart of accounts; F4.2 Account mapping; F4.3
  Periods; F4.4 Journal engine (`PostingService`); F4.5 Manual
  journals & reversal; F4.6 Opening balances wizard; F4.7 Journal
  viewer; F4.8 Payment & movement posting matrix.
- **Entry criteria:** Phase 2 gate passed; named accountant has
  reviewed the chart-of-accounts template and the posting matrix
  (Q14; **OPEN — owner decision required** to name the reviewer).
  Phase 3 is not a prerequisite — accounting is deliberately built
  before parties, payments, and inventory so every later transaction
  posts balanced journals from day one.
- **Exit gate:** any module can post a balanced, source-traceable
  entry via `PostingService`; unbalanced/closed-period/duplicate-
  source entries rejected with no partial journal.
- **Key risks:** R-01 (rounding in multi-line entries), R-09 (no
  accountant review), R-22 (mid-post failure), R-16 (opening
  balances).
- **Acceptance:** E4.1–E4.9.

### Phase 5 — Parties, cash accounts, payments & ledger engine (size XL)

- **F-IDs:** F5.1 Customers; F5.2 Suppliers; F5.3 Walk-in customer;
  F5.4 Cash accounts master data; F5.5 Payment methods setup &
  routing; F5.6 Unified payments & multi-document allocation engine;
  F5.7 Canonical append-only cash-account movement ledger; F5.8
  Internal transfers; F5.9 Statements, aging & reconciliation;
  F5.10 Bidirectional linked records / drill-down.
- **Entry criteria:** Phase 4 gate passed (journals exist first).
- **Exit gate:** party statements reconcile with allocations;
  cash-account ledgers reconcile with movement sums and GL control
  accounts; split-payment, partial-payment, overpayment, and
  multi-invoice scenarios all reconcile.
- **Key risks:** R-02 (double posting), R-06 (account leakage),
  R-01 (split totals), R-04 (lock ordering across accounts).
- **Acceptance:** E5.1–E5.21 (E5.21, the request-fingerprint case,
  is listed out of sequence in Appendix E; it applies here).

### Phase 6 — Warehouses, inventory, reservations (size XL)

- **F-IDs:** F6.1 Warehouses; F6.2 Stock ledger & balances; F6.3
  Opening stock; F6.4 Adjustments; F6.5 Transfers; F6.6 Stock
  counts; F6.7 Costing service; F6.8 Stock reservations; F6.9
  Concurrency protection; F6.10 Reconciliation tool; F6.11 Reports &
  Item Card; F6.12 Cable roll / partial-cut inventory.
- **Entry criteria:** Phases 4 and 5 gates passed.
- **Exit gate:** ledger-derived balance == balance table; inventory
  valuation == Inventory GL account; cable-roll cut workflow proven
  (100 m − 15 m = 85 m, concurrent cuts cannot oversell).
- **Key risks:** R-03 (last-unit / roll oversell), R-04 (lock
  ordering), R-22 (mid-post failure), R-16 (opening stock).
- **Acceptance:** E6.1–E6.13; §4.3 regression scenarios start here
  and grow every phase.

### Phase 7 — Purchasing, RMA, supplier pricing (size L)

- **F-IDs:** F7.1 Purchase invoices; F7.2 Purchase orders; F7.3
  Receiving; F7.4 Supplier payments; F7.5 Purchase returns; F7.6
  Last purchase price & supplier price intelligence; F7.7 Supplier
  RMA; F7.8 Suggested purchase list; F7.9 Journals.
- **Entry criteria:** Phases 5 and 6 gates passed.
- **Exit gate:** payables sub-ledger == Payables GL; quarantine
  stock reconciles; every RMA outcome (replaced/credited/repaired/
  rejected) verified end-to-end with stock + journal checks.
- **Key risks:** R-01 (freight allocation must sum exactly), R-22
  (failure after stock receipt), R-16 (supplier opening balances).
- **Acceptance:** E7.1–E7.9.

### Phase 8 — Sales, POS, orders & deposits, returns (size XL)

- **F-IDs:** F8.1 Pricing/tax engine; F8.2 POS screen & checkout
  payment UX; F8.3 Sales invoices; F8.4 Last sale price per customer;
  F8.5 Price protection; F8.6 Credit control; F8.7 Quotations; F8.8
  Sales orders & deposits; F8.9 Sales returns & exchange; F8.10
  Cancellation & correction; F8.11 Profit visibility; F8.12 Journals;
  F8.13 Advanced promotion execution (conditional — Phase 16 unless
  pulled forward); F8.14 Delivery & dispatch (conditional — Phase 16
  by default); F8.15 Warranty & after-sale service (basic pilot
  scope; full service Phase 16).
- **Entry criteria:** Phases 3, 5, 6, 7 gates passed; discount
  authority limits and deposit forfeiture policy confirmed (Q12
  forfeiture details are **OPEN — owner/accountant/legal decision
  required**).
- **Exit gate:** stock, cash/wallet accounts, receivables, advances,
  and journals reconcile after every scenario.
- **Key risks:** R-01 (odd-cent discount/tax), R-02 (duplicate POS
  post), R-03 (oversell under concurrency), R-15 (promotions/
  delivery pulled in half-built).
- **Acceptance:** E8.1–E8.19.

### Phase 9 — Cash, expenses, cheques, collections, day close, custody (size L)

- **F-IDs:** F9.1 Accounts & Cashboxes Center; F9.2 Physical cash
  sessions, drawer handover & wallet/bank reconciliation; F9.3
  Expenses; F9.4 Other income, owner drawings, capital injection;
  F9.5 Cheques module; F9.6 Collections management; F9.7 Employee
  custody & advances; F9.8 End-of-day close.
- **Entry criteria:** Phases 5 and 8 gates passed; shortage policy
  confirmed (Q19 — the employee-receivable route is **NEEDS LEGAL
  REVIEW**).
- **Exit gate:** all cash/bank/wallet account ledgers reconcile with
  movements and GL; cheque balances reconcile with GL; employee
  receivables reconcile with GL.
- **Key risks:** R-14 (shortage charging), R-06 (drawer vs wallet
  isolation), R-01 (day-close totals).
- **Acceptance:** E9.1–E9.14. **After this phase: the Alpha Pilot
  gate (§3).**

## 3. Alpha Pilot gate (after Phase 9 — real shop, shadow mode)

The Alpha Pilot is not a phase; it is a **gate** that runs in the real
shop in parallel with the existing system while Phases 10–12 continue.
Its purpose is real-world feedback early instead of waiting for
Phase 12.

### 3.1 Pull-forward list (build completely before pilot authorisation)

These items are pulled forward from later phases and must be built
completely, with their named Appendix E cases run and recorded:

| Pulled-forward item | Source | Acceptance cases |
|---|---|---|
| Hourly encrypted tenant-isolated backups — full backup management centre (F12.11): hourly scheduler, retention, integrity verification, successful restore drill against approved provider object storage | Phase 12 | E12.9–E12.21 |
| Minimum printing (subset of F12.2): 80 mm Arabic receipt showing split methods and masked receiving accounts + basic A4 invoice, print preview | Phase 12 | E12.2 |
| Minimum reports (subset of F10.2): stock on hand, item card, daily sales, customer/supplier balances and aging, per-account cash/bank/wallet statements, day-close report | Phase 10 | Applicable E10.* for those reports |
| Security essentials from F12.9: tenant/role/account-scope tests green, 2FA for Owner, rate limits, no secrets in repo | Phase 12 | E12.7 plus E2.1–E2.9 |
| Accountant review of posting rules for Phases 4–9 | Roadmap §6 Q14 | Recorded review, not a test ID |
| Google Drive legal gate | F12.12 | E12.22 must pass by the Drive connector remaining **disabled** unless written approval is documented; E12.23 is not required while Drive is disabled |
| Phase 2 security/auth/tenant gate | Phase 2 | E2.1–E2.10 |
| Phase 3 catalog/search/unit snapshots/cable-roll foundations | Phase 3 | All applicable E3.*, especially E3.7–E3.8, E3.14, E3.15, and conditional E3.16 |
| Phase 6 cable cutting | Phase 6 | E6.13 |
| Phase 8 basic warranty | Phase 8 | E8.19 |
| Phases 4–9 financial/inventory/payment/close | Phases 4–9 | All applicable E4.*–E9.* plus E2E-A–E and §4.3 scenarios |
| Short Arabic setup/usage guide and rollback plan | Alpha prerequisites | Reviewed document, not a test ID |
| Pilot opening balances and stock import reconciled/approved; initial data provenance and cutover snapshot recorded | Alpha prerequisites | Reconciliation evidence |
| Staff roles, approval paths, support contact, incident/rollback procedure, daily discrepancy log rehearsed | Alpha prerequisites | Rehearsal record |
| Pilot data privacy/consent and retention practices reviewed; production data not used in a sandbox/test environment | Alpha prerequisites | Review record (legal counsel) |

Performance E12.24 is a Phase 12 gate and is **not** required for
Alpha unless pilot scope or risk requires it.

### 3.2 Run rules

- One branch only.
- Run in parallel with the shop's existing system for **at least 2
  weeks**; the old system remains the source of truth during the
  shadow period.
- Each day compare sales totals, cash/wallet balances, and key stock
  quantities between systems; log every discrepancy as a bug with
  root cause.

### 3.3 Exit criteria

- No unexplained financial or stock difference for **2 consecutive
  weeks**.
- No open critical/high bug.
- User feedback triaged into the backlog.
- Then continue with Phase 10 (Phases 10–12 continue after the Alpha
  starts; the pilot does not block their development, but V1 sign-off
  requires the pilot exit criteria).

## 4. Phases 10–12 (V1 completion)

### Phase 10 — Reports, dashboard, alerts, anti-fraud, owner digest (size L)

- **F-IDs:** F10.1 Executive & account-level dashboard; F10.2
  Operational & financial report library; F10.3 Report correctness;
  F10.4 Exports; F10.5 Alert center; F10.6 Anti-fraud & exception
  reports; F10.7 Owner digest.
- **Entry criteria:** Phases 5–9 gates passed (there must be ledgers
  to report on); Alpha Pilot running or completed.
- **Exit gate:** report totals reconcile with underlying ledgers;
  every tile/chart drills down to the exact filtered rows.
- **Key risks:** R-19 (performance at scale), R-06 (report
  permission/account scope), R-05 (export leakage).
- **Acceptance:** E10.1–E10.9.

### Phase 11 — Financial statements & period close (size M)

- **F-IDs:** F11.1 Financial statements; F11.2 Period close; F11.3
  System-wide & cash-account reconciliation center; F11.4 Bank &
  wallet statement reconciliation; F11.5 Fixed assets + straight-line
  depreciation (build only if owner confirms need); F11.6 Estimate
  labelling.
- **Entry criteria:** Phases 4, 5, 6, 9 gates passed; accountant
  available for review.
- **Exit gate:** trial balance balances; all sub-ledgers and
  cash/wallet accounts tie to journal lines. **Qualified accountant
  review required before V1 sign-off.**
- **Key risks:** R-09 (accountant review), R-01 (statement
  reconciliation), R-21 (review delays).
- **Acceptance:** E11.1–E11.7.

### Phase 12 — UX hardening, printing, security, PDPL, hourly backups & DR (size XL)

- **F-IDs:** F12.1 Localization QA; F12.2 Printing; F12.3 Sharing;
  F12.4 Attachments UI everywhere relevant; F12.5 Owner mobile view
  (PWA, read-only); F12.6 Offline tolerance & LAN ADR; F12.7
  Onboarding & training; F12.8 Data quality tools; F12.9 Security
  hardening; F12.10 Data protection (PDPL — **requires legal
  review**); F12.11 Hourly encrypted backups, retention & restore;
  F12.12 Google Drive backup connector (**gated**); F12.13
  Performance & observability; F12.14 Support process.
- **Entry criteria:** Phases 1–11 gates passed (or explicitly
  recorded exceptions approved by the owner); backup provider
  selected (**OPEN — owner decision required**); legal counsel
  engaged for F12.10.
- **Exit gate (V1 commercial readiness):** no critical/high security
  issues; all reconciliation tests pass; hourly backup & restore
  drill demonstrated; Google Drive gate respected; accountant
  sign-off; legal review completed; pilot checklist signed.
- **Key risks:** R-07 (restore), R-08 (Drive gate), R-13 (PDPL),
  R-18 (printing), R-19 (performance at 50k products / 1M
  movements), R-20 (secrets).
- **Acceptance:** E12.1–E12.24.

## 5. Phases 13–16 (post-V1, conditional)

### Phase 13 — Withholding/stamp taxes & e-invoice (size M)

- **F-IDs:** F13.1 VAT returns & reconciliation; F13.2
  Withholding/deduction taxes; F13.3 Stamp duty; F13.4 E-invoice /
  e-receipt integration; F13.5 Tax reports & exports.
- **Entry criteria:** Phases 3 and 8 tax engine complete; current
  ETA requirements verified; tax specialist review arranged.
- **Key risks:** R-12 (rates/rules), R-02 (duplicate submissions
  via retry/webhook).
- **Acceptance:** E13.1–E13.7.

### Phase 14 — Foreign currency & landed cost (size M)

- **F-IDs:** F14.1 Currencies & exchange rates; F14.2
  Foreign-currency purchases; F14.3 FX accounting; F14.4 Inventory
  costing in base currency; F14.5 Landed cost; F14.6 Customer
  foreign-currency sales (only if confirmed needed).
- **Entry criteria:** Phases 4 and 7 gates passed; owner confirms
  regular foreign-currency purchases (Q8 — **NEEDS OWNER
  CONFIRMATION**).
- **Key risks:** R-01 (allocation rounding), R-12 (rate handling).
- **Acceptance:** E14.1–E14.8.

### Phase 15 — Installments, projects/BOQ, consignment (size M)

- **F-IDs:** F15.1 Customer installments; F15.2 Projects/contractor
  accounts (BOQ); F15.3 Consignment.
- **Entry criteria:** Phases 5 and 8 gates passed; **each
  sub-module confirmed separately** by the owner, with accountant
  and legal review where applicable (Q9/Q10/Q11). Unconfirmed
  sub-modules stay out of scope.
- **Key risks:** R-15 (half-built pull-forward), R-12 (installment
  fee/interest policy — **NEEDS LEGAL REVIEW**).
- **Acceptance:** E15.0–E15.7 (E15.0 is the scope gate itself).

### Phase 16 — Advanced modules & SaaS (size XL)

- **F-IDs:** F16.1 Substitute & complementary POS suggestions; F16.2
  Deferred conditional modules (advanced promotions, delivery, full
  warranty/service); F16.3 HR & payroll; F16.4 AI-assisted
  supplier-invoice import; F16.5 Advanced inventory & retail;
  F16.6 Full offline POS & multi-branch consolidation; F16.7 SaaS &
  platform extensions.
- **Entry criteria:** Pilot validated with real feedback; owner
  prioritises by that feedback. Nothing in Phase 16 is assumed
  wanted — each item is confirmed or stays in the backlog.
- **Key risks:** R-15 (scope), R-05 (SaaS tenant isolation is a new
  order of magnitude), R-02 (offline sync conflicts, API/webhook
  replay).
- **Acceptance:** E16.1–E16.9.

## 6. Cross-phase rules that shape the plan

1. **One feature at a time** (Roadmap §0.3): work on exactly one
   F-ID until it meets §0.1. Split a large phase at feature
   boundaries, never by thinning features.
2. **Adversarial review** (§0.5): at least 10 failure/abuse modes
   per feature, each with a test or a documented reason.
3. **Evidence** (§0.4): `FEATURE_LEDGER.md` records files changed,
   migrations, test names, exact commands and real outcomes, and
   known limitations for every feature marked Done. "Done" without
   evidence is "Not done".
4. **Verification protocol** (§4.2) at the end of every phase, and
   the §4.3 regression scenarios from Phase 6 onward, growing every
   phase (including E2E-A–E before pilot/V1 sign-off).
5. **Stop and wait for owner approval** after every phase. Do not
   start the next phase on the basis of this plan alone.
6. **Context loss:** the source of truth is the repository files
   (roadmap, `PROJECT_STATUS.md`, `FEATURE_LEDGER.md`, `docs/adr/`).
   Every session re-reads them and reports the actual repo state
   before writing code.

## 7. Pull-forward rules (conditional features)

- A conditional feature may be pulled earlier **only** on explicit
  owner confirmation, recorded with the decision-maker and the
  reason.
- A pulled-forward module must be built **completely** per its spec
  (Roadmap §3). A partial pull-forward is not a pull-forward; it is
  scope creep (R-15) and is refused.
- If a module is not confirmed, it stays in the backlog and its UI
  must not be exposed as a working feature (E3.16, E8.18, E15.0).
- The conditional-scope table, with the decision-maker for each
  item, is in `docs/phase0/03-decisions-section2-section6.md` §4.

## 8. What Phase 0 does not decide

- **No dates are committed in this plan.** Sizes are relative; the
  schedule is set phase by phase, after each phase's entry criteria
  are met. Anyone quoting a delivery date from this document is
  misreading it.
- **No production host, backup provider, or mail provider is
  selected.** Those selections are **OPEN — owner decision
  required** and are recorded in the decisions document.
- **No accountant or legal counsel is named.** Naming them is
  **OPEN — owner decision required** (Q14) and blocks the
  accountant-review gates.
- **No tax rate, fee, or forfeiture amount is set.** Those are
  specialist decisions (see §5 of the decisions document).

## 9. Conflicts / questions

1. **Appendix E ordering quirks are not conflicts.** E3.15/E3.16 are
   listed before E3.1, and E5.21 is listed after E5.8; the IDs
   themselves are unique and complete. This plan lists them in
   numeric order for readability and maps each to its feature.
2. **Phase 12 is both "after Phase 11" and "partially pulled forward
   into the Alpha Pilot".** That is the roadmap's explicit design
   (pull-forward list in §3.1), not a contradiction: the backup,
   printing, reporting, and security **subsets** needed for a safe
   pilot are built early and completely; the rest of Phase 12 is
   built after Phase 11.
3. **No other conflicts were found** between this plan and the
   roadmap. Phase order, feature counts (139), and gates match the
   roadmap's Phase map (§3) and Appendix E.
4. **Phase 0 ends with the owner approval gate and no code.** Phase 1
   must not start until the owner approves the full Phase 0 package
   (this plan included).
