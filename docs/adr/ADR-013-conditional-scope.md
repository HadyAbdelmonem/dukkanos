# ADR-013 — Conditional feature scope (mandatory Phase 0 ADR)

- **Status:** Approved — Phase 0 gate, 1 Dec 2026 (owner: Hady Abdelmonem)
- **Date:** 2026-12-01
- **Deciders:** Owner (approver); senior product engineer / architect (author); qualified accountant reviewer (installment/fee and consignment accounting questions)
- **Roadmap references:** Roadmap §2 (Phase 0 ADR 8), §3 (phase map), §6 Q8–Q11, Q18, Q21–Q23, Phases 13–16, §6.1; Baseline §15
- **Related ADRs:** ADR-001 (stack), ADR-006 (posting), ADR-011 (opening balances), ADR-012 (backups)

## Context

The roadmap is deliberately larger than the pilot. Phases 13–15 and several
features inside earlier phases are conditional: they are built completely if
the owner confirms the need, and stay in the backlog if not. Two features
are explicitly pilot scope for this electrical shop (cable-roll cutting and
basic warranty); the rest of the conditional set defaults to later phases.
This ADR is the mandatory Phase 0 ADR 8: it records the scope decisions for
Roadmap §6 Q21–Q23 and the phase pull-forwards, so no conditional feature is
silently built, silently dropped, or half-exposed as if it worked.

## Decision

### Pilot scope — YES (build completely, per the roadmap)

| Feature | Roadmap ref | Decision |
|---|---|---|
| Cable-roll remnant cutting (roll identity, length in metres, remaining remnant, cut history, cost, scrap/damage/return, concurrent-cut protection) | §6 Q21; F3.12 + F6.12 | **Pilot scope.** Foundations in Phase 3, full cutting workflow in Phase 6, before the pilot. Must not be deferred to Phase 16 for this pilot. |
| Basic warranty (registration/card linked to customer + source invoice/product, serial/lot if available, coverage dates/terms, lookup, claim-status tracking, audit) | §6 Q23; F8.15 (basic only) | **Pilot scope, basic only.** Full service tickets (diagnosis, technician workflow, parts/labor, repair costing) are Phase 16 unless explicitly pulled forward. |

### Default later — Phase 16 unless the owner explicitly pulls forward

| Feature | Roadmap ref | Decision |
|---|---|---|
| Advanced multi-rule promotion engine | §6 Q22; F3.13 (data foundation) + F8.13 | **Phase 16 by default.** Basic price override / line discount / quantity-break pricing is core and is built with approval, audit, and margin protection. The advanced rule engine is not exposed as active. The F3.13 data foundation is built so the engine can be added later without redesign. |
| Delivery & dispatch board (driver assignment, status tracking, proof of delivery, courier expense) | §6 Q22; F8.14 | **Phase 16 by default.** See the open item below for the optional simple delivery note. |
| Full warranty / service tickets (diagnosis, technician, parts/labor, repair costing, advanced journals) | §6 Q23; F8.15 (full) | **Phase 16 unless explicitly pulled forward.** |

### Conditional — disabled for the pilot by default

