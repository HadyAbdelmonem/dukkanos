# Phase 0 — Confirmation of Section 2 Fixed Decisions and Section 6 Defaults

| Field | Value |
|---|---|
| Document | `docs/phase0/03-decisions-section2-section6.md` |
| Phase | Phase 0 — Discovery & decisions |
| Date | 2026-12-01 |
| Status | Draft — for owner approval at the Phase 0 gate |
| Sources | `DukkanOS_ROADMAP_v3.4.2.md` §2, §6, §6.1; `DukkanOS_TECHNICAL_BASELINE_v1.0.md`; `00_AI_AGENT_RULES.md` |
| Authority note | Roadmap §2 decisions are **fixed**: they may not be re-decided silently. A change requires an ADR, an explanation of consequences, and owner approval (Roadmap §0.7). Nothing in this document changes a Section 2 decision. |
| Honesty note | Recommended defaults in Roadmap §6 are a **starting baseline, not legal or tax advice**. Where a default touches tax, labour law, or data-protection law, this document marks it as needing specialist review and does **not** present the default as advice. |

## 1. Section 2 fixed decisions — confirmation table

Every decision below is **CONFIRMED as-is** for Phase 0 planning. The
"Implication" column states what the decision forces in design,
implementation, and testing, so that confirmation is substantive
rather than a rubber stamp.

