# P17-ADR-07 — Backfill of `posted_by`

- **Status:** Accepted in principle — recorded in Phase 17 per Platform Roadmap v1 §2.1; implemented in Phase 20, **not** in Phase 17.
- **Date:** 2026-12-13

## Context

Phase 20 adds `posted_by` to documents that have a posting step. Existing posted documents have no observed poster; the value could be guessed from `created_by` or left null.

## Decision

Backfill `posted_by = created_by` only where the document is in a posted state, mark the row as backfilled (a `posted_by_backfilled_at` timestamp or equivalent flag), and never present a backfilled value as observed. Drafts and cancelled documents keep `posted_by` null. The backfill is reversible, audited once per business, and its row count is reported in `PROJECT_STATUS.md`.

## Consequences

Historical attribution is explicitly inferred, not observed. Reports and screens must distinguish the two.
