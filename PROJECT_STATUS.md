# PROJECT_STATUS.md — DukkanOS

> Living status document. Source of truth for requirements is
> `DukkanOS_ROADMAP_v3.4.2.md`; this file records the **actual repository state
> and evidence**. It never overrides the roadmap.

| Field               | Value                                                                                                             |
| ------------------- | ----------------------------------------------------------------------------------------------------------------- |
| Project             | DukkanOS — accounting + POS + inventory for Egyptian shops (pilot: electrical supplies)                           |
| Date of this update | 1 Dec 2026                                                                                                        |
| Current phase       | **Phase 1 — Repository, CI, app shell, cloud hosting: F1.1 (Scaffold) IN PROGRESS** (Phase 0 APPROVED 1 Dec 2026) |
| Application code    | **None. No scaffold, no migrations, no PHP/Vue files exist yet.**                                                 |
| Next phase          | F1.2 (Quality tooling) — only after F1.1 is fully verified per Roadmap §0.1 and E1.1                              |
| Canonical roadmap   | `DukkanOS_ROADMAP_v3.4.2.md`                                                                                      |
| Companion docs      | `00_AI_AGENT_RULES.md`, `DukkanOS_TECHNICAL_BASELINE_v1.0.md`                                                     |

## 1. Where things stand

Phase 0 was executed in full on 1 Dec 2026: the three specification files were read
completely, the (empty) repository and both runtime environments were inspected, and
all Phase 0 deliverables below were produced. Nothing was built, installed, or pushed.
No GitHub repository exists for DukkanOS yet; creating one is a Phase 1 task, after
the owner approves the gate (and confirms public vs private).

**Nothing in this project is `Done-verified`.** All 139 features in
`FEATURE_LEDGER.md` are `Not started`.

## 2. Version and repository alignment (required by Roadmap § "Version and repository alignment")

| Check                     | Result                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            |
| ------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Canonical roadmap         | `DukkanOS_ROADMAP_v3.4.2.md` is the single roadmap source of truth. No older roadmap file exists in this repo; older versions are archive/reference only and must not be used as parallel instructions.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| `README.md`               | **Did not exist** for this repo before Phase 0 (the repo was empty). Phase 0 created `README.md` referencing v3.4.2 as canonical. No old-version references existed to update.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    |
| `00_AI_AGENT_RULES.md`    | Read in full (50 lines). Contains **no roadmap-version reference and no conflict** with v3.4.2 or Appendix E. No update was needed; no file was edited to resolve a conflict. Its rules (one phase at a time, thin controllers, decimal-safe money, idempotency, tenant scope, audit, i18n) are consistent with the roadmap and baseline.                                                                                                                                                                                                                                                                                                                                                                                                                                                                         |
| Conflicts found           | **None between the roadmap and the baseline on fixed decisions** (stack, money/quantity types, posting rules, backup cadence, Drive gate). Wording-level items found and recorded (not silently resolved): test-runner timing (Baseline §12 "Phase 0" vs Roadmap §2 "Phase 1" — recommendation recorded in Phase 0, confirmation at Phase 1 gate); folder-layout wording (Baseline §4 `app/Domain/` **or** `app/Modules/` vs Roadmap §5 `app/Modules/` — roadmap wins by hierarchy); Redis optional (Baseline §2) vs in Docker Compose (Roadmap F1.1 — present for parity, core correctness never depends on it); Appendix E numbering quirks (E3.15/E3.16 listed before E3.1, E5.21 out of sequence — cosmetic only, IDs unique). Full list: `docs/phase0/05-technical-baseline-section16.md` §8.2 and the ADRs. |
| Repository before Phase 0 | Empty. No git repo, no code, no secrets, nothing to preserve. Spec files were copied into the repo root so future sessions are self-contained; the owner's originals remain in `~/workspace/user/files/`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                         |

## 3. Repository audit (summary)

Full audit: `docs/phase0/01-repository-audit.md`.

- **This VM (build agent):** PHP 8.3.6 CLI, Node 24.22.1, npm 10.9.4, git 2.43.0.
  **No Composer, no MySQL client, no Docker.** These must be installed (or the work
  done where they exist) before Phase 1 scaffolding.
- **Owner's Windows machine:** XAMPP 8.5.12 (PHP 8.5.12, MariaDB 10.11.16),
  Composer 2.8.5, Git 2.37.2, system Node **v12.3.1 pinned — never upgrade
  system-wide** (company projects depend on it); portable Node 26 at `C:\node22`.
  **MariaDB is not MySQL 8** — Phase 1 verification must run against real MySQL 8.4
  (Docker); XAMPP MariaDB is dev convenience only.
- **PHP spread:** 8.3.6 (agent VM) / 8.5.12 (owner Windows) / **8.4 recommended**
  reference runtime. All inside the Laravel 13 range (8.3–8.5).
- Phase 1 setup plan (not executed): git init, Laravel 13 scaffold via Composer,
  MySQL 8.4 via Docker Compose, portable Node on owner Windows, `.env.example`,
  one-command run. See the audit doc §5.

## 4. Phase 0 deliverables

| Deliverable                                         | File                                                                                                                                                                        | Status |
| --------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------ |
| Repository audit + environment state + setup plan   | `docs/phase0/01-repository-audit.md`                                                                                                                                        | Done   |
| MVP user stories per persona + workflows/edge cases | `docs/phase0/02-user-stories.md` (6 personas, 30+ stories, 7 workflows, 24-item adversarial edge-case list)                                                                 | Done   |
| Section 2 + Section 6 confirmations                 | `docs/phase0/03-decisions-section2-section6.md`                                                                                                                             | Done   |
| Mermaid ERD labelled by phase                       | `docs/erd/erd.md` (99 entities, 137 relationships, 0 duplicates, 0 undefined endpoints, 0 isolated entities — verified by script)                                           | Done   |
| Technical Baseline §16 deliverables                 | `docs/phase0/05-technical-baseline-section16.md` (version matrix, conventions, UI/tooling strategy, commands, security/backup baselines, dependency register — 29 packages) | Done   |
| ADRs (8 mandatory + 5 core)                         | `docs/adr/ADR-001` … `ADR-013` + `docs/adr/README.md` — **all 13 Proposed, none Approved**                                                                                  | Done   |
| Risk register                                       | `docs/phase0/07-risk-register.md` (22 risks)                                                                                                                                | Done   |
| Phase plan (Phases 0–16)                            | `docs/phase0/08-phase-plan.md` (relative sizes S/M/L/XL — explicitly not day-count commitments)                                                                             | Done   |
| Seeded feature ledger                               | `FEATURE_LEDGER.md` (139 F-IDs, all Not started, Appendix E mapping)                                                                                                        | Done   |
| README + backlog                                    | `README.md`, `BACKLOG.md`                                                                                                                                                   | Done   |
| This status file                                    | `PROJECT_STATUS.md`                                                                                                                                                         | Done   |

## 5. Decisions

### 5.1 Section 2 fixed decisions — all 34 confirmed as-is

Full table: `docs/phase0/03-decisions-section2-section6.md` §1. No Section 2 decision
was changed. Implications recorded per decision (e.g. D-06 money `DECIMAL(18,4)` no
floats; D-21 Draft → Posted → Cancelled-by-reversal, posted documents immutable;
D-25 historical unit snapshots; idempotency + lock-ordering rules).

### 5.2 Section 6 defaults — all 23 reviewed

| Status                   | Count | Questions                                                                                                                                                                                 |
| ------------------------ | ----- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| CONFIRMED as default     | 13    | Q1, Q2, Q3, Q4, Q7, Q15, Q17, Q19 (default route), Q20, Q21, Q22 (core part), Q23 (basic warranty), Q9 (disabled for pilot)                                                               |
| NEEDS OWNER CONFIRMATION | 7     | Q8 (FX purchases?), Q10 (projects/BOQ?), Q11 (consignment?), Q13 (printer model), Q14 (name the accountant — **Phase 0 blocker**), Q16 (shop internet reliability), Q18 (scale barcodes?) |
| NEEDS ACCOUNTANT REVIEW  | 4     | Q5 (VAT registration/tax classes), Q6 (tax-inclusive/exclusive mode), Q12 (deposit forfeiture — with legal), Q9 if installments ever enabled                                              |
| NEEDS LEGAL REVIEW       | 3     | Q9 if enabled (fees/interest), Q12 (forfeiture), Q19 (employee-receivable route)                                                                                                          |

Categories overlap (e.g. Q9/Q12 appear under more than one reviewer); the distinct
total is 23. Section 6.1 confirmations are tabulated in the same doc; unresolved
items affecting schema, posting, tax, security, or inventory correctness are recorded
as **Phase 0 blockers**, not guessed.

**Conditional scope (ADR-013):** cable-roll cutting (F3.12/F6.12) and basic warranty
(F8.15) are **in pilot scope**. Advanced promotions, delivery/dispatch, full service
tickets, installments, BOQ, consignment, FX/landed cost, fixed assets, SaaS, and full
offline POS are **deferred/conditional** — disabled for the pilot unless the owner
explicitly pulls a module forward, in which case it must be built completely.

### 5.3 Stack decision (Phase 0 — re-verify live at Phase 1 scaffold)

| Component         | Target                                                                                                                 | Basis                                                                                                                                                            |
| ----------------- | ---------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Laravel           | **13.x** (released 17 Mar 2026; security fixes until 17 Mar 2028)                                                      | Latest supported major, verified 1 Dec 2026. Laravel 12 is security-only until 24 Feb 2027 — not targeted.                                                       |
| PHP               | **8.4** recommended (range 8.3–8.5)                                                                                    | Laravel 13 range. PHP 8.6 (19 Nov 2026) is NOT listed as supported by Laravel 13 — do not use.                                                                   |
| Database          | MySQL **8.4 LTS**, `utf8mb4` / `utf8mb4_unicode_ci`                                                                    | Roadmap: MySQL 8+.                                                                                                                                               |
| Frontend          | Vue 3.5.x, TypeScript strict, Inertia v3 (`inertia-laravel` ^3.7, `@inertiajs/vue3` ^3.11), Vite 8, Tailwind CSS 4.3.x | Verified 1 Dec 2026 (Inertia 3.11 / adapter 3.7.0, Nov 2026; Vue 3.5.46, Vite 8.3.8, Tailwind 4.3.5).                                                            |
| Node / JS         | Node 22 LTS minimum, **npm only**                                                                                      | Tailwind v4 needs Node 20+. Owner Windows: portable Node only, system Node v12.3.1 untouched.                                                                    |
| Tests / quality   | **Pest recommended** (confirm at Phase 1 gate), Vitest, Playwright, PHPStan + Larastan, Pint, ESLint, Prettier         | Roadmap allows Pest or PHPUnit; Baseline §12 wording vs Roadmap §2 timing recorded as a wording item (§2 above).                                                 |
| UI                | Project-owned Tailwind component layer on headless primitives; **Lucide** icons (single set); server-paginated tables  | Baseline §7: no second full UI framework alongside Tailwind.                                                                                                     |
| Permissions store | `spatie/laravel-permission` **recommended as persisted store, Policies remain enforcement** — confirm at Phase 2       | §16 §7.1. Per-business scoping (teams vs wrapper) must be proven by E2.3/E2.5; fallback is a project-owned role model recorded by ADR. Not installed in Phase 1. |

Exact installed versions must be recorded in `composer.lock` / `package-lock.json` at
scaffold time. Nothing is installed yet, so no version above is claimed as installed.

## 6. F-ID audit (Phase 0)

- **139 unique F-IDs**, extracted from the roadmap by script
  (`grep -oE 'F[0-9]+\.[0-9]+' | sort -uV`), contiguous per phase, no gaps, no
  duplicates. Phase counts: P1=7, P2=9, P3=13, P4=8, P5=10, P6=12, P7=9, P8=15,
  P9=8, P10=7, P11=6, P12=14, P13=5, P14=6, P15=3, P16=7.
- **Appendix E coverage:** 196 unique E-IDs (`E0.1`–`E16.9` incl. `E5.21`, `E15.0`).
  192 map to at least one F-ID in `FEATURE_LEDGER.md`. The remaining 4 (`E0.1–E0.4`)
  are Phase 0 gate cases, assessed in §7 below. E2E-A–E2E-E are journey scenarios,
  not per-feature cases.
- **Coverage gaps (features with no dedicated Appendix E case):** F7.8 (suggested
  purchase list), F11.5 (fixed assets — conditional), F11.6 (estimate labelling),
  F12.14 (support process). F12.8 has no dedicated E12 case (coverage via E3.9/E3.10).
  A gap does not make a feature optional: a dedicated test must be added at
  implementation time, or the owner must approve the gap in writing.
- **ERD note:** 28 of 99 entities carry no `business_id` column. Most are line/child
  tables (tenant scope inherited from the parent document + policies) or genuinely
  global/system tables (`users`, `currencies`, `permissions`). Tenant scoping for
  line tables via the parent must be confirmed against the ERD at Phase 2
  (ADR-002 follow-up) and proven by E2.3/E2.4.

## 7. Phase 0 certification (Appendix E.19 fields + E.1 gate)

| Field           | Evidence                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| --------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Phase and F-IDs | Phase 0. Phase 0 has no F-ID; gate cases are E0.1–E0.4.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| Test IDs        | E0.1, E0.2, E0.3, E0.4 (all applicable).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| Test layers     | Document audit (script-assisted extraction + manual read of all 1,390 spec lines); no code exists, so no test execution is possible or claimed.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               |
| Commands        | `grep -oE 'F[0-9]+\.[0-9]+' … \| sort -uV` (139 unique F-IDs); `grep -oE 'E[0-9]+\.[0-9]+' … \| sort -uV` (196 unique E-IDs); ERD validation script (99 entities / 137 relationships / 0 undefined / 0 isolated); `find . -type f \( -name '*.php' -o -name '*.vue' -o -name 'composer.json' -o -name 'package.json' \)` → none found; `grep -rn TODO/FIXME` → only prose mentions in the roadmap text itself and in ADR/README statements that TODOs are forbidden. `php -v` → 8.3.6; `node --version` → 24.22.1; `composer`/`mysql`/`docker` → not installed (this VM).                                                                                                                     |
| Results         | E0.1 **Passed** — ERD, user stories, risk register, ADR list, and seeded `FEATURE_LEDGER.md` cover every phase and every F-ID; no feature silently omitted or duplicated (see §6). E0.2 **Passed with OPEN items** — every Section 2 decision confirmed or covered by an ADR proposal; blocking decisions are listed as OPEN in §8, not silently resolved. E0.3 **Passed** — every Section 6 question has an answer or documented recommended default, including cable-roll, promotions, delivery, warranty, installments, BOQ, consignment. E0.4 **Passed** — repository inspection and planning artifacts are complete; no application feature code was written (verified by `find` above). |
| Reconciliation  | Not applicable (no ledgers exist yet).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        |
| Security        | Phase 0 security baseline recorded in §16 doc §5; tenant/role/account-scope tests are Phase 2 (E2.1–E2.9), not yet run.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| Defects         | None in code (no code). Open items are decisions, listed in §8.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               |
| Decision        | **APPROVED — Phase 0 gate, 1 Dec 2026 (owner: Hady Abdelmonem).** Scope, all 13 ADRs, Section 6 defaults, F-ID audit, and acceptance cases E0.1–E0.4 approved as recorded in §8 below.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        |

## 8. Phase 0 gate decisions (recorded 1 Dec 2026, owner: Hady Abdelmonem)

Phase 0 scope, all 13 ADRs (ADR-001…ADR-013), the Section 6 defaults, and the
139 F-ID to Appendix E mapping are **APPROVED**. The 4 test-coverage gaps
(F7.8, F11.5, F11.6, F12.14) are to be closed via dedicated tests at
implementation time. GitHub repository visibility: **Private**.

| #   | Gate decision                                                                                                                                                                                                                                                                                                          | Effect / where it lands                                                                                                                  |
| --- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------- |
| G1  | Operational bounds approved: **max 3 deadlock retries** (ADR-006), **180-day idempotency-key retention** (ADR-007)                                                                                                                                                                                                     | ADR-006/ADR-007 bounds are now commitments, not proposals.                                                                               |
| G2  | Backend test runner: **Pest**. JS package manager: **npm** (Windows: portable Node only; never touch system Node v12.3.1)                                                                                                                                                                                              | F1.2/F1.3 tooling; §16 doc §8 items resolved.                                                                                            |
| G3  | Local mail catcher: **Mailpit**. Queue driver: **database/Redis via Docker Compose**                                                                                                                                                                                                                                   | F1.1 Docker Compose; queue driver defaults to database until a measured need (Baseline §2).                                              |
| G4  | Accountant reviewer (Q14): **TBD — owner will name the reviewer before Phase 4 starts** (and before the Alpha Pilot gate)                                                                                                                                                                                              | §5.2 Q14 is no longer a Phase 0 blocker; it is a Phase 4 entry blocker.                                                                  |
| G5  | VAT (Q5/Q6): **disabled/exempt by default for the initial pilot** — retail prices are final, non-VAT unless activated. The full configurable VAT engine is still built in Phase 3 (F3.9/F8.1) so it can be enabled once the accountant confirms registration and tax-inclusive/exclusive rules. No rate is hard-coded. | F3.9/F8.1 build the engine; activation is a separate accountant-confirmed step.                                                          |
| G6  | Pilot specialties **enabled**: cable-roll cutting by metre (F3.12/F6.12) and basic warranty cards/claims (F8.15)                                                                                                                                                                                                       | In pilot scope, as in ADR-013.                                                                                                           |
| G7  | FX purchases (Q8): **No — EGP only for pilot**; schema stays FX-ready for Phase 14                                                                                                                                                                                                                                     | Phase 14 stays deferred.                                                                                                                 |
| G8  | Projects/BOQ (Q10): **Deferred to Phase 15**. Phase 8 Quotations (F8.7) + Sales Orders/Deposits (F8.8) are sufficient for pilot contractor and apartment-finishing jobs                                                                                                                                                | Phase 15.2 stays deferred.                                                                                                               |
| G9  | Consignment (Q11): **No — disabled for pilot**, deferred to Phase 15                                                                                                                                                                                                                                                   | Phase 15.3 stays deferred.                                                                                                               |
| G10 | Printer (Q13): **80mm thermal receipt printer + A4 printer, browser print default** (ADR-010)                                                                                                                                                                                                                          | F12.2; no ESC/POS bridge unless a later ADR justifies it.                                                                                |
| G11 | Internet (Q16): **standard VDSL with mobile hotspot fallback**; keep F12.6 offline tolerance and duplicate-submit protection active                                                                                                                                                                                    | F12.6; no LAN/on-prem ADR needed unless reliability proves worse in practice.                                                            |
| G12 | Scale barcodes (Q18): **No — disabled for the electrical-shop pilot**                                                                                                                                                                                                                                                  | F3.10 parser is still built and unit-tested (roadmap requirement); shop use is disabled by setting and no scale format/device is tested. |
| G13 | Delivery (Q22): **enable a simple printed delivery/dispatch slip**; full delivery/dispatch management (F8.14) stays **deferred to Phase 16**                                                                                                                                                                           | Simple slip is a pilot feature of the sales flow; F8.14 is not built.                                                                    |
| G14 | Google Drive backup (F12.12): **keep disabled until written/legal consent is documented**                                                                                                                                                                                                                              | F12.11 provider object storage is the backup target.                                                                                     |
| G15 | Production hosting: **Linux VPS (Ubuntu 24.04), Docker Compose (Nginx, PHP 8.4-FPM, MySQL 8.4, Redis), behind Cloudflare SSL**                                                                                                                                                                                         | ADR-005 provider is now named; deployment target for Phase 1/12.                                                                         |
| G16 | Off-site encrypted backup target: **S3-compatible object storage (Cloudflare R2 or Backblaze B2)**                                                                                                                                                                                                                     | ADR-012 provider shortlist; final choice between R2/B2 at Alpha pull-forward.                                                            |
| G17 | Recovery targets: **RPO ≤ 1 hour (fixed), RTO ≤ 2 hours**                                                                                                                                                                                                                                                              | ADR-012 RTO is now fixed (was OPEN).                                                                                                     |

## 9. Open decisions / blockers (remaining after the Phase 0 gate)

**Resolved at the gate (see §8):** test runner (Pest), JS package manager (npm),
mail catcher (Mailpit), queue driver (database/Redis), hosting provider
(VPS Ubuntu 24.04 + Cloudflare), backup target shortlist (R2/B2), RTO ≤ 2 h,
deadlock bound (3), idempotency retention (180 days), VAT default (disabled/exempt),
FX/projects/consignment/scale-barcodes/delivery-note/Drive decisions, printer setup,
internet fallback.

**Still open:**

1. Name the **accountant reviewer** (Q14) — owner will name before Phase 4 starts and before the Alpha Pilot gate (gate decision G4).
2. VAT registration + tax classes + tax-inclusive/exclusive rules (Q5/Q6) — accountant to confirm before tax _activation_; engine is still built in Phase 3.
3. Exact printer **models** (Q13 — 80mm + A4 confirmed; models unconfirmed); exact backup choice between Cloudflare R2 and Backblaze B2 (G16 shortlist).
4. 2FA recovery procedure for lost device + lost recovery codes; password-policy strictness; per-kind attachment size/type limits.
5. `spatie/laravel-permission` per-business scoping approach (teams vs wrapper) — confirm at Phase 2, proven by E2.3/E2.5.
6. Pilot branch / pilot users / pilot devices (naming required before Phase 2 role work is finalised and before the Alpha Pilot gate); opening balances, cutoff date, and source files (at go-live); unit base-quantity rounding confirmation by the accountant (ADR-008); Arabic search engine branch (FULLTEXT/NGram vs token table — decided by the Phase 3 benchmark, ADR-009).

