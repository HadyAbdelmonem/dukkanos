# P18-ADR-02 — One tenant source under the shop address

- **Status:** Accepted — implemented in Phase 18 (F18.3).
- **Date:** 2026-12-13

## Context

Tenancy historically came from the `{business}` route parameter plus an
active membership (`ResolveTenantContext`, `ResolvesBusiness`). Phase 18
adds a second name for the tenant — the slug — and the two must never
disagree: a request under shop A's address must not act on shop B, even
for a user who is a member of both (E18.3). The roadmap also required
auditing the raw `Business` lookups outside `ResolvesBusiness`.

## Decision

The slug is the primary source under `/s/<slug>`; the route parameter
must match it. The assertion is layered, so no single registration
mistake reopens the gap:

1. `ResolveShopSlug` (before auth): a `{business}` parameter that
   disagrees with the resolved shop 404s; non-business surfaces under
   the address 404. It then drops `shopSlug` from the route parameters
   so controllers receive exactly their legacy parameters, in order.
2. `ResolveTenantContext` (after auth): re-asserts slug == `{business}`
   before the membership lookup, then enforces active membership and
   the suspension refusal as before.
3. `ResolvesBusiness::accessibleBusiness`: re-asserts before resolving.
4. `HandleInertiaRequests` shared props (permissions, sandbox flag,
   alert count) return empty/false on a slug mismatch instead of
   describing a foreign business.

The slug alone grants nothing: membership is still required on every
business route, a signed-in non-member at `/s/<slug>` gets the same
neutral 404 as a foreign id, and the platform owner gets no shop data
through the address (P17-ADR-02 stands).

## Raw `Business` lookup audit (F18.3)

Every `Business::query()` lookup in `app/` outside the helper was
checked against the resolved tenant:

- `HandleInertiaRequests` (3 lookups by route `{business}`): guarded by
  the slug-mismatch check above.
- `SetupWizardController` (session-stored business id): platform-owner
  only, root-only route (never under `/s/<slug>`), membership-scoped
  query. No change needed.
- `StoreDigestRecipientRequest`, `AttachmentPolicy`, catalog/inventory
  merge and cable-roll actions, HR lock lookups: all keyed by an
  already tenant-scoped record's `business_id` or the resolved
  business itself, after `ResolveTenantContext` matched slug ==
  `{business}`. They cannot name a different tenant than the request
  resolved.
- Console commands (benchmarks, depreciation, alerts, backups, digest,
  e-invoice retry, seed-chart): operator-run, no request tenant; out of
  scope for address resolution.
- Platform console lookups (`PlatformShopsController`, presenter):
  metadata-only, platform-owner gated, root-only (P17-ADR-02).

## Consequences

- Cross-tenant attempts under a shop address are indistinguishable from
  nonexistent pages (404 page and JSON), including POST/PATCH and a
  `business_id` payload that disagrees with the address.
- Legacy root routes keep the membership-only rule; they are a
  compatibility surface, not a second tenant source, because they carry
  no slug to disagree with.
