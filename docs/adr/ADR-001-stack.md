# ADR-001 — Core stack: Laravel 13 + PHP 8.4 + MySQL 8.4 + Vue 3 + TypeScript + Inertia v3 + Vite + Tailwind 4

- **Status:** Approved — Phase 0 gate, 1 Dec 2026 (owner: Hady Abdelmonem)
- **Date:** 2026-12-01
- **Deciders:** Owner (approver); senior product engineer / architect (author)
- **Roadmap references:** Roadmap §2 (Fixed decisions), §3 Phase 0 / Phase 1, §6; Baseline §2, §3, §12, §16
- **Related ADRs:** ADR-002 (tenancy), ADR-005 (hosting), ADR-006 (posting/locks)

## Context

DukkanOS is a commercial, production-grade POS + inventory + double-entry
accounting system for Egyptian shops (pilot: an electrical-supplies shop).
The stack must be a currently supported, long-lived combination that the
roadmap's fixed decisions already constrain: latest stable Laravel, MySQL 8+,
Vue 3 + TypeScript + Inertia.js, Vite, Tailwind CSS, modular monolith
(Roadmap §2; Baseline §2). The choice must be pinned now, in Phase 0, so
scaffolding, CI, and the compatibility matrix in Baseline §16 are built on
verified versions — not on "latest at install time" guesswork.

Verified at Phase 0:

- Laravel **13.x** was released 17 Mar 2026. It requires PHP 8.3–8.5 and its
  security support runs until 17 Mar 2028.
- Laravel **12** is security-only until 24 Feb 2027. Starting a new commercial
  system on it would leave under three months of security coverage.
- MySQL **8.4 LTS** is the current long-term-support MySQL release.
- Vue **3.5.x**, TypeScript in `strict` mode, Inertia **v3**, Vite **8**,
  Tailwind CSS **4.3.x** are the current compatible frontend set for a
  Laravel + Inertia starter.

## Decision

Pin the following stack for the pilot. Do not substitute any item without a
new ADR and owner approval (Baseline §2, §15).