**Specialist flags (not decided by this document):** VAT rates / tax applicability
(verify against current official Egyptian rules, accountant review before activation);
e-invoice / ETA integration (Phase 13, tax/accounting specialist review before
commercial use); Egypt PDPL Law 151/2020 (F12.10, legal review); Google Drive backup
(F12.12 — **disabled until Google's written consent is documented**); deposit
forfeiture and shortage-charging-to-employee legality (legal review); any
installment fee/interest policy (legal + accounting — no interest/fees may be
implemented on an unapproved policy).

## 10. Risks (top 5 of 22 — full register: `docs/phase0/07-risk-register.md`)

1. **Financial/stock correctness** — a posting bug double-posts money or stock. Mitigation: PostingService + one-transaction posting + idempotency + reconciliation tests + accountant review.
2. **Concurrency** — two cashiers sell the last unit / overdraw an account. Mitigation: lock ordering ADR-006 + concurrency tests (E6.10, E2E-D).
3. **Tenant/account data leakage** — cross-business or cross-account access via crafted IDs. Mitigation: server-derived tenant context, policies, E2.3–E2.6 tests.
4. **Tax/e-invoice/PDPL compliance claimed without review** — Mitigation: config-driven rates, no hard-coded rates, specialist gates above; nothing ships as compliant without review.
5. **Backup/restore never drilled** — Mitigation: hourly restore points from the Alpha pull-forward, staging restore drill, rollback-on-failure tests (E12.9–E12.21).

## 11. Next steps (Phase 1 — F1.2 in progress)

1. **F1.1 Docker run (outstanding, E1.1 NOT Done-verified):** run the documented
   setup on a Docker-capable machine (owner's Windows with Docker Desktop, or
   the VPS at F1.7) — `docker compose up -d --build`, `composer install`,
   `key:generate`, `migrate:fresh --seed` inside Docker — and record the
   output in §13. F1.1 stays In progress until that evidence exists. Per the
   owner's 1 Dec 2026 decision, **F1.2 proceeds now** (one F-ID at a time)
   while the Docker evidence is pending.
2. **GitHub repo + push (owner action needed):** the F1.1 scaffold is APPROVED.
   Repo creation via the connected GitHub App failed with
   `403 Resource not accessible by integration` (1 Dec 2026) — the App cannot
   create repositories. The owner creates the **empty private** repo
   `HadyAbdelmonem/dukkanos` on github.com (no README/.gitignore/license
   initialization), grants the Muse GitHub App access to it, and Muse pushes
   the snapshot. One file cannot ride in the snapshot: `public/favicon.ico`
   is binary and the snapshot push accepts UTF-8 text only — it stays in the
   local repo and is omitted from the GitHub copy unless the owner agrees
   otherwise (see §13).
3. **F1.3 CI is blocked on the GitHub repo** (owner action, item 2): the
   workflow file can be written locally, but the E1.2 CI-enforcement proof
   needs real GitHub Actions runs. While the repo is pending, **F1.4 App
   shell is pulled forward** (one F-ID at a time still applies — F1.3 is
   recorded as blocked, not skipped; it resumes the moment the repo exists).
4. **MySQL 8.4 on the build VM — DEFERRED by the owner's decision
   (1 Dec 2026, 14:35 EET): do NOT spend any more time reinstalling
   `mysql-server` after VM resets.** History: the native MySQL 8.4.13
   server installed earlier vanished from this VM by 03:32 (binary,
   APT source, and data dir all gone — most likely a VM
   replacement/rollback). The earlier execution-risk block on the
   official MySQL APT-config package is cleared by the owner's
   explicit plain-words approval (12:41 EET). The mysql-apt-config
   0.8.33-1 package was installed, the repo source put in place, and
   the expired bundled GPG key was replaced with the fresh 2025 key
   (same fingerprint, expiry extended to 2027-10-23 — the .deb
   bundles the old expired copy, so `mysql-apt-config.gpg` must be
   overwritten with `mysql-2025.gpg`); the 8.4 package lists were
   downloaded (`mysql-server` 8.4.13.1-1ubuntu24.04 visible as the
   candidate). The server install itself was then running when the
   VM was replaced a fifth time (14:27 EET) — PHP, MySQL, and the
   watcher script are all gone; a sixth replacement (14:35 EET)
   wiped the PHP reinstall script too. **Going forward: Pest tests
   run locally on PHP CLI + sqlite :memory: (restore PHP CLI only
   when a reset wipes it). Real MySQL 8.4 verification happens via
   F1.3 CI (MySQL 8.4 service container, once the GitHub repo
   exists) or on the owner's Windows machine / the live VPS in
   F1.7.** The ledger records each feature honestly as passing on
   sqlite, pending that MySQL check.
5. Phase 1 scope (F1.1–F1.7): scaffold, quality tooling, CI (incl. E1.2
   enforcement proof), app shell, shared Money/Quantity primitives, Arabic
   normalizer, cloud multi-device model — one feature at a time, each verified
   per Section 0.1, with Appendix E IDs mapped in the ledger before
   implementation.
6. **Phase 1's implementable work is done (1 Dec 2026); Phase 2 is
   under way — F2.1 done, F2.2 done, F2.3 next.** F1.3 CI stays
   blocked on the GitHub repo (item 3). The Phase 1 gate is NOT fully
   met (CI not green, E1.1 Docker half and E1.7 still open) — it
   needs the owner's review; see §18.
7. **The build VM was replaced a FOURTH time (1 Dec 2026, by
   ~12:41):** all of PHP vanished again (`/usr/bin/php*` gone, PPA
   source gone) along with MySQL; `~` survived. PHP 8.4.28 was
   reinstalled from the Ondřej PPA (same procedure as before; this
   time the script needed a lock-retry loop because the runtime's
   package replay keeps holding the apt lock — a plain
   `apt-get update` fails on the lock and `set -e` kills the
   script). **Docker: the owner decided (12:41 EET) NOT to install
   get.docker.com in this ephemeral VM** (it resets frequently and
   has no CAP_NET_ADMIN for dockerd anyway); Docker verification
   stays on his Windows machine or the live VPS in F1.7. The
   get.docker.com attempt's approval had timed out ~06:44 and Docker
   was never installed.

## 12. Verification log (Phase 0, 1 Dec 2026)

- Read `DukkanOS_ROADMAP_v3.4.2.md` (1,046 lines), `DukkanOS_TECHNICAL_BASELINE_v1.0.md`
  (294 lines), `00_AI_AGENT_RULES.md` (50 lines) in full.
- Verified Laravel 13 / Inertia 3.11 / Vue 3.5.46 / Vite 8.3.8 / Tailwind 4.3.5 currency
  against live sources (1 Dec 2026); PHP 8.6 excluded (not listed as supported by
  Laravel 13).
- F-ID / E-ID extraction and ERD validation by script (results in §6–§7).
- No application code written; no tests run (none exist); no command output fabricated.
- Phase 0 work was split across three drafting tracks (core docs, §16 deliverables,
  ADRs); this file is the parent's verification and consolidation of all three.

---

## 13. Phase 1 — F1.1 Scaffold verification (1 Dec 2026)

**F1.1 status: In progress — scaffold complete, verification partial. E1.1 is
Blocked on its Docker half (see below). F1.2 has NOT started.**

### Installed versions (verified live, 1 Dec 2026)

| Component                       | Version                                                                               |
| ------------------------------- | ------------------------------------------------------------------------------------- |
| Laravel Framework               | **13.44.1** (`laravel/framework ^13.17`)                                              |
| PHP (this VM, host)             | 8.3.6 (in Laravel 13 range 8.3–8.5; container target PHP 8.4-FPM)                     |
| inertiajs/inertia-laravel       | **v3.8.0** (released 2026-11-22)                                                      |
| @inertiajs/vue3 / Vue           | **3.11.0 / 3.5.46**                                                                   |
| Vite / Tailwind CSS             | **8.4.0 / 4.3.5**                                                                     |
| TypeScript / vue-tsc            | **6.0.3 / 3.3.14**                                                                    |
| Composer / Node / npm (this VM) | 2.11.3 / 24.22.1 / 10.9.4                                                             |
| Docker / Compose (this VM)      | 29.1.3 / 2.40.3 — installed, **daemon cannot start here**                             |
| MySQL (native verification)     | **8.4.13** (Oracle MySQL APT repo, `mysql-8.4-lts`; 2025 GPG key, expires 2027-10-23) |

### Evidence (commands run in `~/workspace/dukkanos/`, real output)

- `composer create-project` → Laravel 13.44.1; `inertia:middleware` published
  `HandleInertiaRequests`; `route:list` shows `/` → Inertia `Welcome`.
- `npm run build` → 579 modules, built in 2.77s, manifest present.
  `vue-tsc --noEmit` → exit 0.
- Fresh-clone path: `composer install` + `npm install` recreated `vendor/` and
  `node_modules/` from the lockfiles.
- `php artisan migrate:fresh --seed` against native MySQL 8.4.13 →
  users/cache/jobs tables created, `users` collation `utf8mb4_unicode_ci`.
- `php artisan serve` + `curl /` → HTTP 200, Inertia JSON
  `component: Welcome`, `laravelVersion: 13.44.1`, `phpVersion: 8.3.6`,
  `<html lang="ar" dir="rtl">`.
- `docker compose config -q` → compose file renders.
- Git: local repo initialized on `main`, commit `402909f` (96 files).
  **No remote configured, nothing pushed** — GitHub private repo creation and
  any push happen only after the owner reviews the scaffold.

### What is BLOCKED (E1.1 Docker half)

`docker compose up -d --build` was **not run in this VM**: the VM's shell lacks
`CAP_NET_ADMIN`, so `dockerd` cannot create the `docker0` bridge (netlink
"operation not permitted") and cannot initialize iptables/nft. User namespaces
work, but a rootless-Docker workaround would not prove the documented Compose
setup, so it was not attempted. Full E1.1 evidence requires running the
documented setup (`cp .env.example .env && docker compose up -d --build &&
docker compose exec app composer install && docker compose exec app php artisan
key:generate && docker compose exec app php artisan migrate:fresh --seed`)
on a Docker-capable machine — the owner's Windows (Docker Desktop) or the VPS
at F1.7 — and recording the output here. Until then, **F1.1 is not
Done-verified and F1.2 must not start.**

### Environment notes recorded for future sessions

- This VM's PHP `file_get_contents('https://…')` fails TLS ("wrong version
  number"); curl and Composer's curl downloader work through the proxy env.
  Composer 2.11.3 was installed from the curl-downloaded official phar
  (hash-verified) at `~/.local/bin/composer`.
- Docker/Composer/MySQL installed in this VM are **ephemeral tooling** (outside
  `~`); a VM replacement requires reinstalling them. The repo itself is the
  durable artifact.
- The Laravel 13 skeleton ships `AGENTS.md`/`CLAUDE.md` in the repo root.
  They are skeleton conventions, not DukkanOS governance — the authoritative
  agent workflow is `00_AI_AGENT_RULES.md` and the roadmap. No package or
  setup step from those skeleton files was installed or followed.

### GitHub push attempt (1 Dec 2026)

- `.gitignore` verified before push: `.env`, `.env.backup`, `.env.production`,
  `/vendor`, `/node_modules`, `/public/build`, `/storage/*.key`, `*.log`,
  `.phpunit.result.cache` are excluded; `git ls-files` contains no `.env`,
  no sqlite file, no key, no log. Tracked files: 96, total ~1.1 MB, all UTF-8
  except `public/favicon.ico` (binary, Laravel default). Dev-only placeholder
  passwords (`dukkanos_dev` / `root_dev`) appear only in `.env.example` and
  `docker-compose.yml`, labelled dev-only; no real secret is tracked.
- `create_repository` (private `dukkanos`, no auto-init) via the connected
  GitHub App failed: `403 Resource not accessible by integration`. The App
  cannot create repositories — the owner must create the empty private repo.
- Snapshot push (`push_files`) is the connector-supported path: it writes one
  commit with the selected UTF-8 files; it does **not** preserve the local
  commits (`402909f`, `a81a8be`, `5b5f7d7`) as separate GitHub commits and
  cannot carry binary files. **Owner decision 1 Dec 2026: omit
  `public/favicon.ico` from the snapshot; it stays in the local repo only.**
  Local git history is unaffected either way.

---

## 14. Phase 1 — F1.2 Quality tooling: DONE (1 Dec 2026)

**F1.2 status: Done.** Full evidence in `docs/phase1/02-f1.2-plan.md`.

- Pest **4.7.8** + pest-plugin-laravel **4.1** (2 tests pass); PHPStan **2.3.7**
  + Larastan **3.15**, level 6, `[OK] No errors`; Pint **1.27** (28 files
  pass); ESLint **10.16.0** (0 problems); Prettier **3.10.1** (check passes);
  Vitest **5.1.2** (1 test passes); `vue-tsc --noEmit` clean; `npm run build`
  passes; `composer validate` passes; `composer audit` clean.
- All six deliberate-failure proofs gate and restore (Pint, ESLint, Pest,
  PHPStan, Vitest, vue-tsc). `npm audit` is not runnable in this VM (proxy
  policy blocks the audit endpoint); re-check in CI at F1.3.
- Host PHP switched to **8.4.28** (Ondřej PPA) because Pest 4 requires PHP
  8.4+. `php8.4-pcntl` is not a separate PPA package (pcntl is bundled in
  `php8.4-cli`). The owner's Windows XAMPP PHP 8.5.12 already satisfies
  Pest 4.
- Pre-commit hook (`scripts/git-hooks/pre-commit`, native — no Husky) passes
  on direct invocation; git-triggered execution cannot be verified in this VM
  (runtime forces `core.hooksPath=/dev/null`).
- E1.2: **local half done; the CI-enforcement proof belongs to F1.3.**
- Open follow-ups: MySQL 8.4 re-check (see §11 item 4); F1.3 blocked on the
  GitHub repo (see §11 item 3) — **F1.4 App shell is next**.

---

## 15. Phase 1 — F1.4 App shell: DONE (1 Dec 2026)

**F1.4 status: Done. E1.5 verified.** Full evidence in
`docs/phase1/04-f1.4-plan.md`.

- `laravel-vue-i18n` **2.9.0** + `lucide-vue-next` **1.0.0** installed.
  Translations live in PHP `lang/ar` + `lang/en` (app / errors /
  validation); the Vite plugin converts them to JSON for the frontend —
  one source of truth, no duplicated strings.
- AppLayout with the locale switcher (ar ⇄ en, session only), `SetLocale`
  middleware, Inertia-shared `locale` + `dir`, `<html lang dir>` from the
  server. Live: HTTP 200, `lang="ar" dir="rtl"` by default.
- Error pages 403/404/419/500 as Inertia pages (JSON requests keep JSON);
  health endpoint `GET /health` with a real DB ping (200 `ok` / 503
  `degraded`).
- Toast + Confirm (native `<dialog>`), EmptyState, Skeleton, `format.ts`
  (Intl dates/numbers/currency, Africa/Cairo).
- **Pest 15 passed (46 assertions), Vitest 8 passed, Pint 41 files, PHPStan
  level 6 clean, ESLint clean, Prettier clean, vue-tsc clean, build 2.18s.**
- Decisions: Reka UI deferred (native dialog covers Confirm); Arabic
  webfont deferred to F12.2 (system Arabic fallbacks in the font stack);
  the full 13-component UI layer arrives with the features that use it.
- `.env.example` now carries `APP_TIMEZONE=Africa/Cairo` (the F1.1 gap).
- **Next: F1.5 (shared Money/Quantity primitives).** F1.3 CI remains blocked
  on the GitHub repo.

---

## 16. Phase 1 — F1.5 Shared primitives: DONE (1 Dec 2026)

**F1.5 status: Done. E1.3 + E1.4 verified.** Full evidence in
`docs/phase1/05-f1.5-plan.md`.

- `brick/math` **1.0.0** (the §2-approved decimal library; note the 1.0
  breaking change — `RoundingMode` is now a PHP enum:
  `HalfUp`/`Down`/`Unnecessary`). **Namespace correction (F1.6):** the
  F1.5 classes were moved from `App\Support\*` to `App\Shared\*`
  (Money, Quantity, Sequences, Audit) to follow the approved §16 §2
  convention; `app/Actions/Action.php` and the two models stay put
  (reasoning in `docs/phase1/06-f1.6-plan.md` step 0).
- `Money` (`DECIMAL(18,4)`, scale 4 internal, 2 display half-up, no float
  entry point, `DECIMAL(18,4)` bounds enforced) and `Quantity`
  (`DECIMAL(18,3)`) value objects; `MoneyAllocator` implementing the §2
  pro-rata invoice-discount rule (leftover cents to the largest line).
- `DocumentNumberService` + `document_sequences`: `SELECT … FOR UPDATE`,
  increment inside the caller's transaction — a rollback releases the
  number. E1.4 proven with 8 parallel worker processes (unique,
  contiguous `INV-0001…0008` on file-sqlite; the MySQL row-lock path is
  proven only in CI).
- `AuditLogger` + `audit_logs` (immutable rows, morph, `business_id`
  nullable until Phase 2); base `Action` (transaction-wrapped `handle()`,
  nested Actions share the outer transaction); test helpers
  `businessId()` / `createUser()` / `actingAsUser()` (the real tenant
  factory arrives with the `businesses` table in F2.3).
- **Pest 56 passed (173 assertions), Vitest 8 passed, Pint 58 files,
  PHPStan level 6 clean, ESLint/Prettier/vue-tsc clean, build 1.31s,
  `migrate:fresh --seed` clean, live HTTP 200 + health ok.**
- **Next: F1.6 (Arabic normalizer).** F1.3 CI remains blocked on the
  GitHub repo.

---

## 17. Phase 1 — F1.6 Arabic text utilities: DONE (1 Dec 2026)

**F1.6 status: Done. E1.6 verified.** Full evidence in
`docs/phase1/06-f1.6-plan.md`.

- `ArabicNormalizer` (`App\Shared\Arabic`): alef forms → ا, ة → ه,
  ى/ئ → ي, ؤ → و, tashkeel + tatweel stripped, Arabic-Indic and Extended
  digits → Western, Latin lowercased, `×` → space (so `3×2.5`
  tokenizes as `3` + `2.5`), Arabic decimal separator ٫ → `.`,
  whitespace collapsed. Standalone hamza ء is kept; no stemming or
  stop-word removal (F3.4's job).
- All 9 Appendix B rows pass as token-containment assertions
  (order-independent, mixed Arabic/Latin included); barcode digits
  survive normalization unchanged; the original name is never mutated.
- **Pest 77 passed (217 assertions), Vitest 8 passed, Pint 60 files,
  PHPStan level 6 clean, ESLint/Prettier/vue-tsc clean, build 1.42s,
  `migrate:fresh --seed` clean, live HTTP 200 + health ok.**
- **Next: F1.7 (cloud hosting + multi-device).** F1.3 CI remains blocked
  on the GitHub repo. Note: F1.7's VPS Docker run is the planned closure
  for E1.1's Docker half (see §11 item 1).

---

## 18. Phase 1 — F1.7 Cloud hosting + multi-device: DONE (1 Dec 2026)

**F1.7 status: Done (implementable scope). E1.9 Passed, E1.8 Partial,
E1.7 Not Run.** Full evidence in `docs/phase1/07-f1.7-plan.md` and the
runbook `docs/phase1/07-f1.7-deploy-runbook.md`.

- Production stack: `docker-compose.prod.yml` (app/worker/scheduler/
  nginx/MySQL/Redis; no mailpit, no published MySQL port),
  `Dockerfile.prod` (multi-stage Node → Composer → PHP 8.4-FPM, code
  baked in), `docker/nginx/prod.conf` (TLS via Cloudflare Origin
  Certificate, security headers), `php-prod.ini`, `.dockerignore`.
- Scripts: `deploy.sh` (build, migrate, cache warm, health check),
  `backup.sh` (mysqldump + storage tarball, AES-256, S3-compatible
  upload, retention), `restore.sh` (confirmation-gated, restart +
  health check). All pass `bash -n` + `shellcheck`.
- Validated for real: nginx conf (`nginx -t` ok), backup local dry-run
  (archive decrypts, contents correct), deploy dry-run (all steps +
  precondition failures), Dockerfile RUN syntax.
- **NOT validated here:** `docker compose config` and the image build —
  Docker is not installed in this VM and the `get.docker.com`
  installer is waiting on the owner's approval (remote installer
  script). First build happens on the VPS or the owner's Windows Docker.
- **Pest 82 passed (237 assertions), Vitest 8 passed, Pint/PHPStan/
  ESLint/Prettier/vue-tsc clean, build 1.53s, `migrate:fresh --seed`
  clean, live HTTP 200 + health ok.**
- E1.9 passes (static browser-storage test); E1.8 partial (retry
  foundation passes); E1.7 Not Run (needs entities + auth + VPS).
- **Phase 1 gate: NOT fully met.** F1.3 CI, E1.1 Docker half and E1.7
  remain open (all blocked on the owner or on later phases). The gate
  needs the owner's review; work continues into Phase 2 under his
  overnight authorization, with these items tracked as blockers.
- **Next: Phase 2 (F2.1).**

---

## 19. Phase 2 — F2.1 Authentication: DONE (1 Dec 2026)

**F2.1 status: Done. E2.1 verified.** Full evidence in
`docs/phase2/01-f2.1-plan.md` (incl. the adversarial self-review).

- Identity module created (`app/Modules/Identity/`): User model moved
  from `App\Models\User` (with an explicit `newFactory()` — the
  factory guesser cannot derive the factory from a module namespace),
  7 Actions, 5 Form Requests, 3 controllers, module routes.
- Login/logout, password reset (60-min single-use tokens), profile
  (name/email + password change), session list/revoke, throttling
  (5 attempts / 60s per email+IP), security-event audit via the F1.5
  AuditLogger (audit_logs.auditable made nullable by migration, so
  failed logins for nonexistent emails can be logged).
- UI: Auth/Login, Auth/ForgotPassword, Auth/ResetPassword,
  Profile/Edit, Sessions/Index; AppLayout shows auth state and turns
  server flash messages into toasts; `auth.user` + `flash` shared
  props. `config/inertia.php` added (pages path is `js/Pages`, not
  the package default `js/pages`).
- **Security fix found during the self-review:** revoking a session
  did not kill its "remember me" recaller, so the revoked device
  would silently log back in. Revocation now rotates the user's
  remember token; proven by a deliberate-failure test.
- **Pest 104 passed (374 assertions), Vitest 10 passed, Pint/
  PHPStan/ESLint/Prettier/vue-tsc clean, build 1.69s, migrate:fresh
  clean, live HTTP 200 (home + login), /profile as guest 302.**
- ~~Open item: the password policy (min 8, letters + numbers) is
  PROPOSED — the Phase 0 open item still awaits the owner's
  confirmation.~~ **CLOSED 1 Dec 2026 (Phase 2 gate decision 2):
  the password policy (min 8, letters + numbers) is APPROVED as
  proposed.**
- **Next: F2.2 Two-factor auth (TOTP).**

## 20. Phase 2 — F2.2 Two-factor auth (TOTP, in-house): DONE (1 Dec 2026)

**F2.2 status: Done. E2.2 verified.** Full evidence in
`docs/phase2/02-f2.2-plan.md` §9 (incl. the adversarial self-review)
and `docs/phase2/02-f2.2-plan-inhouse.md` (the implemented spec).

- **Owner decision (12:41 EET): build TOTP in-house, no external
  package.** The work had stopped at ~06:44 on a system security
  alert while downloading `pragmarx/google2fa`; the owner chose the
  in-house path in plain words. The unpinned `"*"` entry was removed
  from `composer.json` + lock (`composer remove`); no google2fa code
  was ever installed or loaded. The RFC 6238 Appendix B SHA1 vectors
  were verified directly against the RFC text at rfc-editor.org — all
  six match the spec exactly.
- In-house `Totp` class (framework-free: RFC 4648 Base32, otpauth
  URL, HMAC-SHA1, window ±1 step, replay guard via
  `two_factor_last_verified_at`) + `TwoFactorService` bridge;
  migration `2026_12_01_000004` (secret, recovery codes, confirmed
  at, last verified at, provisional `is_owner` — F2.4 migrates it
  into the Owner role); `config/two_factor.php` (owner enforcement,
  default on); 4 Actions, `TwoFactorController`, 4 Form Requests,
  `EnsureTwoFactorSatisfied` middleware (alias `two-factor`);
  login redirect hook (intended URL preserved through the
  challenge); recovery codes 8 × `XXXXX-XXXXX`, bcrypt-hashed,
  single-use; challenge throttle 5 attempts / 60s per user.
- UI: `TwoFactor/Enroll` (QR rendered client-side, secret never
  sent to a third party), `Challenge`, `Manage`, `RecoveryCodes`
  (shown once); nav link in AppLayout; `lang/{ar,en}/two_factor.php`.
- **Fixes found during the self-review:** (a) the challenge
  endpoint had no throttle — added 5/60s; (b) the first
  `VerifyTwoFactorChallengeAction` extended the base Action, whose
  transaction would have rolled back the failure audit — it is now
  a plain class like `LoginAction`, so the throttle hit and the
  audit survive. Both proven by tests (incl. a deliberate-failure
  proof on the replay guard).
- **Pest 136 passed (595 assertions, sqlite), Vitest 12 passed,
  Pint/PHPStan/ESLint/Prettier/vue-tsc clean, build 2.11s,
  migrate:fresh clean (sqlite), live HTTP 200 (home + login),
  guests 302 on /profile and /two-factor*.** Real MySQL 8.4
  verification PENDING via F1.3 CI or Windows/VPS (F1.7) — owner
  decision 1 Dec 2026 14:35: do NOT reinstall mysql-server on the
  build VM (see §11 item 4).
- Residual risk (plan §9.1 item 6): a stolen live session can enroll
  2FA and lock the owner out — noted for F2.4/F2.6 (admin 2FA reset).
- **Next: F2.3 Business & settings.**

## 21. Phase 2 — F2.3 Business & settings: DONE (1 Dec 2026)

**F2.3 status: Done. E2.3 verified; E2.10 foundations only.** Full
evidence in `docs/phase2/03-f2.3-plan.md` §8–§9 (incl. the
adversarial self-review).

- Migrations `2026_12_01_000005–000009`: businesses (provisional
  `owner_user_id` — F2.4 migrates it into `business_members`),
  business_settings (EGP / Africa/Cairo / fiscal year `01-01` /
  negative stock disallowed / returns linked-only / shortages
  business loss / rounding half-up / approval threshold null),
  branches (bilingual names), branch_settings (key-value, unique
  branch+key), and the `document_sequences` foreign keys (business
  restrictOnDelete, branch nullOnDelete). The FK migration runs
  clean on sqlite (Laravel rebuilds the table).
- Models + factories (Business, BusinessSettings, Branch,
  BranchSettings — explicit `newFactory()` per the module-namespace
  rule) and `config/branch_settings.php` (allowlist: `timezone`
  only; F12.2 registers printing keys later). `BusinessSettings` is
  the single source of truth for currency/timezone; the
  `businesses` row carries denormalised copies synced by
  `UpdateBusinessSettingsAction`.
- 8 Actions, 6 Form Requests, 3 Policies (registered explicitly in
  `AppServiceProvider` — the guesser does not find module
  policies), 4 thin controllers, module routes behind `auth` +
  `two-factor`. Records resolve scoped to the owner's businesses,
  so a foreign id 404s (never 403-with-existence); the policy is
  the declared enforcement point for F2.4/F2.5.
- UI: Business Index/Create/Edit/Show, Settings Edit (with the
  accountant note on fiscal year and the legal-review warning on
  employee-receivable shortages), Branch Create/Edit/Show (incl.
  the timezone-override form); `lang/{ar,en}/business.php`; RTL
  verified by the build; AppLayout "Businesses" link.
- Tests: 24 new Pest tests (business create/update/archive,
  settings validation + sync, branches, last-active-branch guard,
  branch-settings upsert, tenant-isolation matrix E2.3, FK
  rejection). `tests/Pest.php` helpers are now real-tenant
  factories (`businessId()` returns a real business id);
  `DocumentNumberServiceTest` was updated to real tenants — the
  FK ripple the F1.5 comment anticipated.
- **Pest 160 passed (777 assertions, sqlite), Vitest 12 passed,
  Pint PASS 146 files, PHPStan [OK], ESLint clean, Prettier check
  pass, vue-tsc clean, build 1.65s, migrate:fresh clean (sqlite),
  live serve smoke (home 200, /login 200, /businesses guest 302,
  /health 200 database ok).** Real MySQL 8.4 verification PENDING
  via F1.3 CI or Windows/VPS (F1.7) — owner decision 1 Dec 2026
  14:35: do NOT reinstall mysql-server on the build VM.
- Deliberate-failure proof: unscoped `ownedBusiness()` fails 2/3
  isolation tests; restore passes all 3. Fixes during
  verification: 3 BranchTest ownership bugs, a `sed` rename that
  broke a config key, an untyped `withValidator` parameter, and a
  misplaced docblock in the F2.2 enrollment test (present since
  the F2.2 commit).
- **GitHub repo created by the owner (1 Dec 2026, private
  `HadyAbdelmonem/dukkanos`)** and the App granted access —
  verified via search; the snapshot push happens with this
  commit. The build VM was replaced a SEVENTH time (14:58 EET);
  PHP 8.4.28 was reinstalled from the Ondřej PPA and the script
  ended `PHP_REINSTALL_OK`.
- **Next: F2.4 Membership & roles** (migrate `is_owner` and
  `owner_user_id` into roles/members; Spatie per-business scoping
  proven by E2.3/E2.5).

## 22. Phase 2 — F2.4 Membership & roles: DONE (1 Dec 2026)

**F2.4 status: Done. E2.5 verified for templates + scope mechanism;
end-to-end drawer check through a real cash account completes at
F2.9.** Full evidence in `docs/phase2/04-f2.4-plan.md` §8 (incl.
the adversarial self-review, 14 modes).

- **ADR-014: project-owned role model; `spatie/laravel-permission`
  NOT installed.** Spatie's global-name schema does not match the
  approved ERD, it has no per-assignment scopes
  (`member_roles.branch_id/warehouse_id/cash_account_id`), and its
  global role names collide across businesses. Enforcement stays
  native Policies/Gates; checks go through one seam,
  `PermissionService::userCan()`. The decision is reversible and
  is flagged to the owner in the F2.4 report.
- Migrations `2026_12_01_000010–000015`: business_members
  (status invited/active/suspended/declined, unique
  business+user), roles (per-business, template + custom, unique
  business+name), permissions (global catalog, scope column,
  seeded), role_permissions, member_roles (branch FK nullOnDelete;
  warehouse_id / cash_account_id plain nullable — FKs land in
  F6 / Phase 5), and the data migration 000015 (provisional
  `owner_user_id` / `is_owner` → active Owner memberships, then
  both columns dropped).
- Permission catalog: 15 permissions (tenant + branch scopes).
  Templates: Owner (all), Manager, Cashier, Accountant, Warehouse.
  `RoleTemplates` is the single source of truth (catalog +
  templates), used by the seeder, migration 000015, and tests.
  Scope rule: a check without a scope id is granted only by an
  unscoped assignment; a check with a scope id passes for an
  unscoped or matching assignment.
- Services/Actions: `PermissionService` (userCan, isOwnerOf,
  isOwnerAnywhere, activeOwnerCount), `SeedBusinessRoles`
  (idempotent), CreateBusinessAction extended (seeds roles +
  creator member + Owner role in the same transaction),
  Invite/Accept/Decline/Suspend/Reactivate/Remove member actions
  (last-active-Owner guard), Create/Update/Delete role actions
  (templates: permissions editable, never deletable/renamable).
  Policies are now permission checks (`BusinessMemberPolicy`,
  `RolePolicy` added; branch create/store gained an explicit
  `createBranch` gate — F2.3 had none). Resolution is
  `ResolvesBusiness::accessibleBusiness()` (active membership or
  404). `TwoFactorService::requiresEnrollment` now uses
  `isOwnerAnywhere` (membership, not the dropped flag).
- UI: Members Index (invite form, suspend/reactivate/remove),
  Roles Index + Edit (permission checkboxes), Invites Index
  (accept/decline), AppLayout Invites link, Business/Show
  Members + Roles links; `lang/{ar,en}/members.php` + `roles.php`.
- Tests: 28 new Pest tests (PermissionServiceTest 9,
  MemberInviteTest 9, RoleTest 7, OwnerMigrationTest 2,
  TenantIsolationTest +1 — a member with only `business.view`
  gets 403 on settings update, not 404).
- **Pest 188 passed (1006 assertions, sqlite), Vitest 12 passed,
  Pint PASS 189 files, PHPStan [OK], ESLint clean, Prettier check
  pass, vue-tsc clean, build 2.06s, migrate:fresh --seed clean
  (sqlite), live serve smoke (home 200, /login 200, /businesses
  guest 302, /health 200).** Real MySQL 8.4 verification PENDING
  via F1.3 CI or Windows/VPS (F1.7) — owner decision 1 Dec 2026
  14:35: do NOT reinstall mysql-server on the build VM.
- Deliberate-failure proof: weakening `userCan`'s active-status
  check fails 5+ PermissionService tests; restore passes all 13.
- **Bugs found in verification (all fixed):** the 000015 sqlite
  dropColumn (three separate Schema::table steps); the `: void`
  vs `: mixed` covariance repeat (RemoveMember/DeleteRole
  actions); the `actingAsOwner` stale-user bug (fresh() after 2FA
  confirm — owners on business routes must use `actingAsOwner()`);
  Form Request route params are strings (`(int) $this->route(...)`);
  missing test imports; OwnerMigrationTest index; RoleController
  ordering (`orderBy('id')`); and the deep one — **the sqlite
  table-rebuild cascade**: `PRAGMA foreign_keys = 0` is a no-op
  inside a transaction, so dropping the `businesses` column
  cascade-deleted the memberships just created; fixed by
  reordering `up()` (read links into memory → drop columns →
  insert memberships). Documented in the migration docblock and
  plan §8.2.
- **Next: F2.5 Tenant context** (systemic scoping per ADR-002).
  F1.3 CI remains pending in parallel (unblocked — repo exists,
  first snapshot pushed).

## 23. Phase 2 — F2.5 Tenant context: DONE (1 Dec 2026)

**F2.5 status: Done. E2.3 re-verified (existing matrix passes
with the scope as a second layer); E2.4 verified (8 tampering
tests).** Full evidence in `docs/phase2/05-f2.5-plan.md` §2
(incl. the adversarial self-review, 14 modes). No migration, no
schema change, no UI — every `business_id` column already
existed.

- `TenantContext` (`app/Shared/Tenancy/`): per-request singleton
  holding the resolved business; server-derived only (route
  `{business}` + authenticated user's ACTIVE membership — never
  a payload value). `ResolveTenantContext` middleware (alias
  `tenant`, runs after `auth` + `two-factor` on the business
  route group): foreign/nonexistent business id 404s; routes
  without a `{business}` parameter leave the context empty.
- `TenantScope` global scope + `BelongsToBusiness` trait: when
  a context is resolved, queries on tenant-owned models are
  narrowed to that business; without a context (console,
  seeders, tests calling models directly) the scope adds
  nothing — no existing behaviour changed. Trait applied to
  BusinessSettings, Branch, BusinessMember, Role,
  DocumentSequence, AuditLog. NOT applied: Business (the tenant
  itself), Permission (global catalog), BranchSettings /
  MemberRole / RolePermission (child tables, scoped via parent +
  policies — documented rule: never query them directly without
  the parent).
- Cross-business calls bypass explicitly (2 sites, both
  commented): `PermissionService::isOwnerAnywhere()` and
  `SeedBusinessRoles::for()`. `ResolvesBusiness` stays as
  defence-in-depth (per-controller membership re-check).
- Tests: 18 new Pest tests (TenantScopeTest 5,
  TenantContextMiddlewareTest 5, TenantTamperingTest 8).
- **Pest 206 passed (1062 assertions, sqlite), Vitest 12 passed,
  Pint PASS 196 files, PHPStan [OK], ESLint clean, Prettier check
  pass, vue-tsc clean, build 2.03s, migrate:fresh --seed clean
  (sqlite), live serve smoke (home 200, /login 200, /businesses
  guest 302, /health 200).** Real MySQL 8.4 verification PENDING
  via F1.3 CI or Windows/VPS (F1.7) — owner decision 1 Dec 2026
  14:35: do NOT reinstall mysql-server on the build VM.
- Deliberate-failure proof: removing the trait from Branch fails
  the scope test; restoring passes all 10.
- **Bugs found in verification (all fixed):** a `context()`
  helper name collision (fatal); **nested relation scopes** —
  `isOwnerAnywhere`'s `whereHas` on roles was silently narrowed
  by the Role scope (bypass must cover the whole query chain);
  **context leak across requests in one app instance** — the
  singleton kept the business after the request ended (the
  tampering settings test read B's settings as null); fixed by
  clearing the context in the middleware's `finally` block
  (tests and Octane share the app instance; php-fpm hides the
  leak); a test-actor mistake (owner vs cashier for the 404
  test); and a misleading test comment corrected (the show
  page's branches are filtered by the relation FK, not the
  scope — the scope is defence-in-depth today, proven at the
  service level).
- **Next: F2.6 Audit viewer** (filters, before/after diff,
  immutable; must escape user-supplied audit changes — flagged
  in the F2.1 self-review). F1.3 CI remains pending in parallel.

## 24. Phase 2 — F2.6 Audit viewer: DONE (1 Dec 2026)

**F2.6 status: Done. E2.8 verified.** Full evidence in
`docs/phase2/06-f2.6-plan.md` §2 (incl. the adversarial
self-review, 15 modes).

- Permission `audit.view` (tenant scope): Owner, Manager,
  Accountant templates; Cashier/Warehouse denied. Seeded in
  the catalog + templates; migration `000016` backfills
  existing businesses (insert-if-missing; proven by detaching
  the grant and re-running `up()`).
- Viewer: `AuditLogController` (Business module), routes
  `GET /businesses/{business}/audit` (Index: filters + 15/page
  server pagination, newest first) and `GET
  /businesses/{business}/audit/{auditLog}` (Show: actor, IP,
  user agent, timestamp in business timezone, entity,
  before/after diff). Policy `AuditLogPolicy::viewAny`
  (`audit.view`); the row is resolved through the TenantScope
  + an explicit `business_id` where, so a foreign audit id 404s.
  Filters: actor, action, entity type, date range (Cairo day
  boundaries, not UTC), all validated; option lists are built
  from THIS business's log only.
- Diff: `AuditDiff` normalises the `changes` JSON — `['old',
  'new']` pairs become change rows, plain values become context
  rows; values scalarised to strings server-side.
- **Escaping (the F2.1 self-review flag):** values render with
  Vue text interpolation only — `v-html` is forbidden in the
  audit UI. Proven twice: a Pest test on the served HTML
  (Inertia embeds the page JSON with `JSON_HEX_TAG`, verified
  in the adapter's `App` component) and a Vitest component test
  (malicious props render as text, no element created).
- **Immutability:** no write routes (PUT/PATCH/DELETE → 405);
  `AuditLog::UPDATED_AT = null`; a reversal (suspend →
  reactivate) leaves both rows, the original byte-identical.
- **Pest 224 passed (1214 assertions, sqlite), Vitest 13 passed,
  Pint PASS 205 files, PHPStan [OK], ESLint clean, Prettier check
  pass, vue-tsc clean, build 1.92s, migrate:fresh --seed clean
  (sqlite), live serve smoke (home 200, /login 200, /businesses
  guest 302, /health 200).** Real MySQL 8.4 verification PENDING
  via F1.3 CI or Windows/VPS (F1.7) — owner decision 1 Dec 2026
  14:35: do NOT reinstall mysql-server on the build VM.
- Deliberate-failure proof: weakening the policy (`viewAny` →
  `return true`) failed the cashier-denial test; restoring
  passed it.
- **Bugs found in verification (all fixed):** `Gate::authorize`
  with a Business instance resolved BusinessPolicy (403 for
  everyone) — the correct call is `[AuditLog::class, $business]`;
  `created_at` is not fillable on AuditLog (test timestamps were
  silently dropped — the helper now sets them explicitly);
  the escaping encoding is `JSON_HEX_TAG`, not Blade HTML
  escaping (plan wording corrected); `$t` takes no string
  fallback (controller now passes `{value, label}` action
  options).
- **Next: F2.7 Attachments** (upload, storage, signed URLs,
  E2.9). F1.3 CI remains pending in parallel.

## 25. Phase 2 — F2.7 Attachments service: DONE (1 Dec 2026)

**F2.7 status: Done. E2.9 verified.** Full evidence in
`docs/phase2/07-f2.7-plan.md` §2 (incl. the adversarial
self-review, 14 modes).

- Polymorphic `attachments` table (migration 000017):
  `business_id`, `attachable_type`/`attachable_id`,
  `uploaded_by`, `original_name`, `mime_type`, `size`, `disk`,
  `path`, soft deletes. Files live on the private `local`
  disk under `attachments/{business_id}/` with a random
  40-hex-char name; the original filename is display-only
  and never touches the filesystem.
- Service `AttachmentService` (single seam): `store` (file
  first, then row + audit in one transaction), `downloadUrl`
  (signed route, 30-min TTL), `delete` (soft-delete only).
  Per-kind limits from `config/attachments.php` — images
  (jpg/png/webp) 5 MB, PDF 10 MB — closing the Phase 0 open
  item "per-kind attachment limits". Malformed files rejected:
  images must decode (`getimagesize`), PDFs must start with
  `%PDF-`; the `mimes:` rule checks the real MIME via finfo.
- Permissions `attachments.view` (Owner/Manager/Accountant),
  `attachments.upload` (Owner/Manager), `attachments.delete`
  (Owner only); migration 000017 backfills existing
  businesses (proven by dropping the table and re-running
  `up()`).
- UI: business documents page (`/businesses/{business}/attachments`
  — upload form, list, signed download links, delete
  ConfirmDialog), linked from Business/Show. Downloads go
  through the signed route (`signed` middleware) + tenant +
  policy authorisation, streamed from private storage — never
  a direct URL. Branch attachables work at the service level
  (proven by a service test); the branch documents UI arrives
  with the branch's own feature work.
- Audit: `attachments.uploaded` / `attachments.deleted`.
- **Pest 246 passed (1332 assertions, sqlite), Vitest 13 passed,
  Pint PASS 218 files, PHPStan [OK], ESLint clean, Prettier check
  pass, vue-tsc clean, build 1.73s, migrate:fresh --seed clean
  (sqlite), live serve smoke (home 200, /login 200, /businesses
  guest 302, /health 200).** Real MySQL 8.4 verification PENDING
  via F1.3 CI or Windows/VPS (F1.7) — owner decision 1 Dec 2026
  14:35: do NOT reinstall mysql-server on the build VM.
- Deliberate-failure proof: weakening the policy (`delete` →
  `return true`) failed the manager-cannot-delete test;
  restoring passed it.
- **Bugs found in verification (all fixed):** `tmpfile()`
  trap — a fake image's file is deleted when the fake object
  dies (test helpers must copy bytes to a real temp file
  first); owners without 2FA are redirected to enrollment
  before the tenant layer (use `actingAsOwner()` for the
  uploading owner); service tests needing the booted app belong
  in `tests/Feature/`, not `tests/Unit/`; `URL::hasValidSignature`
  takes a Request, not a string; ConfirmDialog requires a
  `message` prop (vue-tsc caught it).
- **Environment note:** the build VM was replaced an EIGHTH
  time on 2026-12-01 (~16:01 EET) and PHP vanished again; PHP
  8.4.28 was restored by the platform's package replay (all
  php8.4 debs were already in the apt cache). All F2.7 PHP
  checks ran on the restored PHP 8.4.28.
- **Next: F2.8 First-run wizard** (verifies E2.10 end-to-end).
  F1.3 CI remains pending in parallel.

## 26. Phase 2 — F2.8 First-run wizard: DONE (1 Dec 2026)

**F2.8 status: Done. E2.10 verified.** Full evidence in
`docs/phase2/08-f2.8-plan.md` §2 (incl. the adversarial
self-review, 12 modes).

- Four steps over the tested F2.3 Actions (no new domain
  Actions): business (`CreateBusinessAction`) → settings
  (`UpdateBusinessSettingsAction`: currency, timezone, fiscal
  year) → first branch (`CreateBranchAction`) → warehouse +
  cashbox names (`UpdateBusinessSettingsAction` again).
- Warehouse placeholder + cashbox are REAL settings, not
  stubs: migration 000018 adds `first_warehouse_name` /
  `first_cashbox_name` to `business_settings`; the summary
  page reads them back. Contract for later features: F6 seeds
  the first warehouse from the name when a business has no
  warehouse yet; Phase 5 seeds the first cash account the same
  way. Opening balances are NOT collected — posting one needs
  the accounting engine (Phase 4/5).
- Progress in the session (`setup.business_id`,
  `setup.step`, advanced only by a successful step
  submission): steps cannot be skipped, and a user who already
  belongs to a business is redirected to `/businesses` —
  reopening creates no duplicates (E2.10). The 2FA enrollment
  the middleware triggers mid-wizard (step 1 makes the user an
  owner) is handled by resuming at the stored step afterwards
  — proven by a test.
- Routes: `GET/POST /setup/{business,settings,branch,finish}`,
  `GET /setup`, `GET /setup/done` (single-use), behind
  `['auth', 'two-factor']` — NOT `tenant` (the wizard creates
  the business). Five Vue pages + lang ar/en `setup.php`; the
  businesses empty state links to `/setup`.
- **Pest 254 passed (1451 assertions, sqlite), Vitest 13 passed,
  Pint PASS 227 files, PHPStan [OK], ESLint clean, Prettier check
  pass, vue-tsc clean, build 1.67s, migrate:fresh --seed clean
  (sqlite), live serve smoke (home 200, /login 200, /businesses
  guest 302, /health 200, /setup guest 302).** Real MySQL 8.4
  verification PENDING via F1.3 CI or Windows/VPS (F1.7) — owner
  decision 1 Dec 2026 14:35: do NOT reinstall mysql-server on
  the build VM.
- Deliberate-failure proof: removing the step check from
  `requireStep` failed the skip-ahead test; restoring passed it.
- **Bugs found in verification (all fixed):** the wizard route
  group was inserted mid-tenant-group (invites routes lost
  their middleware + an unmatched `}` — anchor route-group
  appends on the file's LAST route); EmptyState's slot is
  named `action`, not default; vue-tsc rejects numbers in
  `$t` replacements (string values needed).
- **Next: F2.9 Cash-account/payment-method permissions**
  (completes E2.5's end-to-end drawer check), then the Phase 2
  gate review (E2.1–E2.10). F1.3 CI remains pending in parallel.

## 27. Phase 2 — F2.9 Cash-account & payment-method permissions: DONE (1 Dec 2026)

**F2.9 status: Done. E2.5, E2.6 verified; E2.7 verified at the
service + rules-UI level.** Full evidence in
`docs/phase2/09-f2.9-plan.md` §2 (incl. the adversarial
self-review, 14 modes).

- **Real `cash_accounts` table** (migration 000019, minimal
  master data: identity/scope + recorded opening balance; the
  ledger, transfers, reconciliation and payments stay Phase 5)
  + the `cash_account_id` FK on `member_roles` (left plain in
  F2.4). Migration 000020 seeds the first account from the
  wizard's `first_cashbox_name` (closes the F2.8 contract; F5.4
  must NOT re-seed). List + detail UI are view-only; account
  create/update/archive arrive with F5.4.
- **11-permission catalog** (`cash_account.view`,
  `view_balances`, `view_ledger`, `create_receipt`,
  `create_payment`, `transfer`, `approve_transfer`,
  `reverse_payment`, `reconcile`, `export_statement`,
  `payment_method.edit_settings`, `backup.manage`) with
  template grants (Owner all; Manager/Cashier/Accountant per
  the plan). The workflow permissions are DEFINED here and
  enforced by their features (F5.5/F5.6/F5.8/F5.9/F12.11) —
  labelled in the catalog so nothing pretends to be enforced.
- **Branch dimension inside cash checks (real design fix):**
  `PermissionService::scopeMatches` for `cash_account` now
  also checks the branch — a branch-1 Manager sees only
  branch-1 accounts. The F2.4 drawer test now uses REAL
  accounts (its fake id 1 is forbidden by the new FK).
- **Approval rules + maker-checker** (`approval_rules`,
  `approval_requests`, `ApprovalService`): threshold per action
  (null = always), maker-checker flag, reason + approver +
  timestamp + audit on every decision; the checker permission
  is named by the calling workflow (F5.8 will pass
  `cash_account.approve_transfer`). Rules are business settings
  (`business.settings.update`, changes audited). E2.7's
  end-to-end transfer approval completes at F5.8.
- **Invite form gains the cash-account scope** (a cashier is
  assigned to one drawer); the members list shows the account
  name instead of a raw id.
- **Pest 273 passed (1654 assertions, sqlite), Vitest 13 passed,
  Pint PASS 250 files, PHPStan [OK], ESLint clean, Prettier check
  pass, vue-tsc clean, build 1.85s, migrate:fresh --seed clean
  (sqlite), live serve smoke (home 200, /login 200, /businesses
  guest 302, /health 200, /setup guest 302).** Real MySQL 8.4
  verification PENDING via F1.3 CI or Windows/VPS (F1.7) — owner
  decision 1 Dec 2026 14:35: do NOT reinstall mysql-server on
  the build VM.
- Deliberate-failure proof: dropping the branch dimension from
  the `cash_account` scope arm failed the branch-scoped manager
  test; restoring passed it.
- **Bugs found in verification (all fixed):** the F2.4 drawer
  test broke on the new FK (now uses real accounts);
  `permissionService()` moved from PermissionServiceTest to
  `tests/Pest.php` (invisible when another file runs alone);
  sqlite returns DECIMAL as int where MySQL returns the string
  (tests compare money numerically); Inertia test props arrive
  as Collections, not arrays.
- **Phase 2's feature work is now COMPLETE (F2.1–F2.9). Next:
  the Phase 2 gate review (E2.1–E2.10).** F1.3 CI remains
  pending in parallel.

## 28. Phase 2 gate review: PREPARED, awaiting the owner's decision (1 Dec 2026)

- Review document: `docs/phase2/10-gate-review.md` — every
  E2.1–E2.10 case with its verdict and evidence, final
  verification numbers (Pest 273 passed / 1654 assertions,
  sqlite), the honest gaps (real MySQL 8.4 pending, F1.3 CI
  pending, E2.7 end-to-end at F5.8, workflow permissions
  enforced by their Phase 5 features, 2FA residual risk), and
  the five decisions the owner still owes (the gate itself,
  password policy, ADR-014, accountant before Phase 4, F1.3
  CI go-ahead).
- **The gate is NOT passed until Hady says so.** Phase 3
  (F3.1 Core catalog) starts only after his approval.

## 29. Phase 2 gate: PASSED (1 Dec 2026)

**Owner decision (1 Dec 2026 ~16:47 EET): the Phase 2 gate is
APPROVED.** All five items from the gate review are decided:

1. **Phase 2 gate — APPROVED.** Phase 2 (F2.1–F2.9) is closed.
   Phase 3 starts at F3.1 Core catalog, one F-ID at a time.
2. **Password policy — APPROVED as proposed** (minimum 8
   characters, letters + numbers). The Phase 0 open item is
   closed; `PasswordPolicy` already implements exactly this.
3. **ADR-014 — APPROVED.** The project-owned role model
   (multi-dimensional scopes: tenant, branch, warehouse, cash
   account) without Spatie is confirmed; the ADR status line
   now records the owner's explicit approval.
4. **Accountant reviewer — remains TBD.** Hady will name the
   accountant before Phase 4 starts (Phase 4 entry blocker,
   unchanged).
5. **F1.3 CI — GO-AHEAD APPROVED.** GitHub Actions CI is set up
   and run now, including the E1.2 deliberate-failure proof on
   a temporary branch (main stays green). The pipeline runs the
   full Pest suite against a real MySQL 8.4 service container;
   FEATURE_LEDGER.md is updated once real MySQL 8.4
   verification passes.

## 30. F1.3 CI — green run + E1.2 proof (1 Dec 2026)

- **CI run #5 (commit `74f0494a`, run 46699626209): SUCCESS —
  all 9 jobs green** (1m 46s). Backend tests: Pest 273 passed
  (1654 assertions) on real MySQL 8.4. Lint, PHPStan, Vitest
  (13), typecheck, build, migrate-fresh, security-audit
  (Composer clean, npm audit "found 0 vulnerabilities"), E2E
  smoke — all passed. This closes the "pending real MySQL 8.4
  verification" note on F2.1–F2.9 (FEATURE_LEDGER F2.2/F2.3
  rows updated; the other F2.x rows never carried the note).
- The road to green: run #1 7/9 (Pint + `composer audit`
  without `--locked`); run #2 8/9 (Pint fixed, commit
  `900b086e`); run #3 8/9 (owner's `--locked` edit, commit
  `dd210d1e`; npm audit 5 moderate); run #4 8/9 (minimatch
  11.0.10 override, commit `ff97ed74`; npm audit 3 moderate,
  glob GHSA-qxr8-q827-836c); run #5 9/9 (glob 15.0.0 override,
  commit `74f0494a`).