| # | Decision (Roadmap §2) | Status | Implication |
|---|---|---|---|
| D-01 | Backend: latest stable Laravel + compatible PHP (verify at scaffold), MySQL 8+ | CONFIRMED as-is | Phase 0 pin: Laravel 13.x (released 17 Mar 2026, security fixes until 17 Mar 2028; Laravel 12 is security-only until 24 Feb 2027 and must not be targeted). Recommended runtime PHP 8.4. Exact installed versions must be re-verified live at Phase 1 scaffold and recorded in lockfiles. |
| D-02 | Frontend: Vue 3 + TypeScript + Composition API + Vite via Inertia.js; business logic in backend Actions/Services so a REST API can be added later | CONFIRMED as-is | Phase 0 pin: Vue 3.5.x, TypeScript strict, Inertia v3 (`inertia-laravel ^3.7`, `@inertiajs/vue3 ^3.11`), Vite 8, Tailwind CSS 4.3.x. No React/Angular/second framework. Services must not be coupled to HTTP or Vue. |
| D-03 | Hosting: centrally cloud-hosted web app over HTTPS; authoritative DB and private files on server infrastructure; browser is a thin client only (never authoritative storage) | CONFIRMED as-is | No local-DB-on-the-cashier's-laptop design; no authoritative balances in local storage/IndexedDB/service-worker cache. Production provider is still **OPEN — owner decision required** (see §4). |
| D-04 | Auth: Laravel session auth, rate-limited login, password reset, optional TOTP 2FA (enforced for Owner by default) | CONFIRMED as-is | Session auth for the Inertia app; separate API auth only when a real API client is introduced. Owner 2FA enforcement is a setting, default on. |
| D-05 | PKs: `bigint unsigned` internally; documents also get a human-readable document number | CONFIRMED as-is | Document numbers are concurrency-safe and unique per business/branch/type (E1.4); rollback must not permanently consume a number unless the documented sequence policy requires it. |
| D-06 | Money: `DECIMAL(18,4)` storage; 2-decimal display; no floats; decimal library (`brick/math` or `bcmath`) | CONFIRMED as-is | Money is a decimal string across JSON/PHP/DB/JS. The choice between `brick/math` and `bcmath` is made at scaffold and recorded. Any float in a money path is a defect. |
| D-07 | Quantity: `DECIMAL(18,3)` in base unit | CONFIRMED as-is | Fractional quantities (cable by metre, weighed goods) are first-class; integer-only quantities would break the pilot. |
| D-08 | Exchange rates: `DECIMAL(18,8)` | CONFIRMED as-is | Applies from Phase 4 (documents carry currency + rate) even though FX workflows arrive in Phase 14. |
| D-09 | Rounding: round per line to 2 decimals half-up; invoice total = sum of rounded lines; tax per line; documented + unit-tested | CONFIRMED as-is | Rounding is a tested unit, not a convention: odd-cent cases across many lines are acceptance tests (E8.2). |
| D-10 | Invoice-level discount: tax-exclusive lines allocate pro-rata by net amount before tax; tax-inclusive lines allocate pro-rata by gross total; leftover cents to the largest line; then per-line rounding and tax; invariant sum of lines == invoice total exactly and journal balances, else posting rejected | CONFIRMED as-is | This is the hardest arithmetic rule in the system. It must be implemented once, in a tested pricing service, and reused by sales and purchases. |
| D-11 | Scale barcodes: weight-embedded barcodes derive quantity; price-embedded barcodes derive `line_total` and compute `quantity = round(line_total / unit_price, 3)` while locking `line_total` to the exact barcode price | CONFIRMED as-is | The parser is a pure, tested function (F3.10). The scanned price must never change by ±0.01. |
| D-12 | Unit pricing: prices stored per (product/variant, `unit_id`, price list); a bigger unit's price is its own number, never only conversion factor × piece price | CONFIRMED as-is | Price tables are keyed by unit. Changing one unit's price must not overwrite another's (E3.3). |
| D-13 | Purchase freight: freight/porter/handling allocated to line costs (default by value, optional by quantity, per-business setting) and enters weighted average cost; full import landed cost stays in Phase 14 | CONFIRMED as-is | Allocated freight must sum exactly to source freight (E7.4). |
| D-14 | VAT basics: tax rates with effective dates, per-product tax class, inclusive/exclusive, per-line calculation, and journals built in F3.9/F8.1; Phase 13 only adds e-invoice, withholding, stamp duty, filing reports | CONFIRMED as-is | No hard-coded rates. Rates are configuration and **NEEDS ACCOUNTANT REVIEW** before activation (see Q5). |
| D-15 | Payment methods and destination `cash_accounts` are distinct concepts; InstaPay/Vodafone Cash default to manual staff entry without claiming provider API verification | CONFIRMED as-is | The UI must label these entries staff-entered/recorded and must never display a fabricated "provider verified" status (E5.2). |
| D-16 | Shortages: cash-session and stock-count shortages default to business loss pending review; employee receivable only after documented investigation and authorised approval, with reason/evidence and audit (F9.7); no automatic payroll deduction | CONFIRMED as-is | The charging route is **NEEDS LEGAL REVIEW** for its evidentiary standard and labour-law consistency (see Q19). The default (business loss) is confirmed. |
| D-17 | Currency: base currency per business (EGP default); documents carry `currency` + `exchange_rate` from Phase 4 | CONFIRMED as-is | Multi-currency fields exist from Phase 4 so Phase 14 needs no redesign; FX workflows themselves are conditional (Q8). |
| D-18 | Timestamps stored UTC, shown in business timezone (`Africa/Cairo` default) | CONFIRMED as-is | Business-date grouping uses the business timezone and explicit business-date rules, not implicit UTC (see D-28). |
| D-19 | Costing: moving weighted average per business + product (+variant); cost snapshot on each sale line; no retroactive rewrite — corrections via explicit cost-adjustment entries | CONFIRMED as-is | Historical sale cost is immutable (E6.6). Late receipts and returns use the documented correction paths. |
| D-20 | Negative stock: business setting, default disallow; when allowed, cost is flagged "provisional" and corrected at next receipt via explicit entries | CONFIRMED as-is | Pilot keeps it disallowed (Q2). Both modes are tested (E6.7, E6.8). |
| D-21 | Lifecycle: Draft → Posted → Cancelled-by-reversal; posted documents immutable; UI offers "Copy & cancel" | CONFIRMED as-is | No hard-delete and no silent edit of posted documents, in any module, including merges and bulk operations. |
| D-22 | Returns: linked to original invoice by default; business setting allows return without invoice (permissioned, reason required); linked return restocks at original sale-line cost snapshot; no-invoice return restocks at current average cost; average recomputed by the normal receipt formula | CONFIRMED as-is | Return costing is two different rules by return type; tests must cover both (E8.13, E8.14). |
| D-23 | Idempotency: unique `idempotency_key` on all posting/payment endpoints; persist canonical `request_hash` and operation scope; same key + same payload returns stored outcome; same key + different payload returns HTTP 409; concurrent duplicates resolve to one operation | CONFIRMED as-is | Implemented per the Idempotency ADR (one of the 8 mandatory Phase 0 ADRs). No sensitive payload stored in raw form. |
| D-24 | Lock ordering & retries: Phase 0 ADR defines a documented, centrally enforced lock order per posting family; lock rows of the same type in stable ascending composite-key order; short transactions; on deadlock retry the whole transaction a bounded number of times with jitter only where safe, preserving the same idempotency key; lock-timeout handled separately; never call remote APIs while holding DB locks | CONFIRMED as-is | The lock order is an application-level policy derived from each flow, not an arbitrary universal list. Concurrency tests are mandatory (E2E-D, §4.3 scenario 11). |
| D-25 | Historical unit snapshots: every document line and relevant stock movement stores `unit_id`, `unit_quantity`, `conversion_factor_snapshot`, `base_quantity` as immutable posting-time values; display-name snapshot where needed; changes to unit definitions never rewrite posted records | CONFIRMED as-is | Implemented per the Unit-history snapshot ADR. |
| D-26 | Money/quantity API contract: decimal strings or exact decimal representations across JSON, PHP, DB, JS; never convert authoritative values to binary float; server recalculates totals and rejects client-authoritative totals | CONFIRMED as-is | Frontend totals are previews. Forged client totals are recomputed or rejected (E8.1). |
| D-27 | Backup before risky data changes: verified backup/restore point, staged rehearsal, rollback plan, and explicit approval before destructive/irreversible production migrations, upgrades, restores, or mass data changes | CONFIRMED as-is | Operationalised by the Backups/restore ADR and the deployment runbook (Phase 12). |
| D-28 | Business date: timestamps in UTC, but document/business-day grouping uses the configured business timezone and explicit business-date rules; closing after midnight follows the configured shift/day-close policy, not implicit UTC | CONFIRMED as-is | Day-close and report date boundaries must be tested around midnight in `Africa/Cairo` (E10.3). |
| D-29 | Posting: one DB transaction — document + lines + stock movements + balances + payment allocations + journal entry; all-or-nothing | CONFIRMED as-is | Mid-post failure must leave nothing partial (Appendix E E.0 rule 6). |
| D-30 | Search: Arabic-normalised search (F3.4) is a core requirement, not a nice-to-have | CONFIRMED as-is | Search is specified by the Search ADR with a benchmark (p95 < 200 ms at 50,000 products; barcode < 50 ms). |
| D-31 | Locale: Arabic (RTL) default, English (LTR) supported; all strings via i18n | CONFIRMED as-is | RTL correctness is layout correctness, not text alignment; verified on every screen in Phase 12 (E12.1). |
| D-32 | Files: private storage, signed URLs, type/size allowlist, tenant-scoped | CONFIRMED as-is | Uploads validated by content/size/type; private files served only through authorised access. |
| D-33 | Tests: pick Pest or PHPUnit in Phase 1; Vitest for frontend; Playwright for E2E | CONFIRMED as-is | The Pest-vs-PHPUnit choice is a Phase 1 decision, recorded there — not assumed here. One primary backend style; no mixing without a reason. |
| D-34 | Deployment: Docker Compose (local); containerised production behind HTTPS reverse proxy | CONFIRMED as-is | Local Docker Compose is development tooling, not the production data source. Production provider selection is **OPEN — owner decision required**. |

