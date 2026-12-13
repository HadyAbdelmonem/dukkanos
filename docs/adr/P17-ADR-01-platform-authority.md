# P17-ADR-01 — Platform authority model

- **Status:** Accepted — Phase 17, Platform Roadmap v1 §2.1 (owner approved continuing on the third branch, 13 Dec 2026)
- **Date:** 2026-12-13

## Context

One platform owner creates every shop and is the only cross-tenant actor. Options: a dedicated admin guard, or one flag on the existing user with a gate, policy and middleware.

## Decision

One boolean `users.is_platform_owner` (default false, indexed), one `platform` gate backed by `PlatformPolicy`, one `EnsurePlatformOwner` middleware on every `/platform/*` route and on the business-creation endpoints. No second auth guard, no parallel session model.

The flag is granted **only** by `PlatformOwnerSeeder` (explicit `PLATFORM_OWNER_EMAIL`), never through the app UI, never mass-assignable. Granting is audited (`platform.owner_granted`, `business_id` null). The platform owner is held to the same mandatory 2FA enrollment as a shop owner.

## Consequences

Platform users are ordinary `users` rows; a shop user promoted by mistake is one flag away from cross-tenant metadata reads. That is why the flag is seeder-only, not fillable, and every console read/write/refusal is audited with the actor named.
