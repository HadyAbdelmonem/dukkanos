# Phase 0 — Risk Register

| Field | Value |
|---|---|
| Document | `docs/phase0/07-risk-register.md` |
| Phase | Phase 0 — Discovery & decisions |
| Date | 2026-12-01 |
| Status | Draft — for owner approval at the Phase 0 gate |
| Sources | `DukkanOS_ROADMAP_v3.4.2.md` (esp. §0, §2, §4, §6, Appendix E), `DukkanOS_TECHNICAL_BASELINE_v1.0.md` (§§5, 9, 10, 11), `00_AI_AGENT_RULES.md` |
| How to use this register | Every risk has a likelihood (Low / Medium / High), an impact (Low / Medium / High / Critical), a mitigation that is a concrete action (not a hope), a named owner, and the phase where it must be addressed. Likelihood and impact are Phase 0 judgements for a one-developer, one-AI-agent build; they are re-scored at every phase gate. A risk is closed only with evidence (a test, a review, a drill, or a signed decision), never by assertion. |
| Severity rule | Any risk with impact Critical and likelihood Medium or higher is a **gate risk**: the affected phase cannot pass while it is unmitigated. |

## 1. Risk table (summary)

| ID | Risk | Likelihood | Impact | Owner | Phase |
|---|---|---|---|---|---|
| R-01 | Rounding / discount / tax arithmetic drifts by a cent; journal does not balance | Medium | Critical | Accountant + developer | 3, 4, 8 |
| R-02 | Double posting from retry, double-click, or concurrent duplicate request | High | Critical | Developer | 1, 4, 5, 6, 8 |
| R-03 | Concurrent sale of the last unit / concurrent cut of the same cable roll oversells stock | High | Critical | Developer | 6, 8 |
| R-04 | Deadlock or lock-order inversion between posting families corrupts or blocks postings | Medium | High | Developer | 4, 5, 6 |
| R-05 | Cross-tenant data leak (IDOR, search, export, linked-record panel, Inertia props) | Medium | Critical | Developer | 2, 5, 10 |
| R-06 | Cash-account scope leak: a cashier infers another account's balance through totals or reports | Medium | Critical | Developer | 2, 5, 9, 10 |
| R-07 | Backup exists but restore fails (or is never drilled); RPO claim is false | Medium | Critical | Owner + developer | 12, Alpha Pilot |
| R-08 | Google Drive backup shipped or claimed without Google's written consent | Low | High | Owner | 12 |
| R-09 | Single-developer bottleneck: financial logic has no independent second reviewer | High | High | Owner | 0, 4, 11, 12 |
| R-10 | Windows Node v12.3.1 / missing Composer-Docker-MySQL tooling breaks the build or the scaffold | High | Medium | Owner + developer | 1 |
| R-11 | MariaDB (XAMPP) vs MySQL 8.4 drift, especially Arabic search, collations, and JSON behaviour | High | High | Developer | 1, 3 |
| R-12 | VAT / e-invoice / withholding rules implemented from outdated or guessed rates | Medium | Critical | Accountant / tax specialist | 3, 8, 13 |
| R-13 | PDPL (Law 151/2020) non-compliance: customer data handled without inventory, consent, or retention rules | Medium | High | Legal counsel | 12, Alpha Pilot |
| R-14 | Shortage charged to an employee without a lawful basis or proper evidence | Low | High | Legal counsel + owner | 9 |
| R-15 | Scope creep: conditional features (promotions, delivery, installments, SaaS) pulled in half-built | High | High | Owner | 0–16 |
| R-16 | Pilot data migration: opening balances, stock, and customer/supplier balances imported wrong | High | Critical | Owner + accountant | 4, 6, Alpha Pilot |
| R-17 | Arabic search misses or is too slow at real catalog size (50,000 products) | Medium | High | Developer | 3 |
| R-18 | Printing fails in the real shop (Arabic glyphs, RTL, 80 mm layout, printer model mismatch) | Medium | Medium | Owner + developer | 12, Alpha Pilot |
| R-19 | Performance collapse at 1,000,000 movements / large reports (N+1, unindexed queries, unbounded exports) | Medium | High | Developer | 10, 12 |
| R-20 | Secrets or production data leak (committed `.env`, tokens in logs, backup keys beside backups) | Low | Critical | Developer | 1, 12 |
| R-21 | Accountant / legal review delays stall the Alpha Pilot and V1 gates | Medium | Medium | Owner | 0, 4, 11, 12 |
| R-22 | Mid-post failure leaves a partial document, movement, or journal | Medium | Critical | Developer | 4–9 |

