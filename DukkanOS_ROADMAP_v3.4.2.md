# DukkanOS — Roadmap v3.4.2 (Unified & Consolidated — pre-implementation hardening update)

> **Version note:** v3.4.2 is additive to v3.4.1. It preserves the phase order and original scope while adding explicit acceptance-test traceability, approved Phase 0 defaults, concurrency/idempotency policy, historical unit snapshots, search implementation guardrails, printer decision, Alpha Pilot gate mapping, and unique conditional feature IDs. This file is the single roadmap source of truth; older versions are archive/reference only and must not be used as parallel implementation instructions.

> Read this file together with `00_AI_AGENT_RULES.md`. Where this file and older spec documents conflict, **this file wins** for ordering, fixed decisions, scope, and completeness rules. Module documents (`04`–`15`) provide supporting detail.

---

## 0. COMPLETENESS CONTRACT (non-negotiable — read before every session)

The most common failure of AI coding agents is **doing the easy 60% of a feature, declaring it done, and moving on**. This contract exists to make that impossible. Every rule below is mandatory.

### 0.1 Definition of a "complete feature"
A feature is complete only when ALL of these exist and have been verified:
1. **Database:** migration with proper types, foreign keys, unique/check constraints, indexes; safe rollback; seeders where needed.
2. **Domain logic:** in tested Actions/Services (never in controllers or Vue components).
3. **Validation:** Form Requests covering every field, type, range, and cross-field rule.
4. **Authorization:** policy + permission check on every endpoint and action; tenant and branch/warehouse scope enforced.
5. **API/Inertia layer:** thin controllers, Resources for output, correct status codes, stable error codes.
6. **UI — full set of screens:** list (search, filter, sort, pagination), create, edit, detail, archive/restore, plus every special action the feature defines. Each screen has loading, empty, error, validation-error, and permission-denied states.
7. **Localization:** all strings in AR and EN; RTL layout verified; numbers/dates/currency formatted by locale.
8. **Audit:** sensitive changes recorded in the audit log (who, what, when, before/after).
9. **Tests:** unit + feature + edge-case + permission + tenant-isolation tests, **and** financial/stock reconciliation tests wherever money or stock is touched.
10. **Docs:** user-facing behavior and technical notes updated; `FEATURE_LEDGER.md` and `PROJECT_STATUS.md` updated with evidence. Feature IDs are globally unique: each distinct feature has one unique F-ID; reused/legacy IDs are never ambiguous and old references are reconciled during roadmap updates.

### 0.2 Forbidden shortcuts (any of these means the work is NOT done)
- `TODO`, `FIXME`, `// implement later`, `// similar to above`, `...` placeholders, or empty method bodies in delivered code.
- Stub endpoints, mock/hard-coded data, fake responses, UI buttons that do nothing, disabled features presented as working.
- Create-only CRUD (missing edit/archive/detail/list filters), or happy-path-only implementations.
- Skipped, commented-out, or weakened tests; tests that assert nothing; changing a test to make it pass without fixing the cause.
- Silently reducing scope, merging two features into a thinner one, or deferring a listed requirement without writing it down and getting approval.
- Retrying a transaction partially, with a new idempotency key, or after external side effects in a way that can double-post money/stock.
- Floating-point money, client-trusted totals, hard-deleting posted documents, bypassing the posting service.
- Claiming "done", "verified", or "all tests pass" without having actually run the commands in this session and pasted the real result summary.
- Starting the next feature while the current one has failing tests or unverified acceptance items.

### 0.3 Focus rule — one feature at a time, finished completely
- Work on exactly one **feature ID** (e.g. `F7.4`) at a time until it meets 0.1. No parallel half-finished features.
- If a phase is too big for one session, split **at feature boundaries** (never by thinning features). Finish and verify each feature before the next.
- If you run low on context/time: **stop at a clean boundary**, update `FEATURE_LEDGER.md` and `PROJECT_STATUS.md` with exactly what remains, and tell the user. Never compress or skip work to "fit".
- If something is impossible, blocked, or ambiguous: stop, state precisely what and why, propose options, wait. Do not improvise a reduced version.

### 0.4 Evidence rule
For every feature marked Done, `FEATURE_LEDGER.md` must list: files changed, migrations, test names, the exact commands run and their real outcome, and any known limitations. "Done" without evidence is treated as "Not done".

