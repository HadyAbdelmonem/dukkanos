# P19-ADR-02 — Real email: HTTPS-API transport, mail log, no fake "sent"

- **Status:** Accepted — Phase 19 implementation.
- **Date:** 2026-12-13

## Context

The live site ran `MAIL_MAILER=log`, so invitations and password
resets never left the application (roadmap P-8/F19.4, §0.2: a
screen may not claim something happened when it did not).
Render's free tier blocks outbound SMTP, so an SMTP-only
configuration cannot send from the current host. No provider
SDK (Resend/Postmark/Mailgun/SES) is installed, and adding one
is not required to call an HTTPS API.

## Decision

- `App\Shared\Mail\ApiMailTransport` is a real Symfony/Laravel
  transport registered as the `dukkan-api` mailer
  (`MAIL_MAILER=dukkan-api`). It posts to the provider HTTPS
  API — Resend (`POST https://api.resend.com/emails`, Bearer
  key) or Postmark (`POST https://api.postmarkapp.com/email`,
  `X-Postmark-Server-Token`) — configured purely by environment:
  `MAIL_API_PROVIDER`, `MAIL_API_KEY` (falling back to
  `RESEND_API_KEY`/`POSTMARK_API_KEY`), optional
  `MAIL_API_ENDPOINT`/`MAIL_API_TIMEOUT`, and
  `MAIL_FROM_ADDRESS` on a provider-verified domain. Because it
  is the configured mailer, invitations, resends **and**
  password resets all leave through it. SMTP remains available
  on hosts where it works.
- `mail_logs` records every invitation/resend attempt and every
  password-reset attempt for an existing account: recipient,
  template, status, transport, provider message id, error.
  Statuses are exact: `sent` (left through a real transport),
  `failed` (transport called and threw), `not_sent` (no real
  transport configured — `MAIL_MAILER=log`, `array` outside
  tests, or `dukkan-api` without a key/provider — so nothing
  was even attempted). The `failover` mailer no longer falls
  back to `log`.
- Screens follow the log: invite/resend flash "sent" only for
  `sent`; `failed`/`not_sent` flash an explicit not-sent
  warning, the pending-invitations list shows the same state
  with a resend button, and the console checklist shows whether
  mail can really send. Password reset keeps its generic
  anti-enumeration reply in all cases, but internally records
  `not_sent`/`failed` (and creates no reset token when mail
  cannot leave), instead of a 500 that would leak the account.
- Invitation mail is Arabic RTL (HTML + text), shop name in the
  subject and sender display name, link under the shop address
  (`/s/<slug>/invitations/<token>`), expiry dd/mm/yyyy. The
  reset mail is likewise Arabic with the shop in the subject
  when the reset started at a shop address.
- The API key never appears in exception messages, mail logs or
  audit rows. Sending is synchronous inside the request (no
  queue worker is proven on the host; roadmap Appendix E).

## Consequences

- Going live still needs the owner's provider account, a
  verified sending domain and the env values above, plus one
  real message received in a real inbox (E19.7) before the
  phase gate can pass. Until then `MAIL_MAILER=log` deployments
  honestly show invitations as not sent.
- Mail-log retention is not yet pruned by a scheduled command;
  rows are small and the table is the delivery proof, so
  pruning is deferred until volume demands it.