## 2. Risk detail

### R-01 — Rounding / discount / tax arithmetic drifts by a cent

- **Description:** Invoice-level discounts on mixed tax-inclusive and
  tax-exclusive lines, freight allocation, and landed cost all involve
  pro-rata allocation with leftover cents. A wrong remainder rule, a
  float in the path, or a per-line rounding error makes the sum of
  lines differ from the invoice total by ±0.01, or makes the journal
  unbalanced.
- **Likelihood:** Medium — the rules are specified precisely, but
  they are the most intricate arithmetic in the system.
  **Impact:** Critical — an unbalanced journal is a corrupt ledger.
- **Mitigation:** Implement the pricing/tax engine once, in a tested
  service (never in controllers or Vue); unit-test the odd-cent
  cases from E8.2 and E7.4 before any UI is built; enforce the
  invariant (sum of lines == invoice total exactly, journal
  balances) as a posting precondition that rejects the posting;
  assert all ledgers in every money test (Appendix E E.0 rule 3).
- **Owner:** Accountant (reviews the rules) + developer
  (implements and tests). **Phase:** 3, 4, 8.

### R-02 — Double posting from retry, double-click, or concurrent duplicate request

- **Description:** A cashier double-clicks "Post", a network retry
  resends a payment, or two workers process the same queue job. The
  same sale, payment, or journal posts twice, doubling revenue, stock
  movement, or cash.
- **Likelihood:** High — this is the most common failure in real
  shops (slow network, impatient users, flaky retries).
  **Impact:** Critical.
- **Mitigation:** Unique `idempotency_key` on every posting/payment
  endpoint with a canonical `request_hash` and operation scope
  (Roadmap §2, Idempotency ADR); same key + same payload returns the
  stored outcome, same key + different payload returns HTTP 409;
  database unique constraints as the backstop, not just application
  checks; concurrency tests E5.9, E5.21, E2E-D; duplicate-reference
  warning/block per configuration.
- **Owner:** Developer. **Phase:** 1, 4, 5, 6, 8.

### R-03 — Concurrent sale of the last unit / concurrent cut of the same cable roll

- **Description:** Two cashiers sell the last unit, or two cuts are
  taken from the same 100 m roll at the same moment. Both read the
  same available quantity and both succeed, driving stock negative
  or the roll remnant below zero.
- **Likelihood:** High in a busy shop with two tills.
  **Impact:** Critical — overselling is a stock-integrity failure.
- **Mitigation:** Row locks / atomic conditional updates on
  `stock_balances` and `cable_rolls` in stable ascending
  composite-key order; available = on-hand − reserved checked inside
  the posting transaction; concurrency tests E6.10, E6.13, E2E-D;
  negative stock stays disallowed in the pilot (Q2).
- **Owner:** Developer. **Phase:** 6, 8.

### R-04 — Deadlock or lock-order inversion between posting families

- **Description:** Sales lock stock then cash accounts; transfers
  lock cash accounts then stock (or sequences, or journals) in the
  opposite order. Under load the transactions deadlock, or a
  deadlock retry replays partial work.
- **Likelihood:** Medium. **Impact:** High — stuck tills and, if
  retried wrongly, duplicate postings.
- **Mitigation:** The Posting & lock-order ADR defines the
  resource/table/row acquisition order per posting family, derived
  from each flow; locks on rows of the same type are taken in stable
  ascending composite-key order; transactions are kept short; on
  deadlock the **whole** transaction is retried a bounded number of
  times with the same idempotency key; remote APIs are never called
  while holding DB locks; injected-deadlock tests (§4.3 scenario 11).