No Section 2 decision is changed, deferred, or qualified in this
document, except for the explicit Phase 0 pins recorded in D-01/D-02
(which interpret "latest stable" as Laravel 13.x / Vue 3.5.x / Inertia
v3 / Vite 8 / Tailwind 4.3.x, to be re-verified live at scaffold).

## 2. Section 6 defaults — review of all 23 questions

Status meanings:

- **CONFIRMED as default** — the roadmap's recommended default is
  adopted for the pilot as written. No further decision is needed
  before the affected phase, unless the owner changes it by ADR.
- **NEEDS OWNER CONFIRMATION** — the default is adopted as a working
  assumption, but the owner must confirm a fact about the real shop
  (a device, a habit, a need) before the affected phase starts.
  Until confirmed, the item is a Phase 0 observation, not a verified
  fact.
- **NEEDS ACCOUNTANT REVIEW** — a qualified accountant/bookkeeper
  must review and sign the item. The default is not treated as
  correct until that review happens.
- **NEEDS LEGAL REVIEW** — qualified legal counsel must review the
  item. This document does not present any default touching law as
  legal advice.

| # | Decision | Recommended default (roadmap) | Phase 0 status | Notes / what must happen next |
|---|---|---|---|---|
| Q1 | Single shop or branches? | Pilot one business and one branch; tenant/branch-ready schema from day one; multi-branch operations not enabled until explicitly tested | **CONFIRMED as default** | Schema carries `business_id`, branch, and warehouse scope from Phase 2. Multi-branch workflows are out of pilot scope. |
| Q2 | Negative stock? | Disallow by default; owner may enable only after warning, documented policy, and provisional-cost handling; pilot keeps it off | **CONFIRMED as default** | Setting exists in `business_settings`; pilot value is "disallow". Both modes are still tested (E6.7/E6.8). |
| Q3 | Returns without original invoice? | Allow only with permission, reason, customer identity/lookup when available, separate return disposition, manager review thresholds, current average cost for no-invoice restock; flag as exception | **CONFIRMED as default** | Manager review thresholds (amounts) are **OPEN — owner decision required** before Phase 8. |
| Q4 | Below-cost sale? | Block by default; manager/owner override with reason and audit; never allow cashier bypass; margin-floor exceptions visible in reports | **CONFIRMED as default** | Override flow is PIN or approver login (F8.5). |
| Q5 | VAT registration / e-invoice? | Do not assume registration. VAT engine supports configurable tax status/rates/effective dates; owner/accountant confirm tax registration and applicability before activation. E-invoice remains Phase 13 and must follow current ETA requirements and approved integration | **NEEDS ACCOUNTANT REVIEW** | **Phase 0 blocker for tax activation (not for building the engine).** The owner must state whether the business is VAT-registered and which tax classes apply; the accountant must verify rates against current official Egyptian rules. No rate is hard-coded and no tax is charged on the basis of this document. |
| Q6 | Prices tax-inclusive or exclusive? | Per-business setting. Default retail display tax-inclusive where applicable and B2B tax-exclusive where applicable; invoice/document mode explicit per transaction and accountant-approved; no automatic mixed interpretation | **NEEDS ACCOUNTANT REVIEW** | The setting and the per-transaction mode must be confirmed by the accountant before Phase 8 pricing work; the engine must support both modes from F3.9/F8.1. |
| Q7 | Cheques on day one? | Yes — include received/issued cheque lifecycle, due-date tracking, bounce/return/endorsement, reconciliation; if the shop does not use cheques, keep the module disabled by settings rather than deleting the feature | **CONFIRMED as default** | If the pilot shop does not use cheques, the module is disabled by a setting; the feature is still built completely (Phase 9). |
| Q8 | Foreign-currency purchases? | EGP base currency. No FX workflow in pilot unless the owner confirms regular foreign-currency purchases; if needed, pull Phase 14 forward and finish its complete scope | **NEEDS OWNER CONFIRMATION** | Owner to confirm: does the shop regularly buy in USD or another foreign currency? Default assumption is no. If yes, Phase 14 is pulled forward as a whole. |
| Q9 | Customer installments? | Disabled for pilot by default; enable only after policy, contract terms, fees (if any), schedule, delinquency, early settlement, and accounting review are approved. Avoid unapproved interest/fees | **CONFIRMED as default (disabled for pilot)** — enabling it later is **NEEDS OWNER CONFIRMATION** + **NEEDS ACCOUNTANT REVIEW** + **NEEDS LEGAL REVIEW** | Any fee/interest policy is a legal and accounting matter, not a software default. No interest or fee logic may be implemented on the basis of this document. |
| Q10 | Contractors / projects / BOQ? | Not pilot scope by default. Confirm later; if required, pull Phase 15.2 and build the complete project/BOQ workflow | **NEEDS OWNER CONFIRMATION** | Default assumption is not needed for the pilot. Owner to confirm explicitly; if needed, Phase 15.2 is built completely, not partially. |
| Q11 | Consignment? | Not pilot scope by default. Keep distinct consignment stock and supplier settlement out of ordinary inventory until approved | **NEEDS OWNER CONFIRMATION** | Default assumption is not needed for the pilot. |
| Q12 | Deposits / cancellation? | Customer deposit is a liability/advance, not revenue until earned by the defined posting event. Refund unused deposit by default; any cancellation fee/forfeiture must be explicit, permissioned, documented, and reviewed for legal/accounting appropriateness | **NEEDS ACCOUNTANT REVIEW** + **NEEDS LEGAL REVIEW** (for any forfeiture/fee) | The liability treatment is confirmed. The forfeiture/fee policy itself — amounts, conditions — is **OPEN — owner/accountant/legal decision required** before Phase 8. |
| Q13 | Printer / scanner? | Pilot target: 80 mm thermal printer + A4 printer + USB barcode scanner. Printing starts with browser HTML/CSS print (80 mm `@page` and A4) and print preview; tested embedded Arabic font/RTL; no silent-print promise. ESC/POS bridge (e.g. QZ Tray) only if needed after a separate ADR | **NEEDS OWNER CONFIRMATION** | Owner to confirm the actual printer model(s) and scanner before hardware acceptance (Alpha Pilot gate). The browser-print default is confirmed. |
| Q14 | Accountant reviewer? | Named independent accountant/bookkeeper reviews chart of accounts, VAT, posting matrix, costing, returns, period close, reports, and pilot reconciliations before pilot and before Phase 11/12 sign-off | **NEEDS OWNER CONFIRMATION** | **Phase 0 blocker.** No accountant has been named yet. The owner must name the reviewer before the Alpha Pilot gate; ideally before Phase 4 (posting matrix review). Until named, accountant-review gates cannot be evidenced. |
| Q15 | Opening data source? | Excel/CSV import with template, preview, mapping, row-level errors, and a verified opening snapshot. Reconcile product codes, quantities, costs, customer/supplier balances, and account opening balances before live posting. Never import by silent assumptions | **CONFIRMED as default** | The method is confirmed. The actual opening balances, cutoff date, and source files are **OPEN — owner/accountant decision required** at go-live (see §3). |
| Q16 | Internet reliability? | Cloud-hosted HTTPS is default. Assess real shop connectivity during Phase 0. If unstable, create an ADR comparing dual-ISP/router/4G backup and LAN/on-prem options; full offline POS is Phase 16. Pilot must have a tested safe procedure for network outage and pending transactions | **NEEDS OWNER CONFIRMATION** | Owner to report the shop's real connectivity (stability, outages, backup link). If unstable, the F12.6 ADR is required before the pilot. |
| Q17 | Owner daily digest channel? | Owner receives daily email summary plus WhatsApp-ready text; do not claim WhatsApp delivery without approved integration/provider status | **CONFIRMED as default** | WhatsApp is share-ready text only. No WhatsApp delivery may be claimed without an approved integration. |
| Q18 | Scale-embedded barcodes? | Not required for the electrical-shop pilot unless the shop sells weighed goods or uses a compatible scale. Keep parser support as a feature/configuration but test only the confirmed barcode format/device | **NEEDS OWNER CONFIRMATION** | The parser (F3.10) is built and unit-tested regardless. The shop's actual barcode formats/devices are unconfirmed; owner to state whether any weighed goods are sold. |
| Q19 | Shortage policy? | Default to business loss pending review. No automatic employee debt/deduction. Employee receivable only after documented investigation, reason, evidence, and authorised approval consistent with applicable law/policy; employee cannot self-approve. Keep both routes configurable and audited | **CONFIRMED as default (business loss)** — the employee-receivable route is **NEEDS LEGAL REVIEW** | The default route is confirmed. Charging a shortage to an employee is a legal matter: the evidentiary standard, approval chain, and labour-law consistency must be reviewed by counsel before that route is used. No automatic deduction may be implemented. |
| Q20 | Parallel old/new systems? | Yes: 2 weeks minimum shadow pilot on one branch; old system remains source of truth during shadow period. Daily compare sales, payments/account balances, key stock, customer/supplier balances; investigate every difference. No cutover until gate criteria pass and owner/accountant sign | **CONFIRMED as default** | The existing system stays the source of truth during the shadow period. Exit criteria are in the Alpha Pilot gate (§5 of the phase plan). |
| Q21 | Cable-roll remnant cutting? | **Yes, pilot scope** for the electrical shop: roll identity, length in metres, remaining remnant, cut history, cost, scrap/damage/return, concurrent cut protection. Foundations in Phase 3, full cutting workflow in Phase 6; do not treat as optional Phase 16 for this pilot | **CONFIRMED as default (in pilot scope)** | F3.12 + F6.12. This is the one conditional feature that is explicitly in scope for the pilot. |
| Q22 | Promotions or delivery before pilot? | Basic price override / line discount / quantity-break pricing already in core, with approval, audit, margin protection. Advanced multi-rule promotion engine remains Phase 16 unless the owner explicitly pulls it forward. Delivery/driver dispatch remains Phase 16 by default; pilot may record a simple delivery note/address and status only if confirmed in Phase 0 and fully tested | **CONFIRMED as default** | Advanced promotions: deferred to Phase 16. Delivery: deferred to Phase 16; the simple delivery note is **NEEDS OWNER CONFIRMATION** (owner to state whether even that is wanted in the pilot). |
| Q23 | Warranty cards / service tickets? | **Yes for pilot, basic warranty only:** warranty registration/card linked to customer, invoice/product, serial/lot if applicable, start/end dates, terms, lookup and claim status. Full service ticket, technician, repair, parts/labour, and repair-cost accounting remain Phase 16 unless approved earlier | **CONFIRMED as default (basic warranty in pilot; full service deferred)** | F8.15 basic scope. Full service workflow is Phase 16. |

