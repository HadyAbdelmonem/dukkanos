# ADR-014 — Role model: project-owned, per the ERD (no Spatie)

- **Status:** Approved — owner approval confirmed explicitly on 1 Dec 2026 (Phase 2 gate decision 3; Hady Abdelmonem). The decision was first recorded at F2.4 under the Phase 0 fallback clause and is now confirmed by the owner's own word.
- **Date:** 2026-12-01
- **Deciders:** Owner (approver); senior product engineer / architect (author)
- **Roadmap references:** Roadmap line 187 (F2.4), line 194 (permission scoping), E2.5 (role and scope matrix); Baseline §16 §7.1 (spatie decision note)
- **Related ADRs:** ADR-002 (tenancy), ADR-003 (auth)

## Context

Phase 0 (`05-technical-baseline-section16.md` §7.1) recommended
`spatie/laravel-permission` as the persisted role/permission store,
"Proposed — confirm at Phase 2", with Laravel native Policies/Gates
remaining the enforcement layer. The same note states the fallback
explicitly: *"If scoping cannot be proven, the fallback is native
Gates/Policies with a project-owned role model, recorded by ADR."*

The approved ERD defines its own role tables: `business_members`,
`roles` (with `business_id` + `template`), `permissions` (with
`scope`), `role_permissions`, and `member_roles` (with `branch_id` /
`warehouse_id` / `cash_account_id`). F2.4 must implement those
tables, the five role templates, custom roles, per-assignment
scopes, and the invite flow, and prove them with E2.5.

## Decision

1. **Adopt the project-owned role model exactly per the ERD.**
   `spatie/laravel-permission` is NOT installed. The persisted
   model is `business_members` / `roles` / `permissions` /
   `role_permissions` / `member_roles`, implemented in
   `app/Modules/Business/` (see `docs/phase2/04-f2.4-plan.md`).
2. **Enforcement stays Laravel native Policies/Gates**, as Phase 0
   required. Permission checks go through one service,
   `PermissionService::userCan()`, and are consulted inside
   Policies — never as UI-only hiding.
3. **The permission-check surface is one seam.** If the role model
   is ever swapped, only `PermissionService` (and its tests) change;
   Policies and controllers keep calling it.

## Evaluation (why Spatie's scoping cannot be proven here)

- **Schema mismatch.** Spatie's tables (`roles`, `permissions`,
  `model_has_roles`, `role_has_permissions`,
  `model_has_permissions`, keyed by global name + `guard_name`)
  do not match the ERD. Adopting Spatie means maintaining two
  competing models for the same concept.
- **Per-assignment scopes have no Spatie equivalent.** E2.5
  requires "a cashier assigned to one drawer cannot see/use
  another drawer" — a scope stored on the assignment itself
  (`member_roles.cash_account_id`, likewise `branch_id` /
  `warehouse_id`). Spatie has no such columns.
- **Teams do not close the gap.** Spatie's teams feature scopes
  assignments per team, but not the role→permission set per
  business, and not branch/warehouse/cash-account scopes. A
  wrapper table for scopes would duplicate Spatie's assignment
  logic and leave two sources of truth.
- **Global names collide.** Spatie roles are global by name: two
  businesses wanting a custom role called "Supervisor" share one
  record. The ERD's per-business roles (`unique(business_id,
  name)`) do not collide.

## Consequences

- **Positive:** the schema, the templates, the invite flow, and
  the E2.5 matrix all test one model; per-assignment scopes are
  first-class columns, not a bolt-on; no third-party package to
  verify against Laravel 13.
- **Negative:** the project owns the assignment/checking code
  (~150 lines in `PermissionService` + the template seeder) instead
  of a tested package. Mitigated by the E2.5 matrix tests and the
  deliberate-failure proof in the F2.4 plan.
- **Reversible:** the decision is recorded here with its
  evaluation. A future swap touches `PermissionService` and the
  seeders, not the Policies or the UI.

## Alternatives considered

- **Spatie with teams** — rejected for the reasons above.
- **Spatie + a parallel scope table** — rejected: two sources of
  truth for one assignment, and the scope table would still need
  its own checks.
- **Native Gates/Policies with no persisted role model**
  (hard-coded role checks) — rejected: the roadmap requires
  custom roles and per-business templates, which need persisted
  rows.
