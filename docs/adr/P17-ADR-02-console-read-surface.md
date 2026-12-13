# P17-ADR-02 — What the console may read

- **Status:** Accepted — Phase 17, Platform Roadmap v1 §2.1, decision Q-3 default
- **Date:** 2026-12-13

## Context

The console is the only cross-tenant surface. It could read full business data or metadata only.

## Decision

Metadata plus activity only: shop names, subdomain, status, owner name/email, member counts and roles, last activity, user verification/platform flags, and the audit feed (action, actor, target, changed field **names** — never change values). No financial documents, balances or customer data. No password hash, two-factor secret, recovery code or token is ever rendered. Presenters build whitelisted arrays field by field; models are never serialised into props.

The console is not a business: no tenant context is bound, it has its own layout, and every read, write, failure and refusal writes an audit row with `business_id` null and the target business in the payload.

## Consequences

The platform owner cannot "look inside" a shop from the console. That would require a separate, audited impersonation feature, which this track does not build.
