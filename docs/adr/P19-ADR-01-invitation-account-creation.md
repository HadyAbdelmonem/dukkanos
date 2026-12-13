# P19-ADR-01 — Invitation account creation: token row, account at acceptance

- **Status:** Accepted — Phase 19 implementation.
- **Date:** 2026-12-13

## Context

Before Phase 19 an invitation required an existing account
(`InviteMemberAction` threw `members.user_not_found`), so a new
employee could not be added at all. Roadmap P-7/F19.1–F19.3 fix
the model: an invitation is a row with a hashed token, an email,
a role and an expiry; the account is created when the invitee
accepts and sets a password.

## Decision

- `business_invitations` (migration `2026_12_13_000004`):
  business, email (lowercased), optional name captured at invite
  time, role, branch/warehouse/cash-account scope, `invited_by`,
  `token_hash` (SHA-256 of a 64-char random token; the raw token
  exists only in the emailed link), `expires_at` (7 days,
  `INVITATION_EXPIRY_DAYS`), `accepted_at`/`accepted_user_id`,
  `revoked_at`, `replaced_at`, send counters. A pending
  invitation grants nothing.
- Unique pending per business + email is enforced in the invite
  action's transaction (lock, mark the old row `replaced_at`,
  insert the new one) rather than a partial unique index, which
  is not portable between SQLite and MySQL here. The old token
  stops working the moment it is replaced.
- Acceptance (`AcceptInvitationAction`, row locked) is the only
  place memberships are created from invitations:
  - unknown email → create the `users` row now (invited email,
    captured/typed name, chosen password under the shared
    `PasswordPolicy`, `email_verified_at` set — holding the
    inbox is the proof), then the active membership + role
    assignment with the invited scopes;
  - existing account → no second user; the invitee must be
    signed in as the invited email and confirms, either from
    the emailed link or from "my invitations" by id (the action
    re-checks the signed-in email, so the id alone grants
    nothing). Sign-in for this path is the root `/login` with
    the invitation as the intended URL, because F18.4 refuses
    non-members at the shop sign-in and the invitee is not a
    member until confirmation.
- Refusals are distinct and create nothing: invalid, expired,
  revoked, replaced, already accepted (replay), wrong email
  (submitted or signed-in), existing account must sign in,
  suspended shop, already a member, owner of another shop
  invited as owner (P-6 re-checked at acceptance). An invalid
  token — including a valid token opened under another shop's
  `/s/<slug>` address — leaks no shop or email.
- Legacy pre-Phase-19 `business_members` rows in `invited`
  status keep their old accept/decline path untouched; new
  invites never create such rows.
- After acceptance the member is signed in and lands on the
  shop dashboard, through 2FA enrollment/challenge first when
  the existing owner-enforcement rules require it (F19.7).
- Resend issues a new token (old link dies), restarts the
  expiry and is rate-limited per email and per business;
  revoke kills the link immediately. Both are audited, as are
  invite, replace, decline, account creation and acceptance.

## Consequences

- Double acceptance / replay creates exactly one user and one
  membership (locked row + unique user email + unique
  business/user membership).
- The rendered gate (real inbox → set-password → dashboard,
  E19.7) and real-MySQL CI are still owed; Phase 19 is
  `Implemented (unverified)` until then.