- **E1.2 proof (failure half, PR #1, branch `ci-proof/e1.2`,
  commit `4b9979a0`): observed 5 failed / 4 passed.** The four
  deliberate breaks each failed exactly their own job
  (failing Pest test → backend-tests; Pint violation →
  lint; TS type error → typecheck; unknown Tailwind utility
  → build). E2E failed as collateral (its "Build assets"
  step hits the same Tailwind error). Restore pushed to the
  branch (commit `39c57f64`); green re-check in flight, then
  the PR is closed unmerged and the branch deleted.
  F1.3 status stays In progress in FEATURE_LEDGER until the
  PR closes; then F1.3 → Done.
- The GitHub App cannot create files under
  `.github/workflows/` (no Workflows permission) — the owner
  created `ci.yml` by hand (commit `04de3e43`) and applied
  the `--locked` fix by hand (commit `dd210d1e`). The local
  file matches remote exactly (blob `fbddbc31`).

## 31. Phase 3 — F3.1 Core catalog: DONE (1 Dec 2026)

- **F3.1 DONE** (plan `docs/phase3/01-f3.1-plan.md`,
  FEATURE_LEDGER F3.1 → Done, acceptance **E3.1 verified**).
  Categories (hierarchical, cycle-checked, archive refuses
  with children/products), brands (unique per business),
  products (stock/service/variant; SKU + barcode unique per
  business across products and variants), variants (variant
  type only), flexible attributes (text/number/boolean/select/
  date, incl. Arabic boolean words), aliases (normalised,
  one product per business), product images (F2.7 Attachment
  service), `search_text` normalised column (F3.4 foundation),
  7 new permissions (`catalog.view`, `product.view/create/
  update/archive`, `category.manage`, `brand.manage`).
