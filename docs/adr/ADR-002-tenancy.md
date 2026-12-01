# ADR-002 — Tenant-ready schema and scoping (single-business pilot, SaaS-ready later)

- **Status:** Approved — Phase 0 gate, 1 Dec 2026 (owner: Hady Abdelmonem)
- **Date:** 2026-12-01
- **Deciders:** Owner (approver); senior product engineer / architect (author)
- **Roadmap references:** Roadmap §1 (strategy), §2 (Fixed decisions), §6 Q1, F2.4, F2.5; Baseline §4, §5, §8
- **Related ADRs:** ADR-001 (stack), ADR-003 (auth), ADR-006 (posting/locks), ADR-012 (backups)

## Context

Roadmap §1 fixes the strategy: "single shop first, SaaS-ready later". The
pilot runs for ONE business (and, per §6 Q1, one branch), but the schema must
be tenant-ready from day one — `business_id` on all tenant-owned tables, a
global scope, and policies — so multi-branch and later SaaS work does not
require a schema rewrite. No subscription or SaaS-admin features are built
until Phase 16. The pilot must never leak one business's data to another, and
must never trust a tenant identifier that arrives in a client request.

## Decision

1. **Tenant column.** Every tenant-owned table carries `business_id`
   (`bigint unsigned`, foreign key to `businesses.id`). "Tenant-owned" means
   every business record: products, documents, journals, stock movements,
   cash-account movements, parties, settings, attachments, audit rows, and
   sequences. The `businesses` table itself, and framework/system tables
   (migrations, queued jobs infrastructure), are the only exceptions.
2. **Tenant context is server-derived.** Middleware resolves the tenant from
   the authenticated session and the user's membership
   (`business_members`), never from a `business_id`, `branch_id`,
   `warehouse_id`, or `cash_account_id` supplied in a request payload.
   Payload tampering that tries to move or access data across tenants is
   denied (Appendix E, E2.4).
3. **Global scope + policies.** All tenant-owned Eloquent models apply a
   global scope restricting queries to the current business. Policies/Gates
   enforce authorisation on every endpoint and action; hiding a UI button is
   never treated as security (Baseline §4).
4. **Scoping dimensions.** Authorisation is checked on four dimensions where
   applicable: tenant/business, branch, warehouse, and individual
   `cash_account` (Roadmap F2.4, F2.9). A cashier assigned to one drawer
   cannot see or use another drawer — including through totals, search,
   exports, Inertia props, or crafted direct URLs (E2.6, E5.19).
5. **Denial without leakage.** A denied cross-tenant access returns a generic
   denial and does not reveal whether the foreign record exists (E2.3).
6. **Pilot scope.** One business, one branch, in the pilot. Multi-branch
   operations stay disabled until explicitly tested (Roadmap §6 Q1).
   Document sequences are per business (+ branch/document type) and
   concurrency-safe (E1.4).
7. **No SaaS admin in the pilot.** No subscriptions, plans, entitlements, or
   platform-admin tooling until Phase 16 (F16.7). The schema only keeps the
   door open: tenant isolation is enforced from day one so Phase 16 does not
   need to retrofit it.

## Consequences

- **Positive:** every later phase (multi-branch, SaaS) builds on an already
  enforced boundary instead of retrofitting one under live financial data.
- **Positive:** one rule ("tenant comes from the session") is simple to test
  and audit, and the Appendix E tenant-isolation matrix (E2.3–E2.6) can be
  run against every resource uniformly.
- **Negative / cost:** every query, test fixture, seeder, and report must
  carry tenant context; forgetting a scope is a security bug, which is why
  the global scope plus the per-resource matrix tests are mandatory, not
  optional. Cross-tenant reporting/consolidation (Phase 16, F16.6) must be
  an explicit, permissioned exception, not an accident of a missing scope.

## Alternatives considered

- **Separate database per tenant** — rejected for the pilot. It multiplies
  backup/restore, migration, and reconciliation work (ADR-012) for a
  single-business pilot, and is a Phase 16 provisioning decision, not a
  Phase 2 one.
- **Trusting `business_id` from the request, validated against membership** —
  rejected. The roadmap forbids trusting client-supplied IDs; the server
  derives context, and any client-supplied tenant/branch/account ID is
  treated as untrusted input.
- **No tenant column until SaaS is needed** — rejected. It would require a
  live-data migration of every financial table later, including posted
  documents that must never be rewritten (Roadmap §4.4).
- **Row-level security in the database** — not adopted as the mechanism.
  MySQL 8.4 has no equivalent of PostgreSQL RLS; enforcement lives in the
  application (global scope + policies + tests), which is also what the
  roadmap specifies.

## Security / privacy / cost implications

- Tenant isolation is the highest-severity security property of the system:
  a scope leak exposes another business's money, stock, and customers.
  Mitigation is defence in depth — global scope, policies, per-resource
  matrix tests, and the Phase 12 penetration-style review (F12.9).
- No additional infrastructure cost: one database, tenant column + composite
  indexes. Indexes must include `business_id` first on tenant-owned tables
  so scoping is also a query-performance property (Baseline §8).
- Backups and restores are tenant-scoped (ADR-012): a tenant's backup never
  contains another tenant's data, and restore is per tenant.

## Migration / rollback

- Greenfield: the column, foreign key, and composite indexes are part of the
  original migration for each table (Phase 1–2). No later retrofit is planned.
- If a table is discovered without `business_id` during a phase review, that
  is a defect: stop, add the column/scope/policy with a migration, backfill
  under a maintenance window with a verified backup, and add the missing
  matrix test before continuing. Never "fix" it by trusting a request value.

## Tests / evidence required

- Tenant isolation matrix E2.3: as a user of Business A, attempt list,
  detail, search, create, update, delete/archive, export, attachment
  download, and nested-relation access using Business B IDs — every attempt
  denied, without leaking existence.
- Tenant input tampering E2.4: modify `business_id`/branch/warehouse/account/
  owner IDs in payloads; server context wins.
- Role and scope matrix E2.5, account-data leakage E2.6, and the per-phase
  isolation tests in Appendix E (E3.8, E5.19, E10.5).
- Every new resource must add its row to the matrix before its feature is
  marked Done (Roadmap §0.1 item 4).

## Conflicts / questions

- **Exact tenant-owned table inventory.** The rule is stated above, but the
  authoritative per-table list is the Phase 0 ERD (`docs/erd/`). Any table in
  the ERD without a `business_id` justification is a Phase 0 defect to be
  resolved at the gate. Status: **OPEN — to be confirmed against the ERD at
  the Phase 0 gate.**
- **Branch scoping in the pilot.** One branch is the pilot default (§6 Q1).
  Branch-scoped permissions are built (F2.4) but multi-branch workflows are
  not enabled until tested. No conflict; recorded for clarity.

## Approval status

Proposed — awaiting owner approval at Phase 0 gate. Not approved.