- **Owner:** Developer. **Phase:** 4, 5, 6.

### R-05 — Cross-tenant data leak

- **Description:** A user in Business A reads, edits, exports, or
  searches Business B's data — through a crafted URL, a tampered
  `business_id` in a request, a search result, an export, a
  linked-record panel, or Inertia props that include a foreign record.
- **Likelihood:** Medium — the surface is large (every endpoint,
  every export, every relation panel). **Impact:** Critical — a
  multi-tenant system that leaks is not shippable.
- **Mitigation:** Global scope + policies on every tenant-owned
  table from Phase 2; server derives the tenant from the
  authenticated session, never from request payloads; tenant
  isolation matrix tests E2.3/E2.4 on every resource; denial must not
  reveal whether the foreign record exists; penetration-style review
  in Phase 12 (E12.7).
- **Owner:** Developer. **Phase:** 2, 5, 10.

### R-06 — Cash-account scope leak

- **Description:** A cashier assigned to one drawer learns another
  account's balance — through a report total, a dashboard tile, a
  search snippet, an export, or a page prop — even though the menu
  item is hidden.
- **Likelihood:** Medium. **Impact:** Critical — account balances
  are the most sensitive operational data in the shop.
- **Mitigation:** Permissions scoped per cash account (F2.9);
  permission checks on every endpoint, export, report total, and
  Inertia prop — hiding a UI button is not security (E2.6, E5.19);
  dedicated leakage tests for every surface.
- **Owner:** Developer. **Phase:** 2, 5, 9, 10.

### R-07 — Backup exists but restore fails

- **Description:** Hourly backups run and report success, but the
  snapshot is inconsistent, the attachment manifest does not match
  the database, the encryption key is lost, or nobody has ever
  restored one. The RPO ≤ 1 hour claim is false and is discovered
  during a real disaster.
- **Likelihood:** Medium — untested backups fail at a high rate in
  practice. **Impact:** Critical.
- **Mitigation:** Backup management centre (F12.11) with checksum
  verification before and after upload, tenant-scoped keys kept
  separate from backup objects, missed-run catch-up with visible
  gaps and alerts, and a **mandatory staging restore drill** before
  the Alpha Pilot gate and again before V1; injected restore-failure
  test (E12.20) proving rollback; retention that never deletes the
  newest known-good point (E12.17).
- **Owner:** Owner (approves provider and drills) + developer.
  **Phase:** 12, Alpha Pilot.

### R-08 — Google Drive backup shipped or claimed without Google's written consent

- **Description:** The Drive connector is enabled or marketed as
  "automatic Google Drive backup" before Google's express prior
  written consent for automated app-data backups to Drive, and the
  required OAuth/security verification, are documented. This breaches
  Google Drive API Terms and creates a compliance and account risk.
- **Likelihood:** Low — the gate is explicit in the roadmap — but
  the temptation to enable a convenient feature is real.
  **Impact:** High.
- **Mitigation:** F12.12 stays feature-flagged/disabled; hourly
  backups run on approved provider object storage (F12.11) with
  manual tenant download; the Alpha Pilot gate (E12.22) passes by
  the Drive connector remaining disabled; no marketing, UI copy, or
  test may describe object-storage success as Drive success.
- **Owner:** Owner. **Phase:** 12.

### R-09 — Single-developer bottleneck

- **Description:** One owner-developer and one AI agent build a
  commercial accounting system. Financial logic (posting matrix,
  costing, tax, reconciliation) has no independent second implementer
  or reviewer, so a shared misunderstanding can survive every test
  the same author wrote.
- **Likelihood:** High — it is the actual team shape.
  **Impact:** High.
- **Mitigation:** Name the independent accountant reviewer in Phase
  0 (Q14 — currently **OPEN — owner decision required**); accountant
  reviews the chart of accounts, posting matrix, costing, returns,
  period close, and pilot reconciliations before the pilot and before
  Phase 11/12 sign-off; adversarial self-review (§0.5, 10 failure
  modes per feature) and reconciliation tests are mandatory, not
  optional; the Alpha Pilot shadow run (2 weeks, daily comparison
  against the old system) is the independent check that catches what
  tests miss.
