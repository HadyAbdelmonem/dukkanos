# P17-ADR-03 — Provisioning transaction boundary

- **Status:** Accepted — Phase 17, Platform Roadmap v1 §2.1
- **Date:** 2026-12-13

## Context

Creating a shop writes the business, settings, template roles, accounting foundation, owner user, Owner membership, default branch, warehouse and cashbox. A half-created shop (no owner, or an owner with no shop) is a defect, not a partial success.

## Decision

One database transaction (`ProvisionShopAction`, reusing `CreateBusinessAction`, `CreateBranchAction`, `CreateWarehouseAction`, `CreateCashAccountAction`), with an idempotency key on the form recorded in `platform_provisioning_requests` inside the same transaction. A double submit or retry with the same key and payload returns the already-created shop; the same key with a different payload is a 409. The payload is stored only as an HMAC hash.

One business per shop owner (P-6): the owner email must be a new account (provisioning never resets or hijacks an existing account), and `businesses.provisioned_owner_id` is unique in the database for provisioned shops. Businesses that predate Phase 17 are grandfathered: the migration stamps `provisioned_owner_id` only where the owner owns exactly one business, so legacy multi-shop owners never break the unique index.

## Consequences

A failure at any step rolls back everything, including the owner account and the idempotency row, and the failed attempt is audited. A mail failure (Phase 19) must not roll back a created shop; it surfaces as "credentials created, delivery failed, resend".
