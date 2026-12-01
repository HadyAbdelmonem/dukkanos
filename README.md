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
**Phase 1 — F1.4 (App shell) done.** The Laravel 13 + Vue 3 + Inertia v3 +
TypeScript scaffold is merged into this repo; see `docs/phase1/01-f1.1-plan.md`.
Phase 1's implementable work is done: F1.2 (quality tooling), F1.4 (app
shell: RTL/LTR, i18n, error pages, health endpoint, toast/confirm),
F1.5 (shared Money/Quantity primitives, document numbering, audit log,
base Action), F1.6 (Arabic normalizer) and F1.7 (production Docker
stack, deploy/backup/restore scripts, runbook). Still open and blocked:
F1.3 (CI — needs the GitHub repository), E1.1's Docker half (needs a
`docker compose up` run), E1.7 (needs entities + auth + a live VPS).
Phase 2 is under way: F2.1 (authentication — login, password reset,
profile, session management, throttling, security-event log) is done,
F2.2 (two-factor auth, TOTP built in-house per RFC 6238 — no
external package, per the owner's 1 Dec 2026 decision) is done, and
F2.3 (business & settings — businesses, branches, settings, tenant
isolation E2.3) is done. F2.4 (membership & roles — ADR-014 project-owned
role model, 5 templates, per-assignment branch/warehouse/cash-account
scopes, invite flow, E2.5 verified for templates + mechanism) is done.
F2.5 (tenant context), F2.6 (audit viewer), F2.7
(attachments service) and F2.8 (first-run wizard — 4 steps
over the F2.3 Actions, E2.10 verified end-to-end) are done.
F2.9 (cash-account/payment-method permissions — real
cash_accounts table, 11-permission catalog, approval rules +
maker-checker service, E2.5/E2.6/E2.7) is done. Next is the
Phase 2 gate review (E2.1–E2.10). Work proceeds one F-ID at a
time.
(E1.1). See `PROJECT_STATUS.md`.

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
