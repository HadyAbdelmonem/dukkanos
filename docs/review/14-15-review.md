# Comprehensive review — Phases 14 + 15 (5 Dec 2026)

Per Hady's 5 Dec 2026 01:14 EET decision ("after the CI check finishes
green, build Phases 14 and 15 COMPLETELY, then push them without stopping,
with all tests", confirmed "تمام كمل" 01:16 EET): after Phase 15, review
Phases 14 and 15 completely — check EVERYTHING and confirm all is fine —
THEN push. The review covers: every feature's acceptance criteria
re-verified against its plan (E-cases E14.x/E15.x), full Pest suite green
on final code, Pint/PHPStan/ESLint/Prettier/vue-tsc/Vitest/build clean,
FEATURE_LEDGER and PROJECT_STATUS completeness, residuals listed per
feature, snapshot scope (changed paths only, standing exclusions
`.github/workflows/ci.yml` + `public/favicon.ico`), and MySQL pre-push
checks.

## Verdict: PASS — ready for the joint push under Hady's advance approval

The joint push happens under his 01:14 EET advance approval — nothing
pushed unseen; the change list is in §6 and the review itself is this
document. The Phase 14 and Phase 15 gate reviews happen after the push +
CI green. The Alpha Pilot gate stays explicitly OPEN and blocked. The
Phase 4 gate stays OPEN (accountant reviewer TBD).

## 1. E-cases — every feature re-verified

Source: FEATURE_LEDGER.md (E-case column) + each feature's plan file
(verification evidence) + the full suite run below. 9 features Done,
0 deferred.

| Feature | E-case(s) | Status |
|---|---|---|
| F14.1 Currencies & exchange rates | E14.1 | verified |
| F14.2 Foreign-currency purchases | E14.2 | verified |
| F14.3 FX accounting (realized + revaluation) | E14.3, E14.4 | verified |
| F14.4 Inventory costing in base currency | E14.5 | verified |
| F14.5 Landed cost | E14.6, E14.7, E14.8 | verified |
| F14.6 Customer foreign-currency sales | — (no dedicated E-case; conditional feature per Roadmap §6 — closes via the dedicated tests, see below) | verified via tests |
| F15.1 Customer installments | E15.0 (scope gate), E15.1, E15.2, E15.3 | verified |
| F15.2 Projects/contractor accounts + BOQ | E15.0 (scope gate), E15.4, E15.5 | verified |
| F15.3 Consignment / بضاعة أمانة | E15.0 (scope gate), E15.6, E15.7 | verified |

Notes:
- Every plan file referenced by the ledger exists
  (`docs/phase14/*-plan.md`, `docs/phase15/*-plan.md`), and every test
  file named in the ledger exists (checked by script — no missing files).
- F14.6 carries "—" in the E-case column and closes via its dedicated
  tests (`tests/Feature/Fx/ForeignSalesTest.php`, 7 tests, 56 assertions),
  the same pattern the 11-12-13 review accepted for F11.4, F12.8 and
  F12.14. The ledger cell now states this explicitly (fixed during this
  review — it previously read only "Phase 14 complete").
- E15.0 (scope gate) is satisfied by Hady's own 01:14 EET order, which
  confirmed all three Phase 15 sub-modules (installments, projects/BOQ,
  consignment) and F14.6 by name. No unfinished UI is presented as
  production-ready for any of them.
- F15.1's recorded default is honored: **no interest and no fees by
  default** (late-fee policy per-business settings, both 0 by default,
  snapshotted onto the plan at creation; a fee is assessed only when the
  percent is > 0). Interest/fees need Hady's approved policy.

## 2. Full suite + static checks — on the final code (HEAD `aed87f8`)

- Full Pest suite: **1547 passed (22054 assertions), 0 failed**,
  391.02s, fresh sqlite (`/tmp/dukkanos_review1415_full.sqlite`), log
  `~/workspace/logs/review1415_pest.log`. The same count was reached
  twice on the final code (the F15.3 verification run and this review
  run).
- Pint PASS 1625 files; PHPStan OK L6; ESLint 0 errors (21 pre-existing
  warnings); Prettier clean (`npm run format:check`); vue-tsc clean;
  Vitest 26 passed; vite build clean 5.92s.
- `migrate:fresh --seed` clean: **250 migration files, 250 applied**
  (000230–000247 added by Phases 14+15). (The F15.3 completion note said
  249 — a miscount; the file count and the migrations table agree at
  250.)
- These were run on the final HEAD: the only changes after the F15.3
  verification bar were documentation edits (the ledger fix in §3) — no
  code.

## 3. FEATURE_LEDGER + PROJECT_STATUS completeness

- FEATURE_LEDGER.md: 9 rows for Phases 14+15 — all Done. Every row has
  a plan link, a summary, test evidence, an E-case entry (or the explicit
  no-dedicated-E-case statement for F14.6, see §1), a deliberate-failure
  proof, and a completion note with real numbers. (Checked by script:
  all 9 rows present; the F14.4/F14.5 proof cells were inspected by hand
  and are present.)
- PROJECT_STATUS.md: every Done feature has its own `##` section
  (§160–§168), plus the decision sections (§128 and the 5 Dec 01:14 EET
  Phases 14+15 decision).
- Residuals are listed per feature in the ledger Notes column (see §5).
- Ledger hygiene fixed during this review (not a blocker, fixed rather
  than deferred): the three F15 Done rows had been appended at the end
  of the Phase 14 block, leaving the Phase 0-seeded "Not started" rows
  stale under the Phase 15 header — the ledger claimed F15.1–F15.3 were
  both Done and Not started. The Done rows now sit under the Phase 15
  header and the stale duplicates are gone (verified: no feature now
  carries conflicting statuses). The F14.6 E-case cell was made explicit
  at the same time.

