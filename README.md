# DukkanOS

Integrated accounting + POS + inventory web application for small/medium shops in Egypt.
Pilot: an electrical-supplies shop. Must also fit grocery and general retail.

**Strategy: single shop first, SaaS-ready later.** Build and validate for ONE business
with real daily use. Schema is tenant-ready from day one; no subscription/SaaS-admin
features until Phase 16.

## Source of truth (read in this order)

1. `DukkanOS_ROADMAP_v3.4.2.md` — product scope, phase order, fixed decisions,
   feature completeness, acceptance tests (Appendix E), go/no-go gates. **Authoritative.**
   Older roadmap versions are archive/reference only and must not be used as parallel
   implementation instructions.
2. `00_AI_AGENT_RULES.md` — AI-agent workflow, session setup, feature execution,
   reporting, handoff.
3. `DukkanOS_TECHNICAL_BASELINE_v1.0.md` — technology stack, architecture,
   package-selection rules, coding conventions, performance, security, verification.
4. `docs/adr/` — approved changes to decisions. Nothing in an ADR counts as approved
   until the project owner explicitly approves it.
5. `PROJECT_STATUS.md` and `FEATURE_LEDGER.md` — actual repository state and evidence.
   They record reality; they do not override the requirements above.

If documents conflict, stop and report the conflict. Do not silently change scope or
architectural decisions.

## Version & repository alignment (Phase 0, 1 Dec 2026)

- Canonical roadmap: **v3.4.2**. Checked `README.md` (did not exist for this repo
  before Phase 0 — this file was created by Phase 0) and `00_AI_AGENT_RULES.md`
  (50 lines, no roadmap-version reference, no conflict with v3.4.2 or Appendix E).
  No old-version references were found to update; no file was edited to resolve a
  conflict. Full report: `PROJECT_STATUS.md` § "Version and repository alignment".
- This repository was empty before Phase 0. No prior code existed to preserve.
  Phase 0 wrote planning documents only — **no application code**.

## Stack (Phase 0 decision — re-verify live at Phase 1 scaffold)

- Laravel 13.x (PHP 8.3–8.5; recommended PHP 8.4) + MySQL 8.4 LTS
- Vue 3.5 + TypeScript (strict) + Inertia.js v3 + Vite 8 + Tailwind CSS 4
- Modular monolith. No React/Angular, no microservices, no second database.
- Money `DECIMAL(18,4)`, quantity `DECIMAL(18,3)`. No floats for money. Ever.
- See `docs/phase0/05-technical-baseline-section16.md` for the full version matrix
  and dependency register.

## Completeness contract (non-negotiable)

A feature is complete only when it has: migration, domain logic in tested
Actions/Services, validation, authorization + tenant/branch scope, thin-controller /
Inertia layer, full UI screens + states, AR + EN localization with RTL verified,
audit logging, unit + feature + permission + tenant-isolation (+ reconciliation /
concurrency where applicable) tests, and docs + ledger/status updates with real
evidence. No TODOs, no stubs, no mocked data, no skipped tests in delivered work.
Work on exactly one feature ID at a time. See Roadmap Section 0.

## Repository layout

```text
DukkanOS_ROADMAP_v3.4.2.md      # canonical roadmap
DukkanOS_TECHNICAL_BASELINE_v1.0.md
00_AI_AGENT_RULES.md
PROJECT_STATUS.md                # living status + verification reports
FEATURE_LEDGER.md                # every F-ID with status + evidence
BACKLOG.md                       # ideas not in scope
docs/adr/                        # architecture decision records
docs/erd/                        # Mermaid ERDs per phase
docs/phase0/                     # Phase 0 deliverables (audit, stories, decisions, risks, plan)
docs/user-manual/                # Arabic + English user manual (from Phase 12)
app/Modules/<Module>/...         # from Phase 1 (not present in Phase 0)
resources/js/modules/<module>/...# from Phase 1 (not present in Phase 0)
```

## Getting started (F1.1 — scaffold)

Prerequisites: Docker + Docker Compose v2, PHP 8.3–8.5 with Composer 2 (for
host-side commands), Node 22+ with npm. On Windows, use portable Node only —
never touch a pinned system Node.

