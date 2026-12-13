# P21-ADR-01 — Team sessions: shop-scoped visibility, hashed session reference

- **Status:** Accepted — implemented in Phase 21 (Platform Roadmap v1, F21.1–F21.5, E21.1–E21.4; P-14).
- **Date:** 2026-12-13

## Context

Sessions are global to a user account (`sessions.user_id`), not to a
shop. A staff member can belong to more than one shop, and the raw
session id is a bearer credential: anyone holding it can present it
as the session cookie. The roadmap's `login_history.session_id`
column and "owner sees the team's sessions" therefore cannot be
implemented literally without (a) leaking one shop's sign-in activity
(IP, device, times) to another shop's owner, and (b) handing the
owner a credential that hijacks the member's session.

## Decision

1. **Hashed reference only.** `login_history` stores
   `session_id_hash` (SHA-256 of the session id), never the raw id.
   The team screen, its Inertia props and the audit log carry only an
   opaque reference (a hash prefix). The raw id never leaves the
   server for another person's session. The member's own sessions
   screen is unchanged (F21.2: self-service stays as it is), except
   its audit rows now also store the hash prefix instead of the raw
   id that F2.1 recorded.
2. **Shop attribution at sign-in.** A login-history row is attributed
   to the shop whose address was used, else to the user's sole active
   membership, else to no shop (`business_id` null — an apex sign-in
   by a multi-shop user, or the platform owner). A shop owner sees
   only rows attributed to their shop, plus unattributed rows when
   the member's only active membership is that shop (then the
   activity can only be that shop's). Rows attributed to another
   shop are never listed, counted or revocable from this shop, and
   legacy sessions with no history row follow the same rule.
3. **Revocation scope follows visibility.** "Revoke all" revokes all
   sessions visible under rule 2 for that shop — labelled as this
   shop's sessions in the UI. Deleting a session row ends that
   device everywhere (the session itself is global); that is the
   unavoidable effect of revoking a device that signed in to this
   shop, and it is stated in the confirmation text. The remember-me
   token is rotated on any revocation so a recaller cookie cannot
   silently re-authenticate the revoked device (F2.1 mechanism);
   other live sessions stay signed in.
4. **Authority.** Viewing needs `members.view` (Owner, or Manager
   with the permission; Cashier 403). Revoking needs
   `members.manage`, and a non-owner can never revoke an Owner's
   sessions. Nobody can revoke the platform owner's sessions from a
   shop screen (F21.4) — the screen does not even offer it, and the
   endpoint refuses with a message. Revoking your own current
   session from the team screen is refused; use logout.
5. **Platform console stays metadata-only** (P17-ADR-02): counts and
   last-activity timestamps, never IP addresses, user agents, session
   references or login-history rows. A test asserts the console
   payloads contain none of those keys.

## Consequences

A multi-shop member's apex sign-in is visible only to themselves
until they sign in through a shop address. That is the privacy
boundary working as intended, not missing data: the alternative is
cross-shop surveillance. The owner of the shop a device actually
signed in to can always see and kill that device, which is the
roadmap's gate scenario.