## 4. Gates — still open, as decided

- Phase 4 gate: OPEN until the accountant reviewer is named (Q14).
- Alpha Pilot gate: explicitly OPEN and blocked from live shop rollout
  until the accountant reviewer is named AND the Phase 12 pull-forwards
  are done. The pull-forwards are all DONE (F12.2 minimum printing,
  F12.11 hourly encrypted backups, F12.9 security essentials) — the
  accountant reviewer is the remaining blocker.
- Phase 14 and Phase 15 gate reviews: after the joint push + CI green.
  The accountant reviewer must be named before the Phase 11/12 sign-offs
  (unchanged).

## 5. Residuals (carried, per feature — from the ledger)

The shared residual across almost every feature: **real MySQL 8.4
verification waits for the CI run after the joint push** — that is exactly
what the push + CI will resolve. Feature-specific residuals, unchanged
from their completion notes:
- F14.1: no provider adapter (manual entry only); no automatic daily
  fetch; no rate alerts (a stale rate produces no warning yet).
- F14.2: foreign↔foreign settlement refused; withholding refused
  cross-currency; `SupplierBalanceService` returns a LIST, not a keyed
  map (callers must find the row by currency).
- F14.3: revaluation is one journal per currency; the reversal lands the
  next day; no per-document revaluation report.
- F14.4: conversion happens only at the movement-writing seam
  (purchase receipt / purchase-return quarantine transfer-in); no
  re-costing of historic movements.
- F14.5: landed cost is base-currency only; the last non-zero-basis line
  absorbs the rounding remainder; cancel reverses both journals and
  restores averages pro-rata.
- F14.6: per-line rounding residue (2000.00 / 48.50 = 41.2371, and
  41.2371 × 48.50 = 1999.9994 — the GL and the base outstanding carry
  1999.9994, the journal stays balanced in base); no foreign price
  lists; `use_last_price` uses the last price as-is across currencies;
  the POS sells in base only.
- F15.1: no settlement discount (needs the accountant's policy); no
  foreign price lists; `use_last_price` is currency-blind; POS sells in
  base only; fee policy is per-business, snapshotted at creation.
- F15.2: no reopen action; the floor/below-cost policy is NOT enforced
  on BOQ → quotation conversion (needs the accountant's confirmation);
  BOQ prices are base-currency (a foreign-currency invoice still
  fulfills by QUANTITY); the BOQ is not a stock reservation.
- F15.3: no cable-roll consignment sales (refused at posting); no
  foreign-currency consignment (refused at posting); the consignment
  purchase invoice carries no tax; a consignment sales return is
  restock-only.

## 6. Snapshot scope (changed paths only)

Base: local commit `631efd4` (the local commit that recorded the CI #18
fix push — GitHub head `f174a838d85ffee93962fefafaca3e97890e8714`) →
HEAD `aed87f8` + this review commit. (Local git does not hold the GitHub
snapshot objects; the base is taken from
`~/workspace/dukkanos.muse-github-snapshot-sync.json`, 23 entries.)

- **237 changed paths** (working-tree diff at review time), 20,115 lines
  added / 158 deleted. The review commit adds this document
  (`docs/review/14-15-review.md`) and the PROJECT_STATUS §169 section,
  taking the pushed set to **238 paths**.
- Total content: **2.58 MiB**; NUL-delimited manifest: **11,605 bytes**
  (limit 1 MiB — well inside).
- Exclusions clean: neither `.github/workflows/ci.yml` nor
  `public/favicon.ico` is in the set.
- No sensitive paths (no `.env`, credentials, secrets, keys).
- No build artifacts, no `node_modules`, no `vendor`, no sqlite files,
  no logs.
- **No binary files at all** — no images, fonts, archives or databases
  in the set.
- Largest files: `tests/Feature/Fx/FxAccountingTest.php` (775 lines
  added), `tests/Feature/Installments/InstallmentsTest.php` (653),
  `tests/Feature/LandedCost/LandedCostTest.php` (620),
  `tests/Feature/Fx/ForeignPurchasesTest.php` (586),
  `PROJECT_STATUS.md` (535).
- By directory: 137 `app`, 30 `lang` (ar+en), 26 `resources` (all
  `resources/js`), 18 `database`, 14 `tests`, 9 `docs`, 1 `routes`.
- 18 migrations (000230–000247), 14 test files, 26 `resources/js`
  files, 9 docs files (the 9 plan files).
- Unpushed local commits: 10 (from `cf981b8` through `aed87f8`) + this
  review commit.

## 7. MySQL pre-push checks

- Every new index/unique in the 000230–000247 migrations either carries
  an explicit short name (e.g. `lcd_receipt_unique`,
  `exr_business_cur_from_unique`) or, where Laravel generates the name,
  stays well under 64 chars (longest generated: 55 chars,
  `fx_revaluations_business_id_revalued_at_currency_unique`). The
  72-char string a naive computation produces for the landed-cost
  receipt unique never materializes — the migration passes the explicit
  short name.
- No `nullOnDelete()` without `->nullable()` anywhere in the
  000230–000247 migration range.
- No TODO/FIXME/XXX/stub markers in any changed PHP/Vue/TS/JS file —
  the single grep hit is the ISO 4217 code `XXX` (no currency) used as a
  test fixture in `ExchangeRatesTest.php`, not a marker.
- Suite guards green: `IndexNameLengthTest` +
  `ForeignKeyNullabilityTest` (part of the 1547).
- Real MySQL 8.4 verification itself waits for CI after the push
  (see §5).