- **Owner:** Owner. **Phase:** 0, 4, 11, 12.

### R-10 — Windows Node v12.3.1 / missing Composer-Docker-MySQL tooling

- **Description:** The owner's Windows machine pins system Node at
  v12.3.1 for company projects; a setup step that runs bare `node`
  or `npm`, or that upgrades system Node, breaks company work or
  fails the Vite build. Separately, this VM has no Composer, no
  MySQL client, and no Docker, so Phase 1 cannot be executed here
  without installing them.
- **Likelihood:** High — the failure has already occurred on the
  owner's other project (Vite resolving Node v12 from `PATH`).
  **Impact:** Medium — lost time and broken builds, not data loss.
- **Mitigation:** Every Windows command uses portable Node 26 at
  `C:\node22` by full path, with `C:\node22` prepended to `PATH` for
  that PowerShell session only; no instruction upgrades system Node,
  ever; Phase 1 installs Composer and Docker where the scaffold runs
  (or scaffolds on the Windows machine that already has Composer)
  and records the outcome; the Phase 1 gate is verified against
  real MySQL 8.4 in Docker.
- **Owner:** Owner + developer. **Phase:** 1.

### R-11 — MariaDB (XAMPP) vs MySQL 8.4 drift

- **Description:** The owner's local database is MariaDB 10.11.16.
  MariaDB is not MySQL 8. It differs in full-text/ngram behaviour,
  JSON handling, collations, and some SQL semantics — the exact areas
  the Arabic-search ADR, decimal handling, and lock behaviour depend
  on. A feature that passes on MariaDB may fail or behave differently
  on MySQL 8.4.
- **Likelihood:** High. **Impact:** High.
- **Mitigation:** MariaDB is development convenience only. Every
  phase gate — at minimum the Phase 1 gate and every gate touching
  search, money, or concurrency — is verified against real MySQL
  8.4 in Docker; the search ADR records the production host's
  capabilities and benchmarks on MySQL 8.4; a feature verified only
  on MariaDB is recorded as **not verified**.
- **Owner:** Developer. **Phase:** 1, 3.

### R-12 — VAT / e-invoice / withholding rules from outdated or guessed rates

- **Description:** Tax rates, effective dates, or e-invoice schema
  details are implemented from memory, an old article, or a guess,
  and the business charges wrong tax or submits invalid e-invoices.
- **Likelihood:** Medium. **Impact:** Critical — tax errors are
  legal and financial liabilities.
- **Mitigation:** All rates and rules are configuration with
  effective dates — no hard-coded rates, ever; rates are verified
  against current official Egyptian Tax Authority requirements
  before implementation; a tax/accounting specialist reviews before
  commercial use (Phase 13, and F3.9 before activation); posted
  documents keep their original tax calculation when a rate changes
  (E13.1).
- **Owner:** Accountant / tax specialist. **Phase:** 3, 8, 13.

### R-13 — PDPL (Law 151/2020) non-compliance

- **Description:** Customer data (names, phones, tax IDs, purchase
  history) is collected, messaged, exported, or retained without a
  data inventory, privacy notice, marketing consent flag, access
  logging, or retention policy — or anonymisation destroys records
  the law requires the business to keep.
- **Likelihood:** Medium. **Impact:** High.
- **Mitigation:** F12.10 built with legal review: data inventory,
  privacy notice, consent flag for marketing messages, customer data
  export/anonymisation on request that respects accounting-retention
  rules, access logging, retention policy; the Alpha Pilot reviews
  data privacy/consent and retention practices before go-live; no
  legal-compliance claim is made without legal review (E12.8).
- **Owner:** Legal counsel. **Phase:** 12, Alpha Pilot.

### R-14 — Shortage charged to an employee without a lawful basis

- **Description:** A cash-session or stock-count shortage is charged
  to an employee's receivable (and later deducted) without documented
  investigation, reason, evidence, and authorised approval — or
  inconsistently with applicable labour law.
- **Likelihood:** Low (the default route is business loss).
  **Impact:** High — labour dispute and reputational harm.
