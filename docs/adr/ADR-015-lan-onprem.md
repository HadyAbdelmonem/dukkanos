# ADR-015: LAN / on-premise deployment — evaluated, not adopted

- **Status:** Accepted
- **Date:** 4 December 2026
- **Roadmap references:** Roadmap §2 (Hosting model, Deployment), §6 Q16, F12.6; ADR-005 (hosting)
- **Deciders:** Hady Abdelmonem (owner), build agent

## Context

The Roadmap's F12.6 line asks for an ADR evaluating on-premise / LAN
deployment *if* Section 6 Q16 shows unreliable shop internet. Q16 was
assessed in Phase 0 and decided as gate G11: the shop runs on **standard
VDSL with a mobile hotspot fallback**, and G11 records explicitly that "no
LAN/on-prem ADR needed unless reliability proves worse in practice". This
ADR is that evaluation, in proportionate form: it records the options,
the decision, and the trigger that would reopen it.

## Options considered

1. **Cloud-hosted HTTPS (current default, ADR-005).** One Linux VPS,
   Ubuntu 24.04, Docker Compose, behind Cloudflare SSL. Backups to R2/B2
   (F12.11). The shop reaches it over VDSL, with the phone hotspot as the
   fallback link.
2. **Dual-ISP / 4G backup router.** A second fixed line or a 4G router
   with automatic failover in the shop.
3. **LAN / on-premise deployment.** The app runs on a machine inside the
   shop (mini-PC or the existing Windows machine), the POS talks to it
   over the local network, and the shop machine syncs to the cloud when
   the link is up.

## Decision

**Keep the cloud default (option 1). Do not adopt LAN / on-prem.**

- The Q16 assessment did not show unreliable internet: VDSL is the
  working link today and the hotspot is a tested fallback the owner
  already carries. The failure mode LAN would fix — a dead shop link —
  is already covered by the fallback, at zero new cost.
- LAN/on-prem trades one failure mode for several worse ones: a shop
  machine is a single point of failure with no RAID, no UPS, no
  off-site backup of its own, and no one on site to maintain it; the
  database would live where a power cut, a Windows update, or a stolen
  laptop takes the whole business down. Hourly encrypted tenant-isolated
  backups (F12.11) and the RPO ≤ 1h / RTO ≤ 2h targets are only
  meaningful with the data off-site.
- The pilot's outage procedure is F12.6's tolerance work, not a second
  deployment: a connectivity indicator, the unsent cart protected as a
  server-side draft, and safe checkout retry with a stable idempotency
  key. Full offline POS (queued sales, background sync) stays in Phase 16
  (ADR-013).
- Option 2 (a 4G backup router) is the cheaper next step if the link
  proves flaky in practice; it needs no code change and no ADR of its own.

## Consequences

- The pilot runs on the cloud VPS; no shop machine is provisioned.
- The outage procedure the pilot rehearses is: VDSL drops → hotspot
  on → the POS shows the offline banner, the cart stays as a draft, the
  checkout retries with the same idempotency key.
- **Revisit trigger:** if VDSL *and* the hotspot both fail during pilot
  operation, or a pilot incident report shows sales lost to connectivity,
  this decision reopens and options 2 and 3 are evaluated again with
  real failure data.