- Recorded deviations: product-level `barcode` column added
  (ERD has none, roadmap + E3.1 require it); `options` JSON
  on attributes (select needs an options list); unit-level
  barcodes deferred to F3.2; `default_supplier_id` has no FK
  until the supplier entity lands (F5/F7).
- Verification (sqlite): Pest **322 passed (1906 assertions)**,
  Pint PASS 320 files, PHPStan [OK] level 6, ESLint clean,
  Prettier clean, vue-tsc clean, Vitest **15 passed**,
  build 2.79s, live serve smoke ok. Deliberate-failure proof:
  weakening `ProductPolicy::archive` failed the warehouse
  test; restoring passed it. Two void weakenings recorded as
  defense-in-depth (Request + Action both enforce SKU
  uniqueness; controller scope + TenantScope both enforce
  tenant isolation).
- Next: F3.2 Units & conversions, one F-ID at a time. The
  snapshot push (F1.3 close-out + F3.1) awaits the owner's
  single approval when he is back.

## 32. Phase 3 — F3.2 Units & conversions: DONE (1 Dec 2026)

- **F3.2 DONE** (plan `docs/phase3/02-f3.2-plan.md`,
  FEATURE_LEDGER F3.2 → Done, acceptance **E3.2 verified**;
  **E3.15 mechanism verified** — the end-to-end half waits
  for the first posting feature, F6).
  Units master data (name, symbol, precision 0–3), per-product
  unit assignments with roles (base/selling/purchasing) and
  DECIMAL(18,8) conversion factors, unit-level barcodes,
  base-unit change with factor recomputation (new = old /
  old-new-base at scale 8), immutable `UnitSnapshot` value
  object (unit_id, unit_quantity, conversion_factor_snapshot,
  base_quantity, unit_display_name) for future line/movement
  tables, new permission `unit.manage` (Owner/Manager).
- Round-trip honesty: exact for divisible quantities; in
  general bounded by `factor × 0.5 × 10^(-scale)` — proven
  in the test (100 pieces → 4.167 cartons → 100.008 pieces,
  error 0.008 ≤ 0.012).
- Verification (sqlite): Pest **347 passed (1992 assertions)**,
  Pint PASS 348 files, PHPStan [OK] level 6, ESLint clean
  (7 warnings, 0 errors), Prettier clean, vue-tsc clean,
  Vitest **17 passed**, build 2.05s, live serve smoke ok.
  Deliberate-failure proof: weakening the zero-factor guard
  failed the test; restoring passed it.
- Next: F3.4 Arabic search, one F-ID at a time. The
  snapshot push (F1.3 close-out + F3.1 + F3.2) awaits the
  owner's single approval when he is back.

## 33. Phase 3 — F3.3 Pricing control: DONE (1 Dec 2026)

- **F3.3 DONE** (plan `docs/phase3/03-f3.3-plan.md`,
  FEATURE_LEDGER F3.3 → Done, acceptance **E3.3, E3.4, E3.5,
  E3.6 verified**).
  Price lists (Retail seeded by default for every business),
  prices keyed by (product/variant, unit, list) plus quantity
  breaks, the factor-suggested default that never overwrites
  a stored price, price history (price/cost/floor, old/new,
  actor, timestamp, reason, immutable), price floors per
  price row, target margin %, and bulk price updates
  (percentage/fixed, rounding to a configured step, floor
  clamping, preview == applied, one-transaction atomicity,
  undo-by-reversal under a new batch id). Permissions:
  `price_list.manage`, `price.manage`,
  `price_history.view`, `price.bulk_update`.
  Deviations recorded in the plan: floor/margin per price
  row (ERD shape); history carries variant/unit/list ids +
  `product_price_id` + `batch_id` (ERD has none);
  `min_quantity` break column (ERD has none); margin
  changes audit-logged only.
- Verification (sqlite, 1 Dec 2026): `migrate:fresh --seed`
  clean (37 migrations). **Pest 373 passed (2125
  assertions)**; **Pint PASS 390 files; PHPStan [OK] level
  6; ESLint clean; Prettier check pass; vue-tsc clean;
  Vitest 19 passed; `npm run build` 1.90s; live serve smoke
  ok.** Deliberate-failure proof: weakening the bulk
  negative-price guard failed the test; restoring passed
  it. Residuals: floor-clear semantics + undo-of-an-undo
  untested; the bulk preview is not a reservation (data
  changed between preview and apply changes the applied
  values).
- Next: F3.4 Arabic search, one F-ID at a time. The
  snapshot push (F1.3 close-out + F3.1 + F3.2 + F3.3)
  awaits the owner's single approval when he is back.

## 34. Phase 3 — F3.4 Arabic search: DONE (1 Dec 2026)

- **F3.4 DONE** (plan `docs/phase3/04-f3.4-plan.md`,
  FEATURE_LEDGER F3.4 → Done, acceptance **E3.7, E3.8
  verified**; the **E2.6 search-snippet clause is verified
  too**).
  `CatalogSearchService`: exact-match fast path (barcode /
  SKU / supplier code, indexed equalities) + token-AND
  `LIKE` over the normalised `search_text` + SQL ranking
  (barcode > SKU > alias > prefix > contains, tie-breaker
  `products.id`); wildcards stripped from query tokens.
  Supplier product codes (migration 000038, model, set /
  remove Actions, endpoints — no dedicated Vue page; import
  / parties own the UI). `catalog:rebuild-search-text`
  backfill command (re-run safe). Search UI at
  `GET /businesses/{business}/search` (`catalog.view`).
  ADR-009 amendment written: chosen branch (token-AND
  LIKE) + benchmark method + results.
  Two real bugs found by the tests and fixed: the
  `ProductFactory` created products with NULL
  `search_text` (now built in `afterCreating`), and
  `ProductSearchTextService::build` used `loadMissing()`,
  which reused stale empty relations (now `load()`).
- Benchmark (E3.8, sqlite, 50,000 products, 20 runs per
  class, 1 Dec 2026): exact barcode p50 9.0 ms / p95
  12.1 ms; exact SKU p50 8.6 ms / p95 9.9 ms; 1-token p50
  84.9 ms / p95 101.3 ms; 2-token p50 81.8 ms / p95
  105.6 ms; numeric token p50 39.9 ms / p95 63.6 ms. All
  budgets met (p95 < 200 ms; barcode < 50 ms). The fast
  path was added because the first run WITHOUT it measured
  barcode p95 115.3 ms. **sqlite numbers are indicative
  only; the MySQL 8.4 measurement must be re-run on the
  live VPS before the Alpha gate.**
- Verification (sqlite, 1 Dec 2026): `migrate:fresh --seed`
  clean (38 migrations). **Pest 388 passed (2185
  assertions)**; **Pint PASS 406 files; PHPStan [OK] level
  6; ESLint clean; Prettier check pass; vue-tsc clean;
  Vitest 21 passed; `npm run build` 2.80s; live serve smoke
  ok.** Deliberate-failure proof: dropping the business
  scope from the token query failed the cross-tenant
  isolation test; restoring passed it. Residuals: no
  relevance tuning beyond the documented ranking;
  "name contains" and "other fields" share rank band 4;
  the fast path returns only exact matches; no query-length
  cap.
- Next: F3.5, one F-ID at a time. The snapshot push (F1.3
  close-out + F3.1 + F3.2 + F3.3 + F3.4) awaits the
  owner's single approval when he is back.

## 35. Phase 3 — F3.5 Supplier product codes: DONE (1 Dec 2026)

- **F3.5 DONE** (plan `docs/phase3/05-f3.5-plan.md`,
  FEATURE_LEDGER F3.5 → Done; no dedicated E case —
  E3.7's supplier-code clause was verified at F3.4 and
  E7.7 verifies the mapping end-to-end at F7).
  Migration 000039 aligns the table with the ERD:
  `code` → `supplier_code` + new nullable
  `supplier_name`. `SetSupplierProductCodeAction` sets
  code + name (same product + same code updates the row).
  `SupplierCodeMatcher` — the F7 invoice-matching seam:
  `findByCode` (exact, case-insensitive, supplier-scoped
  or any supplier, null on no match) and `findByName`
  (normalised token-AND over supplier names, candidates
  by product id). Supplier names join `search_text`.
  UI: supplier codes section on the Product Show page
  (supplier shown as "Supplier #id" — no parties table
  yet, F5). No new permission (`product.update`).
- Verification (sqlite, 1 Dec 2026): `migrate:fresh --seed`
  clean (39 migrations). **Pest 394 passed (2204
  assertions)**; **Pint PASS 409 files; PHPStan [OK] level
  6; ESLint clean; Prettier check pass; vue-tsc clean;
  Vitest 22 passed; `npm run build` 2.41s; live serve smoke
  ok.** Deliberate-failure proof: changing the uniqueness
  check to `'never-matches'` failed the refusal test;
  restoring passed all 10. Residuals: supplier shown as
  "Supplier #id" until F5; old index names keep the `code`
  text; `findByName` scans the business's code rows in PHP.
- Next: F3.6, one F-ID at a time. The snapshot push (F1.3
  close-out + F3.1 + F3.2 + F3.3 + F3.4 + F3.5) awaits the
  owner's single approval when he is back.

## 36. Phase 3 — F3.6 Duplicate detection & merge: DONE (1 Dec 2026)

- **F3.6 DONE** (plan `docs/phase3/06-f3.6-plan.md`,
  FEATURE_LEDGER F3.6 → Done; **E3.9 verified except
  the stock-movement clause, which completes at F6** —
  products carry no stock until F6, so the merge moves
  zero stock; F6 must add the merge-stock-transfer
  requirement). `DuplicateDetector` (same business,
  active products, normalised name / barcode / SKU,
  with a superset SQL pre-filter and the exact rule in
  PHP). `MergeProductAction` (alias redirect + supplier
  code move with conflict skipping + archive via
  `ArchiveProductAction` + `products.merged` audit, one
  transaction). Confirmation is backend-enforced
  (`confirmed` = true + both ids in the URL; UI
  ConfirmDialog). Merging gates on `product.archive`.
  `CatalogSearchService` now filters `status = 'active'`
  in both query paths. UI: possible-duplicates section
  on the Product Show page. No new tables/migrations.
- Verification (sqlite, 1 Dec 2026): `migrate:fresh --seed`
  clean (39 migrations). **Pest 402 passed (2233
  assertions)**; **Pint PASS 415 files; PHPStan [OK] level
  6; ESLint clean; Prettier check pass; vue-tsc clean;
  Vitest 22 passed; `npm run build` 2.44s; live serve smoke
  ok.** Deliberate-failure proof: `if (false)` on the
  active-status guard failed the refusal test; restoring
  passed all 8. Finding: barcode/SKU duplicates cannot
  be created through the app (unique indexes per business)
  — the detector covers those branches for legacy/import
  data. Residuals: no un-merge workflow, no fuzzy
  detection.
- Next: F3.7, one F-ID at a time. The snapshot push (F1.3
  close-out + F3.1 + F3.2 + F3.3 + F3.4 + F3.5 + F3.6)
  awaits the owner's single approval when he is back.

## 37. Phase 3 — F3.7 Import/export: DONE (1 Dec 2026)