- **Mitigation:** Default is business loss pending review (Q19);
  the employee-receivable route requires documented investigation,
  reason, evidence, authorised approval, and an audit trail, and the
  employee cannot self-approve; the policy itself is **NEEDS LEGAL
  REVIEW** before the route is used; no automatic payroll deduction
  is implemented.
- **Owner:** Legal counsel + owner. **Phase:** 9.

### R-15 — Scope creep: conditional features pulled in half-built

- **Description:** Pressure during the pilot pulls in advanced
  promotions, delivery, installments, or SaaS "quickly". A partial
  version ships, is presented as working, and then has to be
  supported — while the core is still unproven.
- **Likelihood:** High — every deferred feature has a stakeholder.
  **Impact:** High.
- **Mitigation:** Conditional scope is decided in Phase 0 (§4 of the
  decisions document) and any pull-forward builds the module
  **completely** per its spec (Roadmap §3) or stays in the backlog;
  deferred modules must not appear as active UI (E3.16, E8.18,
  E15.0); scope changes go through an ADR and owner approval, never
  through a quiet addition.
- **Owner:** Owner. **Phase:** 0–16.

### R-16 — Pilot data migration goes wrong

- **Description:** Opening stock, customer/supplier balances, and
  cash/bank/wallet opening balances are imported from Excel/CSV with
  wrong product codes, quantities, costs, or cutoff dates. The pilot
  starts with a ledger that does not match reality, and every later
  reconciliation is polluted.
- **Likelihood:** High — opening data is always messier than
  expected. **Impact:** Critical.
- **Mitigation:** Import with template, preview, mapping, and
  row-level error reports (F3.7); a verified opening snapshot is
  reconciled (product codes, quantities, costs, party balances,
  account balances) and approved before live posting (Opening
  balances/import ADR); re-running the opening wizard cannot
  duplicate balances (E4.6, E6.2); the Alpha Pilot gate requires
  reconciled/approved opening balances and a recorded cutover
  snapshot.
- **Owner:** Owner + accountant. **Phase:** 4, 6, Alpha Pilot.

### R-17 — Arabic search misses or is too slow at real catalog size

- **Description:** Search misses products on tashkeel, alef variants,
  `ة`/`ه`, or Arabic-Indic digits; short numeric tokens (`2.5`,
  `32`) fail under full-text tokenisation; or search is too slow at
  50,000 products and the POS queue stalls.
- **Likelihood:** Medium. **Impact:** High — search is a core
  requirement, and the POS depends on it.
- **Mitigation:** Normalisation applied identically at index and
  query time; hybrid exact/prefix/fulltext-or-token-table strategy
  with a fallback for short numeric/decimal tokens (Search ADR);
  benchmark on MySQL 8.4 with realistic data (p95 < 200 ms,
  barcode < 50 ms — E3.8); Appendix B test cases are the minimum
  suite; `ngram_token_size` is treated as an environment constraint,
  never as the sole solution.
- **Owner:** Developer. **Phase:** 3.

### R-18 — Printing fails in the real shop

- **Description:** The 80 mm receipt renders Arabic glyphs wrong,
  RTL order breaks, totals wrap, or the actual printer model does
  not behave like the one tested. The shop cannot give correct
  receipts on day one of the pilot.
- **Likelihood:** Medium. **Impact:** Medium.
- **Mitigation:** Browser HTML/CSS print is the pilot default with
  print preview and a tested embedded Arabic font/RTL validation
  (Printing ADR); the owner confirms the actual printer model before
  hardware acceptance (Q13); minimum printing (80 mm receipt +
  basic A4 invoice) is a pull-forward item in the Alpha Pilot gate
  (E12.2); ESC/POS bridge (QZ Tray) is introduced only if a
  documented requirement justifies it, via a separate ADR.
- **Owner:** Owner + developer. **Phase:** 12, Alpha Pilot.

### R-19 — Performance collapse at scale

- **Description:** At 50,000 products and 1,000,000 movements,
  reports, dashboards, and item cards become unusably slow through
  N+1 queries, missing indexes, or unbounded exports, and the shop
  cannot close the day.
