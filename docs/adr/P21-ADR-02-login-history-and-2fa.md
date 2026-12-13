# P21-ADR-02 — Login history, 90-day retention, new-device flag, 2FA interplay

- **Status:** Accepted — implemented in Phase 21 (F21.3, F21.5, E21.2–E21.4; P-14).
- **Date:** 2026-12-13

## Context

The `sessions` table is the only device record and its rows vanish
on expiry or revocation, so "which device was that?" is unanswerable
after the fact. Two-factor adds a state the history must not blur: a
session that passed the password but not the challenge is signed in
yet not fully authenticated, and revoking it must end the challenge
too.

## Decision

1. **Table.** `login_history` (migration `2026_12_13_000006`):
   user, nullable business (attribution per P21-ADR-01), hashed
   session reference, IP, user agent, parsed device/browser/OS,
   `is_new_device`, `two_factor_required`,
   `two_factor_satisfied_at`, `logged_in_at`, `logged_out_at`,
   `ended_reason` (`logout`, `revoked_by_self`, `revoked_by_team`,
   `shop_suspended`, `session_rotated`), `revoked_by`. No secret,
   token or password material is stored; the user agent is kept for
   the record but only the parsed device is shown to the shop owner.
2. **Recording points.** Password sign-in (after the session id is
   regenerated), invitation acceptance, and — via a post-response
   middleware that runs only when the session carries no history
   marker — remember-me restores and any other path that ends with
   an authenticated session. Logout, self/team revocation and shop
   suspension close the row with the reason and actor.
3. **2FA interplay.** The row is written at password success with
   `two_factor_required` set when enrollment or a challenge is owed;
   satisfying the challenge (or confirming enrollment) stamps
   `two_factor_satisfied_at` and rotates the session id (privilege
   change), carrying the history row to the new id. The team screen
   badges a session still waiting on 2FA, and revoking it deletes
   the session row, so its next request — challenge included — is
   refused as a guest. Remember-me never bypasses 2FA (existing
   F2.2 rule) and its restored session is recorded the same way.
4. **New-device flag (F21.5, non-blocking).** A sign-in whose IP or
   parsed device was not seen for this user in the previous 30 days
   (within the same shop attribution scope, so the flag itself leaks
   nothing cross-shop) is marked `is_new_device` and badged for the
   owner. No blocking, no challenge, no email in this track.
5. **Retention.** 90 days from `logged_in_at`
   (`LOGIN_HISTORY_RETENTION_DAYS`, default 90), pruned daily by
   `login-history:prune` on the scheduler. The owner's history list
   shows the retained window only.

## Consequences

Device history survives session expiry for 90 days and answers the
owner's question after the fact, while the retention bound keeps
IP/device data from accumulating indefinitely. A session that simply
expires keeps `logged_out_at` null; the screen derives "expired"
from the absence of a live session row rather than inventing a
logout time.
