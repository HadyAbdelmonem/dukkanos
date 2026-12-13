# P18-ADR-01 — Shop address transport: path prefix `/s/<slug>`

- **Status:** Accepted — Phase 18 ships the path prefix. This records the
  transport choice P17-ADR-06 left open (decision Q-1): **`/s/<slug>` is
  live in code**; real subdomains are not.
- **Date:** 2026-12-13

## Context

Phase 18 gives each shop its own address. A real subdomain per shop needs
wildcard DNS **and** a wildcard TLS certificate on the hosting plan; that
is not available (Render free tier / current plan, no wildcard TLS), so
the roadmap's documented fallback applies (F18.6): ship `/s/<subdomain>`
behind the same middleware contract.

## Decision

- The slug stays in `businesses.subdomain` (Phase 17): lowercase, 3–30
  chars, `[a-z0-9-]`, no leading/trailing hyphen, reserved-word list
  (roadmap list plus every top-level path the app owns), database unique
  index. Legacy shops with a null slug are backfilled by migration
  `2026_12_13_000003`; every newly created shop gets a slug at creation.
- `ResolveShopSlug` is the tenant-resolution middleware, running before
  authentication on every `/s/{shopSlug}/...` route. It reads the slug
  from the **path only** — `Host` and `X-Forwarded-Host` are never read,
  so a forged header cannot switch tenants (E18.2). Unknown, reserved or
  malformed slug: neutral 404. Mixed-case slug: redirect to the canonical
  lowercase address. Retired slug (rename, F18.7): redirect to the new
  address for 30 days.
- The business module routes are registered twice: at the legacy root
  (`/businesses/{business}/...`, existing bookmarks and printed links
  keep working, membership still enforced) and under the shop address
  (`/s/<slug>/businesses/{business}/...`, name prefix `shop.`). Only the
  shop's own business routes and its sign-in screens live under the
  address; the chooser, business creation, setup wizard, invites,
  platform console and the e-invoice webhook stay root-only and 404
  under `/s/<slug>`.
- Inside the address, the client keeps Inertia visits under it
  (`resources/js/utils/shopAddress.ts`) and the middleware rewrites
  server redirects to legacy business URLs (and the guest bounce to
  `/login`) back under `/s/<slug>`. Plain full-page anchors to legacy
  URLs still work through the root routes.

## Consequences

- Switching to real subdomains later is a transport change: the slug
  source moves from path to host, `ShopAddress` builds host URLs, and
  the middleware contract (resolve → assert → 404 on mismatch) is
  unchanged.
- E18.6 (rendered page on the real subdomain over HTTPS) is **adapted,
  not satisfied**: the equivalent evidence is the deployed app serving
  `/s/<slug>` over HTTPS with the URL visible. That rendered gate, real
  MySQL CI, and Hady's approval are still owed; Phase 18 is
  `Implemented (unverified)` until then.
- Route count roughly doubles (~620 `shop.` routes). Route caching in
  production absorbs the matching cost.
