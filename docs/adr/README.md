# DukkanOS — Architecture Decision Records (Phase 0)

> Source of truth for product scope: `DukkanOS_ROADMAP_v3.4.2.md`.
> Technical constraints: `DukkanOS_TECHNICAL_BASELINE_v1.0.md`.
> Workflow: `00_AI_AGENT_RULES.md`.
> All 13 ADRs in this folder are **Approved — Phase 0 gate, 1 Dec 2026** (owner: Hady Abdelmonem).
> Phase 0 was approved in full on 1 Dec 2026; Phase 1 is authorized, starting with F1.1.

## Status legend

| Status | Meaning |
|---|---|
| Approved — Phase 0 gate, 1 Dec 2026 | Written in Phase 0, not yet approved. No ADR currently holds this status — all 13 were approved at the Phase 0 gate on 1 Dec 2026. |
| Approved | Owner approved at (or after) the Phase 0 gate, with date and approver recorded in the ADR. |
| Superseded | Replaced by a newer ADR; the superseding ADR is named in the record. |

## Index

| # | Title | Status | Roadmap / baseline reference |
|---|---|---|---|
| ADR-001 | Core stack (Laravel 13, PHP 8.4, MySQL 8.4, Vue 3, TypeScript, Inertia v3, Vite, Tailwind 4) | Approved — Phase 0 gate, 1 Dec 2026 | Roadmap §2; Baseline §2, §12, §16 |
| ADR-002 | Tenant-ready schema and scoping | Approved — Phase 0 gate, 1 Dec 2026 | Roadmap §1, §2, F2.5; Baseline §4, §5 |
| ADR-003 | Authentication, sessions, and TOTP 2FA | Approved — Phase 0 gate, 1 Dec 2026 | Roadmap F2.1, F2.2; Baseline §10 |
| ADR-004 | Private file storage and attachments | Approved — Phase 0 gate, 1 Dec 2026 | Roadmap F2.7; Baseline §10 |
| ADR-005 | Cloud hosting, local Docker Compose, deployment | Approved — Phase 0 gate, 1 Dec 2026 | Roadmap §2, F1.1, F1.7; Baseline §2 |
| ADR-006 | Posting transactions and lock ordering (mandatory Phase 0 ADR) | Approved — Phase 0 gate, 1 Dec 2026 | Roadmap §2 (Phase 0 ADR 1), F4.4, F6.9; Baseline §5, §15 |
| ADR-007 | Idempotency and canonical request hash (mandatory Phase 0 ADR) | Approved — Phase 0 gate, 1 Dec 2026 | Roadmap §2 (Phase 0 ADR 2), F4.4, F5.6; Baseline §5, §15 |
| ADR-008 | Historical unit snapshots (mandatory Phase 0 ADR) | Approved — Phase 0 gate, 1 Dec 2026 | Roadmap §2 (Phase 0 ADR 3), F3.2; Baseline §5, §15 |
| ADR-009 | Hybrid Arabic search (mandatory Phase 0 ADR) | Approved — Phase 0 gate, 1 Dec 2026 | Roadmap §2 (Phase 0 ADR 4), F3.4; Baseline §8, §15 |
| ADR-010 | Printing — browser print default (mandatory Phase 0 ADR) | Approved — Phase 0 gate, 1 Dec 2026 | Roadmap §2 (Phase 0 ADR 5), F12.2, §6 Q13; Baseline §15 |
| ADR-011 | Opening balances and import (mandatory Phase 0 ADR) | Approved — Phase 0 gate, 1 Dec 2026 | Roadmap §2 (Phase 0 ADR 6), F4.6, F6.3; Baseline §15 |
| ADR-012 | Hourly backups, restore, and disaster recovery (mandatory Phase 0 ADR) | Approved — Phase 0 gate, 1 Dec 2026 | Roadmap §2 (Phase 0 ADR 7), F12.11, F12.12; Baseline §15 |
| ADR-013 | Conditional feature scope (mandatory Phase 0 ADR) | Approved — Phase 0 gate, 1 Dec 2026 | Roadmap §2 (Phase 0 ADR 8), §6 Q21–Q23, Phases 13–16; Baseline §15 |

## Phase 0 gate resolutions (1 Dec 2026)

All 13 ADRs were approved at the Phase 0 gate with the owner's decisions recorded
in `PROJECT_STATUS.md` §8 (G1–G17). The following OPEN items inside individual ADRs
were resolved at the gate: test runner **Pest** and JS manager **npm** (ADR-001);
hosting provider **Linux VPS Ubuntu 24.04 + Cloudflare SSL**, mail catcher
**Mailpit**, queue **database/Redis** (ADR-005); deadlock retry bound **3**
(ADR-006); idempotency retention **180 days** (ADR-007); printer **80mm + A4,
browser print** (ADR-010); backup target **R2/B2 shortlist** and **RTO ≤ 2 h**
(ADR-012); conditional scope per G6–G9, G12–G14 (ADR-013).

Still OPEN after the gate (see `PROJECT_STATUS.md` §9): accountant reviewer
naming (before Phase 4), VAT registration/tax classes, exact printer models,
final R2-vs-B2 choice, 2FA recovery procedure, password policy, attachment
limits, Spatie per-business scoping (Phase 2), unit-rounding confirmation,
search-engine branch (Phase 3 benchmark). An ADR's Approved status does not
close those items; each is decided at its named phase/gate and recorded then.

## How approval works

1. The owner reviews every ADR at the Phase 0 gate, together with the ERD,
   `FEATURE_LEDGER.md`, `PROJECT_STATUS.md`, and the Section 6 decisions.
2. Approval is recorded per ADR (approver, date, and any conditions) in that
   ADR's "Approval status" section. Approval of one ADR does not approve the others.
3. Items marked **OPEN — owner decision required at Phase 0 gate** inside an ADR
   must be answered before, or as a recorded condition of, approval of that ADR.
4. Any change to a decision in Roadmap §2 (Fixed decisions) after approval
   requires a new ADR (or a superseding ADR) and explicit owner approval.
   Never silently change a fixed decision, and never rewrite the roadmap to fit
   an implementation (Roadmap §0.7, §2; Baseline §1, §15).

## Conventions used in these ADRs

- "OPEN — owner decision required at Phase 0 gate" marks a genuinely open item.
  There are no TODO/FIXME placeholders in these records.
- Money is `DECIMAL(18,4)`, quantity is `DECIMAL(18,3)`, exchange rates are
  `DECIMAL(18,8)`. Binary floating point is never authoritative for money or
  posted quantities (Roadmap §2; Baseline §5).
- Timestamps are stored in UTC and displayed in the business timezone
  (`Africa/Cairo` default). Business-date grouping follows the business
  timezone and the configured shift/day-close policy, not implicit UTC.
- Where an ADR proposes a value the roadmap leaves open (for example a retry
  bound), the value is a proposal inside a Proposed ADR, not a commitment,
  and the owner confirms or changes it at the gate. At the Phase 0 gate (1 Dec 2026) the owner approved the proposed bounds: max 3 deadlock retries (ADR-006) and 180-day idempotency retention (ADR-007).