Summary of §6 statuses: **CONFIRMED as default: 13** (Q1, Q2, Q3, Q4,
Q7, Q15, Q17, Q20, Q21, Q22, Q23, plus Q9-disabled and Q19-default);
**NEEDS OWNER CONFIRMATION: 7** (Q8, Q10, Q11, Q13, Q14, Q16, Q18,
plus Q3 thresholds, Q12 forfeiture details, Q22 simple delivery note);
**NEEDS ACCOUNTANT REVIEW: 4** (Q5, Q6, Q12, plus Q9 if enabled);
**NEEDS LEGAL REVIEW: 3** (Q9 if enabled, Q12 forfeiture, Q19
employee charging). Q14 (naming the accountant) is the only
**Phase 0 blocker** that prevents later gates from being evidenced;
Q5/Q6 block tax activation, not engine construction.

## 3. Section 6.1 — additional accounting and operational confirmations

Roadmap §6.1 requires the owner and accountant to confirm the
following before approving Phase 0. Each item states whether it is
confirmed, open, or a blocker. Any unresolved item affecting schema,
posting, tax, security, or inventory correctness is a **Phase 0
blocker** and must be recorded rather than guessed.

| # | Confirmation item | Status | Notes / blocker |
|---|---|---|---|
| 6.1-01 | Opening cash / bank / wallet balances and their date | **OPEN — owner/accountant decision required** | Values are real shop data; they do not exist yet in any document. Required at go-live (Phase 4/6 opening wizards), not to start Phase 1. Not a Phase 0 blocker. |
| 6.1-02 | Chart-of-accounts template | **OPEN — owner/accountant decision required** | The roadmap's Egyptian-friendly default template (F4.1) is the starting point. The named accountant must review and approve it before Phase 4. **Phase 0 blocker in the sense that Phase 4 cannot start without it; Q14 (naming the accountant) is the gating item.** |
| 6.1-03 | Fiscal year and close policy | **OPEN — owner/accountant decision required** | Fiscal-year start/end and period-close cadence are not stated anywhere in the specification package. Owner/accountant to confirm before Phase 4. |
| 6.1-04 | Price and discount authority limits | **OPEN — owner decision required** | Cashier discount limit (roadmap example: ≤ 5%), manager approval thresholds, and below-cost override authority are settings, not fixed values. Owner to set numbers before Phase 8. |
| 6.1-05 | Tax classes and whether tax applies | **NEEDS ACCOUNTANT REVIEW** | See Q5/Q6. Blocks tax activation; does not block building the tax engine. |
| 6.1-06 | Units / precision for cables and other fractional goods | **CONFIRMED as default** | Base unit metre for cable, `DECIMAL(18,3)` quantities, roll = 100 m purchase unit. Precision beyond 3 decimals is not supported by the fixed decisions. |
| 6.1-07 | Freight / landed-cost allocation policy | **CONFIRMED as default** | Freight allocated to line costs, default by value, optional by quantity (D-13). Full landed cost is Phase 14. |
| 6.1-08 | Customer credit limits and approvals | **OPEN — owner decision required** | Per-customer limits are data, set by the owner/manager. The system's credit-control behaviour (warn/block/approval) follows the business setting; the numbers are not in the specification. |
| 6.1-09 | Supplier / customer opening balances | **OPEN — owner/accountant decision required** | As 6.1-01. Required at go-live. |
| 6.1-10 | Payment-account mapping | **OPEN — owner/accountant decision required** | Which payment methods route to which cash accounts, per branch, is pilot data. The mapping mechanism is F5.5; the values are confirmed at setup. |
| 6.1-11 | Document numbering | **CONFIRMED as default** | Per business/branch/type sequences, concurrency-safe (F1.5, F2.3). Numbering formats (prefixes) are setup data, confirmed at first-run wizard time. |
| 6.1-12 | Receipt / invoice data retention | **OPEN — owner/accountant/legal decision required** | Retention periods for invoices, journals, and customer data must be confirmed with the accountant (accounting retention) and legal counsel (PDPL, F12.10). No retention period is assumed in this document. |
| 6.1-13 | Return and warranty policy | **CONFIRMED as default** | Linked returns by default; no-invoice returns permissioned with reason; basic warranty in pilot (Q3, Q23). Forfeiture details remain open (Q12). |
| 6.1-14 | Cash drawer float / safe-drop / handover | **CONFIRMED as default** | Float, safe drops, and dual-count handover are specified in F9.2. The float amount itself is setup data. |
| 6.1-15 | Employee custody / advance policy | **OPEN — owner/legal decision required** | Limits and the shortage-charging route (Q19) need owner/legal confirmation. Custody mechanics are F9.7. |
| 6.1-16 | Stock-count procedure | **CONFIRMED as default** | Snapshot → count → variance review → approve → apply (F6.6). Count frequency is an operational decision for the owner. |
| 6.1-17 | Exact pilot branch / users / devices | **OPEN — owner decision required** | Pilot is one branch (Q1), but the branch identity, the pilot users and their roles, and the pilot devices/printers are not named anywhere yet. Required before the Alpha Pilot gate; the user/device list should be named before Phase 2 role work is finalised. |

