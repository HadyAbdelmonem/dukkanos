# P17-ADR-08 — Owner visibility of attribution

- **Status:** Accepted in principle — recorded in Phase 17 per Platform Roadmap v1 §2.1; implemented in Phase 20, **not** in Phase 17.
- **Date:** 2026-12-13

## Context

Phase 20 shows who created, posted and received money on a document. The payer's name could be restricted to Owner/Accountant or shown to every role that can open the invoice.

## Decision

Show attribution to any role that can already see the invoice's payment information; no new disclosure. Attribution is visible on the document screen, in the activity log and in reports, and never on a printed or PDF document. Attribution fields are set server-side from the authenticated user; a payload carrying any of them is rejected, not sanitised.

## Consequences

No role gains information it could not already reach through the payment data, and printed copies stay free of internal names.