| Feature | Roadmap ref | Decision |
|---|---|---|
| Foreign-currency purchases & landed cost | §6 Q8; Phase 14 | **Disabled for the pilot.** Base currency is EGP. Documents already carry `currency` + `exchange_rate` from Phase 4 so Phase 14 needs no redesign. Pulled forward complete only if the owner confirms regular foreign-currency purchases. |
| Customer installments (تقسيط) | §6 Q9; F15.1 | **Disabled for the pilot.** Enabled only after policy, contract terms, fees (if any), schedule, delinquency, early settlement, and accounting review are approved. No unapproved interest/fees are implemented. |
| Projects / contractor accounts / BOQ (مقايسة) | §6 Q10; F15.2 | **Not pilot scope.** Pulled forward complete only if confirmed. |
| Consignment (بضاعة أمانة) | §6 Q11; F15.3 | **Not pilot scope.** Consignment stock and supplier settlement stay out of ordinary inventory until approved. |
| Fixed assets + straight-line depreciation | F11.5 | **Build only if the owner confirms the need** (open item below). |
| SaaS & platform extensions (subscriptions, platform admin, public API, payment-gateway/messaging adapters) | Phase 16, F16.7 | **After pilot validation only.** Schema stays tenant-ready (ADR-002); no SaaS features are built in the pilot. |
| Full offline POS & multi-branch consolidation | F16.5, F16.6 | **Phase 16 only, if approved.** Pilot connectivity procedure is F12.6 (ADR-005). |
| AI-assisted supplier-invoice import | F16.4 | **Phase 16 only, if approved.** Extraction creates a Draft for mandatory human review; never auto-posts. |

### Rules that apply to every conditional feature

1. **If confirmed, build it completely** per its spec and the Completeness
   Contract (Roadmap §0.1): migrations, domain logic, validation,
   authorisation, full UI screens and states, AR/EN, audit, tests, docs.
   A confirmed feature is never delivered as a thinner version.
2. **If not confirmed, it stays in the backlog and is not exposed.** A
   deferred feature must not appear as a working menu item, button, or
   report. Its UI is absent or visibly disabled with a reason — never a
   button that does nothing (Roadmap §0.2).
3. **Feature-ID uniqueness is maintained.** Each distinct feature has one
   unique F-ID; reused/legacy IDs are never ambiguous. When a scope change
   moves a feature between phases, this ADR and `FEATURE_LEDGER.md` are
   updated together and cross-references are fixed (Roadmap §0.1 item 10,
   §2 ADR 8).
4. **Pull-forward is a decision, not a drift.** Pulling a Phase 13–15 (or
   Phase 16) module earlier requires owner confirmation recorded here
   (amendment to this ADR) and the module's full acceptance pack
   (Appendix E) — including its E15/E16 tests — to be run before it is
   treated as done.
5. **Section 6 defaults stand unless changed here or by ADR.** The other
   §6 defaults (single business/branch pilot, negative stock disallowed,
   below-cost sales blocked by default with manager override, returns
   without invoice only with permission/reason, cheques included but
   disableable by setting, deposits as liability with refund by default,
   shortage defaults to business loss pending review) are confirmed in the
   Phase 0 decision record (`PROJECT_STATUS.md`) and are not re-decided by
   this ADR.

## Consequences

- **Positive:** the pilot ships a complete, coherent system instead of a
  sprawling half-built one; deferred work stays genuinely deferred, with
  its data foundations (promotion rules F3.13, currency fields from
  Phase 4, product relations F3.11) already in place for later.
- **Positive:** scope arguments are settled once, in writing, at the
  Phase 0 gate — not re-litigated in the middle of Phase 8.
- **Negative / cost:** saying "not yet" to delivery, advanced promotions,
  and installments may disappoint a stakeholder who assumed they were
  included. That is exactly why the decision is written here and approved
  at the gate, with the pull-forward path explicit.
- **Constraint:** any stakeholder request mid-project to "just add"
  a conditional feature goes through this ADR's amendment process and its
  full acceptance pack.

## Alternatives considered

- **Build everything in Phases 0–16 in order without conditional gates** —
  rejected. It would delay the Alpha Pilot (after Phase 9) by building
  tax, FX, installments, and SaaS before the shop has validated the core
  in real use — contradicting the roadmap's "single shop first, SaaS-ready
  later" strategy.
- **Build conditional features as stubs "for later"** — rejected. Stubs,
  disabled features presented as working, and TODOs are forbidden
  shortcuts (Roadmap §0.2). Deferred means absent, not stubbed.
- **Decide scope per phase as work arrives** — rejected. Scope decisions
  affect schema (promotion foundations, currency fields, consignment
  warehouse type) and must be made in Phase 0 so later phases do not
  redesign.