## 4. Conditional-features scope table

"In pilot" means built completely per its spec before the Alpha Pilot
gate. "Deferred" means not built and not exposed as a working feature;
its data foundation may still be built where the roadmap requires it
(e.g. F3.11 relations data, F3.13 promotion data foundation — see
notes). "Gated" means built only when an external approval exists.

| Feature | Roadmap reference | Pilot scope | Decision-maker for change |
|---|---|---|---|
| Cable-roll tracking + partial cutting | F3.12, F6.12; §6 Q21 | **In pilot** | Owner (already confirmed by the roadmap default) |
| Basic warranty registration/card/claim status | F8.15 (basic); §6 Q23 | **In pilot** | Owner |
| Basic price override / line discount / quantity-break pricing | F3.3, F8.1; §6 Q22 | **In pilot** | Owner / accountant (limits) |
| Simple delivery note / address / status | §6 Q22 | **Deferred unless owner confirms** | Owner |
| Advanced promotion rule engine (data F3.13, execution F8.13) | F3.13, F8.13; §6 Q22 | **Deferred to Phase 16** (data foundation F3.13 is built in Phase 3 as specified, but the engine must not be exposed as active) | Owner (explicit pull-forward) |
| Delivery & dispatch board | F8.14; §6 Q22 | **Deferred to Phase 16** | Owner (explicit pull-forward) |
| Full warranty/service tickets (diagnosis, technician, parts/labour, repair costing) | F8.15 (full); §6 Q23 | **Deferred to Phase 16** | Owner (explicit pull-forward) |
| Customer installments | F15.1; §6 Q9 | **Deferred to Phase 15** (disabled for pilot) | Owner + accountant + legal counsel |
| Projects / BOQ | F15.2; §6 Q10 | **Deferred to Phase 15** | Owner (explicit pull-forward) |
| Consignment | F15.3; §6 Q11 | **Deferred to Phase 15** | Owner (explicit pull-forward) |
| Foreign currency & landed cost | Phase 14; §6 Q8 | **Deferred to Phase 14** | Owner (explicit pull-forward if regular FX purchases are confirmed) |
| Withholding / stamp duty / e-invoice | Phase 13; §6 Q5 | **Deferred to Phase 13** (VAT basics F3.9/F8.1 are in pilot scope) | Owner + accountant + ETA requirements |
| Fixed assets + straight-line depreciation | F11.5 | **Deferred — build only if owner confirms need** | Owner |
| Full offline POS & multi-branch consolidation | F16.6; §6 Q16 | **Deferred to Phase 16** | Owner |
| HR & payroll | F16.3 | **Deferred to Phase 16** | Owner |
| AI-assisted supplier-invoice import | F16.4 | **Deferred to Phase 16** | Owner |
| Advanced inventory (batch/expiry, serial/IMEI, loyalty, bundles/kits) | F16.5 | **Deferred to Phase 16** | Owner |
| SaaS & platform extensions (subscriptions, platform admin, REST API) | F16.7; §1 | **Deferred to Phase 16** (schema is tenant-ready from day one; no SaaS-admin features before Phase 16) | Owner |
| Google Drive automatic backup | F12.12 | **Gated — disabled** until Google's express prior written consent and required OAuth/security verification are documented | Google (written consent) + owner + security review |
| Substitute/complementary POS suggestions | F16.1 (data F3.11 in Phase 3) | **Deferred to Phase 16** (relations data is built in Phase 3; suggestions surface only in Phase 16) | Owner |