### 0.5 Adversarial self-review (mandatory per feature)
Before marking a feature done, write down **at least 10 ways it could fail or be abused in a real shop** (wrong unit, double click, retry, two cashiers at once, power loss mid-save, user without permission, other tenant's ID, backdated entry, huge quantity, zero/negative values, Arabic/English input mix, etc.) and show a test or a documented reason for each.

### 0.6 Context-loss rule
You may lose conversation context between sessions. **Source of truth = repository files**: this roadmap, `PROJECT_STATUS.md`, `FEATURE_LEDGER.md`, `docs/adr/*`. At the start of every session: re-read those, inspect the repo state, and report where things stand **before** writing code.

### 0.7 Decision rule
Do not silently change anything in Section 2 (Fixed decisions). If a change is needed, write an ADR, explain consequences, and wait for approval. For small unspecified details, choose the recommended default, document it in an ADR, and continue.

---

## 1. Product goal & strategy

An integrated accounting + POS + inventory web application for small/medium shops in Egypt (pilot: an electrical-supplies shop; must also fit grocery and general retail). It covers purchasing, stock in/out with full item-movement tracking, sales and POS, customers/suppliers, cash, cheques, collections, expenses, double-entry accounting, taxes, and reporting.

**Strategy: single shop first, SaaS-ready later.**
- Build and validate for ONE business with real daily use.
- Schema is tenant-ready (`business_id` on all tenant-owned tables, global scope and policies from day one) but **no subscription/SaaS-admin features** until Phase 16.
- Never hard-code the electrical-supplies activity; use activity presets.

---

## 2. Fixed decisions (do not re-decide; propose changes via ADR)

| Topic | Decision |
|---|---|
| Backend | Latest stable Laravel + compatible PHP (verify at scaffold), MySQL 8+ |
| Frontend | Vue 3 + TypeScript + Composition API + Vite via **Inertia.js**. Business logic stays in backend Actions/Services so a REST API can be added later |
| Hosting model | Centrally cloud-hosted web app over HTTPS; authoritative DB and private files live on server infrastructure; browser is a thin client only (never authoritative storage) |
| Auth | Laravel session auth, rate-limited login, password reset, optional TOTP 2FA (enforced for Owner role by default) |
| PKs | `bigint unsigned` internally; documents also get a human-readable document number |
| Money | `DECIMAL(18,4)` storage; 2-decimal display; **no floats**; decimal library (`brick/math` or `bcmath`) |
| Quantity | `DECIMAL(18,3)` in base unit |
| Exchange rates | `DECIMAL(18,8)` |
| Rounding | Round **per line** to 2 decimals half-up; invoice total = sum of rounded lines; tax per line; documented + unit-tested |
| Invoice-level discount | For **tax-exclusive** lines: allocated **pro-rata by each line's net amount before tax**; leftover cents go to the largest line; then per-line rounding and tax. For **tax-inclusive** lines: allocated **pro-rata by each line's tax-inclusive gross total** (leftover cents to largest line), then net taxable base and VAT are extracted per line so the customer's final payable total never drifts by ±0.01. Invariant: sum of lines == invoice total exactly, and the journal balances; otherwise posting is rejected. Unit-tested with odd-cent cases |
| Scale barcodes | Weight-embedded barcodes derive `quantity` directly from the barcode. **Price-embedded barcodes** derive `line_total` directly from the barcode and calculate `quantity = round(line_total / unit_price, 3)` while locking `line_total` to the exact barcode price (absorbing any sub-cent quantity-rounding variance) so the scanned price never changes by ±0.01 |
| Unit pricing | Prices are stored per (product/variant, **unit_id**, price list). A bigger unit's price is its own number (e.g. wholesale carton price), never only `conversion factor × piece price`; the conversion may only suggest a default |
| Purchase freight | Freight/porter/handling on a purchase invoice is **allocated to line costs** (default by value, optional by quantity, per-business setting) and enters the weighted average cost. Full import landed cost (customs, multi-receipt) stays in Phase 14 |
| VAT basics | Tax rates (with effective dates), per-product tax class, inclusive/exclusive, per-line calculation, and journals are built in **F3.9 / F8.1**. Phase 13 only adds e-invoice, withholding, stamp duty, and filing reports |
| Payment methods & accounts | Payment methods (Cash, InstaPay, Vodafone Cash, Bank, Card, Cheque, etc.) and destination `cash_accounts` are distinct concepts. InstaPay/Vodafone Cash default to manual staff entry (selecting method, amount, receiving account, optional reference/receipt) without claiming provider API verification |
| Shortages | Cash-session and stock-count shortages default to business loss pending review; employee receivable only after documented investigation and authorized approval, with reason/evidence and audit (custody/advance ledger, F9.7). No automatic payroll deduction. |
| Currency | Base currency per business (EGP default). Documents carry `currency` + `exchange_rate` from Phase 4 so Phase 14 needs no redesign |
| Timestamps | Stored UTC, shown in business timezone (`Africa/Cairo` default) |
| Costing | **Moving weighted average** per business + product(+variant); cost snapshot on each sale line; no retroactive rewrite — corrections via explicit cost-adjustment entries |
| Negative stock | Business setting. Default **disallow**; when allowed, cost is flagged "provisional" and corrected at next receipt via explicit entries |
| Lifecycle | Draft → Posted → Cancelled-by-reversal. Posted documents are immutable. UI offers "Copy & cancel" to make corrections painless |
| Returns | Linked to original invoice by default; business setting allows **return without invoice** (permissioned, reason required). **Return costing:** a linked return restocks at the **original sale-line cost snapshot**; a no-invoice return restocks at the current average cost; the average is then recomputed by the normal receipt formula |
| Idempotency | Unique `idempotency_key` on all posting/payment endpoints; persist a canonical `request_hash` and operation scope. Same key + same canonical payload returns the stored outcome; same key + different payload returns HTTP 409 Conflict. Concurrent duplicates must resolve to one operation. |
| Lock ordering & retries | Phase 0 ADR defines a documented, centrally enforced resource/table/row lock ordering for each posting family; lock multiple rows of a same type in stable ascending composite-key order. Keep transactions short. On deadlock, retry the **entire transaction** a bounded number of times with jitter only where safe, preserving the same idempotency key; lock-timeout policy is separately handled and never assumes partial rollback is equivalent to full rollback. Never call remote APIs while holding DB locks. |
| Historical unit snapshots | Every document line and relevant stock movement stores `unit_id`, `unit_quantity`, `conversion_factor_snapshot`, and `base_quantity` as immutable posting-time values; store a display-name snapshot when needed for stable historical rendering. Changes to unit definitions never rewrite posted documents/movements. |
| Money/quantity API contract | Money and quantity remain decimal strings or exact decimal representations across JSON, PHP, DB, and JS; never convert authoritative values to binary floating point. Server recalculates totals and rejects client-authoritative totals. |
| Backup before risky data changes | Before destructive/irreversible production migrations, upgrades, restore operations, or mass data changes, require a verified backup/restore point, staged rehearsal, rollback plan, and explicit approval as defined by deployment runbook. |
| Business date | Store timestamps in UTC, but derive document/business-day grouping using the configured business timezone and explicit business-date rules; closing after midnight must follow the configured shift/day-close policy, not implicit UTC. |
| Posting | One DB transaction: document + lines + stock movements + balances + payment allocations + journal entry. All-or-nothing |
| Search | Arabic-normalized search (Section F3.4) is a core requirement, not a nice-to-have |
| Locale | Arabic (RTL) default, English (LTR) supported; all strings via i18n |
| Files | Private storage, signed URLs, type/size allowlist, tenant-scoped |
| Tests | Pick Pest or PHPUnit in Phase 1; Vitest for frontend; Playwright for E2E |
| Deployment | Docker Compose (local); containerized prod behind HTTPS reverse proxy |

---

### Phase 0 ADRs — mandatory decisions to create before code

1. **Posting transaction and lock-order ADR:** define the resource/table/row acquisition order for each transaction family (sales, purchase, returns, transfers, cash/payment, stock count); list affected tables and row-key sort rules. Use a centralized implementation convention and concurrency tests. The order is an application-level policy derived from each flow—not an arbitrary universal list such as cash accounts always before stock, which may not apply to every operation.
2. **Idempotency ADR:** table unique key scoped by tenant + operation type + key (and actor/client scope where appropriate); canonical payload/request hash; replay same payload returns stored response/result; payload mismatch returns `409`; concurrency-safe uniqueness; clear retention policy; no sensitive payload stored in raw form.
3. **Unit-history snapshot ADR:** line/movement fields for entered unit, entered quantity, conversion factor snapshot, base quantity, display-name snapshot if required; precision and rules for fractional rounding; posted records immutable.
4. **Search ADR:** MySQL 8 tested hybrid exact/prefix/fulltext-or-token-table strategy for Arabic/Latin, short numerics/decimals, aliases, barcode; production compatibility and benchmark results. `ngram_token_size` is an environment constraint, not a required server modification.
5. **Printing ADR:** Browser HTML/CSS print is the pilot default for A4 and 80 mm with print preview and Arabic font/RTL validation; no silent printing promised. ESC/POS bridge (QZ Tray or another vetted option) is only introduced if a documented requirement justifies local installation, security, signing/trust, and device support.
6. **Opening balances/import ADR:** source, mapping, validation, rounding, cutoff date, reconciliation, duplicate prevention, and approved go-live opening snapshot.
7. **Backups/restore ADR:** target RPO/RTO, provider, tenant encryption/key management, retention, monitoring, restore drills, rollback, and owner approval. Hourly restore-point requirement in Phase 12 and Alpha Pilot gate remains mandatory.
8. **Conditional feature scope ADR:** decisions for Section 6 Q21–23 and phase pull-forward; maintain feature-ID uniqueness and update cross references.

## 3. Phase map

| # | Phase | Key outcome |
|---|---|---|
| 0 | Discovery & decisions | Approved baseline, ERD, ADRs |
| 1 | Repo, CI, app shell, cloud architecture | Reproducible setup, green CI, multi-device cloud model |
| 2 | Identity, business, branches, permissions, files | Secure access control, account permissions, 2FA, attachments |
| 3 | Catalog, units, pricing, VAT basics, Arabic search | Products, conversions, unit prices, scale barcodes, search |
| 4 | Accounting core | COA, journals, posting seam, payment posting matrix *(built before payments so every payment posts journals from day one)* |
| 5 | Parties, cash accounts, payments & ledger engine | Customers/suppliers, account routing, append-only account ledgers, transfers, bidirectional drill-down |
| 6 | Warehouses, inventory, reservations | Ledger-based stock + costing + item card drill-down |
| 7 | Purchasing, RMA, supplier pricing | Supplier flow incl. freight allocation & defective returns |
| 8 | Sales, POS, orders & deposits, returns | Full sales flow, split-account checkout, price protection |
| 9 | Cash, expenses, cheques, collections, day close, custody | Per-account cashbox/wallet ledgers, handover & reconciliation — **ALPHA PILOT GATE** |
| 10 | Reports, dashboard, alerts, anti-fraud, owner digest | Visibility, account dashboards, exception controls |
| 11 | Financial statements & period close | GL, TB, P&L, balance sheet, account-to-GL reconciliation |
| 12 | UX hardening, printing, security, PDPL, hourly backups | Ready for full V1 commercial use |
| 13 | Withholding/stamp taxes & e-invoice | Tax compliance (VAT basics already in F3.9/F8.1) |
| 14 | Foreign currency & landed cost | Import/USD pricing |
| 15 | Installments, projects/BOQ, consignment | Commercial extensions |
| 16 | Advanced modules & SaaS | After pilot validation |

Phases 13–15 (and conditional features in Section 6) can be pulled earlier if the owner confirms the need. If a module is confirmed as needed, it must be built **completely** per its spec; if not confirmed, it stays in the backlog.

---

## Phase 0 — Discovery & decisions
**Goal:** lock the baseline before any code.

Deliverables:
- Repository audit (or recommended setup if empty).
- Refined MVP user stories per persona and an edge-case list per module.
- Confirmation of Section 2 (or ADRs proposing changes).
- ERD in Mermaid, labelled by phase.
- ADRs: stack, tenancy, IDs, money/quantity/rounding (incl. tax-inclusive discount & scale barcode rules), costing, lifecycle, posting, auth, search approach, file storage, cloud hosting.
- Answers/defaults for Section 6 questions (including conditional features).
- Risk register; `FEATURE_LEDGER.md` seeded with every feature ID from this roadmap (status: Not started).

Gate: user approves scope and ADRs, Section 6 default decisions, unique F-ID audit, and Phase 0 acceptance cases. **No application code in this phase.**

---

## Phase 1 — Repository, CI, app shell, cloud hosting model
Features:
- **F1.1 Scaffold:** Laravel + Vue/Inertia + TS; Docker Compose (app, MySQL, Redis, mail catcher); `.env.example`.
- **F1.2 Quality tooling:** Pint, ESLint, Prettier, Larastan, test runners, pre-commit hooks.
- **F1.3 CI:** GitHub Actions — backend tests, lint, static analysis, frontend tests, type-check, build, migrate fresh on test DB.
- **F1.4 App shell:** layout with RTL/LTR switch, i18n, error pages (403/404/419/500), health endpoint, toast/confirm components.
- **F1.5 Shared primitives:** `Money` and `Quantity` value objects (with exhaustive rounding tests), document-number service (concurrency-safe), audit-log helper, base `Action` conventions, base test helpers (tenant factory, actor factory).
- **F1.6 Arabic text utilities:** `ArabicNormalizer` (used later by search) with its own unit-test suite (see Appendix B).
- **F1.7 Cloud-hosted application and multi-device access:**
  - Production is a centrally hosted web application over HTTPS; authoritative database and private uploaded files live on server infrastructure, not in a database installed on the cashier's laptop or phone.
  - An authorized owner/employee can sign in from another supported device and see the same current business data, subject to their role, branch, account, and tenant permissions.
  - The browser is a client only. Local storage, IndexedDB, service-worker cache, or offline cart protection must never become the authoritative financial or inventory database. Do not store long-lived secrets, full OAuth refresh tokens, or authoritative ledger balances in the browser.
  - Mandatory device-switching test: create a product, invoice, payment, and cash-account movement on Device A; sign in from Device B and verify the same posted records and balances appear without manual file transfer.
  - Network loss must not result in silently duplicated or falsely posted financial operations. Use server-issued IDs, idempotency keys, clear pending/failed states, and safe retry rules.
  - Document production hosting, database, private file storage, backups, monitoring, TLS, deployment/rollback, and disaster recovery. Local development Docker is not the production data source.

Gate: fresh clone → running app with one documented command; CI green; multi-device cloud model verified.

---

## Phase 2 — Identity, business, branches, permissions, files
Features:
- **F2.1 Authentication:** login/logout, password reset, profile, session management (list/revoke sessions), login throttling, security-event log.
- **F2.2 Two-factor auth (TOTP):** enable/disable, recovery codes, enforced for Owner by default (setting).
- **F2.3 Business & settings:** `businesses`, `business_settings` (currency, timezone, fiscal year, negative-stock policy, return policy, rounding, numbering, approval thresholds, shortage policy), `branches`, `branch_settings`, `document_sequences`.
- **F2.4 Membership & roles:** `business_members`, `roles`, `permissions`, `member_roles`; templates Owner, Manager, Cashier, Accountant, Warehouse; custom roles; branch/warehouse scopes; invite flow.
- **F2.5 Tenant context:** middleware + global scope + policies; never trust `business_id` from requests.
- **F2.6 Audit log:** viewer with filters (user, entity, action, date), before/after diff, immutable.
- **F2.7 Attachments service:** polymorphic `attachments` (images/PDF), size/type allowlist, private storage, signed download URLs, tenant-scoped, audit on upload/delete (soft-delete only).
- **F2.8 First-run wizard:** business, activity preset, currency, timezone, fiscal year, first branch, first warehouse placeholder, first cashbox.
- **F2.9 Cash-account and payment-method permissions:**
  - Define permissions independently for: view account balances, view account ledger, create receipt/payment, transfer between accounts, approve transfers, reverse payment, edit payment-method settings, reconcile account, export statements, and manage backup settings.
  - Support permission scoping by tenant/business, branch, and individual `cash_account` (a cashier may only see/use assigned accounts; manager views branch accounts; owner/accountant per explicit permission).
  - Prevent unauthorized users from discovering account balances or transaction details through direct URLs, API/Inertia props, search, exports, or report totals.
  - Add approval rules configurable by action and threshold (e.g., large cash payout, transfer, payment reversal, adjustment) with maker-checker support (approver cannot approve own action when policy requires). Require reason, approver, timestamp, and audit trail.

Tests: cross-tenant read/write denial on every resource, IDOR, permission escalation, account-balance leakage, maker-checker rules, rate limits, 2FA flows, attachment access denial across tenants.
Gate: tenant + role + account-permission + 2FA tests pass.

---

## Phase 3 — Catalog, units, pricing, VAT basics, Arabic search
Features:
- **F3.1 Core catalog:** categories (hierarchical), brands, products, variants, flexible attributes (text/number/boolean/select/date), barcodes (product/variant/unit-level), product images, product types (stock/service/variant), active/archived status, minimum stock, reorder quantity, default supplier.
- **F3.2 Units & conversions:** units, per-product base unit, selling/purchasing units (carton=24 pcs, roll=100 m…), per-unit precision, fractional quantities; conversion tested for fractions and round-trips with zero precision loss. Every posted purchase/sale/return/transfer/adjustment line and stock movement preserves `unit_id`, entered `unit_quantity`, `conversion_factor_snapshot`, and immutable `base_quantity`; where useful, preserve unit display name. Historical documents/movements never recalculate from a subsequently edited conversion factor.
- **F3.3 Pricing control:**
  - Price lists (retail, wholesale, customer-specific), quantity breaks (basic). **Prices are keyed by `(product/variant, unit_id, price_list_id)`** (Section 2): each selling unit has its own price per list; conversion factor only suggests a default.
  - **Price history** table: every price/cost change with who/when/old/new/reason; viewable per product.
  - **Minimum selling price (price floor)** per product (optional) and **target margin %** (optional).
  - **Bulk price update:** by percentage or fixed amount, filter by category/brand/supplier/product set, rounding rule (e.g. to nearest 0.5), **preview with before/after**, confirm, apply atomically, full audit, undo-by-reversal (new bulk update restoring old values).
- **F3.4 Arabic smart search (core requirement):**
  - Normalization applied identically at index time and query time (search column only; display text is unchanged): remove tashkeel and tatweel; unify alef forms (أ إ آ ٱ → ا); ى → ي; ة → ه; optionally ؤ/ئ handling; convert Arabic-Indic digits ↔ Western digits; lowercase Latin; trim/collapse spaces.
  - Multi-word queries are order-independent AND matching; each token matches by prefix or substring.
  - Searchable fields: name, aliases, SKU, barcode, supplier product codes, brand, category, attribute values.
  - **Aliases** (`product_aliases`): e.g. "وصلة" / "فيشة" / "بريزة" mapped to the same product; manageable in UI and import.
  - Ranking: exact barcode > exact SKU > alias/name prefix > name contains > other fields.
  - Storage via normalized `search_text`, plus a hybrid query plan: exact barcode/SKU/code lookup first; indexed prefix lookup (`LIKE 'normalized_query%'`) for short tokens/numbers; FULLTEXT/NGram or a normalized token table for broader Arabic/Latin text search; fallback paths for short numeric/decimal tokens (e.g., `2.5`, `32`) that FULLTEXT/NGram may not reliably tokenize. Do not depend on server-only `ngram_token_size` changes as the sole solution; document the production host's capabilities and choose/benchmark the implementation in an ADR. Preserve the original/display name; normalize only indexed/search inputs. Rank exact barcode > exact SKU > exact alias > prefix > text relevance, with stable tie-breakers.
  - POS-grade performance: p95 < 200 ms on 50,000 products with realistic data; barcode scan lookup < 50 ms.
  - Test suite uses Appendix B cases.
- **F3.5 Supplier product codes:** per-supplier code/name for a product (for matching supplier invoices).
- **F3.6 Duplicate detection & merge:** detect by normalized name/barcode/SKU; merge workflow archives the duplicate, creates alias redirect, moves any remaining stock through explicit adjustment movements, **never rewrites posted history**; confirmation + audit.
- **F3.7 Import/export:** CSV/Excel import with preview, row-level error report, duplicate decisions (skip/update/create), chunked transaction strategy, no silent partial import; filtered exports with permission checks; downloadable import template (Arabic headers).
- **F3.8 Barcode labels:** label templates (sizes configurable), batch print from selection or from a purchase receipt, Code128/EAN13, Arabic text support.
- **F3.9 VAT basics:** tax rates with effective dates, tax classes (standard/exempt/zero-rated), per-product tax class, business default, inclusive/exclusive setting, tax calculation function used by sales and purchases (per line, per Section 2 rounding). Config-driven; **rates must be verified against current official Egyptian rules and reviewed by an accountant**; no hard-coded rates.
- **F3.10 Scale (embedded weight/price) barcodes:** business settings for prefix list, item-code length/position, value field (weight or price), decimals, check-digit validation; map item code to product; parser is a pure tested function used by POS (F8.2). Weight barcode sets quantity in kg/g; price barcode locks `line_total` to exact barcode price and computes rounded quantity (Section 2); invalid/unknown codes return clear errors.
- **F3.11 Product substitute and complementary relationships (data foundation):**
  - Product relationship types: substitute/alternative, complement/commonly bought together, accessory, compatible product, upgrade option.
  - Allow one product to have multiple related products; directional or reciprocal with explicit rules; optional notes and rank/order.
  - Admin UI to search/select products, add/remove relation, bulk manage, plus import/export; prevent self-links and duplicate links; enforce tenant scope. (POS suggestions run in F16.1 unless pulled earlier.)
- **F3.12 Cable-roll tracking foundation (required for this electrical-shop pilot):** cable inventory is tracked in meters as base quantity, with purchase units such as rolls/coils and sell units such as meter or full roll. Create identifiable roll/coil records with roll ID/barcode, product, warehouse/location, original length, remaining length, supplier/receipt, cost basis, status (`available`, `opened`, `depleted`, `damaged`, `quarantined`), and immutable roll/cost history. This foundation supports the full partial-cut workflow in F6.12.
- **F3.13 Promotion rules data foundation (conditional; otherwise Phase 16):** date/time validity, active/inactive, branch/product/category/brand/customer-group scope, minimum quantity/amount, priority, stacking vs exclusive policy (never silently stack), fixed/percentage discount, price override, buy-X-get-Y, bundle offer, tiered quantity pricing, preview/test cart, promotion snapshots, and margin/cost-floor protection. Do not expose an unfinished promotion engine as active. Basic line/invoice discounts and quantity-break pricing already specified elsewhere remain available without this advanced rule engine.

Tests: SKU/barcode uniqueness, unit-keyed pricing, conversion accuracy and historical unit snapshots, scale-barcode weight/price rounding, price-history completeness, bulk-update preview equals applied result, search normalization/ranking and short numeric tokens, duplicate merge safety, import error handling, tenant boundaries, cable-roll identity and remaining-length correctness, concurrent-safe roll selection.
Gate: all features complete per 0.1; search benchmark met.

---

## Phase 4 — Accounting core
*(Built BEFORE parties, payments, and inventory so every financial and stock transaction posts balanced journals from day one with zero rework.)*
Features:
- **F4.1 Chart of accounts:** Egyptian-friendly default template; account types, parent/child, normal balance, system vs custom, active flag; system control accounts: Cash/Bank, Receivables, Payables, Inventory, Sales, Sales Returns, Discounts, COGS, Expenses, VAT input/output, Customer Advances (deposits), Supplier Advances, Cheques Under Collection, Cheques Payable, FX gain/loss, Owner Capital/Drawings, Opening Balance Equity, Inventory Adjustment, Landed Cost Clearing, Employee Receivables (shortages/advances), Custody Accounts.
- **F4.2 Account mapping:** per-business mapping of system roles and cash-account types to GL accounts, editable with validation (no hardcoded account IDs).
- **F4.3 Periods:** accounting periods (open/closed), fiscal year setup.
- **F4.4 Journal engine:** `journal_entries` / `journal_entry_lines` with source reference (`source_type` + `source_id`), currency + exchange rate + base amounts, branch dimension, party reference; `PostingService` validating balanced debits/credits, period open, accounts active/usable, **idempotent per source**.
- **F4.5 Manual journals & reversal:** permissioned manual entry, linked reversal entries, audit.
- **F4.6 Opening balances wizard:** stock, cash, bank, wallets, customers, suppliers, other balances → one balanced opening entry, re-runnable only via reversal.
- **F4.7 Journal viewer:** filters, drill-down to source document.
- **F4.8 Payment & movement posting matrix:** documented, configurable-but-validated posting matrix (reviewed by accountant) defining exact Dr/Cr GL rules for every movement/payment type: cash, bank, InstaPay, Vodafone Cash, card clearing, cheque lifecycle, customer receipt, supplier payment, expense, refund, internal transfer (strictly P&L neutral), customer/supplier advance, and employee custody/settlement.

Tests: unbalanced rejection, closed-period rejection, duplicate-source rejection, reversal correctness, rounding in multi-line entries, transfer P&L neutrality.
Gate: any module can post a balanced, source-traceable entry via `PostingService`.

---

## Phase 5 — Parties, cash accounts, payments & ledger engine
*(Sales, purchases, and expenses build directly on this engine and post journals via Phase 4.)*
Features:
- **F5.1 Customers:** groups, contact persons, multiple addresses, normalized Egyptian phone numbers (01x / +20), tax ID, credit limit, **payment terms (days)**, default price list, status (active/blocked), notes, opening balance, tags.
- **F5.2 Suppliers:** contact persons, payment terms, tax ID, opening balance, notes, linked supplier product codes.
- **F5.3 Walk-in customer:** system customer with restricted behavior (no credit).
- **F5.4 Cash accounts master data (`cash_accounts`):**
  - Separate accounts for main physical cashbox, branch cashboxes, bank accounts, InstaPay receiving accounts, Vodafone Cash wallets, other e-wallets, card clearing, and employee custody.
  - Fields: stable ID, AR/EN display name, account type, branch/business scope, currency, opening-balance document, opening date, active/frozen/archived state, optional masked account identifier/phone suffix (never request or store wallet PINs, bank passwords, card CVV, or full card numbers), assigned users, allowed payment methods, reconciliation policy, and overdraft/negative-balance policy (disallow by default).
  - Accounts with posted history cannot be deleted or have their type/branch mutated retroactively (create replacement account and transfer balance instead).
- **F5.5 Payment methods setup & routing:**
  - Configurable methods: Cash, InstaPay, Vodafone Cash, other e-wallets, Bank Transfer, Card, Cheque, Customer Credit/Advance, and custom owner-defined methods.
  - Each method defines: AR/EN name, icon/color optional, active state, allowed transaction types (customer receipt, supplier payment, sale, purchase, expense, refund), default destination account (optional), allowed destination accounts, branch restrictions, required reference/attachment flags, and split eligibility.
  - **Manual-entry semantics (Appendix D):** recording InstaPay or Vodafone Cash is manual staff entry (selecting method, amount, destination account, optional reference/screenshot). The system records the entry and ledger movement; it never fabricates a provider API check or "Provider verified" status.
- **F5.6 Unified payments & multi-document allocation engine:**
  - Single reusable payment/receipt workflow and form used across sales, customer collections, supplier payments, expenses, returns/refunds, and account transfers.
  - Supports: split payments across multiple methods and destination accounts in one document (sum of splits == payment total via decimal math before posting); partial payments across multiple dates on one invoice; one receipt allocated across multiple invoices; explicit **unapplied customer/supplier credit** on overpayment (never silently inflating invoice revenue); payment reversal preserving history; strict `idempotency_key`; duplicate-reference warning/configurable hard block.
  - Separate display of: invoice total, paid/allocated amount, outstanding amount, unapplied customer/supplier credit, reversed/refunded amount, and pending amount.
  - Accrual separation: credit sales and unpaid expenses create zero cash-account movements until money actually moves; refunds reference original payment allocation where known and record the actual paying source account (or customer credit without fake cash outflow).
- **F5.7 Canonical append-only cash-account movement ledger:**
  - Single canonical `cash_account_movements` table for every posted inflow/outflow; account balance = opening balance + posted inflows − posted outflows (deterministic running balance ordered by posting sequence/ID).
  - Stores: movement ID/number, account ID, business & branch, direction (in/out), signed amount, currency, transaction date/time (kept separate from source document date), recorded date/time, movement type (opening balance, sale receipt, customer collection, customer advance, supplier payment, purchase payment, supplier advance, expense payout, other income, owner drawing, capital injection, customer refund, supplier refund, cash deposit, cash withdrawal, internal transfer in/out, cheque collection/return, card settlement, wallet settlement, bank fee, employee custody issue/settlement/return, approved adjustment), source document type/ID/number, related invoice/order/receipt/expense/cheque/transfer number, counterparty, method, external reference, created-by, approved-by, posting status (draft/pending/posted/voided/reversed), reversal reference, notes, attachments.
  - Posts directly to GL via Phase 4 `PostingService` in the same DB transaction.
- **F5.8 Internal transfers between cash accounts:**
  - Workflow: create → submit/approve (if threshold) → dispatch/post → optional receipt confirmation → complete; supports same-branch, inter-branch, cashbox-to-bank deposit, bank withdrawal, cashbox-to-wallet, wallet-to-bank, and safe-drop.
  - Generates paired outflow and inflow movements atomically (plus optional `in_transit` clearing leg when transfers take time) with zero revenue/expense impact; transfer fees are recorded as separate expense movements; reversal reverses both legs.
- **F5.9 Statements, aging & account reconciliation:**
  - Customer/supplier statements (date range, running balance, PDF), aging buckets (current, 1–30, 31–60, 61–90, 90+), per-document outstanding view.
  - Cash/bank/wallet account statement page and reconciliation tool: opening balance, inflows, outflows, expected vs counted/statement closing, variance, manual matching of statement lines by reference/amount/date/party (never auto-confirming solely because amounts match), and approved auditable adjustment documents.
- **F5.10 Bidirectional Linked Records / drill-down system:**
  - Reusable `Related Records` panel/graph across all documents: bidirectional navigation between account → movement → payment/receipt → invoice(s) → customer/supplier statement → stock movements → returns → journal entries → cheques → attachments → audit events.
  - Permission-checked on every target record (no data leakage via URL or Inertia/API props if a user lacks permission on a linked invoice/party); missing/archived/cancelled records display explicit status without broken links.

Tests: split payments across cash/InstaPay/Vodafone Cash, partial/over-payment, unapplied credit allocation, multi-invoice receipt, accrual vs cash separation, payment reversal, paired transfer neutrality, statement running balance vs sum of movements, bidirectional drill-down permissions, GL reconciliation.
Gate: party statements reconcile with allocations; cash-account ledgers reconcile with movement sums and GL control accounts.

---

## Phase 6 — Warehouses, inventory, reservations
Features:
- **F6.1 Warehouses:** per branch; **types**: sellable, quarantine/defective, damaged, in-transit, (consignment added in Phase 15); user-warehouse access scopes.
- **F6.2 Stock ledger & balances:** append-only `stock_movements` (source-linked, reversal reference), `stock_balances` projection, unique balance key, indexes.
- **F6.3 Opening stock** with cost, posting opening entry via Phase 4.
- **F6.4 Adjustments:** reason codes, permission, optional approval; posts journal (gain/loss). Shortage handling follows the business setting (business loss or employee receivable, F9.7).
- **F6.5 Transfers:** simple paired movements and optional in-transit flow (create → approve → dispatch → receive); never transfer-in without transfer-out.
- **F6.6 Stock counts:** snapshot → count → variance review → approve → adjustment; duplicate-apply prevention; partial counts by category/location.
- **F6.7 Costing service:** moving weighted average; deterministic; handles returns, late receipts, negative-stock provisional cost correction; **inventory valuation**.
- **F6.8 Stock reservations:** `stock_reservations` for orders/deposits (Phase 8); available = on-hand − reserved; expiry and release; concurrency-safe.
- **F6.9 Concurrency protection:** row locks / atomic conditional updates; tested with parallel requests. All stock balance locks are acquired in stable ascending composite-key order (business/warehouse/product/variant as applicable); the global transaction lock-order ADR governs interactions with cash accounts, stock balances, document sequences, and other posting resources. Retry whole deadlock-victim transactions safely with the same idempotency key and bounded attempts; do not retry non-idempotent external side effects inside the transaction.
- **F6.10 Reconciliation tool:** ledger-derived vs balance table vs inventory GL; drift report; fix only through explicit movements.
- **F6.11 Reports & Item Card (`كارت الصنف`) drill-down:** stock on hand (by warehouse/product), detailed item card showing movement ID, source document number, date/time, warehouse/location, movement type, qty in/out, resulting balance, unit cost/valuation, linked source document and reverse-linked journal, user, notes, filters, and export; low/out-of-stock, valuation, count variances, transfer status.
- **F6.12 Cable roll/partial-cut inventory (required for this electrical-shop pilot):**
  - Track individual rolls/coils with roll ID/barcode, warehouse/bin, received date, supplier receipt, original length, remaining length in meters, cost-per-meter, status, and cut history.
  - POS allows selecting an existing or policy-based roll, validates requested length ≤ remaining length, deducts cut length cleanly (e.g., 100m → sell 15m → 85m remaining), keeps partial remnants sellable as exact remaining length, retains roll identity across warehouse transfers, handles scrap/damage/returns with explicit waste/cost entries, and uses row-locking against concurrent over-cuts.

Tests: movement direction for every flow, concurrent decrement of last unit, count idempotency, valuation vs inventory account, reservation vs availability, negative-stock policy both modes, item-card drill-down reconciliation.
Gate: ledger-derived balance == balance table; inventory valuation == inventory GL account.

---

## Phase 7 — Purchasing, RMA, supplier pricing
Features:
- **F7.1 Purchase invoices:** draft → posted; supplier, lines (unit, qty, cost, discount, tax), **freight/porter/handling and discount allocation to line costs** (by value by default, by quantity optional, per Section 2) so item margins are accurate from day one, attachments (supplier invoice photo/PDF), idempotent posting.
- **F7.2 Purchase orders (basic):** create → approve → partially/fully received → closed; convert to invoice/receipt.
- **F7.3 Receiving:** full/partial receipts → stock movements → weighted-average cost update → snapshots; receipt can trigger barcode-label printing (F3.8).
- **F7.4 Supplier payments:** immediate/partial/credit via Phase 5 engine; supplier advances; split payments across bank/cash/wallets.
- **F7.5 Purchase returns:** linked to invoice, returnable-quantity validation, disposition, journal reversal.
- **F7.6 Last purchase price & supplier price intelligence:**
  - On every purchase line show: last purchase price from this supplier (with date), last price from any supplier, lowest price in the last 12 months, and average cost.
  - Highlight price change vs last purchase (configurable % threshold) with warning.
  - Product page tab "Supplier prices": per-supplier history table + sparkline chart, distinguishing verified supplier quotes from historic invoice prices, plus substitute/compatible item suggestions (F3.11) with staff confirmation.
  - Optional prompt after posting: "cost changed — update selling price to keep target margin?" (uses F3.3 target margin; goes through price-history).
  - Report: price comparison across suppliers for a product/category.
- **F7.7 Supplier RMA (defective / warranty returns to supplier):**
  - Lifecycle: Draft → Logged → Sent to supplier → (Replaced | Credited | Repaired | Rejected) → Closed.
  - Link to original purchase invoice line and, if applicable, the customer return that triggered it; capture reason, defect description, serial/batch if any, photos (attachments), warranty expiry check.
  - Stock handling: item moves to quarantine/defective warehouse on logging; on **Replaced** → stock-in of replacement (cost handling documented); on **Credited** → supplier credit note reduces payable + journal; on **Repaired** → back to sellable; on **Rejected** → decision to return to customer, write off (journal), or sell as-is.
  - Aging of open RMAs, per-supplier RMA success/loss report, alert when RMA open > N days (Phase 10 alert).
- **F7.8 Suggested purchase list:** items below minimum stock and/or fast-moving items with projected run-out; group by default supplier; one click creates draft purchase order.
- **F7.9 Journals:** Dr Inventory (+ VAT input) / Cr Payables or Cash; returns and RMA outcomes post correct entries via Phase 4.

Tests: cash/partial/credit purchase, freight cost allocation, partial receipt, return limits, duplicate post, mid-post failure rollback, supplier statement reconciliation, last-price correctness across multiple suppliers/units, RMA each outcome end-to-end with stock + journal checks.
Gate: payables sub-ledger == Payables GL; quarantine stock reconciles.

---

## Phase 8 — Sales, POS, orders & deposits, returns
Features:
- **F8.1 Pricing/tax engine (server-authoritative):** price list resolution (customer → group → default) per `unit_id`, quantity breaks, line vs invoice discounts (**pro-rata allocation for tax-exclusive and tax-inclusive lines per Section 2**), VAT via F3.9, rounding per Section 2; client preview only. Must guarantee lines sum to invoice total and the journal balances.
- **F8.2 POS screen & checkout payment UX:**
  - Barcode/Arabic search (F3.4), scale-barcode parsing (F3.10), keyboard-first (documented shortcuts), unit/variant selection, quantity edits, held carts, customer selection, multiple open carts, change due, receipt preview.
  - Uses shared Phase 5 payment engine (`F5.6`): for each payment row, destination `cash_account` is visible and required (never silently defaulting wallet receipts into physical cash). Supports split payments (e.g., 2,000 Cash → Main Cashbox + 2,000 InstaPay → InstaPay Account + 1,000 Vodafone Cash → Vodafone Cash Wallet), partial payments, and credit sales.
  - Printed receipt shows method, amount, and masked receiving account name per split without exposing sensitive wallet details.
  - Invoice detail provides `Payments` and `Cash/Account Movements` tabs with bidirectional drill-down (`F5.10`) and audited payment reversal/correction.
- **F8.3 Sales invoices:** draft → posted, numbering per branch/type, concurrency-safe numbers, idempotent posting, notes, salesperson.
- **F8.4 Last sale price per customer:** on each line show the customer's last price for that item (date, qty), average and last 3 prices; one-click apply; reports of price variation per customer.
- **F8.5 Price protection:**
  - **Below-cost sale control** (business setting: allow / warn / block / require manager approval) using current average cost.
  - **Below price-floor** control (F3.3).
  - Discount limits per role (e.g. cashier ≤ 5%) and **manager approval flow** for exceeding limits (PIN or approver login, logged with approver, reason).
  - Price override permission and audit.
- **F8.6 Credit control:** credit-limit warn/block/approval; overdue-balance block rule (hooks to Phase 9 collections).
- **F8.7 Quotations (عروض أسعار):** draft/sent/accepted/expired/rejected; validity date; convert to order/invoice; print/PDF/WhatsApp share; revision history.
- **F8.8 Sales orders & deposits (عربون):**
  - Lifecycle: Draft → Confirmed → Partially fulfilled → Fulfilled / Cancelled.
  - Customer deposit recorded as **customer advance** (liability) into the selected receiving account, tied to the order; policy for refund/forfeit on cancellation (configurable, permissioned).
  - Optional stock **reservation** (F6.8) with expiry; for out-of-stock items, order line can link to a suggested purchase (F7.8) and appear in an "awaiting arrival" list.
  - Fulfillment can be partial; each fulfillment creates an invoice applying the deposit automatically.
  - Journals: Dr Cash/Account / Cr Customer Advances on deposit; on invoice apply advance against receivable/sales.
- **F8.9 Sales returns & exchange:** linked or no-invoice (policy), returnable-quantity validation, disposition (restock/damaged/quarantine), refund from explicit source account / customer credit balance / offset; exchange = return + new sale; reverses revenue, discount, tax, COGS correctly. **Costing:** linked return restocks at the original sale-line cost snapshot; no-invoice return at current average cost (Section 2); the journal reverses COGS at the same cost used for restocking.
- **F8.10 Cancellation & correction:** cancel via reversal with reason and permission; "Copy & cancel" flow; locked after period close.
- **F8.11 Profit visibility:** profit per invoice/line using cost snapshot, visible only with permission.
- **F8.12 Journals:** Dr Cash/Account or Receivable / Cr Sales (+VAT output); Dr COGS / Cr Inventory; returns reverse via Phase 4.
- **F8.13 Advanced promotion execution at checkout (conditional; Phase 16 unless explicitly pulled forward; data foundation F3.13):** evaluate eligible rules against cart, display savings and rule explanation, allow removal only with permission/reason, persist promotion/rule snapshot and discount allocation on invoice/lines, protect cost floor, enforce priority/exclusive-vs-stack policy, and audit manual overrides. This does not replace basic line/invoice discounts and quantity-break pricing in F8.1.
- **F8.14 Delivery & dispatch management (conditional; Phase 16 by default):** delivery documents linked to orders/invoices, driver assignment, dispatch board, status tracking (`planned` → `assigned` → `out-for-delivery` → `delivered`/`failed`/`returned`/`cancelled`), proof of delivery, separate delivery fee/courier expense accounting without double-counting sales revenue, and validated stock return on failed delivery.
- **F8.15 Warranty & after-sale service:** basic pilot warranty registration/card/lookup and claim-status tracking are required by Section 6 Q23 (customer, source invoice/product, serial/lot if available, coverage dates/terms, status, audit). Full service tickets with diagnosis, technician workflow, parts/labor, repair costing, and advanced journals are conditional and Phase 16 unless explicitly pulled forward.

Tests: cash/split/partial/credit sales; discount & tax edge cases incl. **tax-exclusive and tax-inclusive invoice-level discounts with odd cents across many lines**; scale-barcode weight & price sales; return at original cost vs no-invoice return; fractional quantity (cable by meter); no oversell under concurrency; duplicate post; mid-post failure; return limits; below-cost and approval flows; deposit lifecycle incl. cancellation and partial fulfillment; last-sale-price accuracy; quotation → order → invoice chain.
Gate: stock, cash/wallet accounts, receivables, advances, and journals reconcile after every scenario.

---

## Phase 9 — Cash, expenses, cheques, collections, day close, custody
Features:
- **F9.1 Accounts & Cashboxes Center (`Accounts & Vaults`):**
  - Dedicated overview page displaying each `cash_account` (physical cashbox, branch drawer, bank, InstaPay, Vodafone Cash, card clearing, employee custody) individually with opening balance, period inflows, period outflows, expected current balance, last reconciliation date, and status — never collapsing distinct accounts or currencies into one opaque number.
  - Dedicated statement/ledger page per account (`F5.7`) showing both source document date and payment/movement date, invoice total, amount received in movement, total paid so far, remaining invoice balance, counterparty, method, reference, running balance, and employee.
  - Global transaction search by invoice number, document number, movement number, payment reference, party, amount, date, method, account, branch, and user (indexed, permission-scoped, with full bidirectional drill-down `F5.10`).
- **F9.2 Physical cash sessions, drawer handover & wallet/bank reconciliation:**
  - Physical cash sessions apply strictly to the assigned physical drawer/cashbox (never mixing InstaPay/Vodafone Cash/bank balances into the drawer count).
  - Workflow: open with float (optional denomination count) → track session movements, safe drops, and payouts → blind or standard close count → variance calculation → review/approve → lock. Shortage/overage follows business setting (business loss or employee receivable `F9.7`).
  - Cashier handover: outgoing cashier counts and submits → incoming cashier counts and confirms → dual user/timestamp record preserving full handover history without overwriting prior closes.
  - Electronic wallets and banks are reconciled independently via closing balance or statement matching (`F5.9`).
- **F9.3 Expenses:** categories, branch, tax, vendor optional; **incurred vs paid** distinction (unpaid creates payable with zero cash outflow until paid); explicit paying account selection; attachments (receipt photo); recurring expenses with schedule.
- **F9.4 Other income, owner drawings, capital injection:** clearly separated from sales/expenses/transfers, posting to selected accounts and GL.
- **F9.5 Cheques module:** customer cheques received and supplier cheques issued; statuses (in hand, deposited, collected, bounced, returned, endorsed to supplier, cancelled); bank/due date/number/photo; due-date calendar; **bounce handling** (reverse receipt, restore receivable, bounce fee optional); journal impact per status transition.
- **F9.6 Collections management (تحصيل الديون):**
  - Overdue worklist by customer sorted by amount/age with filters (branch, salesperson, group).
  - **Promise-to-pay** records (date, amount, note) and **collection notes/call log**; broken-promise flag.
  - Reminder templates (Arabic/English) with merge fields, sent through **WhatsApp click-to-send link** and/or SMS/email adapters; reminder history per customer.
  - Configurable policy: auto-block credit sales when overdue > N days or credit limit exceeded (with manager override).
  - Reports: overdue by age, collection effectiveness, promises kept/broken.
- **F9.7 Employee custody & advances (عُهد وسُلف):**
  - Employee/representative ledger on Employee Receivables and Custody accounts: **custody** (issue cash → employee settles with expense receipts/attachments → remaining balance returned or carried), **advances** (issue → repayment schedule → manual or later payroll deduction), and **shortage charging** (from cash-session variance or stock-count shortage, with approval and reason); statements per employee; limits, permissions, journals, and old-custody alerts.
- **F9.8 End-of-day close (قفل اليوم):**
  - Summarizes separately per account and payment method: opening balance, sales receipts, collections, advances, supplier payments, expenses, refunds, transfers in/out, drawings/other income, expected close, actual counted/statement close, and variance.
  - Printable Arabic A4/PDF and export with drill-down from every total to source movements/invoices; optional day-lock (no backdated posting without permission); closing history.

Tests: physical drawer vs wallet isolation, session variance, handover dual-confirmation, transfer/safe-drop neutrality, partial expense payment, recurring expense generation, cheque lifecycle incl. bounce and endorsement, promise/reminder workflow, auto-block policy, custody issue/settle/return, advance repayment, shortage charged to employee vs business loss, day-close totals vs ledgers and GL.
Gate: all cash/bank/wallet account ledgers reconcile with movements and GL; cheque balances reconcile with GL; employee receivables reconcile with GL.

### ALPHA PILOT GATE (after Phase 9 — real shop, shadow mode)
Goal: get real-world feedback early instead of waiting for Phase 12. Phases 10–12 continue after the Alpha starts.
**Prerequisites (pull these forward and build them completely; run and record the named Appendix E cases before pilot authorization):**
**Required acceptance mapping:** Phase 2 security/auth/tenant gate: `E2.1–E2.10`; Phase 3 catalog/search/unit snapshots/cable-roll foundations: all applicable `E3.*`, especially `E3.7–E3.8`, `E3.14`, `E3.15`, and conditional `E3.16`; Phase 6 cable cutting: `E6.13`; Phase 8 basic warranty: `E8.19`; Phase 4–9 financial/inventory/payment/close: all applicable `E4.*–E9.*` plus `E2E-A–E` and Section 4.3 scenarios. Pull-forward backup/restore gate: `E12.9–E12.21` (hourly cadence, catch-up, distributed idempotency, snapshot consistency, encryption/key separation, integrity, tenant isolation, provider failure, retention, staging restore, production safeguards, injected failure, recovery-point claim). Printing gate: `E12.2`. Security essentials: `E12.7` plus `E2.1–E2.9`. Google Drive legal gate `E12.22` must pass by remaining disabled unless written approval is documented; `E12.23` is not required while Drive is disabled. Performance `E12.24` is a Phase 12 gate and not required for Alpha unless pilot scope or risk requires it.
1. Hourly encrypted tenant-isolated backups (`F12.11` full backup management center, hourly scheduler, retention, integrity verification, and **successful restore drill** against approved provider object storage). Google Drive auto-upload (`F12.12`) remains gated by its explicit legal/OAuth approval.
2. Minimum printing (subset of `F12.2`): 80 mm Arabic receipt (showing split methods and masked receiving accounts) + basic A4 invoice, print preview.
3. Minimum reports (subset of `F10.2`): stock on hand, item card, daily sales, customer/supplier balances and aging, per-account cash/bank/wallet statements, day-close report.
4. Accountant review of posting rules for Phases 4–9 (journals for sales, purchases, freight allocation, returns, payments, transfers, cheques, custody).
5. Security essentials from `F12.9` (tenant/role/account-scope tests green, 2FA for Owner, rate limits, no secrets in repo).
6. Short Arabic setup/usage guide and a rollback plan.
7. Pilot opening balances and stock import reconciled/approved; initial data provenance and cutover snapshot recorded.
8. Staff roles, approval paths, support contact, incident/rollback procedure, and daily discrepancy log are rehearsed.
9. Pilot data privacy/consent and retention practices reviewed; production data is not used in a sandbox/test environment.
**Run rules:** one branch only; run **in parallel with the shop's existing system for at least 2 weeks**; each day compare sales totals, cash/wallet balances, and key stock quantities between systems; log every discrepancy as a bug with root cause.
**Exit criteria:** no unexplained financial or stock difference for 2 consecutive weeks; no open critical/high bug; user feedback triaged into backlog. Then continue with Phase 10.

---

## Phase 10 — Reports, dashboard, alerts, anti-fraud, owner digest
Features:
- **F10.1 Executive & account-level dashboard:**
  - Today's net sales, invoice count, average invoice, collections, receivables, payables, expenses, gross profit, stock alerts, due cheques, and **individual balances per cashbox, bank, InstaPay, Vodafone Cash, card clearing, and custody account** (never collapsing distinct accounts/currencies into a single misleading figure).
  - Charts/tables: sales trend, collections by method, inflows/outflows by destination account, transfer totals (labelled as non-revenue), refunds, unapplied customer credits, top products, category mix, branch comparison, and reconciliation variances.
  - Every tile/chart drills down into the exact filtered movement ledger and source documents.
- **F10.2 Operational & financial report library:**
  - Sales (period/branch/cashier/customer/product/category/payment method), purchases, inventory (valuation, slow movers, ABC analysis, dead stock), customer/supplier aging, profit by product/invoice/customer, discounts, returns, price-variation, supplier price comparison.
  - Payment & account reports: account statements, movements by document/invoice number, destination-account breakdown, receipts by cashier, unallocated receipts, overpayments, reversed payments, duplicate-reference warnings, unmatched statement items, reconciliation/session variances, transfers in transit, dormant/negative accounts.
  - Conditional metrics (when enabled in Section 6): delivery performance, promotion cost/usage, warranty claim costs.
- **F10.3 Report correctness:** basis (accrual vs cash) labelled, timezone-correct boundaries (`Africa/Cairo`), totals reconcile with ledgers and GL control accounts, estimates clearly labelled.
- **F10.4 Exports:** CSV/Excel/PDF; large exports queued; tenant, branch, and account permission checks; temp-file cleanup.
- **F10.5 Alert center (in-app notifications):** rules with thresholds — low stock, out of stock, negative stock, cheques due in N days / bounced, credit limit exceeded, overdue receivables, supplier payment due, RMA open too long, old open employee custody, high count variance, large discounts, below-cost sales, backup failure/missed hourly run, cash/account variance. Per-user subscriptions, read/unread, grouping/digest, deep links.
- **F10.6 Anti-fraud & exception reports:** cancelled invoices/voided lines by user, discounts by cashier, price overrides, below-cost sales, returns without invoice, after-hours activity, cash variances by cashier, duplicate payment references, reversals after day-close, transactions outside cash session, manual stock adjustments, price/cost edits, archived/merged products, failed logins; configurable thresholds; drill-down to audit trail; "suspicion score" view is **informational only** (no automated punishment).
- **F10.7 Owner digest:** scheduled daily/weekly summary (sales, collections by account/method, expenses, account balances, alerts, top exceptions) by email, plus a WhatsApp share-ready text; per-recipient schedule settings.

Tests: every report total reconciles with its source ledger and GL; alert rule triggers and de-duplication; digest content correctness; permission/account-scope filtering on all reports.
Gate: report totals reconcile with underlying ledgers.

---

## Phase 11 — Financial statements & period close
Features:
- **F11.1 Financial statements:** general ledger, trial balance, income statement, balance sheet, basic cash-flow statement; filters and drill-down.
- **F11.2 Period close:** period close/reopen with audit; year-end closing entries.
- **F11.3 System-wide & cash-account reconciliation center:**
  - Reconciles sub-ledgers vs GL control accounts by account, branch, currency, and period: inventory valuation vs Inventory GL, customer/supplier sub-ledgers vs Receivables/Payables GL, customer advances vs GL, cheques vs Cheque GL accounts, and every cash/bank/wallet account ledger vs its mapped GL account.
  - Highlights: missing/duplicate source postings, orphaned allocations, allocation exceeding payment, reversed payment with non-reversed journal, wrong branch/currency mapping.
  - Clicking any discrepancy drills down to the source record and fixes only via reviewed reversal/adjustment documents (no silent SQL edits).
- **F11.4 Bank & wallet statement reconciliation:** statement import/manual match workflow.
- **F11.5 Fixed assets + straight-line depreciation** (build if owner confirms need).
- **F11.6 Estimate labelling** wherever data is incomplete.

Gate: trial balance balances; all sub-ledgers and cash/wallet accounts tie to journal lines. **Qualified accountant review required before V1 sign-off.**

---

## Phase 12 — UX hardening, printing, security, PDPL, hourly backups & DR
Features:
- **F12.1 Localization QA:** AR/EN verified on every screen; RTL correctness (not just text-align); keyboard shortcuts documented; accessibility basics.
- **F12.2 Printing:** A4 invoice, 80 mm thermal receipt (Arabic-correct, showing split payment methods and masked destination account names), statements, quotations, barcode labels; print preview; template settings (logo, footer text).
- **F12.3 Sharing:** PDF generation and WhatsApp share links for invoices, quotations, statements.
- **F12.4 Attachments UI everywhere relevant** (purchase invoices, payments/transfers, expenses, cheques, RMA).
- **F12.5 Owner mobile view (PWA, read-only):** installable dashboard, alerts, key reports, approvals (manager discount/transfer approval) from phone; no offline POS.
- **F12.6 Offline tolerance & LAN ADR:** connectivity indicator, unsent-cart protection, safe retry using idempotency keys, clear messages. (Full offline sync stays in Phase 16.) Write an ADR evaluating on-premise/LAN deployment if Section 6 Q16 shows unreliable shop internet.
- **F12.7 Onboarding & training:** setup checklist, demo-data seeder, training/sandbox mode (clearly marked, excluded from real reports), Arabic user manual, in-app help hints.
- **F12.8 Data quality tools:** import wizards for opening data, duplicate-customer detection/merge (no history rewrite), bulk edit.
- **F12.9 Security hardening:** security review against checklist, dependency audit, secure headers, rate limits, file-upload hardening, secrets scan, penetration-style test of IDOR/tenant/account isolation.
- **F12.10 Data protection (Egypt PDPL – Law 151/2020):** data inventory, privacy notice, consent flag for marketing messages, customer data export/anonymization on request (respecting accounting-retention rules), access logging, retention policy. **Requires legal review.**
- **F12.11 Hourly encrypted backups, retention & restore workflow (core engine & backup management center):**
  - **Cadence:** strict **one recoverable restore point every hour** per enabled tenant (scheduled via distributed locks/idempotency keys so workers never overlap or silently skip an hour; missed runs during downtime trigger an immediate catch-up job and alert while recording the delay; manual "Backup now" also supported).
  - **Consistency & encryption:** transaction-consistent DB snapshot + attachment manifest (no broken media links after restore); excludes sessions, caches, OAuth secrets, and encryption keys; encrypted before upload with unique tenant-scoped data-encryption keys (KMS/key-wrapping kept separate from backup objects); compressed and checksum-verified before and after upload.
  - **Retention & history:** default 24 hourly, 30 daily, and 12 monthly points (configurable within limits); never deletes the newest known-good point or breaks incremental chains; searchable history showing intended/actual times, status, size, checksum, age of latest backup, gap in minutes, and consecutive failure count; pause requires explicit RPO warning and audit log.
  - **Disaster-recovery restore:** authorized owner/support with 2FA; staging restore + checksum/manifest/schema/reconciliation verification first; restore preview showing affected records/RPO gap; creates a fresh pre-restore backup, places tenant in read-only maintenance lock, performs atomic/blue-green restore, runs post-restore integrity checks, and rolls back automatically on failure. MVP restore granularity is a full tenant snapshot (RPO target ≤ 1 hour).
  - **Independent DR copy:** provider-controlled offsite disaster-recovery copy maintained independently of any customer-connected storage, with portable tenant export support.
- **F12.12 Per-customer Google Drive backup connector (strict legal & technical release gate):**
  - Allows each subscribing business/tenant to connect its **own Google account and dedicated folder** (`DukkanOS Backups/<Business Name>/`) using narrowest OAuth scopes, encrypted server-side tokens (never exposed to browser/logs), test-upload verification, health/quota monitoring, and clean disconnect/revocation (preserving customer-owned Drive files upon disconnect).
  - **Mandatory release gate:** Google Drive API Terms require Google's express prior written consent for automated app-data backups to Drive. **Do not ship or claim automatic Google Drive backup until written approval from Google and required OAuth/security verification are documented.** Until approved, the Drive connector stays feature-flagged/disabled and hourly backups run on the approved provider object storage (`F12.11`) with manual tenant download.
- **F12.13 Performance & observability:** load test with realistic volumes (50k products, 1M movements), slow-query review, structured logs, request IDs, health checks, error reporting.
- **F12.14 Support process:** in-app bug report, runbook, pilot checklist.

Gate (V1 commercial readiness): no critical/high security issues, all reconciliation tests pass, hourly backup & restore drill demonstrated, Google Drive gate respected, accountant sign-off, legal review completed, pilot checklist signed.

---

## Phase 13 — Withholding/stamp taxes & e-invoice
**All rates and rules must be config-driven with effective dates. Verify current official Egyptian Tax Authority requirements before implementing; a tax/accounting specialist must review before commercial use.**
Features:
- **F13.1 VAT returns & reconciliation (extends F3.9):** input/output tracking reports, VAT return report, reconciliation with GL, rate/rule updates by effective date. No rework of the Phase 3/8 tax engine is allowed; extend it.
- **F13.2 Withholding/deduction taxes (خصم وإضافة):** rules for payments to suppliers/contractors and receipts from customers, deduction certificates, tax-credit tracking, journals.
- **F13.3 Stamp duty (ضريبة الدمغة):** configurable rules on applicable documents, journals, reports.
- **F13.4 E-invoice / e-receipt integration:** adapter pattern, credential vault, idempotent submission, retries, status polling, external IDs, signed/approved states, rejection handling, audit, sandbox testing. Preserve payment method/reference details only where official schema supports them without exposing unnecessary wallet info.
- **F13.5 Tax reports & exports** in formats required for filing/review.

Tests: rate changes by effective date, rounding with tax, mixed-rate invoices, returns with tax, submission retry/idempotency.

---

## Phase 14 — Foreign currency & landed cost
Features:
- **F14.1 Currencies & exchange rates:** currency list, daily rate entry with history (manual first, optional provider adapter later), rate used recorded on every document.
- **F14.2 Foreign-currency purchases (e.g. USD-priced):** invoice in foreign currency, base-currency amounts, supplier balances tracked per currency, payments in foreign or base currency.
- **F14.3 FX accounting:** realized gain/loss at settlement, unrealized revaluation at period end (reversing), reports in base and original currency.
- **F14.4 Inventory costing in base currency** at transaction rate; documented behavior when rates change.
- **F14.5 Landed cost:** cost components (freight, customs, clearing, insurance, other), landed-cost document linked to one or more receipts, allocation methods (by value, quantity, weight, volume), impact on weighted average, journals via Landed Cost Clearing, correct handling when goods were already partly sold (explicit cost-adjustment entries, documented).
- **F14.6 Customer foreign-currency sales** (only if confirmed needed).

Tests: rate edge cases, partial settlements at different rates, revaluation reversal, landed-cost allocation rounding, TB still balanced.

---

## Phase 15 — Installments, projects/BOQ, consignment
Build each sub-module **only if confirmed** in Section 6; if confirmed, build completely.
Features:
- **F15.1 Customer installments (تقسيط):** plan (down payment, count, interval, optional fee/interest, grace), schedule generation, contract print with guarantor info, payments allocate to installments (supporting payment method and destination account per installment via Phase 5), late-fee policy, early settlement, restructure, due/overdue alerts, installment ageing report, journals.
- **F15.2 Projects/contractor accounts (مشاريع ومقاولين):** project entity (client, site, dates, status); link quotations/orders/invoices/returns/payments to a project; **BOQ / مقايسة**: item list with quantities → quotation → progressive fulfillment tracking (ordered vs delivered vs remaining); project statement, project profitability, close project (without double-counting payments).
- **F15.3 Consignment (بضاعة أمانة):** consignment warehouse type; receive without payable; sale creates payable to supplier at agreed cost; return unsold items; settlement document; reports of consignment stock and amounts due; journals/memo handling documented.

Tests: schedule math with rounding, late fees, BOQ progress, consignment settlement and returns.

---

## Phase 16 — Advanced modules & SaaS (validate with pilot first)
Prioritize by real feedback:
- **F16.1 Substitute & complementary POS suggestions:** surface F3.11 relations at POS when stock is zero or triggered; cashier selects manually (never auto-replaced).
- **F16.2 Deferred conditional modules (if not pulled earlier):** advanced promotion rule engine (`F3.13`/`F8.13`), delivery & dispatch board (`F8.14`), full warranty/service tickets and repair workflow (`F8.15`). Cable-roll remnant cutting (`F3.12`/`F6.12`) is already included in this electrical-shop pilot and must not be deferred to Phase 16.
- **F16.3 HR & payroll:** employees, attendance, payroll, commissions (reusing Phase 9 `F9.7` custody/advances ledger).
- **F16.4 AI-assisted supplier-invoice import:** photo/PDF → extracted lines matched via `F3.5` supplier codes → `Draft` purchase invoice for mandatory human review (never auto-posted).
- **F16.5 Advanced inventory & retail:** batch/expiry, serial/IMEI, loyalty points, wholesale tiers, bundles/kits.
- **F16.6 Full offline POS & multi-branch consolidation:** full offline sync with conflict resolution; inter-branch approvals and consolidated statements without double-counting.
- **F16.7 SaaS & platform extensions:** subscriptions/plans/entitlements, platform admin with audited support access, e-commerce/payment-gateway/messaging adapters with signed webhooks, optional REST API (`/api/v1`) + OpenAPI. (Cross-tenant product merge is out of scope.)

---

## 4. Cross-phase quality rules

### 4.1 Definition of done
Section 0.1 applies to every feature. Additionally: no failing tests anywhere, no new lint/type errors, migrations run fresh and on existing data.

### 4.2 End-of-phase verification protocol (mandatory)
1. Run the **full** test suite (all phases so far), lint, type-check, build, `migrate:fresh` and migrate-on-existing-data. Report real commands and real outcomes.
2. Re-run reconciliation checks that exist so far: stock ledger vs balances, inventory valuation vs inventory account, customer/supplier sub-ledgers vs control accounts, customer advances vs GL, cash/bank/wallet account ledgers vs GL, cheques vs GL, employee custody/receivables vs GL, trial balance. Any mismatch blocks the phase.
3. Walk the phase's feature list: for every F-ID confirm the 0.1 checklist with evidence in `FEATURE_LEDGER.md`.
4. Self-review the diff for: missing authorization, tenant/branch/account scope, float math on money, missing transaction/lock, missing idempotency, missing audit, hard-coded strings, N+1 queries, missing indexes, leftover TODOs/stubs (grep for them and report the result).
5. Regression check: earlier phases' E2E flows still pass.
6. Write a verification report in `PROJECT_STATUS.md`: verified, not verified, known issues. **Never mark a phase complete with unverified items; list them explicitly.**
7. Stop and wait for user approval. Do not start the next phase.

**During a phase:** after each significant task (migration, posting action, UI flow) run the relevant tests immediately.

### 4.3 Mandatory integrity scenarios (regression suite from Phase 6 onward, grows every phase)
1. Multi-device access: create product, invoice, payment, and cash movement on Device A → verify identical state on Device B.
2. Split payment checkout: 5,000 EGP invoice paid as 2,000 cash (Main Cashbox) + 2,000 InstaPay (InstaPay Account) + 1,000 Vodafone Cash (Vodafone Cash Wallet) → 3 distinct account movements, exact invoice allocations, bidirectional drill-down.
3. Manual wallet entry honesty: Vodafone Cash / InstaPay recorded as employee-entered without fake provider API confirmation.
4. Partial & multi-invoice payments: multiple partial payments across dates/accounts on one invoice; single receipt allocated across multiple invoices; overpayment stored as unapplied credit and later allocated with audit.
5. Accrual vs cash separation: credit sale and unpaid expense create zero cash-account movement until paid; refund paid from explicit source account (or customer credit without fake cash outflow).
6. Internal transfers & safe drops: paired outflow/inflow movements with zero P&L impact; separate fee expense; in-transit handling; reversal reverses both sides.
7. Physical drawer vs electronic wallet reconciliation: cash session counts only physical cash drawer; blind count variance charged to employee custody vs business loss per setting; wallet reconciled independently without auto-matching by amount alone.
8. Discount, tax & barcode edge cases: tax-exclusive and tax-inclusive invoice-level discounts with odd cents across multiple lines; scale-barcode weight and price-locked rounding; fractional quantity (cable by meter).
9. Sales & returns lifecycle: below-cost sale blocked/approved; linked return at original sale-line cost snapshot vs no-invoice return at current average cost; exchange; deposit → partial fulfillment; deposit cancellation; quotation → order → invoice.
10. Purchasing & RMA: cash/partial/credit purchase with freight allocated to line cost; purchase return; supplier RMA (replaced, credited, repaired, rejected).
11. Inventory & concurrency: stock count adjustment; reservation vs oversell; concurrent sale of last units; concurrent outflow against account overdraft rule; duplicate request retry (`idempotency_key`); same-key/different-payload 409; consistent lock ordering; injected deadlock retries the whole transaction once safely without duplicate posting; mid-post failure rollback.
12. Cheques, collections & close: cheque lifecycle incl. bounce and endorsement; promise-to-pay & auto-block; bulk price update + history; day-close totals vs ledgers; period close; trial balance (+ FX, landed cost, installments, BOQ, consignment when built).
13. Hourly backups & DR: hourly scheduler + catch-up after downtime; worker lock preventing duplicate runs; encrypted DB + attachment manifest checksums; tenant key isolation; OAuth revocation/quota failure alerts; staging restore + pre-restore backup + rollback on injected failure; Google Drive gated until written approval.


### 4.3.1 Detailed acceptance evidence
All applicable cases in **Appendix E** are mandatory in addition to the 13 regression scenarios above. Appendix E does not replace feature requirements or the per-feature adversarial self-review in Section 0.5. Add the applicable Appendix E test IDs to `FEATURE_LEDGER.md`; a phase cannot pass while an applicable test is skipped, failing, or unverified unless the user explicitly approves a documented blocker/scope decision.

### 4.4 Never
Hard-delete posted documents · overwrite stock or cash-account balances without a movement · trust client totals · expose cross-tenant or unauthorized account data · store wallet PINs/bank passwords/CVV or leak OAuth tokens · log secrets · commit `.env` · rewrite posted history (including during merges and bulk operations) · silently skip any item in this roadmap.

---

## 5. Required repository documents and layout

```text
app/Modules/<Module>/{Models,Actions,DTOs,Requests,Resources,Policies,Events,Routes}
app/Shared/{Money,Quantity,Tenancy,Sequences,Audit,Posting,Arabic}
resources/js/modules/<module>/{pages,components,types,stores}
resources/js/{components/ui,layouts,composables,i18n,utils}
docs/adr/            # architecture decision records
docs/erd/            # Mermaid ERDs per phase
docs/user-manual/    # Arabic + English
PROJECT_STATUS.md    # living status + verification reports
FEATURE_LEDGER.md    # every F-ID with status + evidence (Appendix A)
BACKLOG.md           # ideas not in scope
```

---

## 6. Phase 0 business decisions — approved recommended defaults for a general electrical-supplies shop

These defaults are the starting baseline for Phase 0 unless the owner explicitly changes one in a signed-off ADR. **Do not leave these questions unanswered or silently assume a different answer.** Phase 0 must verify with the owner and accounting reviewer, record any deviation, and use a risk-based blocker list. This is a software/product baseline, not legal or tax advice; official tax/legal rules require current verification and qualified review.

| # | Decision | Recommended default (pilot-safe, broad shop coverage) | Phase / effect |
|---|---|---|
| 1 | Single shop or branches? | Pilot one business and one branch; tenant/branch-ready schema from day one. Do not enable multi-branch operations until explicitly tested. | Phase 1–2; multi-branch workflows later |
| 2 | Negative stock? | Disallow by default. Owner can enable only after warning, documented policy, and provisional-cost handling; pilot keeps it off. | Phase 2 setting; Phase 6 tests |
| 3 | Returns without original invoice? | Allow only with permission, reason, customer identity/lookup when available, separate return disposition, manager review thresholds, and current average cost for no-invoice restock; flag as exception. | Phase 8 |
| 4 | Below-cost sale? | Block by default; manager/owner override with reason and audit. Never allow cashier bypass. Margin-floor exceptions remain visible in reports. | Phase 3/8 |
| 5 | VAT registration/e-invoice? | Do not assume registration. VAT engine supports configurable tax status/rates/effective dates; owner/accountant confirm tax registration and applicability before activation. E-invoice remains Phase 13 and must follow current ETA requirements and approved integration. | Phase 3/8; e-invoice Phase 13 |
| 6 | Prices tax-inclusive or exclusive? | Per-business setting. Default retail display tax-inclusive where applicable and B2B tax-exclusive where applicable, but the invoice/document mode is explicit per transaction and accountant-approved; no automatic mixed interpretation. | Phase 3/8 |
| 7 | Cheques on day one? | Yes, include received/issued cheque lifecycle, due-date tracking, bounce/return/endorsement and reconciliation; if the shop does not use cheques, keep module disabled by settings rather than deleting the feature. | Phase 9 |
| 8 | Foreign-currency purchases? | EGP base currency. No FX workflow in pilot unless the owner confirms regular foreign-currency purchases; if needed, pull Phase 14 forward and finish its complete scope. | Phase 14 conditional |
| 9 | Customer installments? | Disabled for pilot by default; enable only after policy, contract terms, fees (if any), schedule, delinquency, early settlement, and accounting review are approved. Avoid unapproved interest/fees. | Phase 15 conditional |
| 10 | Contractors/projects/BOQ? | Not pilot scope by default. Confirm later; if required, pull Phase 15.2 and build complete project/BOQ workflow. | Phase 15 conditional |
| 11 | Consignment? | Not pilot scope by default. Keep distinct consignment stock and supplier settlement out of ordinary inventory until approved. | Phase 15 conditional |
| 12 | Deposits/cancellation? | Customer deposit is a liability/advance, not revenue until earned by the defined posting event. Refund unused deposit by default; any cancellation fee/forfeiture must be explicit, permissioned, documented, and reviewed for legal/accounting appropriateness. | Phase 5/7/8 |
| 13 | Printer/scanner? | Pilot target: 80 mm thermal printer + A4 printer + USB barcode scanner. Printing starts with browser HTML/CSS print (80 mm `@page` and A4) and print preview. Use tested embedded Arabic font/RTL; no silent-print promise. Add ESC/POS local bridge (e.g., QZ Tray) only if needed for cutter/drawer/silent-print/device control after a separate ADR. Confirm actual printer model before hardware acceptance. | Phase 0 ADR; minimum print pulled into Alpha Gate |
| 14 | Accountant reviewer? | Named independent accountant/bookkeeper reviews chart of accounts, VAT, posting matrix, costing, returns, period close, reports, and pilot reconciliations before pilot and before Phase 11/12 sign-off. | Phase 0; Alpha Gate; 11/12 |
| 15 | Opening data source? | Excel/CSV import with template, preview, mapping, row-level errors, and a verified opening snapshot. Reconcile product codes, quantities, costs, customer/supplier balances, and account opening balances before live posting. Never import by silent assumptions. | Phase 3/4/6/7/8 |
| 16 | Internet reliability? | Cloud-hosted HTTPS is default. Assess real shop connectivity during Phase 0. If unstable, create an ADR comparing dual-ISP/router/4G backup and LAN/on-prem options; full offline POS is Phase 16. Pilot must have a tested safe procedure for network outage and pending transactions. | Phase 1; F12.6 ADR; offline sync Phase 16 |
| 17 | Owner daily digest channel? | Owner receives daily email summary plus WhatsApp-ready text; do not claim WhatsApp delivery without approved integration/provider status. | Phase 10 |
| 18 | Scale-embedded barcodes? | Not required for the electrical-shop pilot unless the shop sells weighed goods or uses a compatible scale. Keep parser support as feature/configuration but test only confirmed barcode format/device. | Phase 3 conditional |
| 19 | Shortage policy? | Default to **business loss pending review**. No automatic employee debt/deduction. Employee receivable only after documented investigation, reason, evidence, and authorized approval consistent with applicable law/policy; employee cannot self-approve. Keep both routes configurable and audited. | Phase 2 setting; Phase 9; HR/payroll later |
| 20 | Parallel old/new systems? | Yes: 2 weeks minimum shadow pilot on one branch; old system remains source of truth during shadow period. Daily compare sales, payments/account balances, key stock, customer/supplier balances, and investigate every difference. No cutover until gate criteria pass and owner/accountant sign. | Alpha after Phase 9 |
| 21 | Cable-roll remnant cutting? | **Yes, pilot scope** for electrical shop: roll identity, length in meters, remaining remnant, cut history, cost, scrap/damage/return, and concurrent cut protection. Build foundations in Phase 3 and full cutting workflow in Phase 6 before pilot; do not treat it as optional Phase 16 for this pilot. | F3.12 + F6.12; phases 3/6 |
| 22 | Promotions or delivery before pilot? | Include basic price override/line discount/quantity-break pricing already in core, with approval, audit, and margin protection. **Advanced multi-rule promotion engine remains Phase 16** unless the owner explicitly pulls it forward. Delivery/driver dispatch remains Phase 16 by default; pilot may record a simple delivery note/address and status only if confirmed in Phase 0 and fully tested. | F3.13/F8.13 advanced promotion; F8.14 delivery; Phase 16 default |
| 23 | Warranty cards/service tickets? | **Yes for pilot, basic warranty only:** warranty registration/card linked to customer, invoice/product, serial/lot if applicable, start/end dates, terms, lookup and claim status. Full service ticket, technician, repair, parts/labor, and repair-cost accounting remain Phase 16 unless approved earlier. | F8.15; basic Phase 8; full service Phase 16 |

### 6.1 Additional Phase 0 accounting and operational confirmations

The owner and accountant must also confirm before approving Phase 0: opening cash/bank/wallet balances and their date; chart-of-accounts template; fiscal-year and close policy; price and discount authority limits; tax classes and whether tax applies; units/precision for cables and other fractional goods; freight/landed-cost allocation policy; customer credit limits and approvals; supplier/customer opening balances; payment-account mapping; document numbering; receipt/invoice data retention; return and warranty policy; cash drawer float/safe-drop/handover; employee custody/advance policy; stock-count procedure; and the exact pilot branch/users/devices. Any unresolved item affecting schema, posting, tax, security, or inventory correctness is a **Phase 0 blocker** and must be recorded rather than guessed.

---

### Version and repository alignment (required before Phase 0)
Treat `DukkanOS_ROADMAP_v3.4.2.md` as the canonical roadmap. Before any implementation, check `README.md` and `00_AI_AGENT_RULES.md` for old roadmap-version references, stale scope/IDs, and any instructions conflicting with Appendix E traceability, Section 2 fixed decisions, Section 6 defaults, or Phase 0 ADRs. Update these two files to reference v3.4.2 and the canonical test pack only; keep old roadmaps in an archive folder marked reference-only. Do not edit the older roadmap files as parallel sources. Report the alignment check in `PROJECT_STATUS.md`.


## 7. Prompt templates (copy/paste to the agent)

**Start (once):**
> Read `README.md`, `00_AI_AGENT_RULES.md`, and `DukkanOS_ROADMAP_v3.4.2.md` completely, especially Section 0 (Completeness Contract). Begin with **Phase 0 only**. Inspect the repository, confirm Section 2 decisions (or propose ADRs), produce the ERD, user stories, edge cases, risks, answers/defaults for Section 6, and seed `FEATURE_LEDGER.md` with every F-ID. Write no application code. Update `PROJECT_STATUS.md`, including Appendix E acceptance mapping/decision record as applicable; seed ledger rows with Acceptance IDs. No implementation tests can be claimed before code exists. Then stop and wait for my approval.

**Start a phase:**
> Re-read `DukkanOS_ROADMAP_v3.4.2.md` Section 0 and Phase N, plus `PROJECT_STATUS.md` and `FEATURE_LEDGER.md`. Report current repo state and your plan (features, migrations, risks, tests). Then implement Phase N **one feature at a time**, finishing and verifying each completely per Section 0.1 before starting the next. No stubs, no TODOs, no skipped tests. First map all applicable Appendix E test IDs to every F-ID in the phase; for each feature, list every applicable Appendix E test ID (`E#.#`) in the `Acceptance IDs (Appendix E)` column, run and report each result (Passed/Failed/Blocked/Not Run), and attach real evidence. Update the phase certification table in `PROJECT_STATUS.md` using Appendix E.19 fields. Do not leave acceptance IDs unassigned or mark unrun tests passed.

**Implement a single feature:**
> Implement feature `F#.#` completely per the roadmap. Include migrations, backend, UI (all screens and states), AR/EN, audit, permissions, and tests (including edge cases and your 10-failure-modes review). Run the tests and show real output. Map the applicable Appendix E IDs (`E#.#`) in `FEATURE_LEDGER.md`, record results/evidence, and update the Appendix E.19 phase certification table in `PROJECT_STATUS.md`. Stop when it is fully done and verified.

**Verify a phase:**
> Run the End-of-phase verification protocol (Section 4.2) for Phase N exactly as written. Cross-check all applicable Appendix E `E#.#` IDs and Section 4.3 regression scenarios against the phase F-IDs and `FEATURE_LEDGER.md`; report every ID as Passed/Failed/Blocked/Not Run. Show real commands and outputs, grep for TODO/FIXME/stubs, list anything not verified, and complete the Appendix E.19 certification table in `PROJECT_STATUS.md`. Do not start the next phase.

**Resume after context loss:**
> You may have lost context. Re-read the roadmap, `PROJECT_STATUS.md`, `FEATURE_LEDGER.md`, and `docs/adr/`. Inspect the repo and tell me exactly what is done, in progress, and not started — verify by running tests, not by trusting notes. Then continue with the next incomplete feature.

**Audit for shortcuts (use any time):**
> Audit the whole repository against Section 0.2 (Forbidden shortcuts) and 0.1. List every stub, TODO, missing screen/state, missing test, missing permission/tenant check, and any feature marked Done without evidence. Fix them in priority order, one feature at a time.

---

## Appendix A — `FEATURE_LEDGER.md` template

```markdown
| F-ID | Feature | Status | Files / migrations | Tests (names) | Acceptance IDs (Appendix E) | Commands run + real result | Known limitations |
|------|---------|--------|--------------------|---------------|----------------------------|-------------------|-------------------|
| F3.4 | Arabic smart search | Not started / In progress / Done-verified / Blocked | ... | ... | E3.x | ... | ... |
```
Only `Done-verified` with evidence counts as complete.

## Appendix B — Arabic search test cases (minimum)

| Stored name | Query | Must match |
|---|---|---|
| كابل نحاس 3×2.5 | `كابل` / `كابل 2.5` / `2.5 كابل` | yes |
| لمبة LED موفرة | `لمبه` | yes (ة↔ه) |
| أفياش / إفياش | `افياش` | yes (alef forms) |
| مَفتَاح إضاءة | `مفتاح` | yes (tashkeel) |
| بريزة (alias: فيشة) | `فيشة` | yes (alias) |
| قاطع ٣٢ أمبير | `32 امبير` | yes (digits, hamza) |
| ماسورة مرنة ى/ي | `ماسوره مرنه` | yes |
| كابل | `كابل` with barcode `6221234567890` | barcode query returns exact product first |
| Mixed AR/EN: "سويتش Schneider" | `schneider سويتش` | yes |

---

## Appendix C — Cross-module screen inventory (required screens, not optional polish)
For each feature, build all applicable screens and states per 0.1; this list ensures the UI is not reduced to a single table:
1. **Payment methods settings:** create/edit/disable, account mapping, method rules, required references, branch restrictions, permission preview.
2. **Cash accounts:** list/create/edit/disable, opening-balance workflow, account detail, ledger, reconciliation, export, account permissions.
3. **Payment/receipt:** create, split lines, allocate to documents, unapplied credit, details, reverse, print receipt, attachment, audit.
4. **Transfers:** create, approval queue, detail, dispatch/confirm, linked source/destination ledger entries, reversal.
5. **Cash session:** open, active session, movement, close, variance, handover, history, audit.
6. **Invoice drill-down:** invoice details, payments, split methods/accounts, allocations, customer statement, linked movements, stock, returns, journal, delivery, attachments, print.
7. **Delivery (when enabled, F8.14):** dispatch board, detail, assign driver, status updates, proof, failed attempt, return flow, costs/settlement.
8. **Advanced promotions (when enabled, F8.13):** rules list, create/edit, preview/test cart, conflicts/priority, activation calendar, audit.
9. **Warranty/service (F8.15 basic warranty pilot; full service when enabled):** warranty lookup, card, claim/ticket, status/parts/labor/resolution, expense/inventory links.
10. **Backup:** settings/schedule, connection/destination, run-now, history, verify, download, restore preview/confirmation, restore log, failure alerts.

## Appendix D — Payment method semantics (important product decision)
**InstaPay and Vodafone Cash in this project are payment methods and destination ledger accounts, not necessarily direct integrations.** The default workflow is intentionally simple and matches the shop's operations: employee selects payment method → enters amount → chooses receiving account (e.g., InstaPay account or Vodafone Cash wallet) → optionally adds reference/receipt → saves. The application records the cashier's entry and accounting movement; it does not independently verify transfer completion. A later gateway/automatic verification feature is a separate optional integration and must be validated with an approved provider and business account before it is claimed as supported.
---

## Appendix E — Phase-by-phase Acceptance Test Pack (mandatory)

> **Purpose:** turn the existing feature descriptions and regression scenarios into observable pass/fail checks. This appendix adds verification detail; it does **not** add product scope, change feature IDs, move features between phases, or replace the requirements in Sections 0–4 and the phase descriptions.
>
> **Authority:** the requirements in Sections 0–4 and the phase descriptions remain authoritative. This appendix makes their acceptance evidence explicit. If a test appears to conflict with a requirement, stop and raise the conflict; do not silently weaken either one.

### E.0 How to execute and record this pack

**Mandatory traceability:** `FEATURE_LEDGER.md` must include a separate `Acceptance IDs (Appendix E)` column beside `Tests (names)`. For every F-ID, enumerate all applicable `E#.#` cases before implementation and record their outcomes individually. Prompt templates in Section 7 must explicitly request these IDs and require completion of Appendix E.19's certification record in `PROJECT_STATUS.md` for every phase. Use `Passed`, `Failed`, `Blocked`, or `Not Run`—never imply a test passed because code or a test was merely written. A single acceptance case may map to multiple F-IDs; record the cross-reference at each affected feature.


1. **Map tests to feature IDs.** Each phase owner must add the applicable test IDs below to `FEATURE_LEDGER.md` for the related F-ID(s). Do not mark a feature `Done-verified` until all applicable tests pass or a specific blocker is approved and recorded.
2. **Test the real boundary.** Exercise the same server-side Actions/Services, authorization, database constraints, queues, and UI flows used in production. A unit test alone cannot prove a complete workflow. Use unit tests for calculations/parsers, feature/integration tests for posting and persistence, browser/E2E tests for critical user journeys, and concurrency/security tests where specified.
3. **Assert all ledgers.** Every test that touches money must assert document totals, payment allocations, cash-account movements, customer/supplier sub-ledgers, and journal entries as applicable. Every test that touches stock must assert stock movements, stock-balance projection, valuation, and inventory GL as applicable. Comparing only the UI total is insufficient.
4. **Use decimal-safe assertions.** Assert exact expected decimal values at the configured precision and the documented rounding boundary. Never use approximate floating-point equality for money.
5. **Use isolated fixtures.** At minimum, prepare two businesses (A and B), two branches where applicable, users with different roles, a physical cashbox, an InstaPay account, a Vodafone Cash wallet, a bank account, a customer, a supplier, taxable and exempt products, and stock in more than one warehouse. Tests must prove both allowed and denied access.
6. **Test failure boundaries.** For every multi-record posting workflow, inject a failure after at least one internal write but before commit. Confirm the entire transaction rolls back: no partial document, movement, allocation, balance projection, or journal survives.
7. **Test retries and concurrency.** Repeat critical requests with the same idempotency key, retry after timeout, double-click submit, and run competing requests in parallel. The result must be one valid business operation or a clear conflict, never a duplicated posting or silent lost update.
8. **Keep evidence reproducible.** Store test names, fixture assumptions, commands, actual outcomes, and relevant reconciliation output in `FEATURE_LEDGER.md` / `PROJECT_STATUS.md`. A screenshot or manual statement that “it worked” is not sufficient evidence for financial invariants.
9. **Do not fabricate external verification.** Manual InstaPay/Vodafone Cash entries remain staff-recorded entries. External tax, Google Drive, payment, or messaging integrations must be tested only against approved sandboxes/providers and must never be represented as verified when they are not.
10. **Conditional features remain conditional.** For features gated by Section 6, run the corresponding cases only if the owner confirms that feature is in the active scope. Otherwise verify that it is not accidentally exposed as a working feature.

### E.1 Phase 0 — Discovery & decisions

- **E0.1 Scope inventory:** the ERD, user stories, risk register, ADR list, and seeded `FEATURE_LEDGER.md` cover every phase and every F-ID in this roadmap. No listed feature is silently omitted or duplicated under a different name.
- **E0.2 Decision traceability:** every Section 2 decision is either confirmed or has an ADR proposal with consequences and an explicit pending approval. No implementation proceeds while a blocking decision is unresolved.
- **E0.3 Conditional scope:** every Section 6 question has an answer or documented recommended default, including whether cable-roll tracking, promotions, delivery, warranty, installments, BOQ, and consignment are in the pilot scope.
- **E0.4 No-code gate:** repository inspection and planning artifacts are complete, but no application feature code is written before the user approves the Phase 0 gate.

### E.2 Phase 1 — Repository, CI, app shell, cloud hosting

- **E1.1 Reproducible setup:** from a clean clone, the documented setup command starts the application and required dependencies. A fresh database migration and seed complete without manual undocumented steps.
- **E1.2 CI enforcement:** deliberately introduce a failing backend test, lint violation, frontend type error, and failed build in isolated checks. Each must make CI fail; restore the code and confirm green CI.
- **E1.3 Money and quantity primitives:** test zero, positive, negative where permitted, large values, maximum supported scale, half-up rounding boundaries, addition/subtraction, multiplication/division, and serialization. Confirm no binary floating-point value is used in persisted money calculations.
- **E1.4 Document numbering concurrency:** dispatch concurrent requests for the same business/branch/document type. Every committed document number is unique and correctly sequenced; rollback does not permanently consume a number unless the documented sequence policy explicitly requires it.
- **E1.5 Localization shell:** verify Arabic RTL and English LTR layouts, validation messages, 403/404/419/500 pages, loading/error/empty states, and locale-correct dates/numbers/currency. Switching locale must not mutate stored values.
- **E1.6 Arabic normalizer:** run Appendix B cases plus mixed Arabic/Latin, Arabic-Indic/Western digits, tashkeel, tatweel, repeated spaces, and empty input. Search normalization must not alter the product's displayed/original name.
- **E1.7 Cloud authority:** create a product, posted invoice, payment, and account movement on Device A. Sign into Device B as the same authorized user and verify the same server records and balances. No manual file transfer or local database is involved.
- **E1.8 Network retry:** interrupt the connection before submit, during submit, and after the server commits but before the client receives the response. Retry safely: one operation is posted, or a clear pending/failed state is shown. Never show an uncommitted operation as posted.
- **E1.9 Browser storage inspection:** verify that local storage, IndexedDB, caches, and service-worker storage do not contain authoritative balances, full ledger records used as a source of truth, long-lived secrets, or OAuth refresh tokens.

### E.3 Phase 2 — Identity, tenancy, permissions, audit, files

- **E2.1 Authentication controls:** test valid/invalid login, throttling, password reset expiry/reuse, session listing/revocation, logout invalidation, and security-event audit. A revoked session cannot continue using protected endpoints.
- **E2.2 TOTP:** enroll, verify, reject incorrect/expired codes, consume recovery codes once, revoke/re-enroll, and enforce Owner 2FA according to the configured setting. Recovery must not expose the secret.
- **E2.3 Tenant isolation matrix:** as a user in Business A, attempt list, detail, search, create, update, delete/archive, export, attachment download, and nested relation access using Business B IDs. Every unauthorized cross-tenant operation is denied without leaking whether the foreign record exists.
- **E2.4 Tenant input tampering:** modify submitted `business_id`, branch, warehouse, account, or owner/user IDs in request payloads. The server derives and enforces the authenticated tenant context; payload tampering cannot move or access data across tenants.
- **E2.5 Role and scope matrix:** verify Owner, Manager, Cashier, Accountant, and Warehouse templates, then a custom role. Test tenant, branch, warehouse, and individual cash-account scopes independently; a cashier assigned to one drawer cannot see/use another drawer.
- **E2.6 Account-data leakage:** deny unauthorized users access to account balances, movement details, payment references, report totals, search snippets, exports, Inertia props, and crafted direct URLs. Hiding a UI menu alone does not pass.
- **E2.7 Maker-checker:** configure an approval threshold. A maker can submit but cannot self-approve where prohibited. An authorized checker approves/rejects with reason, identity, and timestamp. Changing the threshold is audited and takes effect according to the documented policy.
- **E2.8 Audit immutability:** sensitive changes record actor, action, timestamp, entity, and before/after values. A normal application user cannot edit/delete audit records. Reversal creates a new audit trail rather than erasing the original event.
- **E2.9 Attachments:** reject disallowed file types/sizes and malformed files; verify private storage and signed URL expiry; block cross-tenant and unauthorized downloads; upload/delete actions are audited; deleted attachments are soft-deleted as specified.
- **E2.10 First-run wizard:** complete setup with an activity preset, currency, timezone, fiscal year, branch, warehouse placeholder, and cashbox. Reopening the wizard does not create duplicate system records.

### E.4 Phase 3 — Catalog, units, pricing, VAT basics, Arabic search

- **E3.16 Advanced promotion data (conditional):** when promotion engine is approved, verify date/time windows, eligible scope, rule priority, exclusive/stack policy, test-cart preview, cost-floor controls, and immutable promotion snapshots. When deferred, advanced promotion UI/actions must be unavailable.
- **E3.15 Historical unit snapshot:** post test purchase/sale/return/transfer lines with non-base unit; change the unit conversion afterward; historical documents and stock movements still show entered unit, quantity, saved conversion snapshot, and base quantity as posted. No historic quantity/cost is silently recalculated.
- **E3.1 Catalog integrity:** create products of stock, service, and variant types with categories, brands, attributes, images, aliases, and product/unit/variant barcodes. Enforce required fields and uniqueness within the correct business scope.
- **E3.2 Unit conversion:** convert carton ↔ piece and roll ↔ meter using fractional quantities. Round-trip conversions preserve the exact base quantity within the configured quantity precision; reject zero, negative, or invalid conversion factors.
- **E3.3 Unit-specific price:** give one product distinct piece, carton, and wholesale-roll prices. Changing the piece price must not silently overwrite independently maintained carton/roll prices. The selected unit and price list determine the applied price.
- **E3.4 Price history:** change price, cost, and price floor with a reason. Verify old/new values, actor, timestamp, and source. History is visible to authorized users and is not rewritten by later edits.
- **E3.5 Bulk price preview:** filter by category/brand/supplier/product selection; apply percentage or fixed amount and configured rounding. Preview before/after values must exactly equal the values applied after confirmation. A cancelled preview changes nothing.
- **E3.6 Bulk update atomicity and undo:** force a failure mid-application; no partial update remains. Undo is a new audited reversal restoring the previous values without deleting the original update history.
- **E3.7 Arabic search correctness:** verify Appendix B, alias matching, order-independent AND matching, prefix/substring behavior, ranking (exact barcode > exact SKU > alias/name prefix > name contains > other fields), supplier codes, brand/category/attributes, and mixed Arabic/English queries.
- **E3.8 Search isolation and performance:** a query cannot reveal another tenant's catalog. Benchmark 50,000 realistic products and verify p95 < 200 ms; barcode lookup < 50 ms, using the recorded ADR benchmark method.
- **E3.9 Duplicate merge:** identify duplicate by normalized name/barcode/SKU; require confirmation; archive duplicate, preserve alias redirect, transfer remaining stock via explicit movements, and preserve all historical document lines and posted journal references. Verify duplicate IDs cannot be used to bypass tenant checks.
- **E3.10 Import/export:** test valid and invalid rows, duplicate skip/update/create choices, Arabic template, chunk boundaries, large import, interrupted import, and row-level error report. No silent partial import or permission-bypassing export is allowed.
- **E3.11 Barcode labels:** print selected products and receipt-based batches in Code128/EAN13 with Arabic text; verify correct unit/variant barcode and no cross-product label substitution.
- **E3.12 VAT engine:** test standard/exempt/zero-rated items, inclusive/exclusive prices, rate effective-date boundaries, mixed tax classes, tax per line, odd-cent rounding, purchase and sale calculation, and exact invoice-total invariant. Changing a rate must not retroactively alter posted documents.
- **E3.13 Scale barcode parser:** test valid/invalid prefix, item-code mapping, check digit, decimal positions, weight barcode, price barcode, unknown product, malformed length, and Arabic/Western digit handling. A price barcode must preserve its exact encoded line total after quantity rounding.
- **E3.14 Cable-roll foundation (pilot-required):** verify roll IDs/barcodes, source receipt/supplier, warehouse, original and remaining length, cost basis, status transitions, and immutable roll-history data. The full partial-cut workflow is tested in `E6.13`.

### E.5 Phase 4 — Accounting core

- **E4.1 Chart of accounts and mapping:** seed the default template twice without duplicates. Map each system role/cash-account type to valid GL accounts; reject inactive, incompatible, or cross-business mappings.
- **E4.2 Journal balance invariant:** accept entries where total debits equal total credits at base-currency precision; reject unbalanced, zero-only, invalid-side, invalid-account, and invalid-period entries. Rejection leaves no partial journal.
- **E4.3 Idempotent source posting:** submit the same source document posting repeatedly and via concurrent workers. Exactly one source-linked journal is committed; later retries return the original result or a clear conflict.
- **E4.4 Period and account controls:** reject posting to a closed period or inactive/unusable account. Verify timezone and fiscal-year boundaries, including a transaction near midnight in `Africa/Cairo`.
- **E4.5 Reversal:** reverse a posted journal. The original remains immutable; the reversal is balanced, linked, auditable, and nets the relevant account balances to the expected result. A second reversal is blocked unless a separately approved correction flow exists.
- **E4.6 Opening balances:** post opening cash, bank, wallet, customer, supplier, and stock balances. The opening entry balances. Re-running the wizard cannot duplicate balances; correction requires an explicit reversal/re-entry.
- **E4.7 Posting matrix:** verify every matrix row for sale, return, purchase, payment, receipt, expense, transfer, advance, cheque state, custody, and refund against the accountant-reviewed Dr/Cr rule. A transfer is P&L neutral; fees are separately expensed.
- **E4.8 Traceability:** from every journal line, navigate to its source; from the source, navigate to the journal. Missing or unauthorized source records must show a safe status without exposing foreign data.
- **E4.9 Rounding:** test multi-line entries with fractional tax/discount allocations and odd cents. Journal totals must balance exactly and match the posted source document.

### E.6 Phase 5 — Parties, cash accounts, payments & ledger engine

**Payment and allocation cases**

- **E5.1 Split payment:** post a 5,000 EGP invoice as 2,000 cash to Main Cashbox, 2,000 InstaPay to InstaPay Account, and 1,000 Vodafone Cash to Vodafone Cash Wallet. Invoice paid total is exactly 5,000; remaining is zero; exactly three destination movements exist; each links to the same payment/invoice context; GL is balanced.
- **E5.2 Manual wallet-entry honesty:** record InstaPay/Vodafone Cash with amount, selected receiving account, optional reference/receipt. Status says staff-entered/recorded, never provider-verified. No fake gateway request or fabricated confirmation is generated.
- **E5.3 Partial payments across dates:** receive 1,000 today and 500 later using a different method/account. Invoice paid is 1,500; outstanding is exact; movements preserve their actual payment times and destinations; statement shows both receipts.
- **E5.4 Overpayment:** receive 1,100 against a 1,000 invoice. Allocate only 1,000 to the invoice; retain 100 as unapplied customer credit/liability. Later allocate the 100 to another invoice explicitly and audit both operations. Never count the excess as additional sales revenue.
- **E5.5 One receipt, multiple invoices:** allocate one 3,000 receipt as 1,000 to invoice A and 2,000 to invoice B. Each invoice and the receipt show correct allocations; the account ledger has one 3,000 inflow, not duplicated inflows.
- **E5.6 Accrual versus cash:** credit sale creates receivable and no cash movement. Unpaid expense creates expense/payable and no cash movement. Later receipt/payment creates the movement once and clears the corresponding balance.
- **E5.7 Refund source:** cash refund requires a selected paying account and links to the original payment/return when known. Customer-credit refund creates a credit liability/credit balance but no false cash outflow.
- **E5.8 Allocation boundaries:** prevent allocation above available payment, above invoice outstanding, or across a different business/currency without a supported conversion flow. Reversing an allocation restores the correct unapplied amount without duplicating the receipt.
- **E5.21 Request fingerprint:** same idempotency key and canonical request payload returns the original result; same key with different payload or operation scope returns HTTP 409 and no second posting. Verify concurrent requests race safely and stored request hash is not exposed unnecessarily.
- **E5.9 Duplicate and retry safety:** double-click, HTTP retry, queue retry, duplicated idempotency key, and parallel receipt requests cannot duplicate payment, allocation, account movement, or journal. A duplicate external reference follows configured warning/block behavior.
- **E5.10 Payment reversal:** reverse a payment after posting. Preserve original payment/movement; create linked reverse movement and journal; recompute invoice paid/remaining and party statement. Reversing a reversal must follow explicit permissions and rules.

**Cash-account ledger and transfer cases**

- **E5.11 Account ledger arithmetic:** for each account, opening balance + posted inflows − posted outflows equals the displayed/running balance for deterministic posting order. Draft, pending, voided, and reversed states are treated exactly according to the ledger rules.
- **E5.12 Statement search and invoice context:** searching an invoice number finds receipts/collections even when paid days later or split across accounts. Each row exposes permitted invoice date, payment date/time, invoice amount, amount received, paid-to-date, remaining amount, counterparty, employee, method, and destination account.
- **E5.13 Negative-balance policy:** block or allow overdraft according to account configuration and permission. Two simultaneous outflows cannot both pass by reading the same stale balance when their combined amount breaches the limit.
- **E5.14 Paired internal transfer:** transfer 1,000 from physical cashbox to InstaPay wallet. Create atomic outflow/inflow legs with equal amounts and zero P&L effect. Transfer reversal reverses both legs. A transfer fee is a separate expense/movement/journal.
- **E5.15 In-transit transfer:** dispatch without confirmed receipt. Source outflow and in-transit balance are visible; destination is not overstated until receipt confirmation. Failed/cancelled transfer uses the documented reversal path and preserves audit history.
- **E5.16 Approval and maker-checker:** thresholds trigger approval for transfer, payout, adjustment, and reversal. Unauthorized/self-approval is rejected when policy forbids it. Approval includes reason, actor, time, and audit record.
- **E5.17 Reconciliation matching:** match statement items by reference/date/party/amount with user confirmation. Matching by amount alone must not auto-confirm. Unmatched, duplicate, and partial items remain visible; approved adjustment uses a new document/movement.
- **E5.18 Bidirectional linked records:** verify both directions for account → movement → payment/receipt → invoice(s) → party statement → stock movement → return → journal → attachment/audit. Missing/archived/cancelled records show explicit state. Every target enforces its own permission.
- **E5.19 Account-scope leakage:** a user who can see one account cannot infer another account's balance or movements via totals, search, exports, relation panels, crafted IDs, or page props.
- **E5.20 Account lifecycle:** an account with posted history cannot be deleted or have branch/type retroactively changed. Freeze/archive prevents new use but preserves statement history. Replacing an account requires an explicit transfer/opening workflow.

### E.7 Phase 6 — Warehouses, inventory, reservations

- **E6.1 Stock ledger invariant:** every receipt, sale, return, adjustment, transfer, and reversal creates source-linked append-only stock movements. On-hand quantity equals the movement-derived balance; the projection table matches the ledger.
- **E6.2 Opening stock:** opening stock records quantity and cost, creates the appropriate inventory journal, and reconciles to inventory GL. Re-running import/wizard cannot duplicate opening stock.
- **E6.3 Adjustment permissions and reasons:** positive/negative adjustment requires allowed reason and permission; approval threshold applies. Shortage routes to business loss or employee receivable according to setting, with corresponding journal.
- **E6.4 Warehouse transfer:** create → approve → dispatch → receive. No destination receipt can exist without source dispatch. Partial receipt, damaged/quarantined quantities, cancellation, and reversal preserve movement history.
- **E6.5 Stock count:** snapshot, count, variance review, approval, and apply. Repeated apply/double-click cannot duplicate adjustment. Partial count does not change uncounted items.
- **E6.6 Moving weighted average:** verify cost after receipts at different prices, partial sale, linked return using original sale-line cost snapshot, no-invoice return using current average cost, late receipt, and explicit cost adjustment. Posted historical sale cost is not rewritten.
- **E6.7 Negative stock disabled:** selling beyond available stock is rejected before posting and leaves no invoice, movement, or journal.
- **E6.8 Negative stock enabled:** sale is allowed only under setting; cost is flagged provisional and subsequent receipt creates the documented cost correction. No silent retroactive edit of posted sale history.
- **E6.9 Reservations:** on-hand, reserved, and available quantities calculate correctly. Expired/cancelled order releases reservation once. Parallel checkouts cannot reserve/sell more than allowed available stock.
- **E6.10 Concurrent last unit:** run two sales/reservations against the last unit. At most one succeeds when negative stock is disabled; the other gets a clear conflict and no partial posting.
- **E6.11 Reconciliation and repair:** deliberately corrupt a balance projection in test environment. Drift report identifies the difference; repair creates explicit movement/rebuild evidence and never silently overwrites the authoritative ledger.
- **E6.12 Item card:** filter by product, warehouse, date, movement type, and source. Running quantity and valuation match the stock ledger; each row drills to the source and journal where applicable; export respects permissions.
- **E6.13 Cable-roll partial-cut pilot tests (required):** create a 100 m roll, sell/cut 15 m, confirm 85 m remains; reject a cut larger than remaining length; maintain roll identity through transfer; track damage/scrap/return explicitly; concurrent cuts cannot oversell the remnant. Cable partial-cut capability is required in this electrical-shop pilot.

### E.8 Phase 7 — Purchasing, RMA, supplier pricing

- **E7.1 Purchase lifecycle:** draft purchase can be edited; posting creates exactly one payable/stock receipt/journal according to payment terms. Posted purchase is immutable and correction uses reversal/return.
- **E7.2 Cash, partial, and credit purchases:** test fully paid, part paid, and unpaid purchase. Only actual payment produces an account outflow; payable balances and payment allocations remain correct.
- **E7.3 Partial receiving:** receive less than ordered, then receive remainder. Stock and payable quantities/costs reflect received goods only; duplicate receipt cannot add stock twice.
- **E7.4 Freight and handling allocation:** allocate freight by value (default) and by quantity (when selected); verify per-line cost and weighted average after rounding. Sum of allocated freight equals source freight exactly; no cent is lost or created.
- **E7.5 Purchase discount/tax:** test line and invoice discounts, inclusive/exclusive VAT and mixed tax classes. Reconcile supplier payable, input VAT, inventory, and expense/clearing accounts according to configured policy.
- **E7.6 Purchase return limits:** reject return quantities above received/available-to-return quantities. Returned goods move to the correct warehouse/state and reverse payable/stock/tax/cost correctly.
- **E7.7 Supplier price comparison:** compare latest and historical supplier prices by product and unit. Do not compare incompatible units or currencies without explicit normalized conversion; imported supplier codes map to the correct product.
- **E7.8 RMA outcomes:** run replace, credit, repair, and reject outcomes. Each produces the right quarantine/stock/receivable/payable or expense effect and retains supplier reference, attachment, and history.
- **E7.9 Failure and retry:** inject failure after stock receipt but before journal/payment completion; assert total rollback. Retrying the same request creates one purchase/receipt only.

### E.9 Phase 8 — Sales, POS, orders, deposits, returns

- **E8.1 Authoritative pricing:** submit a forged client price, discount, tax amount, or total. Server recomputes or rejects it using the price list, unit, customer/group, quantity break, discount policy, VAT configuration, and rounding rules.
- **E8.2 Odd-cent discount/tax cases:** use multiple lines, mixed inclusive/exclusive tax, different tax classes, and invoice-level discounts. Verify pro-rata allocation, largest-line remainder rule, per-line rounding, exact sum of lines = invoice total, and balanced journal.
- **E8.3 POS item input:** test barcode scan, Arabic normalized search, aliases, scale weight/price barcode, variants, per-unit pricing, fractional quantities, held carts, multiple open carts, customer changes, and keyboard shortcuts. A failed/unknown scan must not add a wrong product.
- **E8.4 Destination account required:** each payment split displays and records its receiving account. Wallet receipts cannot silently default to physical cashbox. Printed receipt shows method, amount, and masked destination name without sensitive wallet details.
- **E8.5 Split/partial/credit checkout:** cover E5.1–E5.10 through the actual POS screen as well as the underlying service. Verify cash change due and invoice outstanding values.
- **E8.6 Below-cost and price-floor controls:** exercise allow, warn, block, and manager-approval policies. A cashier cannot bypass the price floor or discount limit through crafted requests or client-side edits.
- **E8.7 Discount approval:** exceed cashier discount limit. Require authorized manager approval/PIN or approver login per configuration; capture approver, reason, and timestamp. Reject unauthorized approval.
- **E8.8 Credit control:** test credit limit, overdue balance threshold, block, warning, and manager override. Walk-in customer cannot receive credit.
- **E8.9 Last sale price:** show the correct customer's last price, date, quantity, average, and last three prices for the same product/unit. Another customer's history must not leak.
- **E8.10 Quotation conversion:** draft → sent → accepted/expired/rejected; revisions preserved. Convert accepted quotation to order/invoice without duplicating quantities, prices, or discounts.
- **E8.11 Deposit and order lifecycle:** record deposit as customer advance in selected account; confirm order; partially fulfill; create invoice(s) applying the advance; fulfill remainder. Outstanding advance and order balance reconcile at each step.
- **E8.12 Deposit cancellation:** test refund, permitted forfeiture/fee, and cancellation approval. The original deposit remains traceable; refund uses explicit source account or credit liability, never an invented cash outflow.
- **E8.13 Returns with invoice:** enforce returnable quantity; linked return uses original sale-line cost snapshot; restore/reclassify stock by disposition; reverse revenue, discount, VAT, and COGS correctly.
- **E8.14 Returns without invoice:** apply configured policy and permission; value at current average cost; require reason and audit. Prevent duplicate or excessive no-invoice returns.
- **E8.15 Exchange:** process return plus new sale as linked documents. Verify each side's stock, payment/refund/extra collection, tax, and journals; net due is exact.
- **E8.16 Cancellation/correction:** posted invoice cancellation creates reversal with reason and permission; cannot hard-delete or edit posted lines. Closed period blocks unauthorized backdated correction.
- **E8.17 Profit visibility:** invoice/line profit uses cost snapshot and is visible only to permitted roles. Unauthorized page props, exports, and APIs do not expose cost or profit.
- **E8.18 Conditional advanced checkout extensions:** if advanced promotions are enabled, verify eligibility, priority, exclusive/stacking rule, snapshot, savings, removal permission/reason, and cost-floor protection; if delivery is enabled, verify status transitions, proof, failed delivery, stock return, and fee/expense treatment. Deferred modules must not appear as active.
- **E8.19 Basic warranty pilot:** create a warranty registration/card from an eligible invoice/product; verify customer and source invoice linkage, serial/lot when available, coverage dates/terms, lookup/search, claim-status changes, permission, and audit; historic warranty data is not silently overwritten. Full service parts/labor tests only apply when the Phase 16 service module is enabled.

### E.10 Phase 9 — Cash, expenses, cheques, collections, day close, custody

- **E9.1 Physical cash isolation:** open and close a physical drawer session. Only movements assigned to that drawer are counted; InstaPay, Vodafone Cash, bank, and card clearing balances never enter the physical cash count.
- **E9.2 Blind count and variance:** cashier cannot see expected amount during blind count where configured. Variance is calculated, reviewed, approved, and routed to business loss or employee receivable per setting. A cashier cannot approve their own variance when prohibited.
- **E9.3 Handover:** outgoing cashier submits count; incoming cashier confirms their count. Store both identities and timestamps. Previous close/handover history is immutable and visible to authorized users.
- **E9.4 Wallet/bank reconciliation:** reconcile e-wallet/bank independently with statement lines. Matching by amount alone never automatically confirms a line; unmatched and duplicate items remain visible.
- **E9.5 Expense accrual/payment:** create paid, partially paid, and unpaid expenses. Expense recognition and payment movement are separated; subsequent payments use selected account and cannot duplicate the outflow.
- **E9.6 Recurring expenses:** generate scheduled expense once per due occurrence. Retry/overlapping scheduler workers cannot duplicate an occurrence; pause/resume and changes preserve audit history.
- **E9.7 Other income/drawings/capital:** verify each category posts to the correct account and GL and is not misclassified as sale revenue, expense, or internal transfer.
- **E9.8 Cheque lifecycle:** test received → in hand → deposited → collected; also bounced, returned, endorsed, cancelled, and supplier-issued flows. Every transition has correct journal/account effect; bounced cheque reverses receipt/restores receivable and optionally records fee; duplicate transition is blocked.
- **E9.9 Collections and promises:** overdue worklist uses correct aging and branch/salesperson filters. Promise-to-pay, call notes, broken-promise status, reminder history, and WhatsApp/SMS/email action record are correct. Sending a reminder does not claim delivery without provider confirmation.
- **E9.10 Auto-block policy:** overdue/credit-limit rules block credit sale as configured; manager override is permissioned and audited. Cash sale policy remains as configured and is not accidentally blocked.
- **E9.11 Custody:** issue cash to employee, settle with expense receipts/attachments, return balance or carry it, and view employee statement. Repeated settlement cannot duplicate expenses or returns.
- **E9.12 Advances and shortages:** issue advance, record repayments, and charge approved cash/stock shortage to employee receivable or business loss per setting. Reconcile employee balance with GL.
- **E9.13 Day close:** totals by account and method reconcile to underlying movements, allocations, and GL. Transfers are labelled non-revenue/non-expense; opening/closing/variance are correct. Backdated postings after close require permission and create audit evidence.
- **E9.14 Account-level drill-down:** from each day-close total, open the filtered movement list and source documents. A user lacking source permission cannot see protected details.

### E.11 Phase 10 — Reports, dashboard, alerts, anti-fraud, owner digest

- **E10.1 Dashboard reconciliation:** sales, collections, expenses, receivables, payables, profit, and each individual cash/bank/wallet/custody account balance match their source ledgers for the selected business/branch/date range.
- **E10.2 Accrual versus cash labels:** run equivalent reports under accrual and cash basis. Labels and totals make the basis explicit; unpaid transactions do not appear as cash movement.
- **E10.3 Timezone boundaries:** test transactions around midnight and month/year boundaries in `Africa/Cairo`; date filters include exactly the intended local day and do not shift due to UTC storage.
- **E10.4 Drill-down:** every dashboard tile/chart/report total opens the exact filtered rows used to calculate it. Sum of detail rows equals displayed total; filters survive navigation where specified.
- **E10.5 Account and tenant permissions:** reports, charts, exports, scheduled digests, and queued export downloads enforce tenant, branch, and individual-account visibility.
- **E10.6 Alerts:** trigger each configured alert (low/out stock, negative stock, due/bounced cheque, overdue, credit limit, RMA, custody, variance, discount, below-cost sale, missed backup). Verify threshold, recipient scope, de-duplication, read/unread, deep link, and no false alert after condition clears.
- **E10.7 Anti-fraud reports:** produce rows for cancellations, price overrides, high discounts, no-invoice returns, after-hours activity, cash variance, duplicate references, reversals after close, outside-session transactions, and manual stock adjustments. Each row drills to audit evidence; suspicion score remains informational.
- **E10.8 Owner digest:** daily/weekly digest respects recipient schedule and permissions, calculates totals from the right period, separates payment methods/accounts, and does not include hidden sensitive data. WhatsApp share-ready text is not represented as sent automatically.
- **E10.9 Large exports:** queue large exports, authorize at request and download, expire temporary links, clean up temp files, and handle job retry without duplicate or cross-tenant files.

### E.12 Phase 11 — Financial statements & period close

- **E11.1 Trial balance:** total debits equal credits for selected period/business/branch/currency view. Drill-down reaches journal lines and sources.
- **E11.2 Financial statements:** income statement and balance sheet reconcile with GL; cash-flow statement classifies movements according to documented accounting policy. Report filters and period boundaries are consistent.
- **E11.3 Sub-ledger reconciliation:** customer/supplier balances, customer advances, inventory valuation, cheques, employee custody/receivables, and every cash/bank/wallet account reconcile to mapped GL control accounts.
- **E11.4 Exception detection:** inject missing/duplicate source posting, orphan allocation, allocation greater than payment, reversal without reverse journal, and wrong branch/currency mapping. Reconciliation center detects each and links to the source.
- **E11.5 Approved correction:** resolve a discrepancy only via reviewed reversal/adjustment document. Verify no direct balance overwrite or silent SQL correction is used by application workflows.
- **E11.6 Period close/reopen:** close period, reject unauthorized posting/reversal/backdating, reopen only with permission/reason/audit, and verify year-end closing entries do not duplicate on retry.
- **E11.7 Accountant review:** record qualified accountant review of posting mappings/statements before V1 sign-off; unresolved accounting assumptions remain visible as blockers.

### E.13 Phase 12 — UX hardening, security, PDPL, hourly backups & DR

**UX, security, and data handling**

- **E12.1 Full localization audit:** walk every screen in Arabic and English; verify RTL component order, input direction, number/date/currency formatting, validation, print preview, and no untranslated user-facing strings.
- **E12.2 Printing/sharing:** verify A4 and 80 mm receipt totals, Arabic glyph rendering, split payment methods, masked account names, tax/discount detail, barcode labels, and correct page breaks. Shared PDF/WhatsApp links target the correct document and enforce authorization/expiry.
- **E12.3 Attachments UI:** upload/view/download/delete allowed files for purchases, payments, transfers, expenses, cheques, and RMA. Verify permission and tenant checks on every entry point.
- **E12.4 PWA owner view:** install and open the read-only mobile dashboard, alerts, reports, and approval actions. Confirm no offline POS or unauthorized write capability is exposed.
- **E12.5 Connectivity tolerance:** interrupt network during cart editing and payment submission. Preserve unsent cart safely, show connectivity/pending/error states, and retry with idempotency; never claim a transaction posted until confirmed by server.
- **E12.6 Sandbox isolation:** demo/training records are clearly marked and excluded from real financial, stock, and owner reports; sandbox actions cannot post to live business data.
- **E12.7 Security review:** dependency audit, secure headers, rate limits, file-upload abuse, IDOR, tenant/branch/account isolation, secrets scan, and penetration-style tests pass. No secrets appear in logs, commits, or browser storage.
- **E12.8 PDPL review gate:** data inventory, privacy notice, marketing consent, access logs, retention, and export/anonymization workflow are reviewed by qualified legal counsel. Anonymization must preserve legally required accounting records; no legal-compliance claim without review.

**Hourly backups, restore, and disaster recovery**

- **E12.9 Hourly cadence:** every enabled tenant has one recoverable restore point per hour under normal operation. Verify the intended and actual time, status, and latest successful point. Pause requires explicit RPO warning and audit.
- **E12.10 Missed-run catch-up:** stop the scheduler/application across a scheduled interval, restart it, and verify missed hour is detected, catch-up is attempted, delay/gap is visible, and alert is raised. A missed run must never be displayed as successful.
- **E12.11 Distributed lock/idempotency:** start two workers for the same tenant/hour and retry after timeout. Only one accepted backup point exists; neither worker corrupts or forks the backup chain.
- **E12.12 Snapshot consistency:** create linked database records and attachments during backup. Restore proves the DB snapshot and attachment manifest represent a consistent point without broken links.
- **E12.13 Encryption and key separation:** verify backup is encrypted before upload; tenant-scoped data-encryption keys are isolated; key material is not stored beside backup objects; sessions, caches, OAuth secrets, and raw encryption keys are excluded.
- **E12.14 Integrity verification:** tamper with or remove a test backup object/attachment. Checksums and manifest detect corruption; backup is not marked successful until upload, verification, and manifest persistence finish.
- **E12.15 Tenant isolation:** Customer A's backup destination, manifest, keys, and restore process never include Customer B data. An unauthorized operator/user cannot decrypt another tenant's backup.
- **E12.16 Provider failure handling:** test OAuth revocation/expiry, wrong scope, deleted destination, quota exhaustion, API rate limit, and network interruption where applicable. Verify clear failure status, retry/backoff, alert, audit, and no false success.
- **E12.17 Retention:** run retention against hourly/daily/monthly restore points. Delete only eligible points; preserve required full/incremental chains and newest known-good restore point. Report storage use and deletions.
- **E12.18 Staging restore:** restore selected point in staging. Verify schema, tenant, attachments, sample stock/payment/GL records, manifest, and reconciliation before offering production restore.
- **E12.19 Production restore safeguards:** require authorized Owner/support and 2FA; show RPO/affected-record preview; create pre-restore backup; acquire read-only maintenance lock; restore atomically/blue-green; run post-restore integrity checks.
- **E12.20 Injected restore failure:** force a restore failure after partial progress. System rolls back to pre-restore state, restores service safely, records full audit, and reports the actual outcome.
- **E12.21 Recovery-point claim:** demonstrate that normal operation can recover to the last successful hourly restore point (RPO target ≤ 1 hour). Downtime gaps are explicitly reported rather than hidden.
- **E12.22 Google Drive release gate:** automatic Drive backup remains disabled/feature-flagged until written Google consent and required OAuth/security verification are documented. Test the approved object-storage fallback independently; its success must not be described as Google Drive integration success.
- **E12.23 Drive tenant lifecycle (only after approval):** each business connects its own account/folder with narrow scopes and server-side encrypted tokens; verify test upload, quota/health, disconnect/revocation, token deletion, and preservation of customer-owned Drive files. Never expose tokens in browser/logs.
- **E12.24 Performance and observability:** load-test the roadmap volumes (50,000 products and 1,000,000 movements), review p95/slow queries, verify indexes, request IDs, structured logs, health checks, and actionable error reporting. Do not invent a latency target where the roadmap has not specified one.

### E.14 Phase 13 — Withholding/stamp taxes & e-invoice

- **E13.1 Effective-dated tax rules:** a document before and after a rule's effective date uses the correct configured rule. Posted historic documents retain their original tax calculation.
- **E13.2 VAT return reconciliation:** return report ties to tax sub-ledger and GL input/output VAT accounts; mixed rates, credit notes, and returns reconcile.
- **E13.3 Withholding/deduction:** test supplier/contractor payment and customer receipt cases, certificate reference, tax-credit balance, and journal. Reject unsupported rule combinations instead of guessing.
- **E13.4 Stamp duty:** verify configured applicability, effective date, calculation, journal, and report; rates remain configuration, not hard-coded.
- **E13.5 E-invoice adapter:** test only approved sandbox/provider. Validate credential vault, payload mapping, idempotent submission, retry, polling, external ID, approved/signed status, and rejection handling.
- **E13.6 Integration failure:** timeout/retry or duplicate webhook cannot duplicate external submissions, invoices, or journals. Invalid signature or unknown external status is rejected/logged safely.
- **E13.7 Tax reporting/export:** exported filing/review data matches source documents and GL, applies permissions, and clearly identifies estimates/incomplete data. Accountant review remains mandatory.

### E.15 Phase 14 — Foreign currency & landed cost

- **E14.1 Exchange-rate history:** save multiple effective-dated rates; each document retains the rate used at posting. Updating today's rate does not mutate historic documents.
- **E14.2 Foreign purchase/payment:** purchase in foreign currency, partial settlement in foreign currency, and settlement in base currency. Supplier balance is correct in original and base currency; payment allocation does not mix currencies silently.
- **E14.3 Realized FX:** settle an invoice at a different rate and verify realized gain/loss journal. Partial settlements calculate only on the settled portion.
- **E14.4 Unrealized revaluation:** run period-end revaluation, verify gain/loss, then verify reversing entry in the next period. Re-running the same revaluation is idempotent.
- **E14.5 Inventory cost basis:** receipts are capitalized into base currency at their transaction rate; moving weighted average is correct across rate changes and partial sales.
- **E14.6 Landed cost allocation:** allocate freight/customs/insurance/etc. by value, quantity, weight, and volume. Verify allocation totals exactly equal source cost after rounding and the chosen method is auditable.
- **E14.7 Goods partly sold:** apply landed cost after part of the receipt has sold. Remaining inventory and already-sold quantities receive explicit documented cost adjustments; posted source history is not rewritten.
- **E14.8 Reconciliation:** verify inventory valuation, landed-cost clearing, FX gain/loss, payables, and trial balance remain balanced after every scenario.

### E.16 Phase 15 — Installments, projects/BOQ, consignment (conditional)

- **E15.0 Scope gate:** for each submodule, confirm Section 6 decision. If not approved, mark it out of current scope and ensure no unfinished UI is presented as production-ready.
- **E15.1 Installment schedule:** generate schedule from down payment, count, interval, grace, and configured fee policy. Verify rounding remainder allocation, dates, due/overdue transitions, and total schedule = contract balance.
- **E15.2 Installment payments:** allocate cash/bank/wallet payments to one or more installments; support partial, early settlement, late fee, and restructure. Account movements, customer balance, installment ledger, and GL reconcile.
- **E15.3 Installment safety:** reject over-allocation and duplicate payment; permissions govern fee override/restructure/write-off. Do not implement interest/fees contrary to the approved business/legal/accounting policy; ambiguous policy is a blocker.
- **E15.4 BOQ lifecycle:** create project and BOQ, convert to quotation/order, progressively fulfill; ordered = delivered + remaining under documented rules. Returns reduce delivered quantities correctly.
- **E15.5 Project accounting:** link invoice, return, receipt, payment, and expenses to project; project statement/profit reconciles without double-counting receipts or transfers. Closing project blocks unauthorized new activity.
- **E15.6 Consignment receipt:** receive stock into consignment warehouse without creating an ordinary payable. Identify supplier ownership and agreed cost.
- **E15.7 Consignment sale/return:** sale creates payable to consignor at agreed cost; unsold return reduces consignment stock; settlement clears payable. Stock, payable, reports, and journals reconcile.

### E.17 Phase 16 — Advanced modules & SaaS (conditional / pilot-led)

- **E16.1 Product suggestions:** substitute/complement suggestions appear only under configured triggers; cashier selects manually. System never silently replaces an item or changes cart price/quantity.
- **E16.2 HR/payroll:** if approved, attendance, payroll, commissions, custody/advance deductions, approvals, and payroll journals reconcile to employee and GL accounts. Role restrictions protect salary data.
- **E16.3 AI supplier-invoice import:** feed clear, blurry, rotated, incomplete, and mismatched invoice samples. Extraction creates only a Draft; confidence/uncertain fields are visible; human review is mandatory; no auto-post or invented missing values.
- **E16.4 Advanced inventory:** if enabled, batch/expiry, serial/IMEI, loyalty, bundles/kits, and wholesale tiers preserve stock movement, cost, traceability, and permission invariants.
- **E16.5 Full offline POS:** only if approved, test offline order capture, device identity, retry, duplicate submission, conflict resolution, server reconciliation, and recovery after device loss. Offline data must not silently overwrite a newer server posting.
- **E16.6 Multi-branch consolidation:** transfer and consolidate branch balances/reports without double-counting internal transfers or mixing currencies; branch access and approval remain enforced.
- **E16.7 SaaS tenant provisioning:** create, suspend, restore, and close tenants. Verify isolation of DB rows, files, jobs, cache keys, search indexes, exports, backups, and support tooling.
- **E16.8 Platform support access:** support access is time-limited, explicitly authorized, least-privilege, visible/audited, and cannot silently impersonate a tenant owner.
- **E16.9 API/webhook security:** versioned API permissions, OpenAPI contract, signed webhook verification, replay protection, idempotency, rate limits, and tenant isolation pass. Invalid signatures and replayed events cannot create transactions.

### E.18 End-to-end shop scenarios (run as complete journeys)

These scenarios validate that modules work together. Run them after the relevant phases are complete and again before pilot/V1 sign-off.

**E2E-A — Electrical-supplies purchase to sale and return**
1. Create supplier and a cable product whose base unit is meter and purchase unit is roll.
2. Receive a 100 m roll at a documented purchase cost; allocate freight according to the configured method.
3. Verify stock ledger, roll identity (if enabled), weighted-average cost, supplier payable, inventory valuation, and journal.
4. Sell 15 m to a customer (cash or credit according to test variant); verify unit pricing, quantity, cost snapshot, stock movement, and receipt/receivable.
5. Return part of the sale with the invoice; verify the original sale-line cost snapshot and correct stock disposition.
6. Reconcile stock, customer balance, cash/account movements, supplier payable, and trial balance. No historic posted line is rewritten.

**E2E-B — Split payment and later collection**
1. Create a 5,000 EGP invoice and settle 2,000 cash, 2,000 InstaPay, and 1,000 Vodafone Cash to three distinct accounts.
2. Create a second credit invoice; record a partial collection on a later date using another destination account.
3. Open each account statement, the customer statement, invoice payment tab, movement detail, and GL journal in both navigation directions.
4. Verify each movement appears once, manual wallet status is honest, totals reconcile, and unauthorized users cannot access protected linked details.

**E2E-C — Physical cash close and wallet reconciliation**
1. Open a physical drawer with float, perform cash sales/collections, safe drop, and payout; separately receive InstaPay/Vodafone Cash.
2. Close the physical drawer using the configured count mode; reconcile wallets independently.
3. Handover to another cashier and review day-close report.
4. Verify drawer count excludes wallets, transfers are P&L neutral, variances follow policy, and totals tie to movements and GL.

**E2E-D — Concurrent stock and payment operation**
1. Set one item to one available unit and an account balance close to its configured overdraft limit.
2. Submit two concurrent sales for the last unit and two concurrent outflows against the same account.
3. Verify stock and balance rules allow only valid operations; losing requests return clear conflicts; no duplicate/partial documents or journals remain.
4. Retry requests with the same idempotency keys and confirm no second posting occurs.

**E2E-E — Backup, restore, and post-restore verification**
1. Create known products, stock movements, invoices, split payments, customer/supplier balances, attachments, and journals.
2. Run an hourly backup and verify successful upload, manifest, checksum, and tenant key separation.
3. Restore to staging and reconcile known record counts, attachment links, stock, account balances, party balances, and trial balance.
4. Inject a restore failure and prove rollback; then run a successful approved restore workflow and record RPO/actual recovery point.
5. Verify Google Drive remains disabled unless its explicit release gate has been satisfied.

### E.19 Minimum sign-off record

For every phase, the verification report must include:

| Field | Required evidence |
|---|---|
| Phase and F-IDs | Exact phase and every feature ID covered |
| Test IDs | All applicable Appendix E test IDs and Section 4.3 regression scenarios |
| Test layers | Unit, feature/integration, browser/E2E, concurrency, security, reconciliation as applicable |
| Commands | Exact commands executed in this session, with actual exit status |
| Results | Passed/failed/skipped counts; skipped tests require reason and approval |
| Reconciliation | Stock, cash/bank/wallet, parties, advances, cheques, inventory valuation, and GL checks applicable to the phase |
| Security | Tenant, role, branch, warehouse, and account-scope results applicable to the phase |
| Defects | Open failures, severity, root cause, owner, and blocker status |
| Evidence | Test names/output locations, migration status, and relevant files changed |
| Decision | `Verified`, `Blocked`, or `Not verified`; never infer `Verified` from implementation alone |

**Phase acceptance rule:** a phase passes only when its original phase Gate, Section 0 completeness contract, Section 4.2 verification protocol, Section 4.3 regression scenarios applicable at that point, and every applicable test in this Appendix E pass. A skipped or unverified acceptance item blocks the phase unless the user explicitly approves a documented scope/blocker decision. No phase is passed solely because the UI looks complete.


## Appendix F — Engineering reference links and implementation notes

These links are background references for the Phase 0 ADRs. Re-check the applicable version during implementation; references do not override the fixed decisions in this roadmap.
- MySQL InnoDB deadlocks: https://dev.mysql.com/doc/refman/8.4/en/innodb-deadlocks.html
- MySQL handling deadlocks and consistent lock order: https://dev.mysql.com/doc/refman/8.4/en/innodb-deadlocks-handling.html
- MySQL InnoDB error handling and transaction retry considerations: https://dev.mysql.com/doc/refman/8.4/en/innodb-error-handling.html
- MySQL ngram full-text parser: https://dev.mysql.com/doc/refman/8.4/en/fulltext-search-ngram.html
- QZ Tray browser/local printing documentation: https://qz.io/docs
- Egyptian Tax Authority official portal (verify current e-invoice/tax rules here before Phase 13): https://www.eta.gov.eg/

**Version 3.4.2 change log:** added mandatory Acceptance ID traceability to prompts/ledger; Alpha Pilot required test mapping; Phase 0 default decisions and additional confirmation checklist; centralized locking/idempotency/request hash guidance; historical unit conversion snapshots; hybrid Arabic search constraints; browser-based 80 mm printing default; six additional operational safety decisions; basic pilot warranty tracking; cable-roll partial cutting confirmed pilot scope; promotions/delivery/full-service scope defaults; and corrected ambiguous conditional feature IDs.