- **Likelihood:** Medium. **Impact:** High.
- **Mitigation:** Server-side pagination everywhere; eager loading
  and selective columns; indexes verified against actual filter/sort/
  search patterns with query-plan review; large exports queued with
  progress and temp-file cleanup; load test at roadmap volumes in
  Phase 12 (E12.24) with measured p95/slow-query review; no invented
  latency targets — budgets are set from measurement on the target
  hosting environment.
- **Owner:** Developer. **Phase:** 10, 12.

### R-20 — Secrets or production data leak

- **Description:** A `.env` file, API key, OAuth token, backup
  encryption key, or production data dump is committed, logged, or
  stored beside the data it protects.
- **Likelihood:** Low with discipline; the impact is severe enough
  to carry it regardless. **Impact:** Critical.
- **Mitigation:** Secrets live in environment/secret management only;
  `.env` is never committed; logs are sanitised (no passwords,
  tokens, full payment secrets, or sensitive customer data);
  OAuth tokens are encrypted server-side and never exposed to the
  browser or logs; backup data-encryption keys are kept separate
  from backup objects (E12.13); secrets scan in CI and in the Phase
  12 security review (E12.7).
- **Owner:** Developer. **Phase:** 1, 12.

### R-21 — Accountant / legal review delays stall the gates

- **Description:** The accountant or legal counsel is not named, is
  unavailable, or returns review comments late. The Alpha Pilot and
  V1 gates — which require their sign-off — slip, while development
  continues and drifts from the reviewed baseline.
- **Likelihood:** Medium. **Impact:** Medium.
- **Mitigation:** Name the accountant in Phase 0 (Q14) and agree
  review windows before Phase 4 starts; keep the review scope small
  and scheduled (posting matrix before the pilot; statements before
  V1); record unresolved accounting assumptions as visible blockers
  (E11.7) instead of working around them; do not start the next
  phase while a gate review is outstanding.
- **Owner:** Owner. **Phase:** 0, 4, 11, 12.

### R-22 — Mid-post failure leaves a partial posting

- **Description:** Power loss, a crash, or an injected fault occurs
  after the stock movement is written but before the journal or the
  payment allocation commits. The shop has stock without a journal,
  or a payment without an invoice allocation.
- **Likelihood:** Medium. **Impact:** Critical.
- **Mitigation:** One database transaction per posting (document +
  lines + stock movements + balances + allocations + journal —
  Roadmap §2, D-29); failure injection after at least one internal
  write in tests, asserting total rollback (Appendix E E.0 rule 6,
  E7.9); idempotency keys make safe retry possible; reconciliation
  checks (Phase 4.2 protocol) detect any drift that does occur.
- **Owner:** Developer. **Phase:** 4–9.

## 3. Risks that are accepted (not mitigated away)

| Risk accepted | Why it is accepted | Condition |
|---|---|---|
| Building for one business/one branch first, while the schema is tenant/branch-ready | The roadmap's strategy is "single shop first, SaaS-ready later". Multi-branch operations are deliberately untested in the pilot. | Multi-branch workflows are not enabled until explicitly tested; the schema must not be used as evidence that they work. |
| Browser-print as the pilot printing default (no silent printing, no drawer control) | Silent printing and drawer control need a local bridge with installation, signing, and trust implications. | If the shop needs cutter/drawer/silent print, a separate ADR justifies the ESC/POS bridge. |
| Manual InstaPay/Vodafone Cash entry without provider verification | No approved provider integration exists for the pilot, and fabricating verification would be dishonest. | Entries are labelled staff-entered; a later gateway integration is a separate, validated feature. |

## 4. Conflicts / questions

1. **Risk scoring is judgement, not measurement.** Likelihood and
   impact above are Phase 0 judgements. They must be re-scored with
   evidence (test results, pilot discrepancy logs, drill outcomes)
   at each phase gate. A risk scored "Low" here must not be used to
   justify skipping its mitigation.
2. **No conflict was found** between this register and the roadmap.
   Every mitigation traces to a roadmap rule, feature, or acceptance
   test; no mitigation adds scope.