## 5. Decisions that still need a specialist — explicit flag list

The following must not be treated as decided by this document.
Each names the specialist and the phase it blocks.

| # | Item | Specialist | Blocks |
|---|---|---|---|
| S-01 | VAT registration status, applicable tax classes, and rates | Accountant (verify against current official Egyptian rules) | Tax activation (Phases 3/8 engine work can proceed; charging tax cannot) |
| S-02 | Tax-inclusive vs exclusive display and per-transaction mode | Accountant | Phase 8 pricing |
| S-03 | Chart of accounts template approval | Accountant | Phase 4 |
| S-04 | Posting matrix review (all Dr/Cr rules) | Accountant | Alpha Pilot gate; Phase 11/12 sign-off |
| S-05 | Deposit forfeiture/fee policy | Owner + accountant + legal counsel | Phase 8 deposit cancellation |
| S-06 | Shortage charging to an employee (evidentiary standard, approval chain, labour-law consistency) | Legal counsel (+ owner) | Use of the employee-receivable route (Phase 9) |
| S-07 | Installment fees/interest policy, if installments are ever enabled | Owner + accountant + legal counsel | Phase 15.1 |
| S-08 | PDPL compliance (Law 151/2020): data inventory, privacy notice, consent, retention, export/anonymisation | Legal counsel | Phase 12 (F12.10); Alpha Pilot data-privacy review |
| S-09 | E-invoice / e-receipt integration and withholding/stamp-duty rules | Tax specialist / accountant (ETA requirements) | Phase 13 |
| S-10 | Google Drive backup (automated app-data backup to Drive) | Google (written consent) + security review | F12.12 — feature stays disabled until consent is documented |
| S-11 | Naming the independent accountant reviewer | Owner | Accountant-review gates (Phases 4, 11, 12, Alpha Pilot) |