```sh
cp .env.example .env
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate:fresh --seed
npm install && npm run dev        # or: npm run build
# One-time per clone: enable the versioned pre-commit hook (advisory only;
# CI is the enforcement gate).
git config core.hooksPath scripts/git-hooks
```

App: http://localhost:8080 · Mailpit UI: http://localhost:8025 ·
MySQL on host port 33060 (container 3306). All passwords in `.env.example`
are dev-only placeholders.

## Current status

**Phase 0 — Discovery & decisions: APPROVED 1 Dec 2026** (gate decisions in
`PROJECT_STATUS.md` §8; all 13 ADRs Approved).
**Phase 1 — implementable work done** (F1.1 scaffold, F1.2 quality tooling,
F1.4 app shell: RTL/LTR, i18n, error pages, health endpoint, toast/confirm,
F1.5 shared Money/Quantity primitives, document numbering, audit log,
base Action, F1.6 Arabic normalizer, F1.7 production Docker
stack, deploy/backup/restore scripts, runbook).
**F1.3 CI — green on real MySQL 8.4 (1 Dec 2026):** GitHub Actions runs
all 9 jobs (Pest 273 passed on MySQL 8.4, Pint/ESLint/Prettier, PHPStan,
Vitest, vue-tsc, Vite build, migrate:fresh + seed, Composer + npm audit
with 0 vulnerabilities, Playwright E2E smoke). The E1.2 deliberate-failure
proof ran on temporary PR #1 (4 breaks each failed their own job).
Still open: E1.1's Docker half (needs a `docker compose up` run),
E1.7 (needs entities + auth + a live VPS).
**Phase 2 — gate PASSED 1 Dec 2026** (`PROJECT_STATUS.md` §29): F2.1
(authentication), F2.2 (two-factor auth, TOTP built in-house per RFC 6238),
F2.3 (business & settings), F2.4 (membership & roles — ADR-014
project-owned role model), F2.5 (tenant context), F2.6 (audit viewer),
F2.7 (attachments service), F2.8 (first-run wizard) and F2.9
(cash-account/payment-method permissions) are all done.
**Phase 3 — F3.1 (Core catalog) done** (`PROJECT_STATUS.md` §31):
hierarchical categories, brands, stock/service/variant products,
variants, flexible attributes, aliases, product images, normalised
search text. **F3.2 (Units & conversions) is done**
(`PROJECT_STATUS.md` §32): units master data, per-product unit
assignments with conversion factors, base-unit change with
factor recomputation, and the immutable unit snapshot for future
posted lines. **F3.3 (Pricing control) is done**
(`PROJECT_STATUS.md` §33): price lists, unit-keyed prices with
quantity breaks, price history, price floors, and atomic bulk
price updates with undo-by-reversal. **F3.4 (Arabic search) is done**
(`PROJECT_STATUS.md` §34): hybrid search (exact barcode /
SKU / supplier-code fast path + token-AND matching over
normalised search text + ranking), supplier product codes,
a search-text backfill command, and a search UI; benchmark
on 50,000 products meets the budgets (barcode p95 12.1 ms,
token queries p95 ≤ 105.6 ms, sqlite — MySQL 8.4
re-measurement on the VPS before the Alpha gate).
**F3.5 (Supplier product codes) is done**
(`PROJECT_STATUS.md` §35): per-supplier code + name,
ERD-shaped columns, a matcher service for supplier
invoices (F7), and a management section on the product
page. **F3.6 (Duplicate detection & merge) is done**
(`PROJECT_STATUS.md` §36): normalised-name/barcode/SKU
detection, confirmed merge with alias redirect and
supplier-code move, archived (never deleted) duplicate.
**F3.7 (Import/export) is done** (`PROJECT_STATUS.md`
§37): xlsx/csv import with preview, duplicate decisions
and a queued job, plus filtered export and an Arabic
template. **F3.8 (Barcode labels) is done**
(`PROJECT_STATUS.md` §38): hand-written Code128/EAN-13
SVG barcodes, label templates and a browser-print page
from the product selection. **F3.9 (VAT basics) is done**
(`PROJECT_STATUS.md` §39): effective-dated tax rates,
tax classes, and a pure per-line tax calculator —
VAT off by default, no rate hard-coded. **F3.10 (Scale
barcodes) is done** (`PROJECT_STATUS.md` §40): a pure
scale-barcode parser (weight sets quantity, price
locks the line total) with per-business settings. **F3.11 (Product
relations) is done** (`PROJECT_STATUS.md` §41):
substitute/complement/accessory/compatible/upgrade
links between products, ready for the POS to
surface later. **F3.12 (Cable-roll tracking) is
done** (`PROJECT_STATUS.md` §42): every physical
roll gets an ID/barcode, lengths in meters, a cost
basis, guarded statuses and an immutable history —
the foundation the cutting workflow builds on.
**F3.13 (Promotion rules) is deferred to Phase 16
by decision** (`PROJECT_STATUS.md` §43): the
advanced multi-rule engine stays out of the pilot
unless the owner explicitly pulls it forward; the
basic line/invoice discounts and quantity-break
pricing remain core (F8.1). **The Phase 3 gate
was APPROVED by the owner on 2 Dec 2026**
(`PROJECT_STATUS.md` §44): the snapshot was
pushed as `a2d5de9b`; GitHub Actions CI run #9
is in progress on that head — the "Migrate fresh
+ seed (MySQL 8.4)" job has already failed
(cause being investigated), everything else green
so far. Work proceeds one F-ID at a time.

