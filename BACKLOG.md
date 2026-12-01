# BACKLOG.md — DukkanOS

Ideas recorded here are **not in scope** until the owner approves them and they are
given a feature ID in the roadmap (or an ADR + ledger entry). Nothing in this file
authorizes implementation.

## Recorded in Phase 0 (1 Dec 2026)

| Idea | Source / note | Status |
|------|---------------|--------|
| Real-time provider verification for InstaPay / Vodafone Cash (gateway/API check instead of manual staff entry) | Roadmap Appendix D: explicitly out of scope by default; separate optional integration, needs approved provider + business account | Not approved — future integration only |
| ESC/POS silent printing / cash-drawer control via local bridge (e.g. QZ Tray) | ADR-010: only if a documented requirement justifies local install, security, signing, device support | Not approved — browser print is the pilot default |
| Full offline POS with sync + conflict resolution | Roadmap Phase 16 (F16.6); F12.6 covers offline tolerance only | Deferred to Phase 16 |
| AI-assisted supplier-invoice import (photo/PDF → draft purchase) | Roadmap Phase 16 (F16.4); never auto-posts | Deferred to Phase 16 |
| Loyalty points, bundles/kits, batch/expiry, serial/IMEI | Roadmap Phase 16 (F16.5) | Deferred to Phase 16 |
| HR & payroll | Roadmap Phase 16 (F16.3) | Deferred to Phase 16 |
| REST API `/api/v1` + OpenAPI, e-commerce/payment-gateway/messaging adapters | Roadmap Phase 16 (F16.7) | Deferred to Phase 16 |
| Cross-tenant product merge | Roadmap Phase 16: explicitly out of scope | Out of scope |

## Rules

- A backlog idea must not appear in the product as a working feature, a menu item,
  or an enabled button until it is approved, specified, and built completely per
  the Completeness Contract (Roadmap Section 0).
- Conditional features (advanced promotions, delivery, full service tickets,
  installments, BOQ, consignment, FX) are tracked in
  `docs/adr/ADR-013-conditional-scope.md`, not here — they already have F-IDs.
