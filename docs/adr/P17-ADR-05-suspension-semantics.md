# P17-ADR-05 — Suspension semantics

- **Status:** Accepted — Phase 17, Platform Roadmap v1 §2.1, decision Q-4 default
- **Date:** 2026-12-13

## Context

Stopping a shop could reuse `archived` or be a new state. Archived shops are read-only history owned by the shop owner; suspension is a platform action that must be reversible and explainable.

## Decision

A new `businesses.status = suspended` with `suspended_at` and a mandatory `suspended_reason`, set only through the console and audited with actor, reason and before/after. Enforcement is server-side in three places: sign-in is refused for a member whose every active membership is suspended (checked after the password proves correct, so status never leaks to someone who only knows an email); live sessions of the shop's members are deleted and remember tokens rotated (the platform owner's own console session is never killed); every business route returns 403. Archiving or unarchiving a suspended shop is refused, so neither is a side door out of a suspension. Reactivation restores sign-in and routes; nothing is deleted and no document changes. Repeating a suspend/activate is a no-op with a message, not a duplicate audit row.

## Consequences

A member of both a suspended and an active shop can still sign in and use the active shop; the suspended shop's routes 403. Suspension deletes that member's live sessions, so they sign in again for the active shop.