**Phase 4 — F4.1 (Chart of accounts) is done**
(`PROJECT_STATUS.md` §45): a 38-account
Egyptian-friendly default template (seeded
idempotently from the chart page or with
`accounting:seed-chart`), parent/child tree,
explicit normal balances (Sales Returns and Owner
Drawings debit), custom create/edit/deactivate
(no delete), `accounting.manage` permission
(Owner + Manager + Accountant). E4.1's seeding
half is verified; the mapping half is F4.2. The
accountant reviewer is still TBD — an explicit
blocker on the Phase 4 gate. See
`PROJECT_STATUS.md`.

## Phase 0 deliverables

- `docs/phase0/01-repository-audit.md` — repo audit + environment state + setup plan
- `docs/phase0/02-user-stories.md` — MVP stories per persona + workflows/edge cases
- `docs/phase0/03-decisions-section2-section6.md` — Section 2 + all 23 Section 6 defaults
- `docs/erd/erd.md` — complete Mermaid ERD labelled by phase
- `docs/phase0/05-technical-baseline-section16.md` — version matrix, conventions,
  UI/tooling strategy, dependency register
- `docs/adr/` — ADR-001…ADR-013 (8 mandatory Phase 0 ADRs + core stack/tenancy/
  auth/storage/hosting ADRs), all status **Approved** (Phase 0 gate, 1 Dec 2026)
- `docs/phase0/07-risk-register.md` — risk register
- `docs/phase0/08-phase-plan.md` — realistic phase plan (Phases 0–16)
- `FEATURE_LEDGER.md` — 139 unique F-IDs, all `Not started`, mapped to Appendix E
- `PROJECT_STATUS.md` — Phase 0 output, alignment report, gate checklist

## Starting a phase (from Roadmap Section 7)

> Re-read `DukkanOS_ROADMAP_v3.4.2.md` Section 0 and Phase N, plus
> `PROJECT_STATUS.md` and `FEATURE_LEDGER.md`. Report current repo state and your
> plan (features, migrations, risks, tests). Then implement Phase N **one feature
> at a time**, finishing and verifying each completely per Section 0.1 before
> starting the next. No stubs, no TODOs, no skipped tests. First map all applicable
> Appendix E test IDs to every F-ID in the phase; for each feature, list every
> applicable Appendix E test ID (`E#.#`) in the `Acceptance IDs (Appendix E)`
> column, run and report each result (Passed/Failed/Blocked/Not Run), and attach
> real evidence. Update the phase certification table in `PROJECT_STATUS.md`
> using Appendix E.19 fields. Do not leave acceptance IDs unassigned or mark
> unrun tests passed.
