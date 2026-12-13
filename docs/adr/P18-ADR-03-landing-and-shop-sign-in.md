# P18-ADR-03 — Post-login landing and sign-in at the shop address

- **Status:** Accepted — implemented in Phase 18 (F18.4, F18.5, F18.7).
- **Date:** 2026-12-13

## Context

A user with one shop used to land on a chooser listing that one shop
(the defect the owner reported). Phase 18 also adds sign-in at the shop
address and makes the slug immutable except through the platform owner.

## Decision

**Landing** (`PostLoginLanding`, used by `/`, sign-in and the two-factor
challenge):

- Platform owner → the console (`/platform`), always. The console is
  his home; shop screens stay reachable from the chooser when he also
  holds a membership. (Roadmap E18.4 requires the no-membership case;
  always-console is the recorded extension.)
- Exactly one accessible business → that shop's dashboard under its
  address `/s/<slug>/businesses/{id}/dashboard`. "Accessible" = active
  membership in a shop that is not suspended; archived still counts.
- Several → the chooser, which now lists each shop with its address and
  links the shop name to it. None → the chooser's empty state.
- A deep intended URL (the page a guest was bounced from) always wins;
  only the generic destinations (`/`, the chooser) are replaced by the
  landing rule. The target is stored as the intended URL before a
  two-factor enrollment/challenge detour, so the detour returns there.

**Sign-in at the address** (`/s/<slug>/login`, F18.4): credentials are
checked first, then membership — a non-member is refused with a clear
Arabic message ("this account is not a member of this shop"), stays a
guest, and the refusal is audited (`auth.login_refused_shop`); a member
of a suspended shop is refused with the suspension message even when
another of his shops is active. The platform owner may sign in at any
address and lands on the console. Password reset requested at the
address emails a link under `/s/<slug>/reset-password/...` and returns
the user to that shop's sign-in.

**Slug immutability and rename** (F18.7): no shop-side form, request
rule or endpoint can change `subdomain` (the business edit screen shows
the address read-only). Renaming is a platform-console action only
(`platform.renameShop`), audited with before/after, old slug redirecting
to the new address for 30 days (`business_slug_redirects`) and
unavailable to other shops while the redirect is live. The business id
never changes. A live availability endpoint
(`GET /platform/shops/subdomain-available`) backs the create/rename
forms so "taken, choose another" comes from the server; a concurrent
duplicate still resolves to a validation error via the unique index,
never a 500.

## Consequences

- Existing identity tests that asserted a post-login redirect to `/`
  now assert the landing target (`/businesses` for a user with no shop,
  the dashboard for a single-shop owner) — an intended behaviour change,
  recorded here.
- First sign-in for a shop owner still detours into mandatory two-factor
  enrollment (Phase 2/17 rule); the stored intended target brings him
  to his dashboard afterwards.