- **F3.7 DONE** (plan `docs/phase3/07-f3.7-plan.md`,
  FEATURE_LEDGER F3.7 → Done; **E3.10 verified**).
  PhpSpreadsheet 5.11.0 (5.12.0's zipball would not
  download in this VM — the GitHub API link stalls;
  5.11.0 was in the local composer cache). Import:
  upload (xlsx/csv ≤ 10 MB, headers must match the
  Arabic template) → synchronous dry-run preview
  (counts + first 20 rows with per-row errors) →
  confirm with a duplicate mode (skip/update/create)
  → queued job (100-row chunks, one DB transaction
  per row, progress + counts after every chunk, CSV
  error file). A name-only duplicate creates an alias
  redirect in skip/update (F3.6's mechanism); a SKU
  duplicate with a different name is skipped with
  NOTHING added. Export: same columns, ACTIVE products
  only, category/search filters, `catalog.export`
  (Owner + Manager). Arabic template with an
  instructions sheet (no example data row). New
  permissions `catalog.import` / `catalog.export`
  (backfill migration 000040); `catalog_imports` table
  (migration 000041).
- Verification (sqlite, 1 Dec 2026): `migrate:fresh --seed`
  clean (41 migrations). **Pest 419 passed (2356
  assertions)**; **Pint PASS 427 files; PHPStan [OK] level
  6; ESLint clean; Prettier check pass; vue-tsc clean;
  Vitest 24 passed; `npm run build` 2.31s; live serve smoke
  ok.** Deliberate-failure proof: `if (false)` on the
  SKU/barcode-match guard failed the "SKU matches but
  name differs" test; restoring passed all 15. Finding:
  the F3.6 name probe must be a plain `new Product` —
  the factory burns Faker's unique word pool and a
  250-row import exhausts it. Cross-test flake fixed:
  `SearchIsolationTest` used faker default names and
  failed in the full suite when the sequence shifted
  (a random word containing 'b' matched the 'LED-B'
  query through E3.7's substring tokens) — the test
  now uses explicit names. Residuals: no dedicated
  unit/price sheets; one supplier code per row; export
  is synchronous; a 1,000-row large-import run is a VPS
  scale check.
- Next: F3.8, one F-ID at a time. The snapshot push (F1.3
  close-out + F3.1 + F3.2 + F3.3 + F3.4 + F3.5 + F3.6 + F3.7)
  awaits the owner's single approval when he is back.

## 38. Phase 3 — F3.8 Barcode labels: DONE (1 Dec 2026)

- **F3.8 DONE** (plan `docs/phase3/08-f3.8-plan.md`,
  FEATURE_LEDGER F3.8 → Done; **E3.11 verified**).
  `BarcodeService`: Code128-B + EAN-13 rendered as
  inline SVG, hand-written in pure PHP — the library
  (`picqer/php-barcode-generator`) could not be
  downloaded in this VM (codeload/GitHub stalls, same
  as PhpSpreadsheet 5.12.0 at F3.7). Barcode type:
  12-digit → EAN-13 with computed check digit;
  13-digit with a valid check digit → EAN-13;
  anything else → Code128-B. The label's barcode is
  resolved variant → unit → product. Label templates
  (per business, sizes in mm, columns, shown fields)
  with two seeded defaults ("50 × 30 مم" roll,
  "A4 — 21 ملصق" 63.5×38.1, 3 columns) + CRUD
  (no deleting the default or the last one). Print
  page: browser-print (Phase 0 decision), selection
  from the product index (checkboxes + copies),
  skipped products listed, never a blank barcode.
  New permission `catalog.print_labels` (Owner +
  Manager + Warehouse, backfill migration 000042).
  The receipt-based batch is the SAME endpoint (item
  shape is the contract) — F7.3 implements the caller.
- Verification (sqlite, 1 Dec 2026): `migrate:fresh --seed`
  clean (43 dated migrations). **Pest 436 passed (2438
  assertions)**; **Pint PASS 438 files; PHPStan [OK] level
  6; ESLint clean; Prettier check pass; vue-tsc clean;
  Vitest 24 passed; `npm run build` 2.46s; live serve smoke
  ok.** Deliberate-failure proof: `if (false)` on the
  variant branch failed the resolver test; restoring
  passed all 17. Finding: the Code128/EAN-13 tables are
  pinned by hand-computed vectors (EAN-13 5901234123457
  95-bit pattern, Code128-B "Hi" sequence) + a
  decode-back test. Residual: the owner must scan one
  printed label with a phone camera before relying on
  the labels.
- Next: F3.9, one F-ID at a time. The snapshot push (F1.3
  close-out + F3.1 + F3.2 + F3.3 + F3.4 + F3.5 + F3.6 + F3.7 + F3.8)
  awaits the owner's single approval when he is back.

## 39. Phase 3 — F3.9 VAT basics: DONE (1 Dec 2026)

- **F3.9 DONE** (plan `docs/phase3/09-f3.9-plan.md`,
  FEATURE_LEDGER F3.9 → Done; **E3.12 verified**).
  Tax rates with effective dates (`tax_rates`,
  migration 000044): a rate's value and effective_from
  are immutable — changing a rate creates a NEW
  record and auto-closes the previous open-ended one,
  so posted documents never change retroactively.
  Tax classes standard/exempt/zero-rated: per-product
  `tax_class` (migration 000046, default exempt) +
  business default. VAT is OFF by default
  (`vat_enabled=false`, migration 000045) — nothing
  charges tax until the owner enables it and
  configures a rate. **No rate is seeded and no rate
  is hard-coded anywhere** (the standard Egyptian
  rate is not written in the code): the owner /
  accountant creates it after verifying the current
  official rules. `TaxCalculator` (pure, brick/math,
  half-up to 2 decimals; inclusive extraction keeps
  net + tax == gross exactly) + `TaxLineCalculator`
  (the one per-line function sales F8.1 and purchases
  F7 will call). New permission `tax.manage` (Owner +
  Manager + Accountant, backfill migration 000047).
  Tax page (rates + settings) + tax-class select on
  product create/edit. Journals at F8.1; the
  invoice-level discount allocation at F8.1.
- Verification (sqlite, 1 Dec 2026): `migrate:fresh --seed`
  clean (47 dated migrations). **Pest 448 passed (2484
  assertions)**; **Pint PASS 450 files; PHPStan [OK] level
  6; ESLint clean; Prettier check pass; vue-tsc clean;
  Vitest 24 passed; `npm run build` 2.26s; live serve smoke
  ok.** Deliberate-failure proof: the naive inclusive
  formula (`tax = gross × rate`) failed the inclusive
  test; restoring passed all 12. Findings: the `date`
  cast stores midnight datetimes — the resolver now
  compares day bounds (a boundary test covers it);
  mass-assignment silently dropped the new settings
  fields and the product tax_class (Fillable lists +
  the Actions' explicit field lists both needed the
  new fields).
- Next: F3.10, one F-ID at a time. The snapshot push (F1.3
  close-out + F3.1 + F3.2 + F3.3 + F3.4 + F3.5 + F3.6 + F3.7 + F3.8 + F3.9)
  awaits the owner's single approval when he is back.

## 40. Phase 3 — F3.10 Scale barcodes: DONE (1 Dec 2026)

- **F3.10 DONE** (plan `docs/phase3/10-f3.10-plan.md`,
  FEATURE_LEDGER F3.10 → Done; **E3.13 verified**).
  `ScaleBarcodeParser` (pure, the function POS F8.2
  will call): EAN-13 layout — 2-digit prefix, item
  code, 5-digit value, check digit. A weight barcode
  sets the quantity in kg; a price barcode locks the
  line total to the exact encoded price and computes
  the rounded quantity (`quantityForPrice`, 3 decimals
  half-up — the caller keeps the original total, never
  recomputes `qty × price`). Business config in one
  JSON column on `business_settings` (migration
  000048) via `ScaleBarcodeConfig` (defaults: prefixes
  20–29, item code 5 digits at position 2, value
  5 digits, weight 3 decimals, check-digit on).
  Products carry `scale_item_code` (migration
  000049, unique per business). New permission
  `catalog.scale_manage` (Owner + Manager + Warehouse,
  backfill migration 000050). Settings page with a
  test-parse box + scale-code field on product
  create/edit. Arabic-Indic digits normalise to
  Western before validation. The EAN-13 check digit
  only applies when the configured total is 13
  digits; for other lengths the flag is ignored.
- Verification (sqlite, 1 Dec 2026): `migrate:fresh --seed`
  clean (50 dated migrations). **Pest 459 passed (2520
  assertions)**; **Pint PASS 460 files; PHPStan [OK] level
  6; ESLint clean; Prettier check pass; vue-tsc clean;
  Vitest 24 passed; `npm run build` 2.83s; live serve smoke
  ok.** Deliberate-failure proof: disabling the
  check-digit validation failed the rejection test;
  restoring passed all 11. Note: the build VM was
  replaced a 12th time mid-F3.10 (PHP gone again);
  the durable reinstall script restored PHP 8.4.28
  (apt update took ~14 min — the VM network is slow).
- Next: F3.11, one F-ID at a time. The snapshot push (F1.3
  close-out + F3.1 + F3.2 + F3.3 + F3.4 + F3.5 + F3.6 + F3.7 + F3.8 + F3.9 + F3.10)
  awaits the owner's single approval when he is back.

## 41. Phase 3 — F3.11 Product relations: DONE (1 Dec 2026)

- **F3.11 DONE** (plan `docs/phase3/11-f3.11-plan.md`,
  FEATURE_LEDGER F3.11 → Done; **no dedicated E-ID**
  — the acceptance is the roadmap scope plus the
  F16.1 seam). `product_relationships` (migration
  000051): one directed row per (business, product,
  related, type); five types (substitute /
  complement / accessory / compatible / upgrade).
  `RelatedProductsService::forProduct` reads every
  relation touching a product from either side —
  the seam the POS (F16.1) will call to surface
  suggestions when stock is zero; the cashier picks
  manually, nothing auto-replaces. Add/remove
  Actions with the self / foreign / archived /
  duplicate guards, audited; gated on
  `product.update` (no new permission). Product
  Show page section (list + add form + delete).
- Verification (sqlite, 1 Dec 2026): `migrate:fresh --seed`
  clean (51 dated migrations). **Pest 465 passed (2560
  assertions)**; **Pint PASS 468 files; PHPStan [OK] level
  6; ESLint clean; Prettier check pass; vue-tsc clean;
  Vitest 24 passed; `npm run build` 2.79s; live serve smoke
  ok.** Deliberate-failure proof: disabling the
  self-relation guard failed the refusal test;
  restoring passed all 6. Findings: the `#[Fillable]`
  attribute must be Laravel's own (a wrong import is
  silently ignored and every create 500s); Actions
  are invokable, not `->run()`; a new required prop
  on the product Show page must be added to the
  three Vitest mounts or vue-tsc fails.
- Next: F3.12, one F-ID at a time. The snapshot push (F1.3
  close-out + F3.1 + F3.2 + F3.3 + F3.4 + F3.5 + F3.6 + F3.7 + F3.8 + F3.9 + F3.10 + F3.11)
  awaits the owner's single approval when he is back.

## 42. Phase 3 — F3.12 Cable-roll tracking foundation: DONE (1 Dec 2026)

- **F3.12 DONE** (plan `docs/phase3/12-f3.12-plan.md`,
  FEATURE_LEDGER F3.12 → Done, **E3.14 verified**).
  `cable_rolls` (migration 000052) + `cable_roll_events`
  (migration 000053, append-only): one row per
  physical roll/coil — roll code (`ROLL-0001`…,
  concurrency-safe document sequence), barcode
  (unique per business), product, warehouse name,
  original + remaining length in meters, supplier
  (plain id) + receipt reference, total cost and a
  cost per meter computed once at creation. Status:
  available / opened / depleted / damaged /
  quarantined, with the guarded transition map in
  `CableRoll::TRANSITIONS` (`depleted` is terminal
  and is refused while any length remains). New
  permission `catalog.cable_manage` (Owner +
  Manager + Warehouse; backfill migration 000054).
  Rolls list + create + detail (with the immutable
  event history and the allowed transitions). The
  full partial-cut workflow is E6.13 at F6.12.
- Verification (sqlite, 1 Dec 2026): `migrate:fresh --seed`
  clean (54 dated migrations). **Pest 474 passed (2632
  assertions)**; **Pint PASS 480 files; PHPStan [OK] level
  6; ESLint clean; Prettier check pass; vue-tsc clean;
  Vitest 24 passed; `npm run build` 2.81s; live serve smoke
  ok.** Deliberate-failure proof: disabling the
  depletion guard failed the transitions test;
  restoring passed all 9. Findings: a foreign
  business redirects away before the roll is looked
  up (the test first asserted 404 — the established
  behaviour is the redirect); the depletion guard
  needed its own test case (opened → depleted with
  length remaining) or the proof would have been
  void.
- Next: F3.13, one F-ID at a time. The snapshot push (F1.3
  close-out + F3.1 + F3.2 + F3.3 + F3.4 + F3.5 + F3.6 + F3.7 + F3.8 + F3.9 + F3.10 + F3.11 + F3.12)
  awaits the owner's single approval when he is back.

## 43. Phase 3 — F3.13 Promotion rules data foundation: DEFERRED to Phase 16 (1 Dec 2026)

- **F3.13 is conditional and is NOT built now**
  (plan `docs/phase3/13-f3.13-plan.md`, FEATURE_LEDGER
  F3.13 → Not started, conditional note). The
  decision is already recorded and approved:
  Roadmap §6 Q22 ("Advanced multi-rule promotion
  engine remains Phase 16 unless the owner
  explicitly pulls it forward") and **ADR-013**
  (Phase 0 gate). The owner has not pulled it
  forward. The sibling F8.13 is recorded the same
  way.
- **E3.16 (deferred clause) verified**: advanced
  promotion UI/actions must be unavailable when
  deferred — `grep -rni "promotion" app/
  resources/js/ routes/ lang/ database/migrations/`
  returns **zero matches** (1 Dec 2026). No
  promotion model, route, page, permission, or
  language key exists; nothing is half-exposed as
  if it worked.
- Not deferred: basic price override / line
  discount / quantity-break pricing is core and is
  built with approval, audit, and margin
  protection — that is F8.1 (Phase 8), unaffected
  by this deferral. Pull-forward condition: if the
  owner explicitly pulls the engine forward, F3.13
  is built completely per its spec and the
  Completeness Contract, and E3.16 is verified in
  full.
- **Pushed 2 Dec 2026 (owner-approved, one tap):
  snapshot commit `0d0088c4` on main** — "DukkanOS:
  F1.3 close-out + Phase 3 F3.1-F3.13 (snapshot)",
  676 files (272 new), head verified live.
  Excluded as always: `.github/workflows/ci.yml`
  (owner-managed on GitHub) and `public/favicon.ico`
  (local-only). Sync record updated (12 entries).
- Next: the Phase 3 gate itself (F3.1–F3.12 done,
  F3.13 deferred by decision) — the owner's review.

## 44. Phase 3 — End-of-phase verification report (Section 4.2 + E.19) — 2 Dec 2026

**Phase and F-IDs:** Phase 3 — F3.1 Core catalog,
F3.2 Units & conversions, F3.3 Pricing control,
F3.4 Arabic search, F3.5 Supplier product codes,
F3.6 Duplicate detection & merge, F3.7
Import/export, F3.8 Barcode labels, F3.9 VAT
basics, F3.10 Scale barcodes, F3.11 Product
relations, F3.12 Cable-roll tracking foundation,
F3.13 Promotion rules (deferred to Phase 16 by
decision, ADR-013).

**Test IDs (Appendix E):** E3.1–E3.16, all mapped
in FEATURE_LEDGER.md. Section 4.3 regression
scenarios: only scenario 8 applies in part at
Phase 3 (scale-barcode rounding, fractional
quantity — covered by the F3.10/F3.12 tests);
scenarios 1–7 and 9–13 need sales, purchases,
cash, inventory or close (Phases 4–9, 12) and
are Not applicable yet.

**Test layers:** Pest feature/unit (474 tests),
Vitest (24), vue-tsc, PHPStan level 6, Pint,
ESLint, Prettier, Vite build, `migrate:fresh
--seed`, migrate-on-existing-data, live serve
smoke. No Playwright E2E run in this VM (CI
owns it on GitHub; the run on snapshot head
`0d0088c4` is not visible from this VM).

**Commands (this session, 2 Dec 2026, all exit 0):**
`./vendor/bin/pest` → **474 passed (2632
assertions)**; `./vendor/bin/pint --test` → **PASS
480 files**; `./vendor/bin/phpstan analyse` →
**[OK] No errors**; `npx eslint resources/js/` →
**11 warnings, 0 errors (all pre-existing)**;
`npx prettier --check resources/js/` → **clean**;
`npx vue-tsc --noEmit` → **clean**; `npx vitest
run` → **24 passed**; `npm run build` → **2.48s**;
`php artisan migrate:fresh --seed` (sqlite) →
**clean, 57 migrations ran**; `php artisan
migrate` on the seeded database → **"Nothing to
migrate"**.

**Results:** 474/474 Pest passed, 24/24 Vitest
passed, 0 failures, 0 skipped tests. Every
feature also passed its own deliberate-failure
proof (a weakened check failed its test, restoring
passed all).

**Reconciliation:** no reconciliation checks exist
yet at Phase 3 — there is no stock ledger, GL,
or sub-ledger until Phases 4–6. Nothing to
reconcile, nothing hidden: the first
reconciliation surface arrives with F4 (journals)
and F6 (stock).

**Security:** tenant scope on every endpoint
(`business_id` everywhere, `ResolveTenantContext`,
policies registered in AppServiceProvider);
role/permission gates verified per feature
(cashier 403s asserted in the F3.5/F3.6/F3.7/
F3.8/F3.9/F3.10/F3.11/F3.12 tests); branch scope
via the tenant context; no warehouse/account
scope exists yet (warehouses arrive at F6, cash
accounts at F2.9/F5). No cross-tenant leak found
(search isolation asserted, E3.8).

**Defects:** 0 open failures. Known issues (all
documented residuals, none blocking the phase):
- E3.8: search benchmark re-measurement on real
  MySQL 8.4 required on the VPS before the Alpha
  gate (sqlite p95s met budgets).
- E3.9: the merge stock-movement clause completes
  at F6 (no stock table until F6).
- E3.10: the 1,000-row large-import run is a VPS
  scale check.
- E3.11: the owner must scan one printed label
  with a phone camera before relying on labels.
- E3.12: the VAT rate must be created by the
  owner/accountant after verifying current
  official rules; the accountant reviewer is
  still TBD before Phase 4.
- E3.13: the scale must be tested against a real
  scale + real label before relying on it at
  the POS.
- E3.15: the UnitSnapshot mechanism is verified;
  the end-to-end clause (posted purchase/sale/
  return/transfer lines keeping their snapshot
  after a conversion change) completes at F6.
- E1.1 Docker half (Phase 1) and E1.7 (not run)
  remain open from earlier phases — unchanged
  by Phase 3, still owned by the laptop/VPS path.

**Self-review of the diff (Section 4.2 step 4):**
`grep -rnw TODO|FIXME|XXX|HACK` over
app/resources/js/tests/database → **no markers**
(the only `XXX` hits are an invalid-currency
test value); no float math on money (brick/math
+ DECIMAL(18,4)/(18,3) everywhere; the only
`float` hits are docblocks stating "never
floats"); authorization via policies on every
endpoint; audit entries asserted per feature;
transactions/locks where they matter
(DocumentNumberService row locks, per-row
import transactions); no idempotency surface
yet (no posting endpoints until Phase 4);
eager loads (`with()`) on list endpoints;
indexes on every migration's lookup columns.

**Evidence:** FEATURE_LEDGER.md F3.1–F3.13 rows
(status + evidence + E-IDs); plan docs
`docs/phase3/01–13-*.md` §2/§8/§9;
PROJECT_STATUS.md §§31–43; GitHub snapshot
`0d0088c4` (676 files, pushed 2 Dec 2026,
owner-approved).

**Decision: `Verified` — GATE APPROVED by the
owner (Hady Abdelmonem), 2 Dec 2026, 02:06 EET.**
His recorded confirmations:
1. Phase 3 approved (F3.1–F3.12 Done, F3.13
   explicitly deferred to Phase 16 per ADR-013).
   The residuals stay tracked in PROJECT_STATUS.md
   and FEATURE_LEDGER.md for their phases:
   E3.8 benchmark re-run on real MySQL 8.4
   before the Alpha Pilot gate; the E3.9
   stock-transfer half of merge in Phase 6;
   physical scan verification of printed
   barcodes/scale labels before commercial launch.
2. Snapshot push & CI verification approved: push
   the accumulated snapshot now so GitHub Actions
   CI runs the full 474-test suite against real
   MySQL 8.4, and record the CI result here.
3. Accountant reviewer (Q14) for Phase 4: build
   all Phase 4 features (F4.1–F4.8) now; the
   accountant reviewer assignment (TBD unless he
   provides a name before the Phase 4 gate) is an
   explicit blocker on passing the **Phase 4
   gate**, so the chart of accounts, system
   account mappings, and posting matrix are
   reviewed by an accountant before Phase 4 is
   signed off.

**Snapshot push after the gate (2 Dec 2026):**
local commits `ecef883` (verification report) +
`3bd450e` (gate record) pushed as snapshot
**`a2d5de9b`** on main — "DukkanOS: Phase 3 gate
approval + verification report (snapshot)", 676
files, head verified live. Sync record updated
(13 entries).

**CI result (GitHub Actions, head `a2d5de9b`):**
run #9 — https://github.com/HadyAbdelmonem/
dukkanos/actions/runs/46776137954 (checked
02:15 EET, 2 Dec 2026; the GitHub connector in
this VM exposes no workflow-run read tool, so
the run was read on the Actions page).
**Status: IN PROGRESS — and one job has already
FAILED: "Migrate fresh + seed (MySQL 8.4)"
(exit code 1, 51s).** The run therefore cannot
conclude as success. Green so far: Lint (Pint,
ESLint, Prettier), Static analysis (PHPStan),
Frontend tests (Vitest), Typecheck (vue-tsc),
Build (Vite), Security audit (Composer + npm),
E2E smoke (Playwright). "Backend tests (Pest on
MySQL 8.4)" was still running at the check.
The failure log is being pulled from the job
page to find the cause — the local full suite on
the same code is green on sqlite (474 Pest
passed), so the cause is MySQL-specific.

**Cause found (verbatim log, 02:19 EET):**
`2026_12_01_000034_create_product_prices_table`
failed with MySQL error **1059: identifier name
'product_prices_business_id_product_id_variant_
id_unit_id_price_list_id_min_quantity_unique'
is too long**. Laravel auto-generates the unique
index name from table + columns (90 chars here);
MySQL's identifier limit is 64, and sqlite does
not enforce it — which is why the local suite
passed. A second index had the same problem
(`product_relationships_…_unique`, 75 chars).
**Fix (local commit, not yet pushed):** both
migrations now give the unique index an explicit
short name (`product_prices_price_unique`,
`product_relationships_unique`), plus a new
regression test
`tests/Unit/Migrations/IndexNameLengthTest.php`
that scans every migration and fails if any
generated index name exceeds 64 chars (proved:
it fails with the old name, passes with the
fix). Full suite after the fix: Pest 484 passed.
**Note on the log reads:** the first browser
read (02:15) reported a different error
(`valid_from` / error 1072), and a later read
showed a `purchase_orders` failure against a
database named `testing` — neither matches the
pushed tree (`purchase_orders` never existed in
this repo's history; the workflow uses database
`dukkanos_test`). Both were stale/wrong page
reads; the 02:19 verbatim log is the
authoritative one and matches the repo exactly.
**Run #9 final status: FAILED** (the migrate
job failed; the backend-tests job was still
running at 11m25s when last checked — its
result is about the old snapshot and no longer
matters, since the fix requires a new run).

**Snapshot push of the fix + F4.1 (2 Dec 2026,
owner-approved):** local commit `9ac4db1`
pushed as snapshot **`14cc6a15`** on main —
"DukkanOS: F4.1 chart of accounts + MySQL
index-name fix (snapshot)", 698 files (22 new),
head verified live. The manifest was built from
a worktree at `9ac4db1` so the push contains
exactly the approved scope — F4.2 (local commit
`6d3ba13`) is NOT in this snapshot and joins the
next one. Sync record updated (14 entries).
**CI run #10 — SUCCESS (all 9 jobs green on
real MySQL 8.4).** Run:
https://github.com/HadyAbdelmonem/dukkanos/actions/runs/46779273303
(head `14cc6a15`, triggered 2 Dec 2026 02:29
EET, duration 2m05s). Lint 46s, PHPStan 30s,
Vitest 30s (24 tests), vue-tsc 25s, Vite build
15s, **Migrate fresh + seed (MySQL 8.4) 51s —
the job that failed in run #9 now passes**,
backend tests (Pest on MySQL 8.4) 2m00s,
security audit 10s, E2E smoke 1m00s. The
index-name fix is verified on real MySQL 8.4:
all 61 migrations run clean. 19 non-failing
warning annotations on the run page (mostly
Node.js 20 deprecation warnings, plus the
known ESLint warnings in
CatalogProductUnits.test.ts and
Pages/Catalog/Products/Show.vue) — no action
needed.

## 45. F4.1 — Chart of accounts — DONE 2 Dec 2026

**Scope:** the Egyptian-friendly default chart
template (38 accounts), account types,
parent/child tree, explicit normal balances,
system vs custom, active flag, plus the
`accounting.manage` permission. Plan:
`docs/phase4/01-f4.1-plan.md`.

**What was built:** `chart_of_accounts` (migration
000055; parent self-FK `restrictOnDelete`; code
unique per business) + `accounting.manage`
backfill (000056; Owner + Manager + Accountant).
`DefaultChartOfAccounts` (38 rows; FX gain/loss
as two accounts, 4400 revenue/credit and 5400
expense/debit; Landed Cost Clearing as an asset,
1550). `SeedDefaultChartOfAccountsAction`
(idempotent by code), `CreateChartAccountAction`
(parent must share the type), `UpdateChartAccount
Action` (code and type immutable; parent-cycle
refused), `SetChartAccountActiveAction` (a parent
with an active child cannot be deactivated; no
delete endpoint). Chart pages (Index/Create/Edit)
+ `accounting:seed-chart` command. The template
is seeded from the chart page, NOT automatically
at business creation (that would change the
Phase 2 business flow).

**Verified:** Pest **483 passed (2732 assertions,
9 new)**; Pint PASS 497; PHPStan OK level 6;
ESLint 11 warnings (0 errors, pre-existing);
Prettier clean; vue-tsc clean; Vitest 24 passed;
build 2.58s; `migrate:fresh --seed` clean (59
migrations); `migrate` on seeded data "Nothing
to migrate"; live serve smoke ok (port 8016).
Deliberate-failure proof: weakening the
parent-type guard failed its test; restoring
passed all 9. **E4.1 (seeding half) verified** —
the mapping half is F4.2.

**Findings:** the route group first used
`['web', 'auth', 'verified', 'tenant']` — the
established pattern is `['auth', 'two-factor',
'tenant']`. The F3.12 plan's "foreign business
redirect" note was corrected: the redirect was
the `two-factor` middleware, not the business
guard; a 2FA-satisfied foreign user gets a 404
from the tenant middleware (verified here).