| Layer | Pinned choice |
|---|---|
| Backend framework | Laravel 13.x (latest stable 13.x at scaffold; exact version recorded from `composer.lock`) |
| Language / runtime | PHP **8.4** (within Laravel 13's supported 8.3–8.5 range) |
| Database | MySQL **8.4 LTS** (`utf8mb4`, UTC storage, `Africa/Cairo` business timezone for display/grouping) |
| Frontend framework | Vue **3.5.x**, Composition API, `<script setup lang="ts">` |
| Language (frontend) | TypeScript, `strict` enabled; no plain-JavaScript application modules except configuration or justified interop |
| Server-driven UI bridge | Inertia.js **v3** (Laravel adapter verified at scaffold) |
| Build tool | Vite **8** |
| Styling | Tailwind CSS **4.3.x** |
| Client state | Pinia only for shared state that genuinely persists across pages/components; local component state otherwise |
| Node for builds | Node **22 LTS minimum** for frontend builds |
| Architecture | Modular monolith — one Laravel deployable, organised into business modules/domains |
| Money / quantity | `DECIMAL(18,4)` money, `DECIMAL(18,3)` quantity, `DECIMAL(18,8)` exchange rates; decimal-safe arithmetic via `brick/math` (PHP `bcmath` extension enabled as underlying support). Binary floating point is never authoritative for money or posted quantities. |
| Dependency discipline | Exact versions recorded in `composer.lock` and the JS lockfile; both committed. No opportunistic upgrades mid-feature (Baseline §3). Every added dependency needs a written reason (requirement, alternatives, maintenance/security status, why native framework capability is insufficient). |

Module layout follows Baseline §4: `app/Domain/` or `app/Modules/` for module
logic (Actions, Services, DTOs, domain policies), thin controllers in
`app/Http/Controllers/`, Form Requests, Policies, Inertia pages under
`resources/js/Pages/`, shared types under `resources/js/types/`. The exact
`Domain` vs `Modules` directory name is confirmed at scaffold and then used
consistently.

UI approach (Baseline §7): a small project-owned Tailwind-based component
layer. Do not bring a full UI framework in alongside Tailwind, and do not mix
icon packs per page — one icon set, standardised across the app.

## Consequences

- **Positive:** a supported stack for the whole pilot horizon (Laravel 13
  security until Mar 2028); a single deployable to operate, back up, and
  reason about; server-authoritative business logic, so a REST API can be
  added later without re-implementing rules (Roadmap §2).
- **Positive:** Tailwind 4 + Vite 8 + Inertia v3 is the documented path for a
  Laravel 13 starter, so scaffold instructions come from official docs, not
  outdated tutorials (Baseline §3).
- **Negative / cost:** the team must stay current with Laravel/Vue major
  support windows; a future Laravel 14 upgrade is a dedicated, tested task,
  not a background chore.
- **Constraint:** on the owner's Windows machine, system Node is pinned to
  v12.3.1 by company projects and must NOT be upgraded system-wide. All
  DukkanOS frontend builds must use a portable Node 22+ (the existing
  portable-Node approach, e.g. `C:\node22`, prepended to `PATH` for the build
  session only), exactly as established for the electrical-tools-store project.

## Alternatives considered

- **Laravel 12** — rejected. Security-only until 24 Feb 2027 gives a new
  commercial system almost no supported runway; it would force a major
  upgrade during the pilot.
- **React / Angular / separate SPA** — rejected. Roadmap §2 fixes Vue 3 +
  Inertia; a second frontend framework in the same application is explicitly
  excluded by Baseline §2, and a separate SPA would duplicate authorisation
  and validation that must stay server-side.
- **Livewire / Filament instead of Vue + Inertia** — rejected for DukkanOS.
  (They were the right choice for the earlier electrical-tools-store
  e-commerce site.) The roadmap fixes Vue 3 + TypeScript + Inertia for this
  system, including the POS keyboard-first flows and the Arabic search UX.
- **Microservices** — rejected for the pilot. Baseline §2 excludes them;
  a modular monolith is cheaper to operate, back up transactionally
  (ADR-006), and test for a single-shop pilot.
- **PostgreSQL / another database** — rejected. MySQL 8+ is a fixed decision;
  replacing it needs an ADR and a data-migration analysis (Baseline §2, §15).
- **Floating-point money (`float`/`double`)** — rejected. Rounding and
  reconciliation invariants (Roadmap §2, §4.3) cannot be guaranteed with
  binary floating point.

## Security / privacy / cost implications

- Supported major versions receive security patches for the pilot horizon;
  pinning Laravel 13 avoids running a security-only framework in production
  within months of launch.
- Cost is one deployable + one MySQL 8.4 database (+ optional Redis later);
  no per-service hosting, no second frontend deployment, no external search
  service in the pilot (see ADR-009).
- No new data collection follows from this ADR. Secrets stay in environment /
  secret management, never in the repo (Baseline §10).

## Migration / rollback

- Greenfield project: no migration. If a stack item must change later, it
  requires an ADR (Baseline §15), a compatibility check against official
  release notes, a dedicated upgrade task with full tests, and a changelog
  entry. Framework upgrades are never bundled into a feature task.
- Rollback of a failed upgrade is: restore the previous lockfiles and
  container image, re-run the test suite, and restore from the pre-upgrade
  backup point if a migration already ran (see ADR-012).

## Tests / evidence required

- Phase 0 compatibility matrix (Baseline §16): record the exact Laravel,
  PHP, MySQL, Vue, TypeScript, Inertia, Vite, Tailwind, and Node versions
  verified against official docs, with links.
- At scaffold (Phase 1, F1.1): `composer.lock` and the JS lockfile committed;
  `php artisan --version`, `php -v`, MySQL `SELECT VERSION()`, and
  `node --version` output recorded in `PROJECT_STATUS.md`.
- CI green on the scaffold (F1.3), including a deliberately failing test /
  lint / type error proving CI fails (E1.2).
- Money/quantity primitive tests (E1.3): zero, negative where permitted,
  large values, maximum scale, half-up rounding boundaries, and proof that no
  binary float is used in persisted money calculations.

## Conflicts / questions

- **Roadmap §2 vs Baseline §12/§16 — when the test runner is picked.**
  Roadmap §2 says "Pick Pest or PHPUnit in Phase 1"; Baseline §12 and §16
  say choose one primary style in Phase 0 and establish the test commands
  then. Proposed resolution: decide the runner at the Phase 0 gate (so the
  Phase 0 deliverables are complete) and first use it in Phase 1.
  Recommendation: **Pest** (Laravel-ecosystem default, expressive
  feature-test style suited to the reconciliation tests in Appendix E).
  Status: **OPEN — owner decision required at Phase 0 gate** (Pest recommended).
- **JS package manager — npm vs pnpm.** Baseline §12 requires one manager,
  chosen in Phase 0 and used consistently. Recommendation: **npm** (ships
  with Node LTS, simplest for the team). Status: **OPEN — owner decision
  required at Phase 0 gate** (npm recommended).
- **Icon set.** One maintained set must be standardised (Baseline §7, §12).
  No set is named as decided here; selection is by licence, maintenance,
  Vue 3 + TypeScript support, RTL/accessibility, and bundle impact, decided
  at scaffold. Status: **OPEN — owner decision required at Phase 0 gate**.
- **UI primitives.** Decision recorded above (project-owned Tailwind layer,
  no full UI framework). If a maintained accessible Vue 3 primitive set is
  preferred instead, that is a change to this ADR and needs owner approval.

## Approval status

Proposed — awaiting owner approval at Phase 0 gate. Not approved.