## 6. Conflicts / questions

1. **Baseline §6 vs Roadmap §0.2 on unfinished-work markers.**
   Baseline §6 says an `any` type may carry an explanatory note
   "only if it is not part of a delivered feature", while Roadmap
   §0.2 forbids unfinished-work markers in delivered code. These
   are compatible if read strictly (markers are allowed only in
   non-delivered scaffolding, never in a delivered feature), but the
   distinction is easy to misread. Recorded here: **no unfinished-
   work markers in any delivered feature, without exception.**
   The stricter roadmap rule governs.
2. **Roadmap F1.1 (Redis in Docker Compose) vs Baseline §2 (Redis
   optional).** Compatible if Redis is present for development
   parity while core correctness never depends on it. Recorded
   here so Phase 1 writes the distinction into the setup notes.
3. **No other conflicts were found** between Section 2, Section 6,
   the Technical Baseline, and `00_AI_AGENT_RULES.md`. The Section 6
   defaults that touch tax or law are marked for specialist review
   rather than silently adopted as advice.
4. **Open question for the owner:** the pilot branch, pilot users,
   and pilot devices/printers are unnamed (§3, item 6.1-17). Naming
   them is not required to start Phase 1, but it is required before
   Phase 2 role/permission work is finalised and before the Alpha
   Pilot gate.