**Residuals:** the accountant reviewer is still
TBD — an explicit blocker on the Phase 4 gate
(owner's decision, 2 Dec 2026). F4.2 next.

## 46. F4.2 — Account mapping — DONE 2 Dec 2026

**Scope:** per-business mapping of system roles
and cash-account types to GL accounts, editable
with validation (no hardcoded account IDs).
Plan: `docs/phase4/02-f4.2-plan.md`.

**What was built:** `account_mappings`
(migration 000057; unique business + role; the
GL account FK is `restrictOnDelete`).
`SystemAccountRole` — a fixed registry of 33
roles: 26 control accounts + 7 cash-account
types (F2.9), each with its allowed account
types and its default template code.
`SeedDefaultAccountMappingsAction` (idempotent
by role; roles whose template account does not
exist are skipped) — called by the chart seed
flow and by the mapping page's own seed button.
`SetAccountMappingAction` (the account must be
active, of a compatible type, and in the same
business; null removes the mapping).
`AccountMappingResolver::accountFor` — the seam
F4.4's PostingService and F4.8's matrix will
call. Per-row mapping UI (Index + RoleRow).
`accounting.manage` gates everything (no new
permission).

**Verified:** Pest **495 passed (2794 assertions,
11 new)**; Pint PASS 508; PHPStan OK level 6;
ESLint 11 warnings (0 errors, pre-existing);
Prettier clean; vue-tsc clean; Vitest 24 passed;
build 2.60s; `migrate:fresh --seed` clean (60
migrations); `migrate` on seeded data "Nothing
to migrate"; live serve smoke ok (port 8017).
Deliberate-failure proof: weakening the
incompatible-type check failed its test;
restoring passed all 11. **E4.1 (mapping half)
verified — E4.1 is now fully verified** (seeding
half at F4.1, mapping half here).

**Residuals:** `card_clearing` maps to the Bank
account (1120) — there is no separate clearing
account in the template; the accountant may
want one at the Phase 4 gate. F4.3 next.

## 47. F4.3 — Periods — DONE 2 Dec 2026

**Scope:** accounting periods (open/closed),
fiscal year setup. Plan:
`docs/phase4/03-f4.3-plan.md`.

**What was built:** `accounting_periods`
(migration 000058; fiscal_year, period_start,
period_end, status open/closed, unique
business + period_start).
`GenerateFiscalYearPeriodsAction` creates the
12 monthly periods of a fiscal year from the
business settings' `fiscal_year_start`
(default "01-01"); the label is the start year
when the year starts on 01-01, else
"YYYY-YYYY+1" (July start → "2026-2027").
Idempotent — but only for months under the
SAME fiscal-year label; a month under a
different label goes through the overlap check,
which refuses the whole generation (one
physical month cannot belong to two fiscal
years). `CloseAccountingPeriodAction` /
`ReopenAccountingPeriodAction` — both explicit
and audited; reopening never rewrites history.
`AccountingPeriodResolver::periodFor` /
`isOpen` — the seam F4.4's PostingService will
call; the period is decided by the LOCAL date
in the business timezone. Periods page with
generate form + close/reopen buttons.
`accounting.manage` gates everything (no new
permission). No manual create-period UI —
generation from the fiscal year setup IS the
setup.

**Verified:** Pest **504 passed (2850
assertions, 9 new)**; Pint PASS 518; PHPStan
OK level 6; ESLint 11 warnings (0 errors,
pre-existing); Prettier clean; vue-tsc clean;
Vitest 24 passed; build 2.16s;
`migrate:fresh --seed` clean (61 migrations);
`migrate` on seeded data "Nothing to migrate";
live serve smoke ok (port 8018).
Deliberate-failure proof: weakening the
overlap check failed its test; restoring
passed all 9. **E4.4 (period half) verified**
— the resolver decides by the local date
(midnight boundary in Africa/Cairo) and a
closed period reports not open. The posting
half is F4.4.

**Residuals:** none. F4.4 next.

## 48. F4.4 — Journal engine — DONE 2 Dec 2026

**Scope:** the journal engine — `journal_entries`
/ `journal_entry_lines` with source reference,
currency + exchange rate + base amounts, branch
dimension, party reference; `PostingService`
validating balanced debits/credits, period
open, accounts active/usable, idempotent per
source. Plan: `docs/phase4/04-f4.4-plan.md`.

**What was built:** `journal_entries`
(migration 000059; branch nullable, period FK,
source_type + source_id with a unique index,
document_number, currency, exchange_rate
DECIMAL(18,8), status posted/reversed,
reversed_by_id self-FK for F4.5, created_by,
payload_hash) and `journal_entry_lines`
(migration 000060; account, party id/type,
debit/credit + base_debit/base_credit
DECIMAL(18,4)). `PostingService::post` — one
side per line, base amounts = amount × rate
half-up to 4 decimals (brick/math, never
float), the rounded base sums must balance
exactly or the posting is refused (the engine
never silently adjusts a line), the period
comes from the F4.3 resolver (no period or a
closed period refuses), accounts must exist,
be in this business and be active, the branch
must be in this business, the party pair is
both-or-neither. Idempotency: the same source
with the same payload hash returns the
original entry; a changed payload conflicts;
the unique index guards racing workers (the
service catches the violation and re-reads).
Everything runs in one transaction, so a
rejection leaves no partial journal. No UI of
its own — F4.5 builds the manual-journal UI
on it, F4.7 the viewer, F4.8 the matrix.

**Verified:** Pest **514 passed (2883
assertions, 10 new)**; Pint PASS 524; PHPStan
OK level 6; ESLint 11 warnings (0 errors,
pre-existing); Prettier clean; vue-tsc clean;
Vitest 24 passed; build 2.47s;
`migrate:fresh --seed` clean (63 migrations);
`migrate` on seeded data "Nothing to migrate";
live serve smoke ok (port 8019). Deliberate-
failure proof: weakening the balance check
failed its test; restoring passed all 10.
**E4.2, E4.3 and E4.9 verified — E4.4 is now
fully verified** (period half at F4.3, posting
half here).

**Residuals:** true parallel-worker
idempotency is NOT testable on sqlite in this
VM — the unique index is the guard; verify on
the VPS/CI. F4.5 next.

## 49. F4.5 — Manual journals & reversal — DONE 2 Dec 2026

**Scope:** permissioned manual entry, linked
reversal entries, audit. Plan:
`docs/phase4/05-f4.5-plan.md`.

**What was built:** `CreateManualJournalAction`
(posts through F4.4's engine; document number
from the F1.5 sequence `JV-0001`…, and the
sequence number is also the engine's
`source_id`) and `ReverseJournalEntryAction`
(the reversal is a new balanced entry with
the sides swapped, posted into the CURRENT
period; the original is marked `reversed`
with `reversed_by_id` and its lines are never
edited; a second reversal is refused).
`DocumentNumberService::nextRaw()` (the raw
integer behind `next()`, same locking;
`next()` is refactored onto it).
`JournalEntryPolicy` on `accounting.manage`.
Manual-journal Create page (dynamic lines)
and journal Show page (lines, period, reverse
button while posted). No new migration. The
list/index is F4.7's viewer.

**Verified:** Pest **526 passed (2945
assertions, 12 new)**; Pint PASS 531; PHPStan
OK level 6; ESLint 11 warnings (0 errors,
pre-existing); Prettier clean; vue-tsc clean;
Vitest 24 passed; build 3.07s;
`migrate:fresh --seed` clean (63 migrations);
`migrate` on seeded data "Nothing to migrate";
live serve smoke ok (port 8020). Deliberate-
failure proof: weakening the reversal guard
failed its test; restoring passed all 12. The
first proof attempt was void (the engine's
source-unique index refused the second
reversal as a conflict even with the guard
weakened), so the test now asserts the refusal
comes from the guard itself (error key
`status`). **E4.5 verified** — the reversal
is balanced, linked, auditable, nets the
account balances to zero per account, and a
second reversal is blocked.

**Residuals:** no separately approved
correction flow exists — a reversed entry can
never be reversed again or corrected except
by a new manual journal. F4.6 next.

## 50. F4.6 — Opening balances wizard — DONE 2 Dec 2026

**Scope:** one balanced opening entry
(cash, bank, wallets, customers, suppliers,
stock, other). Plan:
`docs/phase4/06-f4.6-plan.md`.

**What was built:** `PostOpeningBalancesAction`
(posts one entry through F4.4's engine,
`source_type = 'opening_balances'`,
`source_id` = the business id, document
`OB-0001`…). Debit lines: cash, bank,
e-wallet, receivables, inventory. Credit
lines: payables. "Other" balances are
explicit lines on any account the user
picks. The balancing plug is Opening Balance
Equity (3300): the difference between the
debit and credit totals. A re-run with the
same balances returns the original entry;
different balances conflict; correction =
reverse (F4.5) + a new manual journal. The
wizard page shows each category with the
account it maps to (or that it is unmapped)
and a live review of the totals and the plug.
No new migration.

**Verified:** Pest **536 passed (2989
assertions, 10 new)**; Pint PASS 535; PHPStan
OK level 6; ESLint 11 warnings (0 errors,
pre-existing); Prettier clean; vue-tsc clean;
Vitest 24 passed; build 2.71s;
`migrate:fresh --seed` clean (63 migrations);
`migrate` on seeded data "Nothing to migrate";
live serve smoke ok (port 8021). Deliberate-
failure proof: weakening the empty-balances
guard failed its test; restoring passed all
10. **E4.6 verified.**

**Engine fix found by F4.6:** the payload
hash in `PostingService` no longer includes
the document number — a re-run allocated a
fresh OB number and the hash mismatch made
the engine conflict with itself (F4.4 plan
§0.5 amended). The action also reuses the
existing entry's document number on a re-run
instead of consuming a fresh one.

**Residuals:** customers/suppliers are totals
only (per-party detail arrives with F5);
stock is a total value (per-product opening
arrives with F6). F4.7 next.

## 51. F4.7 — Journal viewer — DONE 2 Dec 2026

**Scope:** filtered journal list + drill-down
to the source document. Plan:
`docs/phase4/07-f4.7-plan.md`.

**What was built:** `JournalEntriesController
::index` — paginated (15 per page), filtered
by period, source type, status, date range
(`created_at`) and document number (partial
match), with each row's debit/credit totals;
`JournalSourceLink::for()` — a reversal links
to its original entry, a reversed original
links to its reversal, an opening entry links
to the wizard, a manual journal has no
outside source, and any unknown source type
returns null so the page shows a safe status
instead of a broken link. The Show page
(F4.5) now renders the source link. No new
migration.

**Verified:** Pest **543 passed (3150
assertions, 7 new)**; Pint PASS 537; PHPStan
OK level 6; ESLint 11 warnings (0 errors,
pre-existing); Prettier clean; vue-tsc clean;
Vitest 24 passed; build 3.20s;
`migrate:fresh --seed` clean (63 migrations);
`migrate` on seeded data "Nothing to migrate";
live serve smoke ok (port 8022). Deliberate-
failure proof: emptying the source-type
filter failed its test; restoring passed all
7. **E4.8 verified** — from every journal
line, navigate to its source; from the
source, navigate to the journal; a missing
source shows a safe status.

**Residuals:** none. F4.8 next — the last
Phase 4 feature, and the one the accountant
must review at the gate.

## 52. F4.8 — Posting matrix — DONE 2 Dec 2026

**Scope:** the documented, configurable-
but-validated Dr/Cr rules for every
movement/payment type. Plan:
`docs/phase4/08-f4.8-plan.md`.

**What was built:** `PostingMatrix` — one row
per movement + method, each naming a debit
role and a credit role (never an account
ID); the method dimension uses the F2.9
cash-account-type roles (cashbox, bank
account, InstaPay, Vodafone Cash, wallet,
card clearing). `validate()` checks every
role exists, no row posts a role to itself,
every method role is asset-type (so a
transfer can never touch P&L), and every
movement the roadmap names exists.
`MatrixPostingService::post()` — the seam
F7 and F8.1 will call: it resolves the row,
resolves both roles through the F4.2
mappings, and posts the two lines through
F4.4's engine. The transfer is one template
row (Dr {destination} / Cr {source}). The
matrix page renders the full table with the
resolved accounts, for the accountant's
review.

**Verified:** Pest **551 passed (3491
assertions, 8 new)**; Pint PASS 541; PHPStan
OK level 6; ESLint 11 warnings (0 errors,
pre-existing); Prettier clean; vue-tsc clean;
Vitest 24 passed; build 2.94s;
`migrate:fresh --seed` clean (63 migrations);
`migrate` on seeded data "Nothing to migrate";
live serve smoke ok (port 8023). Deliberate-
failure proof: weakening the same-role check
failed its test; restoring passed all 8.
**E4.7 verified** — every matrix row posts
the Dr/Cr rule; a transfer is P&L neutral
(30 pairs checked); fees are separately
expensed.

**Phase 4 is now implementable-complete
(F4.1–F4.8). The Phase 4 gate is NOT met:**
the accountant reviewer is still TBD and
must review the chart of accounts, the
system account mappings, and this matrix
before the gate can pass (Phase 3 gate
decision, 2 Dec 2026).

## 53. Owner decision — finish Phase 4 + Phase 5 together, one joint push (2 Dec 2026)

Hady: finish Phase 4 and Phase 5 together,
then one full snapshot push of both phases —
with the explicit emphasis to check
everything and make sure it all works well
without any error before the push.

**This does NOT pass the Phase 4 gate.**
The accountant reviewer is still TBD and the
gate still cannot pass without that review.
What Hady authorized is: build Phase 5 now
(F5.1–F5.10, one F-ID at a time, with the
full verification battery per feature), then
a single snapshot push covering F4.2–F4.8
plus all of Phase 5, after a final full
verification of everything. The Phase 4 gate
decision stays open until the accountant is
named and reviews the COA, mappings, and
matrix.

## 54. F5.1 Customers — DONE (2 Dec 2026)

`customer_groups`, `customers`,
`customer_contacts`, `customer_addresses`
(migrations 000061–000064) + the
`parties.manage` backfill (000065, Owner +
Manager + Accountant). `EgyptianPhone`
normalizes `01…` / `0020…` to `+20…`
(incl. Arabic-Indic digits). The
`CreateCustomerAction` posts a non-zero
opening balance as a real receivable journal
(Dr 1210 / Cr 3300, `COB-` + code) in the
same transaction; the update action never
touches the code or the opening balance.
Customers Index (search by name/phone/code,
group + status filters) + Create / Edit /
Show pages; the show page links the opening
journal.

Verified: Pest 561 passed (3592 assertions,
10 new), Pint PASS 565, PHPStan OK L6,
ESLint 11 warnings (pre-existing baseline),
Prettier clean, vue-tsc clean, Vitest 24
passed, build 2.97s, `migrate:fresh --seed`
clean (68 migrations), serve smoke ok
(port 8024). Deliberate-failure proof:
weakening the phone validation failed its
test; restoring passed all 10. **E5.12 /
E5.18 (customer side) verified.** Residuals:
credit-limit / blocked-status enforcement
is F8.1's; the cashier's customer lookup
at the POS is F8.2's.

## 55. F5.2 Suppliers — DONE (2 Dec 2026)

`suppliers`, `supplier_contacts`,
`supplier_addresses` (migrations
000066–000068). The opening balance posts
a payable journal (Dr 3300 / Cr 2110,
`SOB-` + code) in the same transaction;
the update action never touches the code
or the opening balance. The two plain
supplier ids became real FKs (migrations
000069–000070): `supplier_product_codes
.supplier_id` and `products
.default_supplier_id` (both `nullOnDelete`);
`SupplierProductCode` gained `supplier()`,
`Product` gained `defaultSupplier()`.
`parties.manage` reused. Suppliers Index +
Create / Edit / Show pages; the show page
links the opening journal and lists the
linked supplier product codes.

Verified: Pest 573 passed (3700 assertions,
12 new), Pint PASS 583, PHPStan OK L6,
ESLint 11 warnings (pre-existing baseline),
Prettier clean, vue-tsc clean, Vitest 24
passed, build 3.37s, `migrate:fresh --seed`
clean (73 migrations), serve smoke ok
(port 8025). Deliberate-failure proof:
weakening the duplicate-phone check failed
its test; restoring passed all 10. **E5.12
/ E5.18 (supplier side) verified.**

The FK conversion broke 20 older catalog
tests that used placeholder supplier ids
(`5`, `9`) — all fixed by creating real
suppliers. Two product fixes came with it:
an unknown supplier id in an import row is
now an invalid row (not a 500 at apply),
and `SetSupplierProductCodeAction` plus the
supplier-code / product requests refuse an
unknown supplier with a clean validation
error.

## 56. F5.3 Walk-in customer — DONE (2 Dec 2026)

`EnsureWalkInCustomerAction` (idempotent,
code `WALK-IN`, name `عميل نقدي`, credit
limit 0, payment terms 0, no phone, no
opening balance) + the backfill migration
(000071) + the ensure call in
`CreateBusinessAction`. The walk-in customer
is immutable: the controller refuses
edit/update with 403 and
`UpdateCustomerAction` refuses it too; the
store never creates one by hand. The
customers index shows it with a walk-in
badge; the show page notes it is the system
customer.

Verified: Pest 579 passed (3739 assertions,
6 new), Pint PASS 586, PHPStan OK L6,
ESLint 11 warnings (pre-existing baseline),
Prettier clean, vue-tsc clean, Vitest 24
passed, build 2.83s, `migrate:fresh --seed`
clean (74 migrations), serve smoke ok
(port 8026). Deliberate-failure proof:
weakening the walk-in refusal failed its
test; restoring passed all 6. **E5.6
(walk-in side) verified.** Residual:
refusing a credit sale to the walk-in
customer is enforced in F8.1.

## 57. Owner decision — add Phase 6 to the joint finish + push (2 Dec 2026)

Hady: continue Phase 6 as well, together
with Phases 4 and 5. So the work is now:
finish Phases 4 + 5 + 6, then ONE joint
snapshot push of all three, after a final
full verification of everything.

This does NOT pass the Phase 4 gate (the
accountant reviewer is still TBD) or the
Phase 5 gate — it authorizes building
Phase 6 (F6.1–F6.12, one F-ID at a time,
full verification per feature) and pushing
F4.2–F4.8 + all of Phase 5 + all of Phase 6
together. The Phase 4 gate decision stays
open until the accountant is named and
reviews the COA, mappings, and matrix.

## 58. F5.4 Cash accounts master data — DONE (2 Dec 2026)

Migrations 000072–000074: the policy
columns (`reconciliation_policy` default
`none`, `overdraft_allowed` default false,
`allowed_methods` JSON), `cash_account_users`
(assigned users), and the
`cash_account.manage` backfill (Owner +
Manager + Accountant). Create/Update/
SetStatus Actions + the two Form Requests
+ the policy manage checks + controller
create/store/edit/update/status + routes +
Create/Edit Vue pages + Index (create link)
+ Show (policies, assigned users,
freeze/unfreeze/archive buttons). The
masked identifier refuses a full card
number; type/branch are immutable once an
opening balance exists; there is no delete
endpoint — an account is frozen or
archived. The first account is not
re-seeded.

Verified: Pest 590 passed (3791 assertions,
11 new), Pint PASS 595, PHPStan OK L6,
ESLint 11 warnings (pre-existing baseline),
Prettier clean, vue-tsc clean, Vitest 24
passed, build 2.80s, `migrate:fresh --seed`
clean (77 migrations), serve smoke ok
(port 8027). Deliberate-failure proof:
weakening the type-immutability check failed
its test; restoring passed all 11.
**E5.13 (stored) / E5.20 (F5.4 half)
verified.** Residuals: the movements half
of E5.20 is enforced in F5.7; the
`allowed_methods` entries are validated
against the method registry in F5.5.

## 59. F5.5 Payment methods setup & routing — DONE (2 Dec 2026)

New module `app/Modules/Payments/`:
`PaymentMethod` model + factory, the
seed/create/update/set-active Actions, the
policy (`payment_method.edit_settings`),
the two Form Requests, the controller, the
routes, the lang files, and the
Index/Create/Edit Vue pages. Migrations
000075–000077: `payment_methods`,
`payment_method_accounts` (allowed
destination accounts), and the defaults
backfill. The seed action seeds the 8
defaults (idempotent by code) and is called
from `CreateBusinessAction`; the
cash-account `allowed_methods` guard now
validates entries against the method codes
(the F5.4 test seeds the defaults first).

Verified: Pest 602 passed (3830 assertions,
12 new), Pint PASS 612, PHPStan OK L6,
ESLint 11 warnings (pre-existing baseline),
Prettier clean, vue-tsc clean, Vitest 24
passed, build 2.83s, `migrate:fresh --seed`
clean (80 migrations), serve smoke ok
(port 8028). Deliberate-failure proof:
weakening the default-outside-allowed check
failed its test; restoring passed all 12.
**E5.1 (method side) / E5.2 verified.**
Residual: F5.6 must record every payment's
verification status as staff-recorded for
manual-entry methods.

## 60. F5.6 Unified payments & multi-document allocation engine — DONE (2 Dec 2026)

`payments` / `payment_splits` /
`payment_allocations` (migrations
000078–000080) + the duplicate-reference
setting (000081). `RecordPaymentAction`
(splits, allocations, idempotency,
duplicate reference), `AllocateUnappliedCreditAction`,
`ReversePaymentAction`, `PaymentPostingService`
(one multi-line journal per payment via
the new `MatrixPostingService::postMultiLine`),
`AllocatableDocumentRegistry` (the
allocation seam — no resolver registered
in production yet; F7/F8 register the
real ones), `PaymentPolicy` (F2.9
per-account gates), the request, the
controller, the routes, the lang files,
and the Index/Create/Show Vue pages.
Unapplied credit is derived (total −
active allocations) and posts to
advances, never revenue; a credit refund
posts Dr sales_returns / Cr customer
advances with no cash leg.

Verified: Pest 623 passed (3904 assertions,
33 new), Pint PASS 634, PHPStan OK L6,
ESLint 11 warnings (pre-existing baseline),
Prettier clean, vue-tsc clean, Vitest 24
passed, build 2.93s, `migrate:fresh --seed`
clean (84 migrations), serve smoke ok
(port 8030). Deliberate-failure proof:
weakening the split-sum guard failed its
test (the first attempt was void — the
journal engine also refuses an unbalanced
journal — so the test now asserts the
refusal comes from the guard itself);
restoring passed all 33. **E5.1 (engine
half) / E5.3 / E5.4 / E5.7 / E5.9 / E5.10 /
E5.21 verified; E5.5 / E5.8 (engine half)
verified** through the registry seam with
the test resolver. Residuals: the movements
half of E5.1 is F5.7's; the real-document
half of E5.5/E5.8 is F7/F8's; a receipt
from a supplier is refused until F7.5;
refund methods are cash/bank/card_clearing
only (the matrix's rows); `requires_attachment`
is stored but not yet enforced; payment
approval thresholds are not wired here.

## 61. F5.7 Canonical append-only cash-account movement ledger — DONE (2 Dec 2026)

`cash_account_movements` (migration
000082). `RecordCashMovementAction`
(the writer seam every money producer
calls), `CashAccountMovement::balanceFor`,
the ledger page (with the running
balance per row), and the movements half
of E5.20. F5.6's payment actions now
write the movements per split in the
same transaction as the payment + journal.
A credit refund writes NO movement
(E5.7); a reversal writes the opposite
movements and marks the originals
reversed.

Verified: Pest 637 passed (3959 assertions,
14 new), Pint PASS 642, PHPStan OK L6,
ESLint 11 warnings (pre-existing baseline),
Prettier clean, vue-tsc clean, Vitest 24
passed, build 3.37s, `migrate:fresh --seed`
clean (85 migrations), serve smoke ok
(port 8032). Deliberate-failure proof:
weakening the overdraft check failed its
test; restoring passed all 14. **E5.1
(movement half) / E5.11 / E5.12 / E5.13 /
E5.20 (movements half) verified.**
Residuals: the true parallel-outflow case
is not testable on sqlite (the row lock
is the guard; verify on the VPS); the
per-branch PAY/JV number collision
(two branches could both issue PAY-0001)
needs a design decision and stays open.

## 62. F5.8 Internal transfers — DONE (2 Dec 2026)

`internal_transfers` (migration 000083)
+ the `cash_account.reverse_transfer`
permission (migration 000084, Accountant
only — like `reverse_payment`). Five
actions (create / approve / dispatch /
confirm receipt / reverse), the policy
(both accounts for create/approve/
dispatch/reverse, either for view), the
request, the controller, the routes, the
lang files, and the Index/Create/Show
Vue pages. New chart account 1440
"تحويلات قيد التنفيذ" + the `in_transit`
system role + the two matrix rows
(dispatch/receive) for the clearing leg;
the `fee` rows now cover all six methods;
the template is now 39 accounts and the
registry 34 roles. The fee is a separate
expense movement + journal and is NOT
reversed with the transfer.

Verified: Pest 650 passed (4093 assertions,
13 new), Pint PASS 657, PHPStan OK L6,
ESLint 11 warnings (pre-existing baseline),
Prettier clean, vue-tsc clean, Vitest 24
passed, build 3.49s, `migrate:fresh --seed`
clean (87 migrations), serve smoke ok
(port 8034). Deliberate-failure proof:
weakening the same-account check failed
its test; restoring passed all 13.
**E5.14 / E5.15 / E5.16 verified.**

## 63. F5.9 Statements, aging & reconciliation — DONE (2 Dec 2026)

`cash_reconciliations` (migration 000085)
+ `reconciliation_matches` (migration
000086). Three actions (create / approve /
match), the `reconcile` policy on the
account (F2.9 `cash_account.reconcile`),
the controllers, the routes, the lang
files, and the statement/aging/
reconciliation Vue pages. New chart
account 5410 "فروق مطابقة نقدية" + the
`cash_reconciliation` system role + the
two matrix rows (`reconciliation_shortage`
/ `_overage`); the template is now 40
accounts and the registry 35 roles.

The statement's running balance is always
"what is owed" (a charge adds, a payment
subtracts); the aging's opening-balance
outstanding is reduced by the party's
unapplied credit (the oldest debt first)
and the math still reconciles with the
statement. A stale reconciliation (a new
movement arrived after creation) is
refused at approval. Matching is manual,
one movement at a time, by reference —
there is no auto-match code path.

Verified: Pest 669 passed (4224 assertions,
19 new), Pint PASS 674, PHPStan OK L6,
ESLint 11 warnings (pre-existing baseline),
Prettier clean, vue-tsc clean, Vitest 24
passed, build 3.58s, `migrate:fresh --seed`
clean (89 migrations), serve smoke ok
(port 8036). Deliberate-failure proof:
weakening the staleness check failed its
test; restoring passed all 10.
**E5.12 (statement half) / E5.17 verified.**

Residuals: a server-side PDF (dompdf) for
the statement is still open (no PDF library
installed; the print-optimized page is the
export path today). Per-invoice aging
activates when F7/F8 register their
documents (the lister seam is in place).

## 64. F5.10 Bidirectional Linked Records / drill-down — DONE (2 Dec 2026)

`LinkedRecordsRegistry` + `LinkedRecordsService`
(`app/Shared/LinkedRecords/`) with one
resolver per record type: payment,
internal_transfer, cash_account_movement,
journal_entry, cash_account, customer,
supplier, cash_reconciliation. A reusable
`LinkedRecords.vue` panel, wired into the
seven show pages (Payment, InternalTransfer,
JournalEntry, CashReconciliation, Customer,
Supplier, CashAccount) plus a standalone
drill-down page
`/businesses/{business}/linked-records/{type}/{id}`.

Every resolver enforces its own record's
view policy first; every link is checked
through its target's policy. A restricted
link carries no URL and no amount — only
the explicit `restricted` status. A missing
record shows `missing`, never a crash.

Verified: Pest 677 passed (4260 assertions,
8 new), Pint PASS 688, PHPStan OK L6,
ESLint 11 warnings (pre-existing baseline),
Prettier clean, vue-tsc clean, Vitest 24
passed, build 3.68s, `migrate:fresh --seed`
clean (89 migrations — no new migration),
serve smoke ok (port 8037).
Deliberate-failure proof: weakening the
per-account viewLedger check failed the
restricted test; restoring passed all 8.
**E5.18 / E5.19 verified. Phase 5 is now
complete (F5.1–F5.10 all Done).**

Residuals: the invoice / stock / cheque /
attachment types register when F6/F7/F8
build them; the allocation documents link
to a `document` node with no page yet —
the URL arrives with F7/F8.

## 65. F6.1 Warehouses — DONE (2 Dec 2026)

`warehouses` (migration 000087): one row
per physical warehouse, owned by one
branch; types sellable / quarantine /
damaged / in_transit (consignment in
Phase 15); status active / archived.
`SeedFirstWarehouseAction` creates the
first warehouse from the wizard's
`first_warehouse_name` when the business
has none yet (the F6 half of E3.15).
Permissions `warehouse.view` +
`warehouse.manage` (backfill 000088;
Owner + Manager + Accountant hold both,
the Warehouse template holds view only).
`WarehousePolicy` checks per-warehouse
via PermissionService with the warehouse
id. Migration 000089 converted
`cable_rolls.warehouse_name` to a real
`warehouse_id` FK. A top-level `save`
key was added to `lang/{ar,en}/app.php` —
the older pages used `$t("app.save")`
but the value lived only under
`actions.save`.

Verified: Pest 687 passed (4317 assertions,
10 new), Pint PASS 705, PHPStan OK L6,
ESLint 11 warnings (pre-existing baseline),
Prettier clean, vue-tsc clean, Vitest 24
passed, build 3.52s, `migrate:fresh --seed`
clean (92 migrations), serve smoke ok
(port 8038). Deliberate-failure proof:
weakening the branch-immutability check
failed its test; restoring passed all 10.
**E6.1 verified.**

Residuals: archiving a warehouse that
holds stock is refused only once F6.2's
balances exist; the first warehouse is
seeded from the index visit, not from
business creation.

## 66. F6.2 Stock ledger & balances — DONE (2 Dec 2026)

`stock_movements` (migration 000090):
the append-only ledger — business,
warehouse, product, variant (nullable),
cable_roll (nullable), movement type,
source type/id/number, unit + unit
quantity + conversion-factor snapshot +
signed base quantity, unit cost,
reversal_id, created_by. No updated_at,
no delete endpoint.
`stock_balances` (migration 000091):
the projection — on_hand, reserved,
average_cost. Unique key (business,
warehouse, product, variant_key) where
`variant_key` is the variant id or 0
for the base product.
`RecordStockMovementAction` is the ONLY
writer: it validates the warehouse and
product in-business, the movement type
and the non-zero signed base quantity,
then writes the movement and updates
the balance row in the same transaction
under a row lock on the balance row.
An outflow that would take the balance
below zero is refused when the business
setting `negative_stock_allowed` is
false (the default).
`ReverseStockMovementAction`: a reversal
is a NEW movement with the opposite
signed quantity, the same source, and
`reversal_id` pointing at the original;
a second reversal is refused.
Permissions `stock.view` +
`stock.manage` (backfill 000092),
checked on WarehousePolicy as
`viewStock` (per-warehouse) and
`manageStock` (tenant scope).

Verified: Pest 697 passed (4367 assertions,
10 new), Pint PASS 719, PHPStan OK L6,
ESLint 11 warnings (pre-existing baseline),
Prettier clean, vue-tsc clean, Vitest 24
passed, build 3.49s, `migrate:fresh --seed`
clean (95 migrations), serve smoke ok
(port 8039). Deliberate-failure proof:
weakening the negative-stock check failed
its test; restoring passed all 10.
**E6.2 verified.**

Residuals: true parallel-outflow behaviour
is not testable on sqlite (the row lock
is the guard; verify on the VPS); the
costing of a negative balance is F6.7's.

## 67. F6.3 Opening stock — DONE (2 Dec 2026)

`PostOpeningStockAction`: one line per
key (warehouse/product/variant) becomes
an `opening` movement through
`RecordStockMovementAction` (source_type
`opening_stock`, source_id = the business
id, source_number `OST-0001`), and the
total inventory value posts as ONE
balanced journal through the Phase 4
engine: Dr inventory (1310) / Cr opening
balance equity (3300). The movements
and the journal post in ONE transaction
— a failure leaves neither.
A key with ANY prior movement refuses
(opening is a one-time act per key; a
correction is an adjustment in F6.4 or
a reversal in F6.2). Re-running the SAME
lines returns the original journal (the
F4.6 idempotency pattern); different
lines conflict. Each line carries its own
unit cost; the balance row's
`average_cost` is set to the line's unit
cost when the balance is created by the
opening (F6.7 owns later updates).
The wizard page shows per-line warehouse
+ product + quantity + unit cost and a
live total. Reuses `stock.manage` — no
new permission, no backfill.

Verified: Pest 706 passed (4395 assertions,
9 new), Pint PASS 723, PHPStan OK L6,
ESLint 11 warnings (pre-existing baseline),
Prettier clean, vue-tsc clean, Vitest 24
passed, build 4.09s, `migrate:fresh --seed`
clean (95 migrations — no new migration),
serve smoke ok (port 8040). Deliberate-
failure proof: weakening the per-key guard
failed its test; restoring passed all 9.
**E6.3 verified.**

Residuals: none.

## 68. F6.4 Adjustments — DONE (2 Dec 2026)

`stock_adjustments` (migration 000093):
the audit trail — business, warehouse,
product, variant, signed quantity, unit
cost snapshot, value, reason, status
(pending_approval/posted/rejected),
created_by, approved_by, stock_movement_id,
journal_entry_id, notes.
`PostStockAdjustmentAction`: ONE movement
through `RecordStockMovementAction`
(type `adjustment_in` for a gain,
`adjustment_out` for a loss, source_type
`stock_adjustment`, source_number `ADJ-0001`)
and ONE balanced journal through the
Phase 4 engine, in the same transaction.
The value is the signed quantity × the
balance row's average cost.
The journal: gain Dr inventory (1310) /
Cr inventory adjustment (5300); loss
follows `business_settings.shortage_policy`
— `business_loss` (the default): Dr 5300 /
Cr 1310; `employee_receivable`: Dr
employee receivables (1422) / Cr 1310.
The employee receivable is a TOTAL only
— which employee owes it is F9.7's.
Reason codes: damage, theft, found,
expired, count_variance, other.
Approval: the F2.9 `ApprovalRule` for
action `adjustment` decides (the F5.8
pattern) — an enabled rule with a
threshold ⇒ adjustments whose absolute
VALUE ≥ the threshold need approval; a
null threshold ⇒ approval always
required; no/disabled rule ⇒ none.
`maker_checker` on ⇒ the approver must
differ from the creator. A pending
adjustment posts NOTHING until approved.
Reuses `stock.manage` — no new permission,
no backfill.

Verified: Pest 715 passed (4439 assertions,
9 new), Pint PASS 733, PHPStan OK L6,
ESLint 11 warnings (pre-existing baseline),
Prettier clean, vue-tsc clean, Vitest 24
passed, build 2.35s, `migrate:fresh --seed`
clean (96 migrations), serve smoke ok
(port 8041). Deliberate-failure proof:
weakening the reason check failed its test;
restoring passed all 9.
**E6.3 verified.**

Residuals: which employee owes an
employee-receivable shortage is F9.7's.

## 69. F6.5 Transfers — DONE (2 Dec 2026)

`stock_transfers` (migration 000094):
business, from/to warehouse,
`quarantine_warehouse_id` (nullable),
transfer number, in_transit flag, status
(draft/pending_approval/approved/
dispatched/in_transit/completed/
cancelled/reversed), created_by,
approved_by, dispatched_by, received_by,
reversed_by_id self-FK, notes.
`stock_transfer_lines` (migration
000095): transfer, product, variant,
quantity (requested), received_quantity,
damaged_quantity, quarantined_quantity,
unit_cost snapshot.
Simple flow: dispatch posts the paired
movements atomically — `transfer_out`
on the source and `transfer_in` on the
destination, same quantity, source
`stock_transfer` — and completes.
In-transit flow: dispatch posts ONLY
the out movement; receive posts the in
legs (good → destination; damaged and
quarantined → the quarantine warehouse
when one is set, else the destination).
Never a transfer-in without a
transfer-out. A partial receipt is
allowed; the short quantity is recorded
on the line and stays unreceived —
genuinely lost in transit, surfaced by
F6.10. NO journal: both warehouses map
to the same inventory GL account (1310).
The `transfer_in` movement carries the
source balance's average cost; a fresh
destination balance takes it as its
`average_cost` (the F6.3 rule).
Approval: a NEW F2.9 action
`stock_transfer` (the threshold applies
to the transfer's absolute VALUE);
`maker_checker` on ⇒ the approver must
differ from the creator. Cancellation
only before dispatch. Reversal only
from completed: a reversal transfer
(from/to swapped) posts the opposite
movements for the RECEIVED quantities
only. Reuses `stock.manage` — no new
permission, no backfill.

Verified: Pest 726 passed (4490 assertions,
11 new), Pint PASS 748, PHPStan OK L6,
ESLint 11 warnings (pre-existing baseline),
Prettier clean, vue-tsc clean, Vitest 24
passed, build 3.62s, `migrate:fresh --seed`
clean (98 migrations), serve smoke ok
(port 8042). Deliberate-failure proof:
weakening the same-warehouse check failed
its test; restoring passed all 11.
**E6.4 verified.**

Residuals: the short quantity of a
partial receipt stays unreceived by
design (F6.10 surfaces the gap); the
weighted average cost after a transfer
into a non-fresh balance is F6.7's.

## 70. F6.6 Stock counts — DONE (2 Dec 2026)

`stock_counts` (migration 000096):
business, warehouse, `category_id`
nullable FK (the stored partial-count
scope), `count_number` unique per
business (`CNT-0001` from
DocumentNumberService type
`stock_count`), status
(draft/counting/reviewed/applied/
cancelled), created_by/reviewed_by/
applied_by, notes. `stock_count_lines`
(migration 000097): count FK cascade,
product, variant nullable,
`snapshot_quantity` DECIMAL(18,3),
`counted_quantity` nullable,
`variance` DECIMAL(18,3) default 0,
`applied` bool, `stock_movement_id`
nullable FK. Lifecycle draft →
counting (after snapshot) → reviewed →
applied. Snapshot is taken from the
BALANCE TABLE (rows with on_hand ≠ 0
for the warehouse, scoped by the stored
category when set), immutable
afterwards; extra products can be added
by hand with a zero snapshot (found on
shelf, no balance row). Count: only in
status counting; negative counted
quantity refused; a line counted twice
keeps the last value. Review: only from
counting; refuses while any line has a
null counted_quantity. Apply: only from
status reviewed; per line with non-zero
variance posts ONE `count_adjustment`
movement through
`RecordStockMovementAction` (source_type
`stock_count`, source_id = count id,
source_number = count_number, unit_cost
= the balance row's current
average_cost); line marked applied with
its movement id; a line already applied
throws — duplicate-apply/double-click
prevention is the status check + the
per-line applied flag. Journal: ONE per
count, NOT per line (the F4.4 engine's
unique index is on (business,
source_type, source_id) — a second
line's journal with the same source
would conflict): gains and losses are
summed separately; lines are Dr
inventory (gain total) + Cr inventory
adjustment (gain total) + Dr inventory
adjustment (loss total) + Cr inventory
(loss total), posted via
`PostingService::post` with source_type
`stock_count`, source_id = count id,
document = count_number. The shortage
policy does NOT apply to count
variances — a count variance is a
business gain/loss by definition
(Dr/Cr 1310/5300); F9.7's employee
charging is a separate explicit act.
Partial counts: lines not in the count
are never touched; category scope is a
creation-time convenience, stored as
`category_id` on the count. Reuses
`stock.manage` — no new permission, no
backfill. E6.5 verified.

Verified: Pest 736 passed (4535
assertions, 10 new), Pint PASS 762,
PHPStan OK L6, ESLint 11 warnings
(pre-existing baseline), Prettier
clean, vue-tsc clean, Vitest 24
passed, build 3.60s, `migrate:fresh
--seed` clean (100 migrations), serve
smoke ok (port 8043, welcome 200).
Deliberate-failure proof: weakening
the apply guard failed its test;
restoring passed all 10. **E6.5
verified.**

Residuals: none.

## 71. F6.7 Costing service — DONE (2 Dec 2026)

`CostingService`
(`app/Modules/Inventory/Services/`):
the moving weighted average, wired
into `RecordStockMovementAction` in
the same transaction — every producer
gets correct costing with no caller
changed. Direction comes from the
sign of the base quantity: a positive
quantity is a receipt (new cost
enters the average), a negative
quantity is an issue (at the current
average, which the service writes
onto the movement). Receipt rule:
`new_avg = (on_hand × avg + qty ×
cost) / (on_hand + qty)`, brick/math
half-up 4dp; into a negative balance
the new average is simply the receipt
cost. A linked return re-enters at
the original sale-line cost and a
no-invoice return at the current
average — both fall out of the same
receipt rule because the movement's
`unit_cost` carries the caller's
semantics. A posted movement's cost
is never rewritten. Negative stock
(E6.8): the portion issued beyond the
on-hand is flagged
`is_provisional_cost` on the movement
and tracked on the balance row
(`provisional_quantity` /
`provisional_cost`, migrations
000099–000100; several provisional
issues at different averages blend
by quantity). A later receipt
corrects them: `correctable ×
(actual − provisional)` posts a
balanced journal (Dr/Cr COGS 5100 ↔
inventory 1310, direction by the
sign) with source_type
`cost_correction`, document `CC-0001`,
and a `stock_cost_corrections`
record (migration 000098) linked to
the receipt movement and the journal;
a zero amount posts nothing. The
F6.5 residual is closed: a transfer
into a non-fresh balance now mixes
the averages. Explicit cost
adjustment (`SetStockCostAction` +
`stock_cost_adjustments`, migration
000101): value delta = on_hand ×
(new − old); gain Dr 1310 / Cr 5300,
loss the opposite, document `CA-0001`,
audited; zero delta or zero on-hand
updates the cost with no journal.
`InventoryValuationService::valuation`
returns per-key rows (on_hand ×
average_cost) + total — the F6.10/
F6.11 seam. Reuses `stock.manage` —
no new permission, no backfill. E6.6
and E6.8 verified.

Verified: Pest 748 passed (4592
assertions, 12 new), Pint PASS 776,
PHPStan OK L6, ESLint 11 warnings
(pre-existing baseline), Prettier
clean, vue-tsc clean, Vitest 24
passed, build 3.23s, `migrate:fresh
--seed` clean (104 migrations),
serve smoke ok (port 8044, welcome
200). Deliberate-failure proof:
weakening the weighted-average
formula failed its test; restoring
passed all 12. **E6.6 and E6.8
verified.**

Residuals: none.

## 72. F6.8 Stock reservations — DONE (2 Dec 2026)

`stock_reservations` (migration
000102): business, warehouse,
product, variant nullable,
`reservation_number` unique per
business (`RSV-0001` from
DocumentNumberService type
`stock_reservation`), `source_type`
(`manual` for now; Phase 8 registers
`sales_order`/`deposit`),
`source_id`/`source_number`,
quantity, `released_quantity`,
`consumed_quantity`, status
(active/released/consumed/expired/
cancelled), `expires_at` nullable,
created_by, notes. The outstanding
hold is quantity − released −
consumed. `stock_balances.reserved`
(F6.2's column, never written until
now) holds the sum of the outstanding
holds for the key; available =
on_hand − reserved. A reservation
posts NO stock movement and NO
journal — it is a hold on the
projection only. Create: lazy expiry
for the key, then the available check
under the balance row lock (two
parallel checkouts for the last units
cannot both pass); refused beyond
available EVEN when negative stock is
allowed (that setting governs sales
issues, not reservations). Release
(partial or full; terminal = no-op)
and consume (the sale already issued
the goods; over-consume refuses)
free the hold; expiry (lazy + the
`stock:expire-reservations` sweep)
and cancel free the remainder
exactly once. `StockAvailabilityService`
(onHandFor/reservedFor/availableFor)
is the F8.1/F8.2 checkout seam.
Reuses `stock.manage` — no new
permission, no backfill. E6.9
verified.

Verified: Pest 759 passed (4642
assertions, 11 new), Pint PASS 790,
PHPStan OK L6, ESLint 11 warnings
(pre-existing baseline), Prettier
clean, vue-tsc clean, Vitest 24
passed, build 5.42s, `migrate:fresh
--seed` clean (105 migrations),
serve smoke ok (port 8045, welcome
200). Deliberate-failure proof:
weakening the available check failed
its test; restoring passed all 11.
**E6.9 verified.**

Residuals: the F8.1 sale must call
ConsumeStockReservationAction with
the issued quantity; scheduling the
expiry sweep is F16's.

## 73. F6.9 Concurrency protection — DONE (2 Dec 2026)

The ADR-006 machinery, built at
last: `app/Shared/Concurrency/
LockOrder.php` (the central registry
— the per-family orders, the retry
bound MAX_ATTEMPTS = 3 decided at
the Phase 0 gate, the canonical
ascending sort for balance keys),
`DeadlockRetry.php` (whole-
transaction retry on a recognised
deadlock/serialization failure, up
to 3 attempts, then rethrow; any
other exception is never retried),
and `StockBalanceLocker.php`
(`lockKeys` — dedupes, sorts, locks-
or-creates each balance row in ONE
ascending pass). The five multi-key
stock actions call the locker FIRST
inside their transaction and wrap
the whole transaction in the retry:
opening, transfer dispatch/receive/
reverse, count apply. `ReservedStock::
lockBalance` now survives the
concurrent-create race (a duplicate-
key error re-locks the row that now
exists). Sequence-before-balance
fixed in three flows (the RSV and CA
numbers are allocated before the
balance lock; the correction journal
now derives its document from the
receipt movement, `CC-{movement_id}`,
so no sequence lock is taken on the
receipt path — amends the F6.7 plan
§0.5). Payment splits (record and
reverse) now write their cash
movements in ONE ascending account
pass. ADR-006 amended (retry bound
decided, registry location, approval
status corrected to Approved). No
new migration. E6.10 verified
sequentially.

Verified: Pest 769 passed (4660
assertions, 10 new), Pint PASS 794,
PHPStan OK L6, ESLint 11 warnings
(pre-existing baseline), Prettier
clean, vue-tsc clean, Vitest 24
passed, build 4.66s, `migrate:fresh
--seed` clean (105 migrations),
serve smoke ok (port 8046, welcome
200). Deliberate-failure proof:
reversing the balance-key sort failed
its test; restoring passed all 10.
**E6.10 verified** (sequentially).

Residuals: true parallel tests are
not possible on sqlite (the row lock
is the guard; the parallel proof
waits for MySQL 8.4 on the VPS/CI).

## 74. F6.10 Reconciliation tool — DONE (2 Dec 2026)

`StockReconciliationService::reconcile`
— the report: ledger vs balance per
key (the union of both sources),
reserved vs the reservation sums,
valuation (F6.7) vs the inventory GL
balance, plus the informational
sections (in-transit gap, short
quantities, provisional leftovers).
`RebuildStockBalancesAction` rebuilds
the balance table from the ledger
(on_hand = ledger sum, reserved =
reservation sum), touches NO movement
and NO journal, leaves average_cost
untouched, creates a missing row with
a zero average cost, and audits
`stock.balances_rebuilt` with the
before/after per key as the rebuild
evidence. The correction path for a
wrong LEDGER is the existing
adjustment (F6.4) / count (F6.6) —
the page links to the adjustment
create page. The report page and the
rebuild button are gated on
`manageStock`. No new migration. E6.11
verified.

Verified: Pest 779 passed (4706
assertions, 10 new), Pint PASS 798,
PHPStan OK L6, ESLint 11 warnings
(pre-existing baseline), Prettier
clean, vue-tsc clean, Vitest 24
passed, build 4.79s, `migrate:fresh
--seed` clean (105 migrations),
serve smoke ok (port 8047, welcome
200). Deliberate-failure proof:
zeroing the ledger sum failed the
clean-business test; restoring passed
all 10. **E6.11 verified.**

Residuals: none.

## 75. F6.11 Reports & Item Card drill-down — DONE (2 Dec 2026)

`ItemCardService::card` — the item
card (كارت الصنف): the product's
movements in posting order with the
movement id, source document number,
date/time, warehouse, type, qty
in/out, the RUNNING balance, unit
cost, valuation, recorder and the
source/journal links. The running
balance is accumulated over the FULL
history and the filters apply
afterwards; the valuation per row is
replayed with the F6.7 engine's math;
the running balance is per KEY
(warehouse + variant). The journal
link matches the movement's own
(source_type, source_id), falling
back to the cost-correction journal;
transfers post no journal. The source
link: transfer → transfer show, count
→ count show, adjustment → adjustments
index, opening → the journal show.
`StockReportService` — on hand
(available = on_hand − reserved),
low/out of stock (available <= 0 out;
available <= the product's
`minimum_stock` low), valuation (the
F6.7 service), count variances
(applied counts with non-zero variance
lines only). Transfer status is the
existing F6.5 transfers index —
linked, not duplicated. CSV export
for the card and the on-hand report,
gated on the same `viewStock` check
as the pages. No new migration. E6.12
verified.

Verified: Pest 791 passed (4771
assertions, 12 new), Pint PASS 805,
PHPStan OK L6, ESLint 11 warnings
(pre-existing baseline), Prettier
clean, vue-tsc clean, Vitest 24
passed, build 5.98s, `migrate:fresh
--seed` clean (105 migrations),
serve smoke ok (port 8048, welcome
200). Deliberate-failure proof:
reporting the movement quantity
instead of the running balance failed
the card test; restoring passed all
12. **E6.12 verified.**

Residuals: none.

## 76. F6.12 Cable roll / partial-cut inventory — DONE (2 Dec 2026)

`CutCableRollAction` — locks the
roll row first, validates the length
(> 0 and <= remaining), posts a
`cable_cut` stock movement through
the F6.2 writer, records a `cut`
event, deducts the length, and updates
the status (available → opened on the
first cut; → depleted at exactly 0).
`RollSelectionService::selectForCut`
— FIFO: the oldest available/opened
roll in the warehouse whose remaining
covers the cut; null when none does
(the POS seam). `TransferCableRollAction`
— a simple F6.5 stock transfer for
the roll's remaining length, then the
roll's warehouse updates and a
`transfer` event; the roll keeps its
id, code and remaining length.
`DamageCableRollAction` (damage +
scrap) and `ReturnCableRollAction` —
both through the F6.4 adjustment so
the loss/gain posts its journal; a
return can never push the roll above
its original length, and a depleted
roll that receives a return goes back
to `opened`. Two reason values added
to the registry (`scrap`, `return`);
four event types added to
`CableRollEvent`. The F3.12 roll show
page was extended in place with the
five forms, gated on `stock.manage`.
No new migration. E6.13 verified.

Verified: Pest 801 passed (4813
assertions, 10 new), Pint PASS 814,
PHPStan OK L6, ESLint 11 warnings
(pre-existing baseline), Prettier
clean, vue-tsc clean, Vitest 24
passed, build 5.67s, `migrate:fresh
--seed` clean (105 migrations),
serve smoke ok (port 8049, welcome
200). Deliberate-failure proof:
weakening the cut guard failed the
refusal test; restoring passed all
10. **E6.13 verified.**

Residuals: when the business has an
enabled approval rule for
`adjustment` or `stock_transfer`, the
roll action refuses rather than moving
the roll without its movement; true
parallel-cut proof waits for MySQL 8.4
on the VPS/CI.

## Phase 6 — COMPLETE (2 Dec 2026)

All twelve Phase 6 features are
Done locally: F6.1 Warehouses, F6.2
Stock ledger & balances, F6.3 Opening
stock, F6.4 Adjustments, F6.5
Transfers, F6.6 Stock counts, F6.7
Costing service, F6.8 Stock
reservations, F6.9 Concurrency
protection, F6.10 Reconciliation
tool, F6.11 Reports & Item Card, F6.12
Cable roll / partial-cut inventory.
Phase 6 joins the joint snapshot push
with Phases 4 + 5 after a final full
verification and Hady's approval.

## 77. E3.9 stock clause — COMPLETED (2 Dec 2026, with the joint push)

Hady's gate check: does `MergeProductAction`
(F3.6) transfer stock/balances? It did NOT —
F3.6 had no stock table, and the plan §0.7
deferred the clause to F6. Wired in cleanly
before the push: `TransferProductStockAction`
— per warehouse key, a `transfer_out`
movement off the duplicate and a
`transfer_in` onto the survivor (source
`product_merge`, source_id = the
duplicate's id, source_number = the
duplicate's SKU), in the same transaction
as the merge. Both products share the
inventory GL account, so no journal is
posted (the F6.5 transfer precedent);
the F6.7 costing service blends the
averages. Active reservations move with
the stock (their outstanding hold moves
to the survivor's balance) and live
cable rolls are re-pointed at the
survivor; variant-level stock refuses
the merge with a clear error. All balance
keys are locked in ascending order first
(the F6.9 pattern). Tests:
`tests/Feature/Catalog/ProductMergeStockTest.php`
(5): the stock moves and blends, the
reservations move, the live rolls move,
variant stock refuses, no-stock merges
post nothing. **E3.9 is now FULLY
verified.**

Deliberate-failure proof: skipping the
transfer-in movement failed the
survivor-balance test; restoring passed
all 10 merge tests.

## Phase 5 & Phase 6 Gates — APPROVED (2 Dec 2026)

Hady approved both gates in writing
(2 Dec 2026 ~09:24 EET), with the E3.9
check above as the one condition —
satisfied by §77. Phase 4's gate
REMAINS OPEN: the accountant reviewer
(Q14) is still TBD and must sign off on
the chart of accounts and the posting
matrix before it can pass.

## 78. Joint snapshot push — Phases 4 + 5 + 6 (2 Dec 2026)

Hady approved the push (2 Dec 2026 ~09:24 EET)
with the gate decisions: Phase 4's gate
REMAINS OPEN (accountant reviewer Q14
still TBD); Phase 5 & Phase 6 gates
APPROVED (the E3.9 check satisfied by
§77). Pre-push verification: Pest 806
passed (4838 assertions), Pint PASS 816,
PHPStan OK L6, ESLint 11 warnings
(baseline), Prettier clean, vue-tsc
clean, Vitest 24 passed, build 3.29s,
`migrate:fresh --seed` clean (105
migrations), serve smoke welcome 200.

Live head verified BEFORE the push:
`14cc6a15` (the recorded sync base);
spot check: remote PROJECT_STATUS.md at
that head was byte-identical to the local
`9ac4db1` version, and the new
`CutCableRollAction.php` was absent
remotely — no divergence, no concurrent
writer. The full-tree snapshot (1102
paths, 5.16 MiB) was REJECTED by the
MCP transport (HTTP 413: request body
too large), so the push went as the
455 changed/new paths since `9ac4db1`
(2.23 MiB, 0 deletions) — the unchanged
paths were already on GitHub at their
recorded SHAs, so the end state is the
full local tree. Excluded as always:
`.github/workflows/ci.yml` (owner-managed)
and `public/favicon.ico` (local-only).

Pushed as **`646c719a`** on main
(455 paths, local commit `1a8292e`),
head verified live. Sync record entry
#15 appended.

CI run #11 — FAILED (run https://github.com/HadyAbdelmonem/dukkanos/actions/runs/46835114320, head `646c719a`, checked via the browser 2 Dec 2026 ~09:59 EET): 7 of 9 jobs green (PHPStan 35s, Vitest 24 passed, vue-tsc 20s, Vite build 19s, security audit 13s, E2E smoke 58s; Backend tests + Lint were still in progress at the check). **"Migrate fresh + seed (MySQL 8.4)" FAILED in 48s**: migration 000078 `create_payments_table` — MySQL error 1830, "Column 'created_by' cannot be NOT NULL: needed in a foreign key" (`created_by` was declared NOT NULL with a `nullOnDelete()` foreign key; sqlite does not enforce it, so the local suite passed). The same missing `->nullable()` was latent in four more migrations (000082, 000083, 000085, 000086) — the migrate job stops at the first failure, so they never ran. Fix (local commit, see below): `->nullable()` added to all five columns + a regression test `tests/Unit/Migrations/ForeignKeyNullabilityTest.php` that scans every migration and fails on any SET NULL foreign key whose column is not nullable (proved: failed with the 5 violations before the fix, passes after; the first version of the test also flagged a false positive on `member_roles.cash_account_id` — a file holding two Schema blocks — fixed by attributing each statement to its nearest preceding Schema block). Lesson, second time: sqlite passing does not prove MySQL migrations — the index-name test guards the 64-char rule, this test guards SET NULL nullability.

## 79. CI run #11 fix — SET NULL foreign keys (2 Dec 2026)

Five migrations declared a NOT NULL column
with a `nullOnDelete()` foreign key
(MySQL error 1830, sqlite silent):
000078 `payments.created_by`, 000082
`cash_account_movements.created_by`,
000083 `internal_transfers.created_by`,
000085 `cash_reconciliations.counted_by`,
000086 `reconciliation_matches.matched_by`.
All five gained `->nullable()` (the
intent of SET NULL is right — the row
survives a deleted user with a null
actor — the column declaration was
wrong). The two `->foreign()` SET NULL
cases found by the scan are safe
(`document_sequences.branch_id` and
`member_roles.cash_account_id` are both
nullable in their create migrations).
Edited in place per the 9ac4db1
precedent: none of the five ever applied
on MySQL (run #11 failed at the first),
and they run only on disposable local
sqlite databases.

Verified: Pest 807 passed (4840
assertions, 1 new), Pint PASS 817,
PHPStan OK L6, ESLint 11 warnings
(baseline), Prettier clean, vue-tsc
clean, Vitest 24 passed, build 3.25s,
`migrate:fresh --seed` clean (105
migrations), serve smoke ok (port 8051,
welcome 200). Follow-up snapshot push: local commit
`50bc11b` pushed as **`1d153a84`** on
main (8 paths, sync record #16).

CI run #12 — SUCCESS, all 9 jobs green
on real MySQL 8.4 (run https://github.com/HadyAbdelmonem/dukkanos/actions/runs/46837892528, head `1d153a84`, triggered 2 Dec 2026 10:03 EET, duration 5m03s, checked via the browser ~10:11 EET): Backend tests (Pest on MySQL 8.4) 4m41s, Lint 53s, PHPStan 34s, Vitest 30s (24 tests), vue-tsc 25s, Vite build 25s, **Migrate fresh + seed (MySQL 8.4) 50s — passes now**, security audit 12s, E2E smoke 1m01s. 19 non-failing warning annotations (mostly Node.js 20 deprecation warnings + known ESLint warnings) — no action needed. The Phases 4 + 5 + 6 joint push is now fully verified on real MySQL 8.4.

## 80. F7.1 — Purchase invoices DONE (2 Dec 2026)

Draft → posted. Posting creates exactly
one `purchase_receipts` row, one
`purchase_receipt` movement per line
(unit_cost = landed cost per BASE unit)
and one balanced journal (Dr inventory
goods + freight, Dr VAT input / Cr
payables) in one transaction under the
F6.9 deadlock retry (ADR-006 purchase
order: supplier row, then stock balances
ascending). The calculator is the one
place the money is computed; the draft
stores computed values and posting
recomputes from the stored lines.
Freight by value / by quantity and the
invoice discount allocate pro-rata with
the largest-line remainder (sum exact).
Tax per line through the F3.9 seam
(inclusive extracts, exclusive adds).
Idempotency (E7.9): same key + hash
returns the original posted invoice,
a different payload refuses 409.
Attachments via the F2.7 service
(`attachable_type` = `PurchaseInvoice`).
Permissions `purchase.view` +
`purchase.manage` (Manager + Accountant;
backfill 000106). `purchase_order_id` is
a plain integer until F7.2 (no
`purchase_orders` table yet).

Verified: Pest 821 passed (4959
assertions, 14 new), Pint PASS 841,
PHPStan OK L6, ESLint 11 warnings
(baseline), Prettier clean, vue-tsc
clean, Vitest 24 passed, build 3.33s,
`migrate:fresh --seed` clean (109
migrations), serve smoke ok (port 8052,
welcome 200). Deliberate-failure proof:
dropping the largest-line remainder
failed the freight test (9.9999 ≠ 10.0);
restoring passed all 14. **E7.1 / E7.4 /
E7.5 / E7.9 (retry half) verified.**

## 81. F7.2 — Purchase orders DONE (2 Dec 2026)

Draft → approved → partially_received →
received → closed (cancelled is terminal
from draft / approved). Creation lands in
`approved` or `pending_approval` under
the new F2.9 `purchase_order` rule (the
F6.5 pattern; the actions list is now
six). The received status is DERIVED from
the posted invoices linked to the order
(`PurchaseOrderStatusService`) — the F7.1
post action refreshes the linked order
after posting. Conversion creates a DRAFT
invoice through the F7.1 create action
with only the remaining quantities, in
the order's unit at the order's cost
(precision-aware, floored; a remainder
smaller than one unit step falls back to
the base unit at the cost per base unit).
`purchase_invoices.purchase_order_id`
became a real FK (000109). Permissions
reuse `purchase.view` / `purchase.manage`
— no new keys.

Verified: Pest 833 passed (5051
assertions, 12 new), Pint PASS 860,
PHPStan OK L6, ESLint 11 warnings
(baseline), Prettier clean, vue-tsc
clean, Vitest 24 passed, build 3.53s,
`migrate:fresh --seed` clean (112
migrations), serve smoke ok (port 8053,
welcome 200). Deliberate-failure proof:
weakening `isConvertible()` failed the
draft-refusal test; restoring passed it.
**E7.2 lifecycle half verified (the
payment half is F7.4's).**

## 82. F7.3 — Receiving DONE (2 Dec 2026)

A receipt is its own document: created
from an order (draft → posted), it posts
one `purchase_receipt` movement per line
(the weighted-average update, F6.7). The
cost per base unit comes from the order
line, never the client. An order line now
has two tracks — remaining-to-receive
(ordered − received) and remaining-to-
invoice (ordered − invoiced) — and the
status follows the received track. The
auto-receipt created by an invoice posting
gained lines, so the received derivation
counts it; an invoice posting moves only
the UNRECEIVED portion of each line (the
received-but-not-yet-invoiced quantity —
an earlier invoice's auto-receipt must not
be subtracted again; that bug was caught
by the F7.2 partial-receiving test in the
full suite and fixed). A receipt never
posts a journal — the GL inventory moves
when the invoice posts. The receipt show
page prints F3.8 barcode labels from its
lines. Permissions reuse `purchase.view`
/ `purchase.manage`.

Verified: Pest 842 passed (5126
assertions, 9 new), Pint PASS 872,
PHPStan OK L6, ESLint 11 warnings
(baseline), Prettier clean, vue-tsc
clean, Vitest 24 passed, build 3.86s,
`migrate:fresh --seed` clean (114
migrations), serve smoke ok (port 8054,
welcome 200). Deliberate-failure proof:
weakening the draft guard failed the
re-post test; restoring passed it.
**E7.3 verified.**

## 83. F7.4 — Supplier payments DONE (2 Dec 2026)

No new payment action: the F5.6 engine
records supplier payments, and F7.4
registers the `purchase_invoice`
allocatable document (resolver + lister)
it allocates against — POSTED invoices
only (a draft has no payable). The
payment form lists the supplier's
outstanding purchase invoices with an
amount per invoice; the invoice show
page opens it pre-filled ("pay supplier").
Full / partial / credit payments, supplier
advances (no allocations → Dr supplier
advances), splits across methods, and
overpayments as explicit unapplied
credit all run through the existing
engine + the F4.8 matrix. The supplier
statement and aging now list purchase
invoices (via the lister). No migration.

Verified: Pest 853 passed (5170
assertions, 11 new), Pint PASS 874,
PHPStan OK L6, ESLint 11 warnings
(baseline), Prettier clean, vue-tsc
clean, Vitest 24 passed, build 3.92s,
`migrate:fresh --seed` clean (114
migrations), serve smoke ok (port 8055,
welcome 200). Deliberate-failure proof:
weakening the resolver to drafts only
failed the full-payment test; restoring
passed it. **E7.2 fully verified now
(lifecycle half F7.2 + payment half
here).**

## 84. F7.5 — Purchase returns DONE (2 Dec 2026)

A purchase return is its own document
(draft → posted), linked to a posted
invoice by default; a no-invoice return
needs the business setting
`return_policy = allow_unlinked` plus a
reason. The lines take the original
invoice line's cost (the goods leave at
the cost they entered at) and reverse
the tax pro-rata; a no-invoice return
takes the current average cost. The
returnable quantity is the received
quantity minus earlier posted returns,
capped per key AND per invoice line.
The disposition decides where the
goods go: restock / damaged out of the
warehouse, quarantine into the
quarantine warehouse (a `transfer_in`
movement) — and all three reduce the
payable. Posting writes one negative
`purchase_return` movement per line and
one balanced journal (Dr payables / Cr
inventory / Cr VAT input, the tax leg
only when positive). The F7.4 resolver
and the invoice show page now net the
payable off returns. No cash refund —
that is the F7.7 RMA Credited flow.

Verified: Pest 864 passed (5207
assertions, 11 new), Pint PASS 889,
PHPStan OK L6, ESLint 11 warnings
(baseline), Prettier clean, vue-tsc
clean, Vitest 24 passed, build 3.69s,
`migrate:fresh --seed` clean (116
migrations — 2 new), serve smoke ok
(port 8056, welcome 200).
Deliberate-failure proof: weakening
the returnable cap failed the
beyond-received test; restoring passed
it. **E7.6 verified.**

## 85. F7.6 — Last purchase price & supplier price intelligence DONE (2 Dec 2026)

Every price point is a POSTED invoice
line's `cost_snapshot` (landed cost per
base unit). The invoice form shows per
line: the last price from this supplier
(with date), the last from any supplier,
the lowest in the last 12 months, and
the average cost — with a warning when
the change reaches the business
threshold (a setting, default 5%).
The product page has a "Supplier
prices" tab: the per-supplier history
table, a sparkline (inline SVG, no
library), verified quotes beside the
invoice prices, and the substitute /
compatible suggestions (F3.11). After
an invoice is posted, the show page
prompts on the flagged lines with the
selling price that keeps the target
margin, and updating it goes through
the price action (so the price history
records it). A comparison report
(product/category filter) shows the
lowest verified quote beside the
lowest invoice price, with a CSV
export. A price in another currency is
listed, never compared.

Verified: Pest 871 passed (5259
assertions, 7 new), Pint PASS 898,
PHPStan OK L6, ESLint 12 warnings
(11 baseline + one new snake_case-prop
warning of the same pre-existing kind),
Prettier clean, vue-tsc clean, Vitest
24 passed, build 3.69s,
`migrate:fresh --seed` clean (118
migrations — 2 new), serve smoke ok
(port 8057, welcome 200).
Deliberate-failure proof: removing the
posted-only filter failed the
draft-exclusion test; restoring passed
it. **E7.7 verified.**

## 86. F7.7 — Supplier RMA DONE (2 Dec 2026)

A defective / warranty return to a
supplier is its own document
(`RMA-`): draft → logged → sent →
(replaced | credited | repaired |
rejected) → closed. Logging moves the
defective goods to the quarantine
warehouse (no journal — the value only
changes location). Replaced stocks the
replacement in at the original cost
(a like-for-like exchange, no journal)
and the defective goods leave
quarantine. Credited writes a real
supplier credit note (`CRN-`) + the
journal (Dr payables / Cr inventory),
and the payable falls in the F7.4
resolver. Repaired returns the goods to
sellable. Rejected takes a disposition:
write-off or return-to-customer (the
journal Dr `inventory_adjustment` / Cr
inventory) or sell-as-is (back to
sellable). The warranty check refuses
logging past `warranty_until` unless
explicitly marked out-of-warranty with
a reason. Each line links to a POSTED
purchase invoice line (the cost is that
line's `cost_snapshot`, the cap is the
F7.5 returnable rule — a draft RMA
reserves nothing, a logged RMA claims
the goods). The index lists the open
RMAs with their age in days and a
per-supplier summary. The Phase 10
open-RMA alert is not here.

Verified: Pest 879 passed (5309
assertions, 8 new), Pint PASS 919,
PHPStan OK L6, ESLint 12 warnings
(baseline, unchanged), Prettier clean,
vue-tsc clean, Vitest 24 passed, build
4.05s, `migrate:fresh --seed` clean
(121 migrations — 3 new), serve smoke
ok (port 8058, welcome 200).
Deliberate-failure proof: removing the
returnable cap failed the
beyond-received test; restoring passed
it. **E7.8 verified.**

## 87. F7.8 — Suggested purchase list DONE (2 Dec 2026)

The suggested purchase list is
computed live — never stored, so it
can never go stale. For each active
product, the on-hand is the sum of the
sellable warehouses only (quarantine /
damaged / in-transit goods cannot be
sold). Two reasons to suggest: below
minimum stock (the quantity is the
reorder quantity when set, else the
shortfall) and fast-moving (the daily
velocity is the `sale_issue` base
quantity of the last 30 days / 30; the
item is suggested when the projected
run-out is ≤ 7 days, with a month's
cover). When both apply, the larger
quantity wins and both reasons are
shown. The page groups the suggestions
by default supplier; one click per
group creates the order through the
F7.2 create action (creation lands in
`approved` or `pending_approval` —
the F7.2 rule), with the last purchase
cost from any supplier (F7.6) or
0.0000 when no purchase exists yet.
Products without a default supplier
are listed under "no supplier" with a
supplier select. The staff may adjust
the quantities before clicking.

One shared fix rode along: the
movement writer now stamps
`created_at` (the ledger's date
column — the model disables
timestamps, so the writer must set
it) and `created_at` joined the
`StockMovement` Fillable list. The
F7.8 velocity window reads that
column.

Verified: Pest 885 passed (5337
assertions, 6 new), Pint PASS 922,
PHPStan OK L6, ESLint 12 warnings
(baseline, unchanged), Prettier clean,
vue-tsc clean, Vitest 24 passed, build
3.28s, `migrate:fresh --seed` clean
(121 migrations — none new), serve
smoke ok (port 8059, welcome 200).
Deliberate-failure proof: weakening
the below-minimum check to `<=`
failed the at-minimum test; restoring
passed it.

## 88. F7.9 — Journals DONE (2 Dec 2026) — Phase 7 COMPLETE

F7.9 is the verification feature: every
purchasing journal already posts
through the F4.4 PostingService, and
F7.9 proves the whole set is correct
and complete. The Phase 7 gate is
proven by two tests: the payables
sub-ledger (every posted invoice's
total − allocated − returned −
credited) equals the Payables GL
balance through invoices (one with
freight), a partial payment, a return
and an RMA credit — 360 → 260 → 210 →
182.5000 on both sides at every step;
and the quarantine warehouse balance
equals the open RMA lines' base
quantities (3.000 = 3.000). A cash
purchase is an invoice plus an
immediate full payment — the payables
GL is 0 and the cash account is down
by the invoice total. A post refused
inside its transaction leaves no
receipt, no movements, no journal, and
the invoice still draft. A duplicate
post with a different key is refused
and the one journal stands.

Verified: Pest 890 passed (5358
assertions, 5 new), Pint PASS 923,
PHPStan OK L6, ESLint 12 warnings
(baseline, unchanged), Prettier clean,
vue-tsc clean, Vitest 24 passed, build
3.69s, `migrate:fresh --seed` clean
(121 migrations — none new), serve
smoke ok (port 8060, welcome 200).
Deliberate-failure proof: zeroing the
credit journal's payables leg failed
the sub-ledger == GL test; restoring
passed it. **E7.9 fully verified**
(retry half at F7.1, rollback half
here). **Phase 7 gate conditions met:
payables sub-ledger == Payables GL;
quarantine stock reconciles.**

Phase 7 is now complete (F7.1–F7.9
all Done). All E7 cases verified:
E7.1, E7.2, E7.3, E7.4, E7.5, E7.6,
E7.7, E7.8, E7.9.

## 89. Phase 7 gate decisions + Phase 8 instructions (Hady, 2 Dec 2026 ~12:59 EET)

1. **Phase 7 gate: APPROVED once the Phase 7 CI run passes green on real MySQL 8.4.** The gate conditions are already proven locally (PROJECT_STATUS §88): payables sub-ledger == Payables GL; quarantine stock reconciles. The CI run is the real-MySQL 8.4 confirmation.
2. **F7.8 Appendix E gap — CONFIRMED closed.** F7.8 has no dedicated Appendix E case (the E7 list runs E7.1–E7.7, E7.8 RMA, E7.9 — no suggested-purchase case). The Phase 0 gate decision (1 Dec 2026) approved closing the 4 gaps (F7.8, F11.5, F11.6, F12.14) via dedicated tests at implementation time. F7.8's dedicated test is `tests/Feature/Purchasing/SuggestedPurchaseTest.php` (6 tests: below-minimum with the reorder quantity, at-minimum not suggested, fast-moving run-out under/over 7 days, quarantine excluded from on-hand, one draft order per supplier with the last purchase cost, cashier forbidden + unsuggested item refused) — all passing as part of Pest 885. The FEATURE_LEDGER F7.8 acceptance cell now records it.
3. **Proceed to Phase 8 (Sales, POS, orders & deposits, returns)** immediately after the Phase 7 push/CI verification, strictly one F-ID at a time starting with **F8.1** (Pricing/tax engine — server-authoritative).
4. Phase 0 scope rules stay active for Phase 8: integrate cable-roll cutting (F6.12) cleanly into sales/POS lines (F8.2 / F8.3); build basic warranty cards/claims (F8.15) as active pilot scope; include a simple printed delivery/dispatch slip (Q22), while keeping full delivery/dispatch management (F8.14) and advanced promotion execution (F8.13) deferred to Phase 16 per ADR-013.

## 90. CI run #13 FAILED on real MySQL 8.4 — 5 MySQL-only test failures, fixed (2 Dec 2026 ~13:06 EET)

Run #13 (head 111567bb, https://github.com/HadyAbdelmonem/dukkanos/actions/runs/46867023927, 5m32s): 8 of 9 jobs green — Lint, PHPStan, Vitest, vue-tsc, Vite build, migrate fresh + seed, security audit, E2E smoke. Only **Backend tests (Pest)** failed: 5 failed, 885 passed (5340 assertions). All 5 failures are MySQL-vs-SQLite differences — the code was correct on SQLite and the tests passed locally (890/890). **The Phase 7 gate is NOT passed until a re-run goes green.**

1. **Journal-sum type (3 tests).** `->sum('debit')` on a DECIMAL(18,4) column returns the string `'100.0000'` on MySQL but the int `100` on SQLite, so strict `->toBe(100)` failed in PurchaseReturnsTest:143 and SupplierRmaTest:172 (`100`) and :216 (`75`). Fixed by comparing `BigDecimal::of(sum)->toScale(4)` as a string (the F7.6 rule) in both files.
2. **Quarantine warehouse FK 1452 (1 test).** PurchaseReturnsTest:279 created the quarantine warehouse with the factory default `branch_id => 1`. MySQL's AUTO_INCREMENT survives rolled-back test transactions, so by the time this test runs the branch created in the test has an id > 1 and branch 1 (from an earlier, rolled-back test) no longer exists; SQLite reuses id 1 after rollback, so it passed locally. Fixed by passing `'branch_id' => $warehouse->branch_id` explicitly (the StockTransfersTest idiom). SupplierRmaTest already passed its branch explicitly, which is why its quarantine tests passed.
3. **ORDER BY `name` on products (1 test, a real production bug).** `PurchaseReturnsController` (create + edit) ordered the product list by `name`, but products have no `name` column (`name_ar`/`name_en` only). SQLite silently treats double-quoted `ORDER BY "name"` as a constant string, so the page worked locally; MySQL errors 1054 Unknown column 'name' and the return form returned 500. Fixed to `orderBy('name_ar')` in both methods. Audit: every other `orderBy('name')` in `app/` is on Supplier/Warehouse/Brand/PriceList, all of which have a `name` column.

Fix commit `4daf7ac` (3 files). Verified locally after the fix: Pest 890 passed (5358 assertions), Pint PASS 923, PHPStan OK, migrate:fresh --seed clean. Fix snapshot pushed; CI re-run pending.
