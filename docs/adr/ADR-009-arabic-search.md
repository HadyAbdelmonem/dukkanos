# ADR-009 — Hybrid Arabic search (mandatory Phase 0 ADR)

- **Status:** Approved — Phase 0 gate, 1 Dec 2026 (owner: Hady Abdelmonem)
- **Date:** 2026-12-01
- **Deciders:** Owner (approver); senior product engineer / architect (author)
- **Roadmap references:** Roadmap §2 (Search, Phase 0 ADR 4), F3.4, Appendix B, §6 Q18; Baseline §8, §15
- **Related ADRs:** ADR-001 (stack — MySQL 8.4), ADR-002 (tenancy), ADR-008 (unit snapshots — search must not rewrite display text)

## Context

Arabic search is a core requirement, not a nice-to-have (Roadmap §2). A
cashier typing `لمبه` must find `لمبة LED موفرة`; `افياش` must find
`أفياش`; `32 امبير` must find `قاطع ٣٢ أمبير`; a barcode scan must return
the exact product first. Arabic text varies in alef forms, teh marbuta,
alef maksura, tashkeel, tatweel, and Arabic-Indic vs Western digits — and
MySQL full-text search alone does not reliably tokenise short numerics and
decimals such as `2.5` or `32`. The search must be fast at POS (p95 < 200 ms
on 50,000 products; barcode lookup < 50 ms) and must never reveal another
tenant's catalogue. This ADR is the mandatory Phase 0 ADR 4.

## Decision

1. **One normalisation, applied identically at index time and at query
   time, to the search column only.** Display text is never normalised —
   the product's original/display name is preserved exactly (E1.6).
   Normalisation rules (Roadmap F3.4):
   - remove tashkeel and tatweel;
   - unify alef forms (أ إ آ ٱ → ا);
   - ى → ي; ة → ه; ؤ/ئ handling as specified in implementation;
   - convert Arabic-Indic digits ↔ Western digits (both directions, so
     `٣٢` and `32` match);
   - lowercase Latin; trim and collapse spaces.
   The normaliser is a pure, tested function (`ArabicNormalizer`, F1.6)
   used by both indexing and querying — a single implementation, never two
   copies that can drift.
2. **Indexed search text.** Each searchable record carries a normalised
   `search_text` column, built at write time from: name, aliases, SKU,
   barcode, supplier product codes, brand, category, and attribute values
   (F3.4). The column is indexed; queries never scan unindexed text.
3. **Aliases.** A `product_aliases` table maps colloquial names to products
   (e.g. "وصلة" / "فيشة" / "بريزة" → the same product), manageable in the
   UI and in import (F3.4).
4. **Hybrid query plan** (in order):
   - **Exact barcode / SKU / code lookup first** (indexed equality).
   - **Indexed prefix lookup** (`LIKE 'normalized_query%'`) for short
     tokens and numbers.
   - **FULLTEXT / NGram or a normalised token table** for broader
     Arabic/Latin text search.
   - **Fallback paths for short numeric/decimal tokens** (e.g. `2.5`,
     `32`) that FULLTEXT/NGram may not reliably tokenise.
   Multi-word queries are order-independent AND matching; each token matches
   by prefix or substring.
5. **Ranking (stable, documented):** exact barcode > exact SKU > exact
   alias > alias/name prefix > name contains > other fields, with stable
   tie-breakers (F3.4).
6. **`ngram_token_size` is an environment constraint, not a required server
   change.** The implementation must not depend on a server-only
   `ngram_token_size` change as its sole solution; the production host's
   capabilities are documented and the implementation is chosen and
   benchmarked in Phase 3 (Roadmap §2, F3.4).
7. **Performance budgets (mandatory):** p95 < 200 ms on 50,000 realistic
   products; barcode scan lookup < 50 ms (F3.4, E3.8). Budgets are measured
   with the recorded benchmark method, not asserted.
8. **Tenant isolation.** Search is scoped to the current business
   (ADR-002); a query cannot reveal another tenant's catalogue (E3.8).

## Consequences

- **Positive:** cashiers find products by how people actually speak and
  type, including colloquial aliases — the POS stays fast under real shop
  conditions.
- **Positive:** the hybrid plan degrades gracefully: exact lookups stay
  fast even if the text-search branch is slow, and short numerics (the
  common case for electrical items: `2.5`, `32`) have an explicit fallback
  instead of silently failing.
- **Negative / cost:** `search_text` must be rebuilt whenever a searchable
  field changes (name, alias, barcode, category…); the rebuild path is
  part of every relevant write, and a stale index is a bug. Benchmarking
  with 50,000 realistic products is a real Phase 3 task, not a formality.
- **Constraint:** normalisation is for the index only. Any UI that shows
  normalised text to the user is a defect.

## Alternatives considered

- **MySQL FULLTEXT only** — rejected as the sole mechanism. It does not
  reliably handle short numeric/decimal tokens or the full Arabic
  normalisation set, and it cannot express the required ranking
  (barcode > SKU > alias > prefix) on its own.
- **External search engine (Elasticsearch / Meilisearch / Typesense)** —
  rejected for the pilot. It adds a service to operate, secure, back up,
  and keep tenant-isolated, for a 50,000-product catalogue that MySQL can
  serve inside the budget. Revisit in Phase 16 only if the Phase 3
  benchmark fails and the failure is evidenced.