## Security / privacy / cost implications

- Deferred features cost nothing in the pilot: no code, no permissions to
  misconfigure, no data collected (e.g. no installment contracts, no
  guarantor data, no consignment supplier data).
- Pulling a feature forward adds its full security surface (its own
  permissions, tenant scope, audit, and acceptance tests) — that is part
  of the pull-forward cost and is estimated when the pull-forward is
  proposed, not after it is built.
- No privacy impact from this ADR itself; each pulled-forward module
  carries its own data-protection review (notably PDPL, F12.10, for any
  customer-data use it introduces).

## Migration / rollback

- Scope changes are documentation changes first: amend this ADR, update
  `FEATURE_LEDGER.md` (status, acceptance IDs, cross-references) and
  `PROJECT_STATUS.md`, and get owner approval before code is written.
- If a pulled-forward module must be rolled back after implementation, it
  is removed through a migration that preserves posted history (no
  hard-delete of posted documents — Roadmap §4.4) and an ADR recording
  why. Data created by the module is handled by the module's own reversal
  workflow, not by deleting rows.

## Tests / evidence required

- E3.16 (advanced promotion data — only if approved; otherwise verify the
  advanced promotion UI/actions are unavailable).
- E8.18 (conditional advanced checkout extensions — promotions/delivery
  only if enabled; deferred modules must not appear as active).
- E8.19 (basic warranty pilot — registration/card, linkage, coverage,
  lookup, claim status, permission, audit).
- E6.13 (cable-roll partial-cut pilot tests — 100 m roll, sell 15 m,
  85 m remains; oversize cut rejected; roll identity through transfer;
  damage/scrap/return explicit; concurrent cuts cannot oversell).
- E15.0 (scope gate — each Phase 15 submodule confirmed or marked out of
  scope, with no unfinished UI presented as production-ready).
- E16.x (conditional Phase 16 modules, only when approved).
- E.0 item 10 (conditional features remain conditional): for every gated
  feature, either its cases run (if in scope) or its absence is verified.

## Conflicts / questions

- **Simple delivery note (Q22).** The roadmap allows the pilot to record
  "a simple delivery note/address and status only if confirmed in Phase 0
  and fully tested". Status: **OPEN — owner decision required at Phase 0
  gate** (confirm yes/no; if yes, its scope is a note/address/status on
  the order — not dispatch, drivers, or tracking).
- **Scale-embedded barcodes (Q18).** Not required for the electrical-shop
  pilot unless the shop sells weighed goods or uses a compatible scale.
  The parser (F3.10) is supported as a feature/configuration; only a
  confirmed barcode format/device is tested. Status: **OPEN — owner
  decision required at Phase 0 gate** (does the shop use a scale, and
  with which barcode format?).
- **Fixed assets (F11.5).** Build only if the owner confirms the need.
  Status: **OPEN — owner decision required at Phase 0 gate.**
- **Section 6.1 confirmations.** The additional accounting/operational
  confirmations (opening balances and their date, chart-of-accounts
  template, fiscal year and close policy, price/discount authority limits,
  tax classes and whether tax applies, units/precision for cables,
  freight/landed-cost allocation policy, credit limits and approvals,
  supplier/customer opening balances, payment-account mapping, document
  numbering, receipt/invoice retention, return and warranty policy, cash
  drawer float/safe-drop/handover, custody/advance policy, stock-count
  procedure, exact pilot branch/users/devices) are recorded in the
  Phase 0 decision record in `PROJECT_STATUS.md`. Any item unresolved at
  the gate that affects schema, posting, tax, security, or inventory
  correctness is a **Phase 0 blocker** and is recorded as such rather than
  guessed. Status: **OPEN — owner + accountant confirmations required at
  Phase 0 gate.**

## Approval status

Proposed — awaiting owner approval at Phase 0 gate. Not approved.
