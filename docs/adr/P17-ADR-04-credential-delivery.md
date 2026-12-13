# P17-ADR-04 — Credential delivery at creation

- **Status:** Accepted — Phase 17, Platform Roadmap v1 §2.1
- **Date:** 2026-12-13

## Context

The shop owner needs a first password. Options: show a generated password once, or email a set-password link. Real email transport is Phase 19; the live site does not send mail today.

## Decision

Both, in sequence: Phase 17 ships the one-time display as a clearly-marked interim path — the temporary password (supplied by the platform owner or generated) is shown once on the result screen, pulled from the session so a reload does not re-show it, never stored in plaintext and never logged. Phase 19 adds the durable set-password-by-email path and retires the interim display.

An idempotent replay never re-shows the password (it is not stored); it reports that the shop was already created.

## Consequences

Until Phase 19, handing over credentials is a manual step by the platform owner, and a lost temporary password means a password reset once mail works, or a new account. This is accepted for Phase 17 only.