---

## Phase 0 gate addendum (1 Dec 2026 — owner: Hady Abdelmonem)

Phase 0 is **APPROVED**. The gate decisions (full record: `PROJECT_STATUS.md` §8,
G1–G17) resolve the following items in this document:

- **Q5/Q6 (VAT):** disabled/exempt by default for the pilot; the configurable VAT
  engine is still built in Phase 3. Activation needs accountant confirmation.
- **Q8 (FX):** No — EGP only. **Q10 (projects/BOQ):** deferred to Phase 15.
  **Q11 (consignment):** No — deferred to Phase 15.
- **Q13 (printer):** 80mm thermal + A4, browser print. **Q16 (internet):** VDSL +
  mobile hotspot fallback. **Q18 (scale barcodes):** No — disabled for the pilot.
- **Q22 (delivery):** simple printed delivery/dispatch slip enabled; full F8.14
  deferred to Phase 16. **Q21/Q23:** cable-roll cutting and basic warranty
  confirmed in pilot scope.
- **Q14 (accountant):** TBD — owner will name the reviewer before Phase 4 starts
  and before the Alpha Pilot gate.
- **Q9/Q12/Q19 legal/accounting items:** unchanged — still need specialist review
  before the relevant feature is used; nothing in the gate approval decides them.
- Pilot branch, pilot users, and pilot devices remain unnamed (see §3, item 6.1-17);
  naming is required before Phase 2 role/permission work is finalised and before
  the Alpha Pilot gate.
