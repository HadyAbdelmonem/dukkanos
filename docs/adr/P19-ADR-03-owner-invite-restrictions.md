# P19-ADR-03 — Owner-role grants: owner-only, confirmed, audited

- **Status:** Accepted — Phase 19 implementation (roadmap Q-6
  recommended default).
- **Date:** 2026-12-13

## Context

The Manager template carries every permission (owner
instruction 2026-12-09), including `members.invite` and
`members.manage`. A permission check alone therefore lets a
manager invite — or promote — a second Owner, who can then
remove the real owner. Roadmap F19.5 requires an explicit
confirmation for a second Owner; Q-6's default is that only the
current Owner may invite one.

## Decision

- `PermissionService::assertCanGrantOwnerRole` is the single
  guard, used by both grant paths so neither bypasses the
  other: inviting the Owner template and editing a member's
  role to Owner. It requires (a) the actor to hold the Owner
  template in this business (active membership), and (b) an
  explicit `confirm_owner` confirmation. The UI shows the
  confirmation checkbox with the warning; the server enforces
  both regardless of the UI.
- The same owner-only rule covers resending, revoking and
  replacing a pending Owner invitation, so a manager cannot
  quietly cancel or reissue one.
- An account that already owns another shop cannot be invited
  or promoted to Owner here (one owner, one shop — P-6),
  checked at invite, at promotion and again at acceptance.
- Owner invites are audited with `owner_invite_confirmed` in
  the `members.invited` audit payload.

## Consequences

- Managers keep full staff administration (invite/edit/suspend
  non-owners) exactly as before; only Owner grants changed.
- Suspending/removing an existing owner still follows the
  pre-existing last-active-owner guard; this ADR does not
  change that surface.