- **Application-side filtering (load rows, filter in PHP/Vue)** — rejected.
  It violates Baseline §8 (never load all rows to filter/sort/paginate)
  and cannot meet the p95 budget.
- **Normalising the display name itself** — rejected. It would corrupt
  product names on invoices, labels, and reports, and break the E1.6
  requirement.

## Security / privacy / cost implications

- Search is a data-leak vector if unscoped: the tenant scope (ADR-002) is
  enforced in the query itself, and E3.8 proves a query cannot reveal
  another tenant's catalogue — including through ranking/snippets.
- No additional infrastructure cost in the pilot: MySQL 8.4 indexes +
  application normaliser. The external-engine alternative would add
  hosting, backup, and isolation cost.
- Search input is untrusted: it is parameterised, never concatenated into
  raw SQL (Baseline §8).

## Migration / rollback

- Greenfield: the normaliser (F1.6), `search_text` column, aliases table,
  and hybrid query land in Phases 1–3. The `search_text` for existing rows
  is built by a backfill command that is itself tested (re-run safe).
- If the FULLTEXT/NGram branch underperforms in the Phase 3 benchmark,
  the fallback is the normalised token-table branch — the hybrid plan is
  designed so one branch can be preferred without changing the API,
  ranking, or normalisation. A change of branch is recorded in this ADR.

## Tests / evidence required

- E1.6: `ArabicNormalizer` unit suite — Appendix B cases plus mixed
  Arabic/Latin, Arabic-Indic/Western digits, tashkeel, tatweel, repeated
  spaces, empty input; normalisation must not alter the displayed name.
- E3.7: Appendix B cases, alias matching, order-independent AND matching,
  prefix/substring behaviour, ranking (exact barcode > exact SKU >
  alias/name prefix > name contains > other fields), supplier codes,
  brand/category/attributes, mixed Arabic/English queries.
- E3.8: tenant isolation + benchmark — 50,000 realistic products,
  p95 < 200 ms, barcode lookup < 50 ms, using the recorded ADR benchmark
  method.
- Appendix B minimum cases (stored name → query → must match) are the
  acceptance floor, not the whole suite.

## Conflicts / questions

- **FULLTEXT/NGram vs normalised token table — final branch choice.**
  The roadmap requires the choice to be benchmarked and documented in an
  ADR during Phase 3. This ADR therefore decides the hybrid plan, the
  normalisation, the ranking, and the budgets — but the final engine
  branch is decided by the Phase 3 benchmark. Status: **OPEN — decided by
  evidence in Phase 3, recorded as an amendment to this ADR.**
- **ؤ/ئ handling detail.** The roadmap lists it as "optionally" handled.
  The implementation records the exact choice in the normaliser's test
  suite. Status: **OPEN — decided with the Phase 1 normaliser
  implementation (F1.6), documented in its tests.**
- **Scale-barcode search (§6 Q18).** The parser (F3.10) is a separate
  feature; this ADR covers text/barcode search only. No conflict.

## Approval status

Proposed — awaiting owner approval at Phase 0 gate. Not approved.

## Amendment — Phase 3 benchmark (F3.4, 1 Dec 2026)

**Chosen branch: token-AND `LIKE` over the normalised
`search_text` column, with an exact-match fast path.**
No MySQL FULLTEXT/NGram, no token table, no external
engine. The fallback (normalised token table) stays
available without changing the API, ranking, or
normalisation if a later benchmark fails.

**Benchmark method** (`php artisan catalog:benchmark-search
--products=50000`): a dedicated benchmark business,
50,000 realistic products bulk-inserted in chunks of
1,000 (12 Arabic electrical name templates + "N أمبير"
suffix, SKUs `BENCH-{n}`, barcodes `622` + zero-padded n,
`search_text` built with the same `ArabicNormalizer`),
each query class run 20×, p50/p95/max reported.

**Results (1 Dec 2026, sqlite, 50,000 products):**

| Query class    | p50    | p95     | max     | Budget |
| -------------- | ------ | ------- | ------- | ------ |
| exact barcode  | 9.0 ms | 12.1 ms | 12.1 ms | < 50 ms |
| exact SKU      | 8.6 ms | 9.9 ms  | 9.9 ms  | < 50 ms |
| 1-token        | 84.9 ms | 101.3 ms | 101.3 ms | p95 < 200 ms |
| 2-token        | 81.8 ms | 105.6 ms | 105.6 ms | p95 < 200 ms |
| numeric token  | 39.9 ms | 63.6 ms | 63.6 ms | p95 < 200 ms |

All budgets met. **The fast path was added because the
first run WITHOUT it measured barcode p95 115.3 ms** —
the merged query (OR + ORDER BY CASE) scans the full
catalogue for a query the index could answer in
milliseconds. The fast path returns ONLY the exact
matches (a barcode/SKU scan never shows partial matches);
the token query runs only when nothing matches exactly.

**Caveat (honest): these are sqlite numbers, indicative
only. The MySQL 8.4 measurement must be re-run on the
live VPS before the Alpha gate.** The benchmark business
has no members and is invisible to users; it lives in the
dev sqlite file only.

**Recorded collapse:** "name contains" and "other fields"
share rank band 4 in the merged `search_text` column
(they cannot be distinguished); the testable ranking
(barcode > SKU > alias > prefix > contains) is fully
implemented. E3.7 and E3.8 verified at F3.4 (see
`docs/phase3/04-f3.4-plan.md` §8); the E2.6
search-snippet clause is verified there too.
