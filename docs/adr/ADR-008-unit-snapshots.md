# ADR-008 — Historical unit snapshots (mandatory Phase 0 ADR)

- **Status:** Approved — Phase 0 gate, 1 Dec 2026 (owner: Hady Abdelmonem)
- **Date:** 2026-12-01
- **Deciders:** Owner (approver); senior product engineer / architect (author); qualified accountant reviewer (costing implications)
- **Roadmap references:** Roadmap §2 (Historical unit snapshots, Unit pricing, Phase 0 ADR 3), F3.2, F3.3, F6.7; Baseline §5, §8, §15
- **Related ADRs:** ADR-006 (posting/locks), ADR-001 (stack — decimal types)

## Context

Products are bought and sold in many units: a cable is bought by the roll
and sold by the metre; a carton holds 24 pieces; a roll is 100 m. A unit's
conversion factor can change later (a supplier changes a carton from 24 to
20 pieces), and a price can change — but a posted invoice from last month
must still say what was actually sold, in what unit, at what conversion.
If posted lines recalculated from today's conversion factor, history would
rewrite itself: quantities, costs, and journals would drift. The roadmap
therefore requires every document line and relevant stock movement to store
an immutable snapshot of the unit actually used. This ADR is the mandatory
Phase 0 ADR 3.

## Decision

1. **Snapshot fields — every document line and every relevant stock
   movement stores all four, immutably:**
   - `unit_id` — the unit actually entered/posted (not the product's current
     base unit).
   - `unit_quantity` — the quantity entered in that unit
     (`DECIMAL(18,3)`).
   - `conversion_factor_snapshot` — the conversion factor from the entered
     unit to the base unit **as it was at posting time**.
   - `base_quantity` — the quantity in the base unit
     (`DECIMAL(18,3)`), computed once at posting time.
   - Plus a **display-name snapshot** of the unit (e.g. "متر", "كرتونة")
     where needed for stable historical rendering.
2. **Immutability.** Snapshot fields are written once, at posting, and never
   updated by later edits to units, conversion factors, product definitions,
   or prices. Changing a unit definition, a conversion factor, or a price
   affects only documents created after the change.
3. **Derivation rule.** At posting:
   `base_quantity = unit_quantity × conversion_factor_snapshot`,
   rounded half-up to 3 decimals (`DECIMAL(18,3)`). The entered
   `unit_quantity` and the snapshot factor are the authoritative inputs;
   the stored `base_quantity` is the authoritative base-unit value used by
   stock and costing. Client-supplied `base_quantity` is never trusted —
   the server recomputes it.
4. **Fractional quantities and round-trips.** Conversions must preserve the
   exact base quantity within the configured quantity precision:
   converting carton → piece → carton (or roll → metre → roll) round-trips
   without precision loss at `DECIMAL(18,3)` (F3.2). Zero, negative, or
   invalid conversion factors are rejected at definition time.
5. **Unit pricing is separate from conversion.** Prices are stored per
   (product/variant, `unit_id`, price list) — a bigger unit's price is its
   own number (e.g. a wholesale carton price), never only
   `conversion factor × piece price`; the conversion may only suggest a
   default (Roadmap §2, F3.3). Changing the piece price must not silently
   overwrite an independently maintained carton/roll price.
6. **Scope.** The snapshot rule covers every posted purchase/sale/return/
   transfer/adjustment line and every stock movement (Roadmap F3.2), and
   the cable-roll records that build on it (F3.12/F6.12, ADR-013).
7. **Cost snapshots ride with the line.** A sale line also stores its cost
   snapshot (moving weighted average at posting time), so a later cost
   change never rewrites a posted sale's profit; corrections use explicit
   cost-adjustment entries (Roadmap §2, Costing).

## Consequences

- **Positive:** history is stable. Audits, returns, and reprints always
  show what actually happened; the "return at original sale-line cost"
  rule (Roadmap §2, F8.9) is implementable because the original cost and
  unit are on the line itself.
- **Positive:** unit-definition changes become safe, ordinary master-data
  edits instead of dangerous retroactive rewrites.
- **Negative / cost:** every line/movement carries four extra columns plus
  a display-name snapshot; every posting path must populate them; every
  report that shows historical quantities must read the snapshot, not the
  live unit table. Forgetting a snapshot field on one posting path is a
  correctness defect, caught by the E3.15 test.
- **Constraint:** reports and the item card (`كارت الصنف`) display the
  snapshot unit and quantity for posted rows; live unit names are used only
  for unposted/draft rows.

## Alternatives considered

- **Store only the base quantity and re-derive the entered unit at display
  time** — rejected. Re-derivation needs today's conversion factor, which
  is exactly what changes; history would drift.
- **Store only `unit_id` and look up the factor at read time** — rejected
  for the same reason: the factor at read time is not the factor at posting
  time.
- **Versioned unit definitions (effective-dated factors, look up the factor
  by document date)** — considered and rejected as the primary mechanism.
  It is more complex, still needs the snapshot for audit certainty, and
  fails when a factor is corrected retroactively by mistake. Snapshots are
  simpler and provably immutable; effective-dated tax rates (F3.9) remain
  a separate, legitimate mechanism for rates.
- **Recompute history on conversion change with a migration** — rejected.
  It violates Roadmap §4.4 ("rewrite posted history") and would require
  re-posting journals.

## Security / privacy / cost implications

- No privacy impact: snapshots contain quantities and unit names, not
  personal data.
- Integrity impact is the point: an immutable snapshot is an audit control.
  Any code path that writes snapshot fields after posting is a defect.
- Cost is storage (four columns per line/movement) — negligible against the
  cost of a rewritten history.

## Migration / rollback

- Greenfield: snapshot columns are part of the original migrations for
  document lines and stock movements (Phases 3 and 6). No backfill is needed.
- If a posting path is found without snapshots, stop, add the columns and
  population logic with a migration, and add the missing E3.15 coverage
  before continuing. Posted rows created without a snapshot cannot be
  "fixed" by guessing — they are corrected only through the documented
  reversal/adjustment workflow, with the gap recorded.

## Tests / evidence required

- E3.15: post purchase/sale/return/transfer lines with a non-base unit;
  change the unit conversion afterwards; historical documents and stock
  movements still show entered unit, quantity, saved conversion snapshot,
  and base quantity as posted. No historic quantity/cost is silently
  recalculated.
- E3.2: carton ↔ piece and roll ↔ metre conversions with fractional
  quantities; round-trips preserve the exact base quantity; zero/negative/
  invalid factors rejected.
- E3.3: distinct piece/carton/roll prices per price list; changing the
  piece price does not overwrite carton/roll prices.
- E6.6: moving weighted average with linked returns using the original
  sale-line cost snapshot vs no-invoice returns at current average cost.
- E8.13/E8.14: return costing follows the snapshot rule.

## Conflicts / questions

- **Rounding of `base_quantity` at 3 decimals.** The roadmap fixes money
  rounding (per line, 2 decimals, half-up) and quantity storage
  (`DECIMAL(18,3)`) but does not spell out the rounding mode for the
  unit→base multiplication itself. This ADR decides half-up to 3 decimals,
  consistent with the money rule. If the accountant requires a different
  mode for a specific unit family, it is recorded here as an amendment.
  Status: **OPEN — owner + accountant decision required at Phase 0 gate**
  (confirm half-up to 3 decimals, or set another mode).
- None other. The snapshot rule is fully specified by Roadmap §2 and F3.2.

## Approval status

Proposed — awaiting owner approval at Phase 0 gate. Not approved.
