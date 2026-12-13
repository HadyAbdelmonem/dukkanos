# PROJECT_STATUS.md — DukkanOS

> Living status document. Source of truth for requirements is
> `DukkanOS_ROADMAP_v3.4.2.md`; this file records the **actual repository state
> and evidence**. It never overrides the roadmap.

| Field               | Value                                                                                                             |
| ------------------- | ----------------------------------------------------------------------------------------------------------------- |
| Project             | DukkanOS — accounting + POS + inventory for Egyptian shops (pilot: electrical supplies)                           |
| Date of this update | 13 Dec 2026 (platform branch; historical Phase 0 text below)                                                                                                        |
| Current phase       | **Platform Roadmap Phases 17–21 implemented on `dukkanos-platform`; rendered gates + owner approval pending** |
| Application code    | **Built Laravel + Vue application; see appended phase reports below.**                                                 |
| Next phase          | Rendered Appendix B gates, real mail transport, platform-owner seeding on live, then owner merge decision |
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

## 91. CI run #14 GREEN on real MySQL 8.4 — Phase 7 gate PASSED (2 Dec 2026 ~13:21 EET)

Run #14 (head 82b8207a, the run-#13 fix commit, https://github.com/HadyAbdelmonem/dukkanos/actions/runs/46869368837, 3m59s): **all 9 jobs Success** — Backend tests (Pest on MySQL 8.4) 890 passed (5358 assertions, 0 failed, 3m55s), Lint 1m07s, PHPStan 32s, Vitest 22s (13 files / 24 tests), vue-tsc 25s, Vite build 14s, migrate fresh + seed (MySQL 8.4) 59s, security audit 13s, E2E smoke 1m18s. Non-failing annotations only: Node.js 20 deprecation notices and Lint prop-casing warnings (CatalogProductUnits.test.ts, Products/Show.vue).

**Phase 7 gate: PASSED.** Hady's 2 Dec 2026 gate condition is met — the Phase 7 CI run passed green on real MySQL 8.4, and the F7.8 Appendix E gap is closed via its dedicated test (PROJECT_STATUS §89). Phase 7 (F7.1–F7.9) is Done-verified and pushed (111567bb + fix 82b8207a). Proceeding to Phase 8 starting with F8.1.

## 92. F8.1 Pricing/tax engine DONE (2 Dec 2026)

The server-authoritative pricing engine: `App\Modules\Sales\Services\SalesPricingService::compute()` + POST `/businesses/{business}/sales/pricing/preview` (writes nothing; gated on the new `sales.view` permission — owner, manager, cashier, accountant). Price-list resolution customer → group → default (first active list); per-unit prices with quantity breaks (best `min_quantity` at or below the line quantity); line discount as a percent; invoice discount as a percent of the discounted gross or an amount (never both — `prohibits`); tax per line via the F3.9 seam with a per-line inclusive override (invoice default is `BusinessSettings.tax_inclusive`); pro-rata allocation by discounted gross with the largest-line remainder (the F7.1 `allocate()` algorithm); per-line rounding 2dp HalfUp; invoice total = sum of rounded line totals exactly and net + tax == total, so the F8.12 journal built from the output balances.

Two migrations: 000119 adds `default_price_list_id` to `customer_groups` (the group step of the resolution chain did not exist — the column is spec-required); 000120 backfills `sales.view`. A client-supplied price, discount, tax amount, or total is ignored — the Form Request never validates those fields and the service never reads them. A line with no price row, a business with no active list, a discount larger than the subtotal, a product/customer from another business, a quantity with more decimals than the unit allows, or an unassigned unit all refuse with 422.

**E8.1 / E8.2 verified** by `tests/Feature/Sales/SalesPricingTest.php` (11 tests): forged price/discount/tax/total ignored; resolution chain incl. archived-list fall-through; quantity breaks at 9 vs 10; line + invoice discounts; the odd-cent matrix (3 lines, mixed inclusive/exclusive, standard + exempt, 7.00 invoice discount allocating 1.2651 / 0.9273 / 4.8076 — the +0.0001 remainder on the largest line — nets 28.73 / 21.06 / 95.78, taxes 4.02 / 0 / 13.41, total 163.00, Σ lines == total, net + tax == total); inclusive VAT extraction (10 × 114 → net 1000, tax 140); refusals; cashier allowed, warehouse user 403. Deliberate-failure proof: dropping the largest-line remainder makes the odd-cent test fail; restoring it passes all 11.

Verified 2 Dec 2026: Pest **901 passed** (5453 assertions, 11 new), Pint PASS 933, PHPStan OK L6, ESLint 12 warnings (baseline), Prettier clean, vue-tsc clean, Vitest 24, build 3.83s, migrate:fresh --seed clean, serve smoke 200. Local SQLite only — real MySQL 8.4 verification waits for the CI run after the next approved snapshot push.

## 93. Decision: build Phases 8, 9, 10 sequentially, one joint push; Alpha Pilot gate stays OPEN (Hady, 2 Dec 2026 ~13:37 EET)

1. **Build order: Phase 8 → Phase 9 → Phase 10, strictly one F-ID at a time.** F8.1 is Done (PROJECT_STATUS §92); continuing with F8.2 now.
2. **One joint GitHub push** once all three phases are complete and verified locally. If the snapshot hits the transport limit (as in Phases 4–6), split cleanly into two batches — Phase 8+9 first, then Phase 10 — so GitHub Actions CI verifies everything on real MySQL 8.4.
3. **Alpha Pilot gate: explicitly OPEN and blocked from live shop rollout** until the pre-pilot items complete: the accountant reviewer is named (Q14 — also blocks the Phase 4 gate) plus the Phase 12 pull-forwards (minimum printing subset F12.2, hourly encrypted backups F12.11, security essentials F12.9). Building Phase 10 before the pilot is accepted with the trade-off recorded when the decision was made: real-shop pilot feedback cannot shape Phase 10's reports/dashboard, and the pilot gate itself still runs before any live rollout.

## 94. F8.2 POS screen & checkout DONE (2 Dec 2026)

The sales invoice document + the POS screen. Migrations 000121–000124: `sales_invoices` (INV- numbering per branch via DocumentNumberService, status draft/posted, discount_amount, is_tax_inclusive, subtotal/tax/total DECIMAL(18,4), idempotency_key + request_hash, cash_tendered/change_due) and `sales_invoice_lines` (unit + conversion snapshot, base_quantity, unit_price, discount %, allocated discount, tax, line_total, cost_snapshot, cable_roll link); 000123 backfills the new `sales.manage` permission (owner/manager/cashier — accountant does NOT get it).

Checkout is one action in one transaction (`CheckoutSaleAction`): post the invoice, then record the payment with the same idempotency key; any failure rolls back everything. `PostSalesInvoiceAction` (DeadlockRetry, lock order customer row → StockBalanceLocker ascending → journal) recomputes the totals from the stored lines through the F8.1 engine, refuses an unmapped account role, snapshots cost per BASE unit (0.0000 when never stocked), writes one negative `sale_issue` movement per line (the F6.7 CostingService re-stamps the movement's unit_cost with the same average, so they agree), and posts the balanced journal Dr receivables / Cr sales + VAT output, Dr COGS / Cr inventory (zero legs skipped). A posted invoice with the same key + hash replays; a different key refuses. A split without a destination account refuses (E8.4); a split never defaults to the cashbox. Change due is display-only: cash tendered minus the cashbox splits, never a payment or customer credit. The walk-in customer (F5.3) is the POS default and is cash-only — a partial payment on it refuses (full credit control is F8.6). A cable line leaves stock through the CUT itself (the cut writes the negative `cable_cut` movement at the roll's cost per meter, and the line snapshots the roll's cost, not the blended average); writing a `sale_issue` as well would count the same length twice. The resolver refuses a roll in a different warehouse than the invoice's. `sales_invoice` is registered in the F5.6 allocatable registry (POSTED only) and the F5.10 linked-records registry.

**Two latent bugs found and fixed while testing F8.2.** (1) `UnitConversionService::assertPrecision` counted the decimals of the raw string, so a stored quantity `'2.000'` (DECIMAL(18,3) always renders as x.000) was refused for a precision-0 unit — posting any piece-quantity invoice failed. It now counts the decimals of the value (trailing zeros stripped); `1.5` pieces is still refused, and the F3.2/F8.1 precision tests still pass. (2) The POS index and the invoice show page selected a `name` column on `cash_accounts` — which has only `name_ar`/`name_en`. SQLite silently returned the literal string `'name'` (the double-quoted-identifier fallback, same class as the Phase 7 `ORDER BY name` bug); real MySQL 8.4 would 1054. Both controllers now select `name_ar`/`name_en` and the Vue pages read `name_ar`. Also fixed in passing: `SalesInvoiceLinkedRecords` read `CashAccountMovement::$amount` (the column is `signed_amount`); `SalesInvoicePolicy::post` required draft status, which made an idempotent replay return 403 (the F7.1 purchase policy does not require it — the action decides).

**E8.3 / E8.4 / E8.5 verified** by `tests/Feature/Sales/SalesPosTest.php` (17 tests, 119 assertions): lookup by barcode (on_hand 100.000) / Arabic text / unknown → empty; scale barcode parse (1.250) + invalid prefix 422; draft create (2×10 → net 20.0000, tax 2.8000, total 22.8000, INV- number) + held carts visible on the POS page; customer change re-prices (Wholesale 8.00 → total 18.2400); fractional meter 2.500 → base 2.500, total 34.2000; split without account 422 + stays draft; split checkout (cash 10.0000 → cashbox, instapay 12.8000 → instapay account; outstanding 0; on-hand 98.000; journal balanced, COGS debit 12.0000; show page shows the method + account name per split); partial → allocated 10.0000, outstanding 12.8000; credit (no splits) → outstanding 22.8000, zero payments; change due (tendered 100 → change_due 77.2000, cashbox movement exactly 22.8000); walk-in partial 422 + stays draft; oversell (draft A takes all 100 → draft B checkout 422, stays draft, no journal); duplicate post (same key replays with ONE journal, different key 422); mid-post rollback (2 splits on customer_credit → 422; invoice draft, on-hand still 100.000, zero movements/journals/payments); cable cut (roll 100m → sell 15.000m, amount 205.2000 → remaining 85.000, on-hand 85.000, movement carries cable_roll_id + unit_cost 5.0000); tenant isolation (other business owner → 404); cashier can create + checkout, warehouse-template user → 403 on store. Deliberate-failure proof: disabling the walk-in guard fails the walk-in test; restoring it passes all 17.

Verified 2 Dec 2026: Pest **918 passed** (5578 assertions, 17 new), Pint PASS 956, PHPStan OK L6, ESLint clean on the Sales folder, Prettier clean, vue-tsc clean, Vitest 24, build 3.63s, migrate:fresh --seed clean, serve smoke 200. Local SQLite only — real MySQL 8.4 verification waits for the CI run after the next approved snapshot push (Phases 8+9+10 joint push, PROJECT_STATUS §93).

## 95. F8.3 Sales invoices (standalone workflow) DONE (2 Dec 2026)

The standalone invoice workflow on top of the F8.2 document and actions — same actions, second entry path. Migrations 000125–000126: `salesperson_id` (nullable FK to users, short explicit index name) and the numbering unique index rescoped to `(business_id, branch_id, document_number)` (see the numbering fix below). The salesperson is the commercial owner of the sale (may differ from `created_by`); it is settable on drafts only, validated as an active member of the business (F2.4 — a foreign user or a suspended member is refused with `sales.salesperson_foreign`), and audited on create/update. The list has server-side, tenant-scoped filters (document-number search, salesperson, branch, date range, outstanding via a `payment_allocations` subquery — total less active allocations — plus the existing customer/status filters) with the salesperson, notes (truncated), outstanding and date columns; a filter value from another business returns nothing. The standalone form (`SalesInvoiceForm.vue`, mirroring the F7.1 purchase form) serves non-POS create and draft edit: customer/warehouse/branch/salesperson selects, notes, per-line product/variant/unit/quantity/discount with a cable-roll select (cuttable rolls for the product in the chosen warehouse, via the new read endpoint `GET /businesses/{business}/sales/cable-rolls`), and the F8.1 pricing preview (display only — the form never computes totals). Non-JSON store/update now redirect to the invoice show page (the POS saves via fetch/JSON, so its flow is unchanged). The show page displays the salesperson and notes, with an edit link on drafts only. No cancel button, no reversal flow — that is F8.10. No new permission (`sales.manage` / `sales.view` from F8.2).

**The numbering proof failed, and the fix is in the schema.** `DocumentNumberService` allocates per (business, branch, type), so branch A and branch B both start at `INV-0001` — but migration 000121 made `(business_id, document_number)` unique, so the second branch's first invoice could never insert (the F8.3 test proved it: `UNIQUE constraint failed`). Migration 000126 scopes the unique index to `(business_id, branch_id, document_number)`; no code looks up a sales invoice by document number alone (only LIKE searches), so nothing else changes. The same latent conflict exists on `payments` (a payment on a second branch collides on `(business_id, document_number)`) and on `purchase_invoices` — both recorded as residuals below; F8.3 does not touch them.

**A second latent bug, same class as the F8.2 cash-account one:** `product_variants` has no `name_ar` column (only `name`), but the sales controllers selected `lines.variant:id,name_ar` and the lookup selected `variants:id,product_id,name_ar`. SQLite silently returned the literal string `'name_ar'`; real MySQL 8.4 would 1054 the moment a line has a variant. The sales controllers (show, edit, POS index, lookup) and both Vue pages now read the real `name`. The same wrong select still exists in the purchasing controllers (`PurchaseInvoicesController`, `PurchaseOrdersController`, `PurchaseReceiptsController`, `PurchaseReturnsController`) — recorded as a residual; they only fire when a purchase line has a variant.

**E8.5 / E8.16 verified** by `tests/Feature/Sales/SalesInvoicesTest.php` (16 tests, 256 assertions): standalone create via the form route (non-JSON → 302 to the show page, salesperson + notes persisted, total 22.8000; show page carries both); draft edit of notes/salesperson/lines re-priced by the engine (1×10 → 11.4000) while a POS-style update without the field keeps the salesperson; split checkout through the standalone draft (cash 10.0000 → cashbox, instapay 12.8000 → instapay; outstanding 0; on-hand 98.000); partial → outstanding 12.8000 exact; credit → outstanding 22.8000, zero payments; change due (tendered 100 → 77.2000, cashbox movement exactly 22.8000); numbering (same branch INV-0001 → INV-0002; another branch restarts at INV-0001); idempotent replay (same key → one journal; different key → 422); posted edit refused at HTTP (403, policy) and at the action layer (422 `sales.not_draft`, direct call) with lines/notes/total untouched, and the edit form refuses posted invoices; DELETE → 405 (no delete route); closed current period → post refused with `period`, stays draft, no journal; foreign/suspended salesperson refused (422), valid member accepted; list filters (q, salesperson, branch, status, outstanding, date range; foreign filter values → empty); variant line renders its real name on the show page; cable-rolls endpoint (cuttable only, warehouse-scoped, empty without a product); cashier can use the form, warehouse-template user → 403. Deliberate-failure proof: removing the draft-only guard fails the posted-edit test (1 failed); restoring it passes all 16. **Follow-up (2 Dec 2026, owner decision):** the list's outstanding filter now returns POSTED invoices with a remaining balance only — drafts are excluded even when their full total is unpaid, so unconfirmed carts never clutter real unpaid customer balances. The list label is now «معتمدة بمبلغ متبقٍ» / «Posted with balance». Test updated: `?outstanding=yes` returns the posted partial only (1 row, 12.8000), not the draft.
Note for the record: checkout is draft-only by design — it posts + pays atomically, so a separately-posted invoice is paid via the Payments module (F5.6), not via checkout with a new key (`post_conflict`).

Verified 2 Dec 2026: Pest **934 passed** (5834 assertions, 16 new), Pint PASS 959, PHPStan OK L6, ESLint 12 warnings (baseline, 0 errors, none in Sales), Prettier clean, vue-tsc clean, Vitest 24, build 2.90s (2624 modules; two transient `laravel:fonts` fetch failures on the flaky VM network, green on retry), migrate:fresh --seed clean (000125 + 000126 ran), serve smoke 200 (Arabic RTL welcome page). Local SQLite only — real MySQL 8.4 verification waits for the CI run after the joint Phases 8+9+10 snapshot push (PROJECT_STATUS §93). Residuals: (1) the per-branch numbering collision still exists on `payments` and `purchase_invoices` (business-wide unique on `document_number` vs per-branch allocation) — fix with a regression test when per-branch payments/purchases are exercised; (2) the `variant:id,name_ar` select still exists in the purchasing controllers — same fix, same trigger (a line with a variant); (3) the outstanding filter counts drafts as outstanding in full (total less allocations), which is the arithmetic reading — confirm with the owner if it should be posted-only. F8.4 next.

## 96. F8.4 Last sale price per customer DONE (2 Dec 2026)

The history + one-click apply. `LastSalePriceService::history()` reads POSTED invoice lines only (drafts never feed history, the F7.6 rule) keyed by (business, customer, product, variant, unit): last point (unit price, quantity, posted date, document number), the average of the last three prices (4dp HalfUp), and the last three points. `GET /businesses/{business}/sales/last-price` serves it (gated on `sales.view`; a foreign customer/product/variant returns 404, an unassigned unit 422, a customer with no history gets an empty history). The POS and the standalone invoice form show a per-line chip (last price + date + qty, average, last 3) with [تطبيق آخر سعر] / [إلغاء]; applying sends `use_last_price: true` per line and the F8.1 engine resolves the price from the customer's history itself — the client never sends a price. The walk-in customer has no history (one shared anonymous record; showing its "last price" would leak one customer's price into another's sale): the service returns empty, the UI makes no request, and applying on a walk-in refuses.

**Correction during the build:** the plan first said the flag was request-only, but the F8.2 posting recomputation rebuilds prices from the STORED lines, so a request-only flag would silently revert an applied last price to the price-list price at posting. Migration 000127 stores `use_last_price` (boolean, default false) on `sales_invoice_lines`; the create/update actions store it and the post action carries it into the recomputation, so a posted invoice keeps the applied price.

**E8.9 verified** by `tests/Feature/Sales/LastSalePriceTest.php` (8 tests, 105 assertions): the 3-sale sequence (2×10.00, 3×9.00, 1×8.00) returns last 8.0000 / 1.000 / today / INV-0003, average 9.0000, last three in order with quantities and document numbers; customer B sees an empty history, then only its own 7.00 after buying, while A's history is untouched; a variant's history (15.00) and a carton's (100.00) are separate from the piece history; a 5.00 draft never posted leaves history unchanged; the walk-in shows nothing even after a real walk-in sale; the preview applies 8.0000 while the list sits at 12.00, and refuses without a customer or without history (422); the applied draft stores unit_price 8.0000 + the flag (total 18.2400) and the posted invoice keeps 8.0000; foreign ids 404, unassigned unit 422, cashier allowed, warehouse user 403. Deliberate-failure proof: removing the customer scope from the history query fails the no-leak test; restoring it passes all 8.

Verified 2 Dec 2026: Pest **942 passed** (5943 assertions, 8 new), Pint PASS 963, PHPStan OK L6, ESLint clean on the Sales folder, Prettier clean, vue-tsc clean, Vitest 24, build 3.67s, migrate:fresh --seed clean, serve smoke 200. Local SQLite only — real MySQL 8.4 verification waits for the CI run after the next approved snapshot push (Phases 8+9+10 joint push, PROJECT_STATUS §93). The price-variation report (cross-item / cross-customer) stays in F10.2's report library — F8.4 delivers the per-line history and the endpoint that serves it.

## 97. F8.5 Price protection DONE (2 Dec 2026)

The sale-time guard. `SalesPricingService::compute()` now checks every line on its EFFECTIVE price (the net after the line discount and the allocated invoice discount): the F3.3 floor (the resolved price row's `minimum_price`, a hard block for everyone — 422 `sales.below_price_floor`), the below-cost policy (the effective price per BASE unit against the warehouse balance average cost, or the roll's cost per meter for a cable line), and the per-role discount limit (the TOTAL effective discount per line, so an invoice-level discount cannot smuggle a line past its limit). The below-cost policy is a business setting (`allow` / `warn` / `block` / `approval`, default `warn`): warn adds a `below_cost` entry to the compute output's `warnings` and the draft saves; block throws 422; approval produces a `below_cost` violation. Discount limits are a setting map (defaults cashier 5%, manager 20%; the owner is unlimited; the max of the actor's roles applies) and an over-limit line produces a `discount_limit` violation.

**The inline approval (approver login, not PIN, not the two-step F2.9 flow — a POS cannot wait for an inbox decision):** the create/update/post/checkout actions accept `approval: {approver_email, approver_password, reason}`. `PriceApprovalService` verifies the approver is an ACTIVE member of this business, the password matches, they hold the new `sales.approve_price` permission (manager + owner; backfill migration 000129), and they are not the maker — any failure is 422 and nothing is written. On success the action records an F2.9 `ApprovalRequest` (action `price_override`, amount = invoice total, status approved, checker + reason + decided_at) in the same transaction as the invoice. An approval covers ONE save: a later edit with violations needs a fresh approval; only the post honours the recorded approval (a NEW violation at posting can be approved with a fresh payload on post/checkout). The preview returns `warnings` + `violations` so the POS and the invoice form can show the warning banner and open the approver dialog before saving; the floor and below-cost blocks surface as the server's first error message instead of the generic scan error. The F8.4 apply cannot bypass anything — an applied last price goes through the same floor and below-cost checks. The settings (below-cost policy + discount limits) are editable on the Business Settings page; a partial discount-limits map merges into the stored one.

**E8.6/E8.7 verified** by `tests/Feature/Sales/PriceProtectionTest.php` (11 tests, 72 assertions): the floor blocks a 50% discount by a crafted create and in the preview while 5% saves; all four below-cost policies (allow saves silently, warn warns + saves, block 422s, approval 422s without and saves with a manager approval — the request row carries approver + reason + timestamp — and the post then succeeds without a fresh approval); a 10% line discount is refused without approval, accepted with one, and the preview reports the violation with limit 5.0000; self-approval, a wrong password, a non-manager approver, and a missing reason are all refused; a 50% invoice discount with no line discount is caught; an applied last price of 8.00 is refused under a 9.00 floor; a manager's 30% sale needs the owner's approval (self-approval refused) while the owner sells without one; the settings PATCH changes the policy and the limits, and a partial map merges. Deliberate-failure proof: making every role read the manager's limit fails the cashier-limit test; restoring the role lookup passes it.

Verified 2 Dec 2026: Pest **953 passed** (6021 assertions, 11 new), Pint PASS 967, PHPStan OK L6, ESLint clean on the Sales + Settings folders, Prettier clean, vue-tsc clean, Vitest 24, build 3.59s, migrate:fresh --seed clean, serve smoke 200. Local SQLite only — real MySQL 8.4 verification waits for the CI run after the next approved snapshot push (Phases 8+9+10 joint push, PROJECT_STATUS §93). Two latent bugs fixed during the build: `below_cost_policy` / `discount_limits` were missing from `BusinessSettings`'s Fillable list, so the settings update silently dropped them (both the settings page and the test's direct update); `CableRoll` lives in `App\Modules\Catalog\Models`, not `Inventory` — the pricing service imported the wrong namespace and the cable-cut sale test 500'd. 2FA for the approver is NOT verified here (the approver is not starting a session); that is F12.9 scope.

## 98. F8.6 Credit control DONE (2 Dec 2026)

Credit is created at posting, not at drafting — a posted invoice with no payment IS a credit sale, and a checkout that pays in full creates no credit at all. So the enforcement lives in the post action, and the draft create/update only warn (through the preview).

**The service (`CreditControlService`).** `outstandingFor()` = Σ posted invoice totals − Σ active allocations (two aggregates, never per-invoice queries). `overdueOutstandingFor()` = the same restricted to posted invoices whose due date (`posted_at` + the customer's `payment_terms_days`) is before today. `check()` computes the new credit as the recomputed total minus what is being paid in the same operation; when it is 0 nothing is checked. The walk-in is a HARD block whatever the policy (422 `sales.walkin_credit_refused`, the F5.3 rule). The limit (`after = outstanding + newCredit > credit_limit`) follows the business policy (`credit_policy`, default `warn`): warn → a warning, block → 422, approval → a violation. The overdue block is its own rule: an overdue outstanding above the business threshold (`overdue_block_threshold`, default 0.0000) is always a violation, overridable by a manager approval. Policy `allow` disables the whole check. `creditPosition()` is the preview block (display only): outstanding, limit, overdue outstanding, would-exceed, has-overdue, needs-approval.

**The approval.** The inline verification + recording moved from `PriceApprovalService` into `ApprovalService` as generic methods (`verifyApprover` with a permission argument, `recordOverride` with an action argument); `PriceApprovalService` delegates to them (`sales.approve_price` / `price_override` — behaviour unchanged, all 11 F8.5 tests still pass). The credit approval uses the new permission `sales.approve_credit` (manager + owner; backfill migration 000131) and action `credit_override`, recorded as an F2.9 `ApprovalRequest`. An approval covers ONE posting (the F8.5 one-save rule); the post honours a recorded `credit_override` for the invoice. The checkout passes its splits total as the amount being paid (the 6th argument of the post action), so a partial payment is judged on the NET credit. The settings (`credit_policy` + `overdue_block_threshold`, migration 000130) are editable on the Business Settings page. The POS shows the customer's outstanding/limit/overdue in the cart, the limit warning, and the approval fields in the checkout dialog when the preview says one is needed (or when the checkout just failed for want of one); the invoice form shows the same position; the show page passes the credit prop for a draft and shows the approval fields on its post form.

**E8.8 verified** by `tests/Feature/Sales/CreditControlTest.php` (9 tests, 62 assertions): limit warn (the preview flags would-exceed, the post succeeds, 100.00 outstanding); limit block (post 422, the draft survives); limit approval (422 without, 302 with a manager approval, the request row carries approver + reason + decided_at, and a second draft needs a fresh approval); a fully-paid checkout needs no approval; the net-credit rule at checkout (100.00 with 60.00 paid succeeds under a 50.00 limit, with 40.00 paid is refused); the overdue block (a 50.00 balance posted 5 days ago with terms 0 blocks a new credit sale, a manager approval overrides it, and raising the threshold to 100.00 unblocks it); the walk-in post refusal; a self-approval refusal; the settings PATCH changes the policy and the threshold. Deliberate-failure proof: making the check use the gross total (ignoring the payment in the same operation) fails the net-credit test; restoring the net credit passes it.

Verified 2 Dec 2026: Pest **962 passed** (6089 assertions, 9 new), Pint PASS 971, PHPStan OK L6, ESLint clean on the Sales + Settings folders, Prettier clean, vue-tsc clean, Vitest 24, build 3.30s, migrate:fresh --seed clean, serve smoke 200. Local SQLite only — real MySQL 8.4 verification waits for the CI run after the next approved snapshot push (Phases 8+9+10 joint push, PROJECT_STATUS §93). A latent bug found by the existing F8.3 tests: the show page loaded the customer with a partial select (`id,name,code,is_walk_in`) that omitted `credit_limit`/`payment_terms_days`, so the credit position crashed with a brick/math empty-number error — the select now includes both columns, and the service treats a null limit as 0 instead of crashing. F9.6's hook is the data: `overdueOutstandingFor()` is the computation the Phase 9 collections worklist reuses.

## 99. F8.7 Quotations DONE (2 Dec 2026)

A quotation is a priced offer, not a sale: it holds no stock, moves no money, and posts no journal. It becomes a sale only when it is accepted and converted — and the conversion creates a DRAFT invoice, so the posting guards (F8.5 price protection, F8.6 credit control) still run before anything is final.

**The lifecycle.** Draft → sent → accepted / expired / rejected. Sending requires a validity date that has not passed yet; accepting and converting both refuse when the date has passed, whatever the stored status. Expiry is lazy: the list and the show page run one UPDATE flipping SENT quotations past `valid_until` to `expired` before rendering, so no cron is needed to keep the statuses honest. Editing a DRAFT is free; editing a SENT quotation snapshots the replaced state (version, validity, amounts, notes, lines with product/variant/unit names) into `quotation_revisions`, bumps the version and returns the status to draft — the customer must be re-sent the new version. Accepted / expired / rejected quotations are closed and cannot be edited. Deleting is draft-only. The customer is required — there is no walk-in quotation.

**The conversion.** `ConvertQuotationAction` locks the quotation row, refuses anything not accepted, anything past its validity, and anything already converted (`converted_invoice_id` is unique per business, so a quotation converts exactly once), then builds the invoice payload from the quotation's stored lines — same quantities, same discount percents, the stored invoice discount amount — and calls `CreateSalesInvoiceAction`. The invoice is re-priced from the current price list (the F8.1 rule), so a list change between the quote and the conversion shows up in the draft, never silently. The converted invoice is a draft: posting it re-runs the price and credit checks, and a price approval recorded on the quotation does NOT carry over to the posting. Convert-to-order waits for F8.8 (the order entity does not exist yet). The invoice discount is allocated pro-rata across the lines by the shared engine, so the converted line totals carry the allocation (90.00 − 5.00 × 90/190 rounds to 87.63, not 90.00) — the totals still reconcile exactly, 185.00 = 185.00.

**Price protection on a quotation.** The F8.1 preview runs without a warehouse (a quotation names none), so the below-cost check is skipped; the floor and the discount limit still apply. The floor is a hard block for everyone — even a manager's approval cannot save a price below it. A discount above the maker's limit needs the inline manager approval (approver login + reason, verified server-side, recorded as an F2.9 `ApprovalRequest` `price_override` against the quotation itself, one save only).

**Sharing.** Print is a plain Blade A4 view with a print button (F12.2 replaces it); PDF is the browser's print-to-PDF (F12.3 upgrades it); WhatsApp is a `wa.me` click-to-send link with the business name, the total and the validity, hidden when the customer has no phone.

**E8.10 verified** by `tests/Feature/Sales/QuotationsTest.php` (12 tests, 102 assertions): the lifecycle draft → sent → accepted → converted to a draft invoice (QTN-0001, version 1, 100.00) with a second conversion refused; sent → rejected and a rejected quotation cannot be accepted; the lazy expiry (a sent quotation past its date shows expired on the list, and accept refuses); send refuses a past validity date; editing a sent quotation preserves version 1 as a revision (snapshot total 100.00) and returns version 2 as a draft at 50.00; the conversion exactness (two lines + a 5.00 invoice discount: the invoice total equals the quotation total at 185.00, the lines carry the same quantities/unit prices/discount percents and the allocated totals 87.63 / 97.37); convert refuses an accepted quotation past its validity; the floor hard block (a 50% discount to 5.00 against a 9.00 floor refuses with and without a manager approval); the discount-limit approval (a cashier's 10% discount refuses, a manager's approval saves it); the print view renders 200 and the show page carries the WhatsApp link when the customer has a phone and null without one; a warehouse user gets 403 on create. Deliberate-failure proof: doubling the invoice discount inside the conversion fails the conversion-exactness test; restoring the single copy passes it.

Verified 2 Dec 2026: Pest **974 passed** (6191 assertions, 12 new), Pint PASS 994, PHPStan OK L6, ESLint 12 warnings (the baseline), Prettier clean, vue-tsc clean, Vitest 24, build 3.60s, migrate:fresh --seed clean, serve smoke 200. Local SQLite only — real MySQL 8.4 verification waits for the CI run after the next approved snapshot push (Phases 8+9+10 joint push, PROJECT_STATUS §93). Two defects found by the new tests and fixed in this feature: the quotations list called `$business->customers()`, a relation that does not exist on the Business model (the list now queries `Customer` directly, the way the invoices list does); and the conversion-exactness test first assumed the invoice discount is not allocated to lines — the engine allocates it pro-rata and rounds each line's taxable base to 2dp, so the converted line totals are 87.63 / 97.37, and the test now asserts the allocated values plus equality with the quotation's own stored lines.

## 100. F8.8 Sales orders & deposits (عربون) DONE (2 Dec 2026)

A sales order is a customer's commitment to buy, optionally with a deposit held as a customer advance. The order itself holds no stock, moves no money and posts no journal — its deposits are F5.6 payments (unapplied advances) and each fulfillment creates and posts a sales invoice that applies the deposit. Confirmation optionally reserves stock; a line short of stock is flagged awaiting arrival and appears in the F7.8 awaiting-arrival list.

**The lifecycle.** Draft → confirmed → partially fulfilled → fulfilled / cancelled. Creating an order re-prices from the current list (the F8.1 rule) with the same price protection as a quotation — floor hard block, discount limit with inline manager approval — and refuses the walk-in customer outright: an advance is a liability owed to a named person. Confirming freezes the order and, when it names a warehouse, reserves min(available, ordered) per line in base units (F6.8, source `sales_order`, 7-day expiry); a short line is flagged `awaiting_arrival`. An expired reservation frees the stock and does NOT cancel the order. Editing is draft-only; deleting is draft-only and refused while any deposit sits on the order (cancel instead).

**The deposit.** `RecordOrderDepositAction` records the deposit as an F5.6 receipt for the order's customer with NO allocations, so the engine posts Dr method / Cr `customer_advances` — cash up, advances up, receivables untouched. Several deposits per order are allowed; the link row (`sales_order_deposits`) tracks applied / refunded / forfeited amounts and the refund payment / forfeit journal. A deposit can be recorded on a draft, confirmed or partially fulfilled order — never on a fulfilled or cancelled one.

**The fulfillment.** One transaction: create a draft invoice from the fulfilled lines (re-priced, carrying the order's invoice-discount share for those lines — each line contributes its stored allocated discount × fulfilled/ordered, the FINAL fulfillment takes the full remainder so the shares sum exactly), post it with `payingNow` = the deposit amount to apply (so the F8.6 credit check judges the NET credit), allocate the deposits oldest-first (the settlement journal Dr advances / Cr receivables posts inside `AllocateUnappliedCreditAction`), consume the reservations for the fulfilled base quantities and bump `fulfilled_quantity`. No separate delivery document (F8.14 deferred). Idempotent by key: a POSTED invoice already carrying the key is returned as-is; a draft left by a failed attempt is deleted and recreated.

**The cancellation.** Draft / confirmed / partially fulfilled only — a fulfilled order is done and its invoices stand. What was already applied to posted invoices has settled and is untouched; only the UNAPPLIED remainder of each deposit is settled, by the business's deposit policy (refund / forfeit / fee, default refund, fee percent configurable on the Settings page): refund is a NEW cash-out payment from the EXPLICIT refund account + method (never a reversal — reversing would refund the applied part too), forfeit is a journal only (Dr advances / Cr `other_income` 4500 — the account is provisional pending the accountant reviewer's confirmation, which blocks the Phase 4 gate + Alpha Pilot), fee forfeits the fee part and refunds the rest. Reservations are released, awaiting flags clear. Cancelling needs the new `sales.cancel_order` permission (owner + manager); the cashier cannot cancel.

**The conversion.** An accepted quotation converts to a draft order exactly once (`converted_order_id`, unique) — re-priced from the current list, carrying the warehouse when named. A quotation already converted to an invoice cannot convert to an order. This closes the F8.7 convert-to-order deferral.

**E8.11/E8.12 verified** by `tests/Feature/Sales/SalesOrdersTest.php` (17 tests, 193 assertions): the lifecycle with the deposit applying at each fulfillment and the idempotency replay returning the same invoice; the deposit journals (Dr cashbox 40.00 / Cr advances 40.00, receivables untouched); the deposit remainder applying on the second fulfillment (70.00 → 40.00 then 30.00, advances settle to 0); the discount split exactness (10.00 → 4.00 + 6.00); the reservation lifecycle (available 100 → 90 at confirmation, consumed at fulfillment, released at cancellation, expiry frees stock without cancelling); the awaiting-arrival flag + list filter; cancellation with refund / forfeit / fee; cancel refused once fulfilled; delete refused with deposits; the conversion (once, re-priced, draft; converted-to-invoice refuses); the walk-in refused; over-allocation refused; cashier create/confirm/fulfill/deposit but not cancel, warehouse user 403. Deliberate-failure proof: breaking the fulfillment idempotency lookup fails the lifecycle test; restoring it passes. Defects found by the tests and fixed: the refund split was created with `verification_status` null (NOT NULL column — every refund would have failed); the show page referenced a `fulfilled_at` the order never had; the F8.7 quotation form used three `sales.*` keys that do not exist (fixed in both forms); the F4.8 accounting tests hardcoded 35 roles / 40 accounts and F8.8's `other_income` (36th role, 41st account) broke 9 of them — updated to 36 / 41.

Verified 2 Dec 2026: Pest **991 passed** (6415 assertions, 17 new), Pint PASS 1027, PHPStan OK L6, ESLint 12 warnings (the baseline), Prettier clean, vue-tsc clean, Vitest 24, build 5.53s, `migrate:fresh --seed` clean, serve smoke 200. Local SQLite only — real MySQL 8.4 verification waits for the CI run after the joint Phases 8+9+10 push (Phases 8+9+10, PROJECT_STATUS §93). Residual: none.

## 101. F8.9 Sales returns & exchange DONE (2 Dec 2026)

A sales return is its own document (draft → posted, no cancellation — F8.10 owns correction), linked to a posted invoice by default or, with the setting + permission + reason, with no invoice at all. The client sends quantities only: the value, the tax and the cost are recomputed server-side from the linked invoice line (or the current average cost for a no-invoice return), so a forged price can never reach the ledger.

**The lifecycle.** Creating a linked return names a POSTED invoice of the same customer; the returnable quantity per product/variant key is the sold quantity minus what earlier POSTED returns already returned, and each invoice line's own remainder caps it further (smaller wins). A no-invoice return needs `sales_return_policy = allow_unlinked` (default `linked_only`), a reason, and the new `sales.return_unlinked` permission (owner + manager) — the existing purchase `return_policy` stays purchase-only. Editing is draft-only and replaces the lines wholesale through the same builder; deleting is draft-only and refused once an exchange sale exists. Posting is one transaction: the journal (Dr `sales_returns` net + Dr `vat_output` tax / Cr `receivables` total; Dr `inventory` / Cr `cogs` at the restock cost, restock/quarantine only), the stock movement (`TYPE_SALES_RETURN`, positive, `unit_cost` = restock cost), the settlement, and the status flip. Re-posting refuses on the status guard.

**The disposition.** Restock restores the goods to the return warehouse; quarantine moves them to the quarantine warehouse (which must exist and be of type quarantine); damaged moves nothing and reverses no COGS — the revenue and tax still reverse. A line cut from a cable roll can only be returned as damaged: cut cable never comes back.

**The settlement (chosen at posting).** Credit: nothing more — the receivable falls and may go negative, and that negative balance IS the customer's credit. Refund: a NEW cash-out payment from the EXPLICIT account/method (never a reversal — the return journal already debited `sales_returns`, so the refund payment posts explicit legs Dr receivables / Cr method), capped at what the customer paid on the linked invoice — a partial refund is correct, the unpaid part cancels debt; refused when nothing was paid. Offset: the credit applies to another POSTED invoice of the same customer (never the linked one), applied = min(return total, target outstanding). The outstanding netting runs through `SalesInvoice::outstandingAmount()` (linked total − applied + applied-to-me), the allocatable resolver/lister, and `CreditControlService` — so a receipt cannot over-allocate against a returned invoice and the credit check judges the true position.

**The exchange.** Return + new sale linked by `exchange_invoice_id`: create the exchange sale (a draft invoice from the return, same customer/warehouse), then complete it in ONE transaction — the new invoice is re-priced with the same `compute()` call the post runs, so the two sides can never disagree; the checkout posts it with `payingNow` = max(0, N − R) and `offset_amount` = min(R, N) threaded to the credit check, the splits must sum to EXACTLY the extra (no change due in an exchange), then the return posts with settlement offset targeting the new invoice. When the new sale is cheaper, the remainder stays as credit on the old invoice. Retrying is safe (checkout idempotent by key, return post refuses a second post). Walk-in: linked returns allowed but settlement MUST be refund; no-invoice walk-in returns refused; walk-in cannot exchange.

**The F7.7 FK lands here.** `sales_return_id` on `supplier_rmas` (nullOnDelete), resolved from `customer_return_reference` by `SalesReturnReferenceResolver` (document-number match against a POSTED sales return; no match → null, the string stays, manual references keep working).

**E8.13/E8.14/E8.15 verified** by `tests/Feature/Sales/SalesReturnsTest.php` (24 tests, 167 assertions): the linked draft with server-computed value/tax/cost; the returnable cap (above sold, second return capped at the remainder); draft-invoice link refused; the credit post with the exact journals and the outstanding 114.00 → 68.40; re-post refused; the refund post with the partial-refund cap (50.00 of 114.00) and the `customer_refund` movement; refund refused when nothing paid; the offset post (applied 45.60, target → 68.40, linked invoice keeps 114.00); offset against the linked invoice refused; damaged (no movement, COGS stays); quarantine (into the quarantine warehouse); quarantine without a warehouse refused; cable line restock refused / damaged accepted with the roll at 85.000 m; walk-in credit refused / refund accepted; walk-in no-invoice refused; no-invoice refused while linked-only; no-invoice at average cost (24.00, tax 0) with the reason required; no-invoice refund refused; cashier 403 on no-invoice; the exchange (net due 22.80 collected, both posted, new invoice outstanding 0, stock 88.000); short exchange splits refused; the cheaper exchange (remainder 91.20 as credit, old invoice −91.20); the RMA reference resolver (draft does not resolve, posted resolves). Deliberate-failure proof: changing the expected return total from 45.6000 to 45.6001 fails the first test; restoring it passes. Defects found by the tests and fixed: the header/lines lacked the `subtotal_amount` / `tax_amount` / `value_amount` / `cost_amount` columns the UI and tests read (migration 000149 + builder + both actions); the show page's post form sent `refund_*` / `applied_amount` / `idempotency_key` fields the endpoint does not read (the applied amount is computed server-side, the post has no idempotency key); the test and show page used the route `exchange-complete` instead of `complete-exchange`; the show controller loaded a `branch` relation the model lacked (added, like `SalesInvoice`); PHPStan gaps in `CheckoutSaleAction` (`offset_amount` in the inline `$data` shape) and `CreateExchangeSaleAction` (a `?? []` guard on a required key); the line `tax_amount` cast is `decimal:2` (`5.60`).

Verified 2 Dec 2026: Pest **1015 passed** (6600 assertions, 24 new), Pint PASS 1055, PHPStan OK L6, ESLint 12 warnings (the baseline, none in F8.9 files), Prettier clean, vue-tsc clean, Vitest 24, build 4.53s, `migrate:fresh --seed` clean (149 migrations), serve smoke 200. Local SQLite only — real MySQL 8.4 verification waits for the CI run after the joint Phases 8+9+10 push (Phases 8+9+10, PROJECT_STATUS §93). Residual: none. Next: F8.10 cancellation & correction.

## 102. F8.10 Cancellation & correction DONE (2 Dec 2026)

A posted invoice cancels via a reversal journal with a reason and a permission — never by editing or deleting it. The invoice keeps its history: status `cancelled`, `cancelled_at`, `cancel_reason`, `cancelled_by`, `reversal_journal_entry_id` (migration 000150), and the original amounts, lines and `posted_at` stay untouched. The new permission is `sales.cancel_invoice` (owner + manager, backfill migration 000151); a cashier gets a 403.

**Never backdated.** The reversal posts at `now()`, in the current open period — the cancel request accepts no date. If the invoice's own period is already closed, the cancel still succeeds (the reversal lands in the current period, the standard correction); if the CURRENT period is closed, `PostingService` refuses with `accounting.journal_closed_period`. That is the "locked after period close": a closed current period locks the correction, not a closed invoice period. This is the second half of E8.16 — F8.3 owns the no-edit/no-delete half and the closed-period guard itself.

**Net of returns.** If POSTED returns already reversed part of the sale, the cancel reverses only the remainder — a full reversal would double-count the returned lines. Header nets are the invoice totals minus the posted returns' totals; per line the stock inflow is (sold base − posted-returned base) at the line's `cost_snapshot`. With no returns the net is the full invoice. A fully-returned invoice cancels with no journal at all (nothing left to reverse — status + allocation reversal only).

**The paid-invoice split (the defect the tests caught).** Active allocations flip to `reversed` and the payments become unapplied credit — never silently refunded. But the first version of the reversal journal credited receivables for the FULL net total, and a paid 114.00 invoice ended at −114.00 in the receivable GL: the receipt journal had already credited receivables once. Fixed: the credit side splits the way the F5.6 receipt journal splits its own — the unpaid remainder credits receivables, the paid part credits `customer_advances` (the unapplied credit the customer now holds; F5.6's settlement journal moves it back when it is later allocated to another invoice). The stock comes back through a new movement type `sale_reversal` (positive inflow at the cost snapshot, source `sales_invoice`).

**Refusals.** Draft (nothing to cancel), already cancelled (the status guard is the idempotency — a second cancel refuses), cable lines (the cut cannot be undone — correct with a return), and order-linked invoices (unwinding an F8.8 fulfillment — deposit allocation, consumed reservation, fulfilled quantity — is out of scope; correct with a return). `outstandingAmount()` returns `0.0000` when cancelled; the allocatable resolver, the lister and `CreditControlService` already filter `status = posted`, so a cancelled invoice never reaches a payment or a credit check.

**Copy & cancel.** One transaction: a new DRAFT copy (same customer / branch / warehouse / salesperson / notes / invoice discount / lines, fresh idempotency key, `copied_from_invoice_id` set, NEW document number), then the cancel. Pricing re-runs from the current list when the draft is posted, so the copy is a fresh quote, not a clone of stale amounts. If the copy fails (e.g. the re-priced lines violate the F8.5 floor), nothing is cancelled — the cancel runs last and its refusal rolls the copy back. The show page gains the Cancel and Copy & cancel buttons (posted + canCancel, reason required), a cancelled badge with the reason, the cancelling user and the reversal journal link, and a copied-from link; the list's status filter gains `cancelled`.

**E8.16 remainder verified** by `tests/Feature/Sales/SalesInvoiceCancelTest.php` (14 tests, 128 assertions): the full cancel with the exact journals and the stock 90.000 → 100.000, reason/by/journal recorded, outstanding 0; second cancel refused; draft refused; reason required; cashier 403; the paid cancel (allocations reversed, payment unapplied 114.00, NO refund payment created, receivables 0, advances 114.00); the net cancel after a 45.60 return (reversal Dr sales 60 + Dr vat 8.40 / Cr receivables 68.40, Dr inventory 36 / Cr cogs 36, 6 pieces back — and `sales` ends at 40.00 credit with `sales_returns` at 40.00 debit, netting to zero revenue, because the return's value lives in the contra account); cable refused (roll stays 85.000 m); order-linked refused; the invoice's period closed still cancels with the reversal in the current (December) period; the current period closed refuses (`period`); copy & cancel (new draft, new number, `copied_from_invoice_id` set, original cancelled, the copy posts later); copy & cancel refuses a cable invoice and creates no copy; the cancelled invoice is excluded from the allocatable resolver/lister and from `CreditControlService::outstandingFor`. Deliberate-failure proof: changing the expected sales GL balance from 0.0000 to 0.0001 fails the happy-path test; restoring it passes. Defects found by the tests and fixed: the paid-invoice double-count (above); the net-cancel test's own expectations about the contra account (above); `StockBalanceLocker` lives in `Inventory\Support`, not `Inventory\Models`; PHPStan gaps (`reason` shape optional in both actions, `RedirectResponse` import in the test); Pint (fully-qualified class reference → import); Prettier on the show page. Test-isolation lesson recorded in the plan §8: a single-file Pest run does NOT load other test files' global helpers, so the order helpers were copied into this file under `can*` names.

Verified 2 Dec 2026: Pest **1029 passed** (6734 assertions, 14 new), Pint PASS 1061, PHPStan OK L6, ESLint 12 warnings (the baseline), Prettier clean, vue-tsc clean, Vitest 24, build 3.95s, `migrate:fresh --seed` clean (151 migrations), serve smoke 200. Local SQLite only — real MySQL 8.4 verification waits for the CI run after the joint Phases 8+9+10 push (Phases 8+9+10, PROJECT_STATUS §93). Residual: order-linked and cable invoices still refuse cancel (correction path is a return); a fully-returned invoice cancels with no journal. Next: F8.11 profit visibility.

## 103. F8.11 Profit visibility DONE (2 Dec 2026)

The profit of every posted invoice — per line and for the invoice — computed from the cost snapshot the sale was posted at, so the number never moves after posting. Per line: net revenue = `line_total − tax_amount` (the line total includes tax and the allocated invoice discount), cost = `cost_snapshot × base_quantity`, profit = net − cost. The invoice profit is the sum of the line profits, NET of the posted returns linked to it (a return already reversed part of the revenue AND the cost, so each return line subtracts `value_amount − cost_amount`); returns applied TO this invoice from another invoice do not touch its profit. The margin % is profit / net revenue × 100, 2dp, null when the net revenue is zero. Drafts return no profit (their cost snapshot is still zero — a draft "profit" would be the full revenue, a lie) and cancelled invoices return none either (the sale is reversed).

**Visible only with the new permission `sales.view_profit`** (owner + manager + accountant; backfill migration 000152; the cashier runs the till and never sees margin, the warehouse never does either). The show page gains a profit column per line and an invoice profit + margin summary; the list gains a profit column fed by a batched `forInvoices()` (lines + linked returns in two `whereIn` queries, not N+1) with a `canViewProfit` prop. The mapped invoice carries a `profit` key only for permitted viewers — a null and an absent key must not be confused, since a draft legitimately has no profit.

**The E8.17 audit closed three pre-existing cost leaks.** The show page serialized every line's `cost_snapshot` into the page props for ANY viewer, including the cashier, though the table never displayed it — now hidden with `makeHidden` for unauthorized viewers. The returnable endpoint returned `cost_snapshot` per line to anyone who could view returns — the field is gone (the return form never used it; the F8.9 builder recomputes the cost server-side). And the pricing preview returned `average_cost` inside below-cost entries (in both the `warnings` and `violations` arrays), so a cashier could learn any product's cost by pricing it at 0.01 — the preview controller now strips `average_cost` unless the caller can view profit. The entry type, product and effective price stay (the maker needs to know WHY the line is flagged); the server-side approval check reads the entries internally and is untouched. There is no invoice print view, so no print leak; exports do not exist yet (F10.4) — the constraint is recorded in the plan: when the sales export lands, cost and profit columns must be gated on the same permission.

**E8.17 verified** by `tests/Feature/Sales/SalesProfitTest.php` (11 tests, 163 assertions): the owner sees the invoice profit 40.00 / margin 40.00 with the per-line profit and the cost snapshot present (10 pieces at 10.00, 14% tax, cost 6.00); the cashier sees a null profit and no cost snapshot in the serialized lines; the manager and the accountant see it; the warehouse user is refused on the show page; a draft shows no profit even to the owner; a cancelled invoice shows none; a posted 4-piece return nets the profit to 24.00 on a 60.00 net revenue (margin still 40.00%); two lines at different costs compute per-line profits exactly; the list column shows to the owner and hides from the cashier; the returnable endpoint exposes no cost snapshot; the preview keeps `average_cost` 6.0000 for the owner and strips it for the cashier. Deliberate-failure proof: changing the expected profit from 40.0000 to 40.0001 fails the owner show-page test; restoring it passes. Defects found by the tests/checks and fixed: the three cost leaks (above); PHPStan gaps (a `?? []` guard on keys that always exist, Eloquent-vs-base Collection covariance); Pint (single-quote + unused imports); Prettier on the show and list pages; a duplicate `cost` lang key (one already existed at line 90 — the duplicate-scan caught it); AssertableJson needs `->etc()` when a closure only asserts `missing(...)`. A process lesson, not a code defect: two full suites run against the same sqlite file "failed" with 28 QueryExceptions each because a seed run and a second test run shared the file — a clean run on a fresh file passes 1040/1040; recorded in `~/AGENTS.md` (one DB file per concurrent run).

Verified 2 Dec 2026: Pest **1040 passed** (6903 assertions, 11 new), Pint PASS 1064, PHPStan OK L6, ESLint 12 warnings (the baseline), Prettier clean, vue-tsc clean, Vitest 24, build 3.81s, `migrate:fresh --seed` clean (152 migrations), serve smoke 200. Local SQLite only — real MySQL 8.4 verification waits for the CI run after the joint Phases 8+9+10 push (Phases 8+9+10, PROJECT_STATUS §93). Residual: no profit report (F10.2); the sales export (F10.4) must gate cost/profit columns on the same permission. Next: F8.12 journals.

## 104. F8.12 Journals DONE (2 Dec 2026)

F8.12 is verification-only — no feature code, no migration. It proves the whole sales posting matrix end to end, the F7.9 precedent (`PurchasingJournalsTest`, which proved the payables sub-ledger == the Payables GL at every step). There is no dedicated E-case for F8.12 (E8.18 is the conditional advanced-checkout case for the deferred F8.13/F8.14), so it closes via a dedicated test file per the owner-approved Appendix E gap decision.

The lifecycle test buys 100 pieces at 6.00 through a real purchase invoice (so the inventory GL starts from a real journal, 600.00, not from a silent stock receipt) and then walks a credit sale of 10 pieces (114.00) → a partial instapay receipt of 50.00 → a 4-piece credit return (45.60) → cancellation of the remainder, asserting the exact GL balances at all five checkpoints: receivables 0 → 114.00 → 64.00 → 18.40 → 0.0000; inventory 600.00 → 540.00 → 540.00 → 564.00 → 600.00; sales 0 → 100.00 → 100.00 → 100.00 → 40.00; sales returns 0 → 0 → 0 → 40.00 (debit) → 40.00; VAT 0 → 14.00 → 14.00 → 8.40 → 0.0000; COGS 0 → 60.00 → 60.00 → 36.00 → 0.0000; payables 600.00 throughout (never paid); customer advances 0 → 0 → 0 → 0 → 50.00. At every step the Receivables GL equals the sub-ledger (Σ posted invoice outstandings, net of returns and allocations) and the Inventory GL equals the stock value (on-hand × average cost). The final state nets to zero revenue — sales ends at 40.00 credit against sales returns at 40.00 debit, because the cancellation reverses only the NET 60.00 (the returned 40.00 already lives in the contra account) — with zero VAT, zero COGS and zero receivables, the inventory back at 600.00, and the unapplied 50.00 sitting in customer advances. Every journal in the business is asserted balanced at the end. A second scenario proves the fully-paid cash sale (Dr cashbox 114.00 / Cr sales 100.00 + Cr VAT 14.00; Dr COGS 60.00 / Cr inventory 60.00; the payment journal settles the receivable in full, Dr cashbox 114.00 / Cr receivables 114.00; outstanding 0). A third proves the sale journal's exact five legs by account code (1210/4100/2410/5100/1310) in the open December period. The purchase must post before the 14% tax rate is created (the F3.9 seam computes 0 tax with no rate configured), so the purchase is exactly 600.00 and the sale exactly 114.00.

Deliberate-failure proof: changing the expected receivables from 114.0000 to 114.0001 fails the lifecycle test; restoring it passes. Three things the tests caught (all in the test file, not the product): my first cash-sale assertion was wrong (I assumed the payment journal has no receivables leg — it does: the checkout posts the sale as Dr receivables and the payment settles it); the instapay receipt needs an `external_reference` on the split (F5.6 rule — "طريقة الدفع هذه تتطلب مرجعاً"); and PHPStan refused the loop-built `$byRole` index by account code (10 offset errors — `Arr::get` did not silence them; the fix was a plain legs list + a `firstWhere('code', ...)` lookup). Pint caught the leftover `Arr` import after that rewrite. **No product defect was found** — the matrix was already posting correctly.

Verified 2 Dec 2026: Pest **1043 passed** (6973 assertions, 3 new), Pint PASS 1065, PHPStan OK L6, ESLint 12 warnings (the baseline), Prettier clean, vue-tsc clean, Vitest 24, build 4.39s, `migrate:fresh --seed` clean (152 numbered migrations + 3 Laravel framework ones), serve smoke 200. Local SQLite only — real MySQL 8.4 verification waits for the CI run after the joint Phases 8+9+10 push (Phases 8+9+10, PROJECT_STATUS §93). Next: F8.15 warranty (F8.13/F8.14 stay deferred to Phase 16).

## 105. F8.15 Warranty & after-sale service DONE (2 Dec 2026)

F8.15 closes Phase 8 (F8.13/F8.14 stay deferred to Phase 16). Basic pilot warranty only — full service tickets (diagnosis, technician, parts/labor, repair costing, advanced journals) are Phase 16.

A warranty card (`WRT-0001` numbering, per-branch sequences) is registered from a POSTED sales invoice line: the customer and the product come from the line, never from the client. The card carries the serial/lot when available, explicit coverage dates (start defaults to the invoice's posted date, end to start + 12 months, both editable — the pilot shop sells items with different warranty lengths, so no single global default), the terms, and status `active` / `voided`. A serial identifies one physical unit: unique per (business, product) when present (the same serial under a different product is allowed); a line may carry several cards, one per serialized unit, and several no-serial cards. Expiry is computed (`coverage_end_date < today`), never stored. Claim-status tracking: `filed` → `in_review` → `approved` → `resolved` → `closed`; `filed` / `in_review` → `rejected` → `closed`; any other transition is refused. Filing a claim on an expired or voided card is refused (422, a business rule, not an authorization failure). The linkage (customer, invoice, line, product) is immutable — only the terms, the coverage dates and the serial/lot can be corrected, and every change is written to the audit log with before/after values, so historic warranty data is never silently overwritten. Registering a warranty, filing a claim, or voiding a card posts no journal and moves no stock. Permissions: `sales.view_warranty` (owner, manager, accountant, cashier — lookup is a counter operation) and `sales.manage_warranty` (owner + manager). UI: the list (search by card number / serial / customer / invoice, status + expired filters), the create form (posted-invoice picker → its lines with the existing warranty count), the show page (the card, its claims, the file-claim form, the status buttons, the correction form, the void), a plain Blade A4 printable card, and a "تسجيل ضمان" link on posted invoices. Migrations 000153–000155 (warranties, warranty_claims, the permission backfill).

Defects the tests caught (all in my own code, before any user saw it): the lines table carries no `business_id` — the tenancy lives on the invoice, so the create action's line lookup by business always missed (fixed to load the line, then check its invoice's business and posted state); the line's relation is `invoice()`, not `salesInvoice()` (a 500); the invoice post endpoint returns a 302 for postJson, so the fixture posts through checkout like the F8.11 one; the `date`-cast coverage dates serialize in JSON as full ISO datetimes, so the test asserts them on the model; the stock-movement fixture payload needed `source_type`/`source_number`, not `reference_type`; PHPStan refused the loop-built `$byRole`-style access pattern from F8.12 (the same lesson — annotate relations with `BelongsTo<X, $this>` / `HasMany<X, $this>` so the controller's serialization typechecks) and the redundant `!== null` after `isset`. Pint fixed one fully-qualified class name; Prettier reformatted the three new Vue pages; vue-tsc caught a template type-narrowing clash on the invoice show page (fixed with a computed `isPosted`).

Verified 2 Dec 2026: Pest **1053 passed** (7129 assertions, 10 new), Pint PASS 1085, PHPStan OK L6, ESLint 12 warnings (the baseline), Prettier clean, vue-tsc clean, Vitest 24, build 5.12s, `migrate:fresh --seed` clean (155 numbered migrations + 3 Laravel framework ones), serve smoke 200. MySQL pre-push checks pass on the new migrations (index names 21–35 chars, every `nullOnDelete()` column is nullable, every column the new code selects/filters exists). Local SQLite only — real MySQL 8.4 verification waits for the CI run after the joint Phases 8+9+10 push (Phases 8+9+10, PROJECT_STATUS §93). **E8.19 verified** (10 tests, 144 assertions). Phase 8 is now COMPLETE (F8.1–F8.12 + F8.15; F8.13/F8.14 deferred to Phase 16). Next: the Phase 8 gate review, then Phase 9 (F9.1).

## 106. Phase 8 gate review (2 Dec 2026)

Phase 8 is complete: F8.1–F8.12 Done, F8.15 Done; F8.13 (advanced promotions) and F8.14 (delivery management) are deferred to Phase 16 per ADR-013 — they are not open work, they are a recorded deferral. Gate criterion (Roadmap §Phase 8): "stock, cash/wallet accounts, receivables, advances, and journals reconcile after every scenario." It is met: F8.12's lifecycle test reconciles the Receivables GL against the sub-ledger, the Inventory GL against the stock value, and the Sales / Sales returns / VAT / COGS / Payables / Customer advances balances at every step of buy → credit sale → partial receipt → return → cancel, with every journal asserted balanced; F8.9/F8.10/F8.11 prove the same reconciliation for returns, cancellations and profit. All 1053 tests pass locally on SQLite (7129 assertions). Carried residuals (unchanged): the F8.3 per-branch numbering collision still exists on payments + purchase_invoices; the variant `name_ar` select still exists in purchasing controllers; the F8.8 deposit-forfeiture account (`other_income` 4500) is provisional pending the accountant reviewer's confirmation; real MySQL 8.4 verification waits for the CI run after the joint Phases 8+9+10 push. Per Hady's 2 Dec 2026 13:36 decision the Phase 8 gate is a review, not a push — the joint push happens after Phase 10, and the Alpha Pilot gate stays explicitly open and blocked until the accountant reviewer is named and the Phase 12 pull-forwards (F12.2 minimum printing, F12.11 hourly encrypted backups, F12.9 security essentials) are done. Next: Phase 9, starting F9.1.

## 107. F9.1 Accounts & Cashboxes Center DONE (2 Dec 2026)

F9.1 is a read surface over the F5.x movement ledger — nothing posts, nothing moves money. (1) **Overview:** the accounts index now shows each `cash_account` individually with its opening balance, the period's inflows and outflows (default: the current month, Africa/Cairo, with `date_from`/`date_to`), the expected current balance (opening + all posted/reversed movements, via the existing `balanceFor`), the last completed reconciliation date, and status. A combined total appears only when every visible account shares one currency — accounts are never collapsed into one opaque number. The old `balance` field, which held the opening balance, is renamed `expected_balance`; money columns stay gated on `cash_account.view_balances`. (2) **Statement:** the per-account ledger (F5.7) gains the source document's date (the linked invoice's issued date, else the payment's date, else the movement's date), the invoice number/total/paid-so-far/remaining balance — populated only when the movement's source payment is allocated to exactly one invoice, resolved through the F5.6 `AllocatableDocumentRegistry` seam — plus the counterparty name, the method, the reference, the running balance and the employee. (3) **Global transaction search** (`GET /businesses/{b}/cash/search`): one query over movements by movement number, document/invoice number (matched through payment allocations, because the movement's own source is the payment), payment reference, party name, exact amount (either sign), date range, method, account, branch, direction and user; permission-scoped to the accounts the user may view BEFORE any other filter runs, so a search can never leak a movement on an account the user cannot see; each row links to its account ledger and, when the F5.10 seam knows it, to the source document. Migration 000156 adds five search indexes (explicit names, 22–26 chars).

Defects the tests caught (all in my own code, before any user saw it): the DB `SUM` returns an unscaled number (`114`, not `114.0000`) — normalized with BigDecimal; the `balance` rename broke the E2.5/E2.6 test, which asserted the old field — updated to `expected_balance` (its intent, a 0 balance on an empty drawer, is unchanged); the search route was missing its controller import (a 500); the search controller was missing the `Business` model import (PHP resolved it to the controller namespace); an EGP receipt refused a USD instapay account — the fixture now carries a separate USD bank account for the currency test; `assertInertia` `where()` closures receive a `Collection`, not an array; a cashier's template grants `view_balances`, so the balance-hiding test now uses a custom role carrying only `cash_account.view` (+ `business.view` for the list page). Pint also aligned one docblock line in the F8.15 WarrantyTest (whitespace only, included in this commit).

Verified 2 Dec 2026: Pest **1061 passed** (7325 assertions, 8 new), Pint PASS 1089, PHPStan OK L6, ESLint 12 warnings (the baseline), Prettier clean, vue-tsc clean, Vitest 24, build 5.24s, `migrate:fresh --seed` clean (156 numbered migrations + 3 Laravel framework ones), serve smoke 200. MySQL pre-push checks pass (new index names ≤ 26 chars, no FK changes, every queried column exists). Local SQLite only — real MySQL 8.4 verification waits for the CI run after the joint Phases 8+9+10 push. No dedicated E-case (closest: E9.4 in F9.2, E9.14 in F9.8) — closes via dedicated tests per the Appendix E gap decision, like F7.9/F8.12. Next: F9.2 physical cash sessions.

## 108. F9.2 Physical cash sessions, drawer handover & wallet/bank reconciliation DONE (3 Dec 2026)

Physical cash sessions on cashbox accounts only — a session never opens on InstaPay, Vodafone Cash, bank or card-clearing accounts. Workflow: open with a float (+ optional denomination count) → track the window's movements, safe drops and payouts → blind or standard close count → variance → review/approve → lock. The expected closing is the float + the window's net movements; the session never owns movements — it reads the account's ledger inside its window, so the ledger stays the single source of truth and a locked session's numbers cannot drift. The open is REFUSED when the float differs from the ledger balance at open: a pre-existing discrepancy is reconciled through the F5.9 reconciliation (its own audit trail), never absorbed into a new session and misattributed to its opener. Blind close is a business setting (`cash_session_blind_close`, default false, editable on the Settings page): when on, the close form never receives the expected amount — the server withholds it, it is not merely hidden in the UI. Review: the approver must hold `cash_account.reconcile` (owner/accountant, the F5.9 gate) AND must differ from the user who submitted the close; approve posts the adjustment (an `approved_adjustment` movement + a balanced journal, the F5.9 shape) and locks the session; reject returns it to open with the reason, clearing the submitted count so the cashier recounts. Variance routing follows the shortage policy (Roadmap line 87): an overage always posts Dr cash / Cr 5410; a shortage posts Dr 5410 / Cr cash when the policy is business loss, or Dr employee receivables 1422 / Cr cash when it charges the employee — the approval and its reason are the documented investigation and authorized approval, and the employee's statement and settlement live in F9.7. Handover: the outgoing holder counts and submits, the incoming holder counts and confirms; the holder switches only on confirm; one pending handover at a time; a close submit is refused while one is pending; handover rows are never edited or deleted, so the full history stays visible after the session locks. New permission `cash_session.manage` (owner + manager + cashier) and new matrix rows `cash_session_shortage`, `cash_session_shortage_employee`, `cash_session_overage`. Migrations 000157 (blind-close setting) + 000158 (cash_sessions, SES- numbering) + 000159 (cash_session_handovers) + 000160 (permission backfill). E9.4 is verified against the EXISTING F5.9 reconciliation surface (explicit matching only, unmatched and duplicate items visible, no auto-match path) — no behavior change to F5.9.

Defects the tests caught (all in my own code, before any user saw it): a plain `post()` returns 302 with errors on a validation failure, not 422 — refusal assertions now use `postJson`; an `assertInertia` closure needs `use ($cashier)` to see the outer variable; the first design recorded an opening variance and let the session proceed when the float differed from the ledger — but then the close's adjustment could not bring the ledger to the counted amount (the two disagreed by the opening variance), so the open now refuses the mismatch instead; the new permission was missing from `RoleTemplates::catalog()` — the owner's template is the catalog keys, so the owner silently lacked `cash_session.manage` while the manager and cashier had it (the debug test proved it: owner role 69 permissions, no manage). Lesson recorded: **every new permission goes into the catalog too, not just the backfill migration and the template lists.**

Environment: the build VM was reset overnight and PHP reverted to 8.3.6 — the platform check requires >= 8.4.1. Restored PHP 8.4.28 with `~/workspace/scripts/reinstall-php.sh` (second run; the first run's `apt-get update` crawled at ~6 KB/s through the proxy and I killed it at 13 minutes — the update had been progressing, the kill corrupted the attempt and the script printed a false DONE because it has no `set -e` and `php -m` listed 8.3's modules; the re-run completed in ~10 minutes, SCRIPT_RC=0, PHP 8.4.28 confirmed).

Verified 3 Dec 2026: Pest **1071 passed** (7477 assertions, 10 new), Pint PASS 1105, PHPStan OK L6, ESLint 0 errors, Prettier clean, vue-tsc clean, Vitest 24, build 3.91s, `migrate:fresh --seed` clean (160 numbered migrations + 3 Laravel framework ones), serve smoke 200. MySQL pre-push checks pass (new index names 25–30 chars, all FK columns nullable with nullOnDelete, every queried column exists). Local SQLite only — real MySQL 8.4 verification waits for the CI run after the joint Phases 8+9+10 push. **E9.1–E9.4 verified** (10 tests, 134 assertions). Next: F9.3 expenses.

## 109. F9.3 Expenses DONE (3 Dec 2026)

The expense IS the accrual — no draft status; creating posts the accrual journal in the same transaction (Dr category / Cr `expense_payables` 2120). Status is derived: unpaid / partially_paid / paid / cancelled. `paid_amount` is never stored — `Expense::paidAmount()` sums POSTED `expense_payout` movements, so the ledger stays the single source of truth and the number cannot drift. Category = a GL expense sub-account: nine defaults seeded under 5200 (5210 rent, 5220 utilities, 5230 salaries & wages, 5240 transport & fuel, 5250 supplies & stationery, 5260 maintenance & repairs, 5270 marketing, 5280 communications, 5290 other); 5200 itself is a valid category. New role `expense_payables` → 2120 under 2100 (NOT the suppliers 2110 — separate sub-ledgers for the Phase 9 gate); the chart template grows 41 → 51 accounts and the role registry 36 → 37, so the count assertions in ChartOfAccountsTest and AccountMappingsTest were updated to 51 / 37 (including the accounts prop on the mappings page). Payment = one explicit account: `RecordCashMovementAction` (`expense_payout`, source_type `expense`) + `MatrixPostingService::post('expense_payment', …)` in one transaction; matrix rows `expense_payment` for cash/bank/instapay/wallet only. Overpay (> remaining) → 422; overdraft refused by the movement action. Pay-at-creation = accrue + pay in one transaction. Tax is a manual amount (0 ≤ tax < total); accrual legs Dr category (net) [+ Dr `vat_input` 1510 when tax > 0] / Cr 2120 (total), posted via `PostingService::post` with explicit legs at the incurred date. Immutability: accrued expenses cannot be edited (notes/attachments only). Cancel ONLY while unpaid — posts the accrual's exact flipped reversal (source `expense_cancel`), reason required, row kept. Recurring: the template IS the authorisation; generation creates expenses ACCRUED, never moves cash; pause generates nothing; resume skips missed occurrences (no backfill) and records them in the audit; edits apply to future occurrences only; a new template with a past `next_due_at` DOES catch up (one expense per due occurrence). Idempotency: template `lockForUpdate` + existence check + UNIQUE index on expenses(`recurring_expense_id`, `occurrence_date`) as backstop. Command `expenses:generate-recurring` loops businesses (the F6.8 sweep pattern); cron wiring is F16's. Generated expense's actor = template creator. Permissions: `expenses.view` (owner/manager/accountant/cashier) + `expenses.manage` (owner/manager/accountant). Migrations 000161 (chart backfill 2120 + 5210–5290 + mapping) + 000162 (recurring_expenses) + 000163 (expenses) + 000164 (permission backfill). E9.5 and E9.6 are verified (13 tests, 87 assertions).

Defects the tests caught (all in my own code, before any user saw it): the app runs in UTC while the business day is Africa/Cairo, so comparing Carbon instants made a due-today template look not-due (`isDueOn` false, 0 generated, `next_due_at` never advanced) — **due dates and incurred dates are calendar dates: compare Y-m-d strings, never instants across timezones** (fixed in `isDueOn`, the resume skip-loop, and the future-date check; recorded in the plan §3.8). A plain `post()` returns 302 on validation failure, not 422 — refusal assertions use `postJson`. `assertInertia` `where()` closures receive a Collection and need `use ($var)`. The DB `SUM` returns an unscaled number — normalized with BigDecimal. `Expense::payments()` hasMany on a string `source_id` does not join on SQLite TEXT — the controller uses explicit queries with `(string)` casts. PHPStan refused redundant `!== null` after `isset` and a Collection-variance mismatch in `paidMap()` (refactored to a plain `array<int, string>`); ESLint flagged 6 attribute-order warnings in the new Vue pages (fixed with `--fix`); Pint fixed 5 style issues.

Verified 3 Dec 2026: Pest **1084 passed** (7602 assertions, 13 new), Pint PASS 1129, PHPStan OK L6, ESLint 0 errors, Prettier clean, vue-tsc clean, Vitest 24, build 7.05s, `migrate:fresh --seed` clean (164 numbered migrations + 3 Laravel framework ones), serve smoke 200. MySQL pre-push checks pass (new index names 19–36 chars, every `nullOnDelete()` column is nullable, every column the new code selects/filters exists, chart codes 2120 / 5210–5290 do not collide). Local SQLite only — real MySQL 8.4 verification waits for the CI run after the joint Phases 8+9+10 push. **E9.5, E9.6 verified** (13 tests, 87 assertions). Residuals (recorded in plan §3.9, not built): reversing an expense payment; cancelling a paid expense; multi-account split payment; F2.9 amount-approval for expenses; foreign-currency expenses; the F5.6 bare `expense` Payment path stays as-is (posts Dr 5200 control) and is NOT the expense document's payment path. Next: F9.4 other income, owner drawings, capital injection.

## 110. F9.4 Other income, owner drawings, capital injection DONE (3 Dec 2026)

One table, three kinds: `owner_transactions` (kind other_income / owner_drawing / capital_injection), one row = one document, statuses posted / reversed, numbering per kind (OIN-, DRW-, CAP-). The record IS the posting — the cash movement + the journal land in the same transaction as the row, so a document never exists without its posting. Journals at the occurred date, base currency: other income Dr the cash account's GL / Cr the SELECTED income account (explicit legs via `PostingService::post` — the credit account is user-selected, so no matrix row can express it); a drawing Dr `owner_drawings` 3200 / Cr the method (matrix row `owner_drawing`); a capital injection Dr the method / Cr `owner_capital` 3100 (matrix row `capital_injection`). Movement types `other_income` / `owner_drawing` / `capital_injection` (pre-seeded in TYPES), source_type `owner_transaction`, source_number the OIN-/DRW-/CAP- number. The other-income account rule is enforced server-side (the E9.7 guard): revenue + credit-normal, code NOT IN (4000, 4100, 4200, 4300, 4400) — 4500 by default plus any custom revenue account; sales 4100 can never receive other income. Any active cash account may be used (cashbox/bank/instapay/wallet); base currency only; branch optional; `occurred_at` is a calendar date and cannot be in the future (Y-m-d strings — the F9.3 timezone lesson). A posted record cannot be edited (notes/attachments only); the correction path is a reversal — reason required, posts the original journal's exact flipped reversal (new journal, never backdated), writes a compensating movement (opposite direction, same type — the F5.6 reversal shape) and marks the original reversed with the link; both journals stay and net to zero. The list is built from this table alone, so a sale, an expense or a transfer can never appear there. Permissions: `owner_transactions.view` (owner + accountant) + `owner_transactions.manage` (**owner ONLY** — owner money moves only by the owner). Migrations 000165 (owner_transactions) + 000166 (permission backfill). No chart or role change was needed — 3100/3200/4500 and their roles already existed; F9.4 is the first feature that actually uses them.

Defects the tests caught (all in my own code, before any user saw it): none in the first full run — all 10 tests passed immediately. Defects caught while writing (before any test ran): a leftover nonsense `MOVEMENT_TYPES` constant in the model (removed); the reversal first marked the original movement reversed with `reversal_id` pointing at itself — the established F5.6 shape is a NEW compensating movement with the original's `reversal_id` pointing at it (fixed before testing, mirroring `ReversePaymentAction`); `CashAccountMovement` has no `cashAccount()` relation (the account is loaded by id). Pint fixed one fully-qualified class name; PHPStan wanted a `@param array{...}` shape on `resolveCounterAccount`; Prettier reformatted the three new Vue pages.

Verified 3 Dec 2026: Pest **1094 passed** (7726 assertions, 10 new), Pint PASS 1140, PHPStan OK L6, ESLint 0 errors, Prettier clean, vue-tsc clean, Vitest 24, build 4.64s, `migrate:fresh --seed` clean (166 numbered migrations + 3 Laravel framework ones), serve smoke 200. MySQL pre-push checks pass (new index names 27–32 chars, every `nullOnDelete()` column is nullable, every column the new code selects/filters exists). Local SQLite only — real MySQL 8.4 verification waits for the CI run after the joint Phases 8+9+10 push. **E9.7 verified** (10 tests, 80 assertions). Residuals (recorded in plan §3.9, not built): no edit of a posted record, no scheduled/recurring owner transactions, no multi-account split, no F2.9 amount-approval for large drawings, foreign-currency owner transactions. Next: F9.5 cheques.

## 111. F9.5 Cheques module DONE (3 Dec 2026)

One table, two directions: `cheques` (received / issued), numbering per direction (CHR- / CHI-). Receiving posts at once (Dr cheques under collection 1430 / Cr receivables, matrix `cheque_received`) and settles the customer's invoice at once, like a receipt; issuing posts at once (Dr payables / Cr cheques payable 2300, matrix `cheque_issued`) and settles the supplier's invoice at once. Allocations live in `cheque_allocations` (a cheque is not a Payment — `payment_allocations.payment_id` is non-nullable — so the F5.6 table cannot hold them) and `SalesInvoice::allocatedAmount()` / `PurchaseInvoice::allocatedAmount()` each gain one additive sum; `PurchaseInvoice::outstandingAmount()` was added (total − allocated − returned − credited, 0 when cancelled by reversal). Transitions, each with its own journal source type (the posting engine is idempotent per source + payload hash, so a second journal on the same `cheque` source is refused — the F9.3/F9.4 pattern): deposit (in_hand → deposited, status only, no journal — the money has not moved; the deposit bank account is chosen here, active + base currency); collect (deposited → collected: Dr bank 1120 / Cr 1430 + a `cheque_collection` movement IN to the deposit account); bounce (deposited → bounced: Dr receivables / Cr 1430 — the receipt reverses, the receivable is restored, the sales allocations are reversed; an optional fee posts Dr expenses 5200 / Cr bank + a `bank_fee` movement OUT of the deposit account); return (in_hand/deposited → returned: Dr receivables / Cr 1430, new matrix row `cheque_returned`, allocations reversed); endorse (in_hand → endorsed: Dr payables / Cr 1430, new matrix row `cheque_endorsed`, purchase allocations created here — the supplier settles when the cheque changes hands; the sales allocations STAY active, the customer did pay with the cheque); cancel (received in_hand → Dr receivables / Cr 1430, new row `cheque_cancelled`; issued → Dr 2300 / Cr payables, new row `cheque_payable_cancelled`; allocations reversed); clear (issued → cleared: Dr 2300 / Cr bank 1120 + a `cheque_payment` movement OUT of the issuing bank account, new TYPES entry). Every transition checks the current status first — a duplicate or out-of-order transition is refused with 422. The due-date calendar is the Index with a due-soon (7 days) filter + due_from/due_to date filters, sorted by due date. The cheque photo goes through `AttachmentService`. Permissions: `cheques.view` (owner/manager/accountant/cashier) + `cheques.manage` (owner/manager/accountant). Migrations 000167 (cheques) + 000168 (cheque_allocations) + 000169 (permission backfill). No chart or role change was needed — 1430/2300 and their roles already existed, as did the five matrix rows; F9.5 added four rows and one movement type.

Defects the tests caught (all in my own code, before any user saw it): the `receivables` role maps to 1210 and `payables` to 2110, not the 1200/2100 control parents — the journal legs land on the sub-accounts; the sales invoice itself posts Dr 1210 at checkout, so the 1210 GL net after a receipt is 0, not −114 (and +114 again after a bounce/return/cancel); the purchase invoice carries the 14% tax (100 × 6.00 = 600 + 84 = 684), so its outstanding after a 600 cheque is 84, not 0; the posting engine's idempotency refused the second journal on the same `cheque` source — each transition now posts under its own source type; plain `post()` returns 302 with errors, so the transition helper uses `postJson` for the 422 refusals; `PurchaseInvoice` had no `outstandingAmount()` — added. Two deviations from the plan as written: the eight transition actions became one dispatching `TransitionChequeAction` (one guard + journal + audit shape, so a new transition cannot forget the guard), and the controller method for the return transition is `returnCheque` (`return` is a reserved word in PHP).

Verified 3 Dec 2026: Pest **1105 passed** (7910 assertions, 11 new),
Pint PASS 1153, PHPStan OK L6, ESLint 0 errors, Prettier clean,
vue-tsc clean, Vitest 24, build 5.22s, `migrate:fresh --seed` clean
(169 numbered migrations + 3 Laravel framework ones), serve smoke
200. MySQL pre-push checks pass (new index names 15–33 chars,
every `nullOnDelete()` column is nullable, every column the new
code selects/filters exists). **E9.8 verified** (11 tests, 156 assertions). Residuals (recorded in plan §3.8, not built): no re-deposit of a bounced cheque, no bounce handling for an endorsed cheque, no bounce fee charged to the customer, no POS integration, no partial collection, foreign-currency cheques. Next: F9.6 collections.

## 112. F9.6 Collections management DONE (3 Dec 2026)

A worklist over the existing receivables ledger — **no new journals, no cash movements**. Overdue = POSTED sales invoices with outstanding > 0 whose due date (posted date + the customer's `payment_terms_days`) is before today, grouped by customer, sorted by outstanding desc then oldest age desc, filters branch / salesperson / group, aging buckets 1–30 / 31–60 / 61–90 / 90+. Promise-to-pay (date, amount, note, optional invoice) with the customer's outstanding snapshotted at creation (`outstanding_at_promise`): **kept** when the outstanding dropped by at least the promised amount, **broken** when the promised date passed without that drop — a broken promise never flips back to kept; statuses persisted by an idempotent `EvaluateCollectionPromisesAction` that runs on every worklist/detail load. Collection notes / call log (call / visit / message / other, outcome promised / paid / no_answer / refused / other) — a note never moves money and never creates a promise. Reminder templates (AR/EN, first / overdue / final) with six merge fields; WhatsApp via click-to-send `wa.me` link (the F8.7 pattern) — a reminder starts `pending` and only the click call moves it to `clicked`, never `delivered`; SMS/email have no provider in v1, so those reminders are recorded as `not_sent` with `no_provider_configured` — delivery is never claimed without provider confirmation. **Auto-block days rule (E9.10)**: new setting `collection_block_overdue_days` (null = disabled); when set, `CreditControlService::check()` adds a `collection_overdue_days` violation when the oldest overdue invoice age exceeds N days — the same violation/approval path as the F8.6 amount rule (`sales.approve_credit`, audited), and a fully-paid cash sale creates no credit and is never checked. Reports: overdue by age (bucket totals + counts) and collection effectiveness (promises kept/broken + amounts collected in the period). Permissions: `collections.view` (owner/manager/accountant/cashier) + `collections.manage` (owner/manager/accountant). Migrations 000170 (collection_promises) + 000171 (collection_notes) + 000172 (collection_reminders) + 000173 (permission backfill) + 000174 (settings column).

Defects the tests caught (all in my own code, before any user saw it): `CarbonImmutable::diffInDays()` returns a float in Carbon 3, so the aging service and the reminder action both cast it to int (the strict `int` type on `bucketFor()` / the render context caught it); the three new migrations declared `customer_id` with `nullOnDelete()` but without `->nullable()` — the ForeignKeyNullabilityTest failed the full suite until all three were fixed (the same latent bug that broke CI #11 in the Phases 4+5+6 push); the worklist fixture posted the settled invoice AFTER backdating the overdue one, and the F8.6 overdue rule correctly refused its checkout — the fixture now settles first, then backdates.

Verified 3 Dec 2026: Pest **1118 passed** (8110 assertions, 13 new), Pint PASS 1176, PHPStan OK L6, ESLint 0 errors, Prettier clean, vue-tsc clean, Vitest 24, build 4.70s, `migrate:fresh --seed` clean (174 numbered migrations + 3 Laravel framework ones), serve smoke 200. MySQL pre-push checks pass (new index names 22–28 chars, every `nullOnDelete()` column is nullable, every column the new code selects/filters exists). **E9.9/E9.10 verified** (13 tests, 188 assertions). Residuals (recorded in plan §8, not built): no SMS/email provider (the adapters are a seam; sending is recorded honestly as `not_sent` until a provider is configured); no `delivered` confirmation for any channel; no automatic reminder scheduling; no promise auto-creation from a call note; no partial-promise tracking; no collections data in the F10 dashboards (F10.1 reads the same aging service, but that wiring is F10's). Next: F9.7 employee custody & advances.

## 113. F9.7 Employee custody & advances DONE (3 Dec 2026)

Employees are Users (members) — no Employee model. Three flows on two GL accounts: **custody** (issue → settle with expense receipts + attachments → return remainder in cash or carry/leave open; GL 1421 `custody` role), **advances** (issue → repayment schedule → manual cash repayment; payroll deduction deferred — there is no payroll module; GL 1422 `employee_receivables` role), **shortage charging** (a cash-session charge is already posted by F9.2 and is derived on the statement; a stock-count charge is new, approved, policy-gated). The issue record IS the posting: the journal (Dr 1421 / Cr the source account, matrix `custody_given`, cashbox or bank, base currency only) and the cash movement OUT (`employee_custody_issue`, the employee as counterparty) land in the same transaction as the row. A settlement posts explicit legs Dr the receipt's expense category (5200–5299) / Cr 1421 — the matrix `custody_settled` row posts to the 5200 control account, not the category, so it cannot express this — with source `custody_settlement` and no cash movement; the same receipt number twice on the same custody is refused, and a receipt photo attaches to the settlement row. A return posts matrix `custody_returned` (Dr method / Cr 1421) plus the movement IN; leaving a balance open IS carrying it — there is no carry document. An advance issues from the cashbox ONLY (the matrix row is cash-only, so a bank is refused) with installments whose amounts sum exactly to the advance, and partial payment is tracked per installment via `paid_amount`; repayment posts matrix `employee_advance_repaid` (Dr cash / Cr 1422) plus the movement IN, fills installments oldest-first, and flips the advance to `repaid` at zero. A stock-count shortage is charged ONLY when `shortage_policy = employee_receivable` — under the default `business_loss` policy the loss stays with the business and the charge is refused — only for APPLIED count lines with negative variance, one charge per line, capped at |variance| × the current average cost (a documented approximation, recomputed at charge time), with approval + reason required: a second member holding `custody.manage`, never the maker, verified by password, and the override recorded (F2.9); it posts matrix `stock_shortage_employee` (Dr 1422 / Cr 5300) with no cash movement. `EmployeeLedgerService` gives the per-employee custody / advance / shortage balances, the chronological statement with a running balance, and `reconcile()` — Σ custody == GL 1421 net, Σ advance + shortage == GL 1422 net, differences reported, never hidden. Cash-session charges are derived, not stored: every journal with source `cash_session` whose lines debit 1422 is a charge for the session's holder at close. New settings: `employee_custody_limit` + `employee_advance_limit` (null = no limit) and `old_custody_alert_days` (default 30). Permissions: `custody.view` (owner/manager/accountant/cashier) + `custody.manage` (owner/manager/accountant). Migrations 000175 (employee_custodies) + 000176 (employee_custody_settlements) + 000177 (employee_advances + installments + repayments) + 000178 (employee_shortage_charges) + 000179 (permission backfill) + 000180 (settings columns).

Defects the tests caught (all in my own code, before any user saw it): the settlements and installments creates omitted `business_id` (NOT NULL) — the fixture first failed on the seeded chart already carrying 5210 rent, which the fixture then stopped creating; `useForm` with a reactive installments array inferred the advance form as unknown, so the form now carries an explicit generic (the codebase's `useForm<{...}>` pattern); PHPStan flagged `??` fallbacks on required offsets in the advance action and a missing iterable value type on the controller's `respond()`.

Verified 3 Dec 2026: Pest **1133 passed** (8283 assertions, 15 new), Pint PASS 1205, PHPStan OK L6, ESLint 0 errors, Prettier clean, vue-tsc clean, Vitest 24, build 3.81s, `migrate:fresh --seed` clean (183 migrations: 180 numbered + 3 Laravel framework ones), serve smoke 200 (sqlite env override — the default .env MySQL host is unreachable in this VM, pre-existing). MySQL pre-push checks pass (new index names 22–29 chars, every `nullOnDelete()` column is nullable, every column the new code selects/filters exists). **E9.11/E9.12 verified** (15 tests, 145 assertions). Residuals (recorded in plan §8, not built): payroll deduction of advances; expense settlement of an advance (matrix row `employee_advance_settled` unused); `employee_custody_settlement` movement type unused; stock-shortage loss value recomputed from current average cost; business-wide limits only (no per-employee limits). Next: F9.8 end-of-day close.

## 115. Push plan change — Phases 8+9 now, Phase 10 later (3 Dec 2026)

Hady decided (03:09 EET) to change the push plan: the 8+9+10 single
batch is likely too big for one snapshot, so **Phases 8+9 (up to and
including F9.8) push NOW, everything is checked on CI, and Phase 10
follows after**. This uses the fallback already agreed on 2 Dec 2026
(§93: split into two batches — Phase 8+9, then Phase 10 — if the
transport limit hits). The push happens after F9.8 is finished and
verified locally; the snapshot covers all local commits from
`86d90ab` through the F9.8 commit (including the F9.6 patch
`15a5e8c`), changed paths only, with the standing exclusions
(`.github/workflows/ci.yml`, `public/favicon.ico`). CI on real MySQL
8.4 must go green before Phase 10 starts. Note: there is no F9.9 —
Phase 9 ends at F9.8; after the push + CI green comes the Phase 9
gate review, then F10.1.

## 114. F9.6 patch — overdue days, 7+ filter, default 7-day terms DONE (3 Dec 2026)

Hady's note, applied while building F9.8 (no pause): (1) the overdue
days are now prominent on the daily collections screen — a big red
badge with the exact oldest age in days (`max_age_days`) on each
customer card, and a red `age_days` badge per invoice on the customer
detail page; (2) a one-tap quick filter "Overdue 7+ days (أسبوع
فأكثر)" (`min_age_days`, preserved across the other filters) — it
narrows at the customer-row level, so a kept row still shows the
customer's full overdue outstanding and never trims a row's invoices;
(3) a new setting `default_payment_terms_days` (migration 000181,
default 7), editable on the Business Settings page — a new customer
created without explicit terms gets 7 days, an explicit 0 stays 0
(cash terms), the walk-in customer stays 0, suppliers untouched.

Defect the checks caught (my own code): PHPStan flagged a redundant
nullsafe on `$business->settings?->` in `CreateCustomerAction` — the
settings relation is non-nullable, so it is `->` now (the established
direct-access pattern).

Verified 3 Dec 2026: Pest **1136 passed** (8330 assertions, 3 new),
Pint PASS 1206, PHPStan OK L6, ESLint 0 errors, Prettier clean,
vue-tsc clean, Vitest 24, build 5.13s, `migrate:fresh --seed` clean
(184 migrations), serve smoke 200 (sqlite env override). One
operational note: the `migrate --pretend` step in the verification
chain stalled for 9+ minutes (it never finished printing the 184
migrations' SQL) and was killed by PID so the chain could continue
to Vitest/build — the seed itself was verified directly against the
sqlite file (184 migrations, new column present). Next: F9.8
end-of-day close.

## 116. F9.8 end-of-day close DONE (3 Dec 2026)

The end-of-day close (قفل اليوم, E9.13/E9.14): one Cairo calendar day,
per account and per category — opening, sales receipts, collections,
advances, supplier payments, expenses, refunds, transfers in/out,
drawings/other income, expected close, actual counted/statement close,
variance; printable Arabic A4 + CSV export; drill-down from every
total; day-lock; closing history.

Locked decisions (plan §1): D1 the close posts NOTHING (variance
reported, never auto-adjusted). D2 one close per business per date,
business-wide. D3 a business day is an Africa/Cairo calendar day,
computed as a UTC range in PHP, never SQL date functions; opening =
account opening balance + all movements before day start (posted or
reversed). D4 REVISED during implementation (test-caught): the
categories map movement types exhaustively EXCEPT the
sales-receipts/collections split, which is by allocation date — the
`sale_receipt` type has NO producer in v1 (a checkout receipt is
recorded as `customer_collection`, allocated to the invoice at sale
time), so `DayCloseService` refines a `customer_collection` movement
from its payment's active allocations: share on invoices posted the
close date → SALES_RECEIPTS, on older invoices → COLLECTIONS, the
unallocated remainder → CUSTOMER_ADVANCES; multi-category payments
split pro-rata (half-up 4dp, remainder on the largest share, parts sum
exactly); an unresolvable payment falls back wholly to COLLECTIONS.
D5 snapshot freezes at creation; a draft can be recomputed, a locked
close cannot; drift is reported, never rewritten. D6 the lock is
enforced at BOTH seams (`PostingService::post` before its transaction,
`RecordCashMovementAction` at the top of `handle()`) unless the actor
holds `day_close.post_backdated` (owner only); the override is
audit-logged as `day_close.backdated_override` and commits with the
posting; a refusal throws 422 and persists nothing. D7 actuals typed
per account, variance = actual − expected, null actual is unmeasured,
variance does not block locking. D8 drill-down reuses the F9.1 ledger.
D9 print = plain Blade A4 + browser print-to-PDF; export = direct CSV
(queued exports are F10.4). D10 permissions `day_close.view`
(owner/manager/accountant/cashier), `day_close.lock`
(owner/manager/accountant), `day_close.post_backdated` (owner ONLY).

Migrations 000182 (`day_closes`, unique (business_id, date)) +
000183 (`day_close_lines`, unique (close, account)) + 000184
(permission backfill). `DayCloseService::compute` is pure (no writes);
`createOrRefresh` locks the row, refuses a locked close;
`recordActuals` stores variance; `lock` freezes; `recomputeDrift`
compares the stored snapshot with a fresh computation, including
accounts with fresh activity but no stored line.

Verification 3 Dec 2026: Pest **1144 passed** (8552 assertions, 8
new DayCloseTest tests, 204 assertions); Pint PASS 1220; PHPStan OK
L6 (7 errors fixed in my own code: nullsafe on a non-nullable
relation, numeric-string array keys → int keys, audit-change keys
prefixed so they stay strings, `isset` instead of a `?? null` +
`!== null` check, a widened `$parts` annotation, a dead null check on
the pro-rata largest share, a test-helper docblock); ESLint 0 errors;
Prettier clean; vue-tsc clean; Vitest 24 passed; build 6.27s;
`migrate:fresh --seed` clean (187 migrations, verified directly
against the sqlite file); serve smoke 200 (sqlite env override).
MySQL pre-push checks pass (new index names 29–36 chars, every
`nullOnDelete()` column nullable). Deliberate-failure proof: mutating
`paymentParts` so same-day invoices map to COLLECTIONS fails the
reconciliation test; restored and grep-verified. One operational note:
an `artisan migrate` without `--force` on a nonexistent sqlite file
hung 6+ minutes on the interactive "Would you like to create it?"
prompt — always pass `--force` (or pre-create the file).

Residuals (plan §8, not built): per-branch locks; unlocking a locked
day; queued exports; automatic EOD scheduling; a drift-resolution
workflow; day-close data in F10 dashboards. Next: F10.1.

## 117. Push plan change — finish Phase 10, then push everything (3 Dec 2026 ~03:24 EET)

Hady: «انا عايزك تخلص لحد المرحله 10 وبعد كدا ترفع كل حاجه علي جيت
هاب علشان الداتا هتكون كتيره» — finish through the end of Phase 10,
then push everything to GitHub in one go, because the data will be
large. This SUPERSEDES §115 (push Phases 8+9 now, then Phase 10):
there is NO 8+9 push now. The single joint snapshot covers all local
commits from `86d90ab` through the F10.7 commit (incl. the F9.6 patch
`15a5e8c`), changed paths only, with the standing exclusions
(`.github/workflows/ci.yml`, `public/favicon.ico`). If the snapshot
hits the transport limit, split cleanly into two batches (Phases 8+9,
then Phase 10) per the fallback agreed 2 Dec 2026 — Hady will be told
before any split. CI on real MySQL 8.4 must go green before the
Phase 9 and Phase 10 gate reviews, which now both happen after the
joint push + CI green. Consequence recorded plainly: Phase 10 is
built BEFORE the Phase 9 gate review — the gate is a review point,
not waived, and the Alpha Pilot gate stays explicitly OPEN and blocked
as decided 2 Dec 2026. The push still needs Hady's approval click;
nothing is pushed unseen.

## 118. F10.1 — Executive & account-level dashboard (3 Dec 2026)

Done, local commit pending. Plan `docs/phase10/01-f10.1-plan.md` (all checkboxes ticked).

One read-only service (`DashboardService::forPeriod`), one controller, one Vue page — no data migrations, no postings. Period = Africa/Cairo days (default today), `from`/`to`/`branch_id`; Cairo-day UTC ranges computed in PHP, never SQL date functions. Two bases, both labelled on the tiles: net sales ACCRUAL (Σ posted invoice totals − Σ posted returns) and collections CASH (customer_collection + customer_advance — an unallocated receipt is a customer_advance, per RecordPaymentAction line 224; first test run caught collections at 140 instead of 165 until both types were summed). Gross profit reuses SalesProfitService and the tile is HIDDEN (null, never zero) without `sales.view_profit`. Receivables/payables are point-in-time as of now over POSTED invoices. Account balances per cashbox/bank/InstaPay/Vodafone Cash/card clearing/custody account via `CashAccountMovement::balanceFor`, never collapsed; one combined total only when all visible accounts share one currency AND all balances are visible; each balance shown only when the viewer holds `cash_account.view_balances` for THAT account. Stock alerts reuse SuggestedPurchaseService. Due cheques = received, in_hand/deposited, due ≤ today+7. Variances = locked cash sessions with non-zero variance + locked day-closes with non-zero stored variance or recomputed drift. Every tile drills down; the sales drill-down uses new `posted_from`/`posted_to` params on the sales invoices index (filter on `posted_at` — a backdated invoice belongs to the day it was posted, not the day its draft was created). New permission `dashboard.view` (owner/manager/accountant/cashier), migration 000185 backfill; no permission → 403, non-member → 404.

E10.1 verified (11 tests, 334 assertions: net sales 290.0000, collections 165.0000, receivables 136.0000, payables 250.0000, expenses 500.0000, profit 110.0000 margin 38.00, cashbox 350.0000, bank 465.0000, combined 815.0000 EGP, branch scoping, multi-currency hiding, 403/404/422). E10.4 verified: the sales drill-down lists exactly the three invoices posted today (the backdated one is excluded) and their totals minus refunds equal net sales; the collections drill-down lists exactly the three receipts summing to 165.0000. Deliberate-failure proof: dropping the returns subtraction from net sales fails the KPI test; restored and green.

Verification: Pest 1155 passed (8892 assertions); Pint PASS 1227; PHPStan OK L6; ESLint 0 errors; Prettier clean; vue-tsc clean; Vitest 24 passed; build 5.23s; migrate:fresh --seed clean (188 migrations); serve smoke 200. MySQL pre-push checks: migration 000185 is a data-only backfill (no schema, no indexes, no nullOnDelete columns).

Residuals (plan §8, not built): no day-close data in the dashboard yet (variances only); the report library and exports are F10.2/F10.4; the alert center is F10.5. Next: F10.2.

## 119. Review-then-push decision (3 Dec 2026 ~03:58 EET)

Hady: «بعد ما تخلص 10 انا عايزك تعمل مراجعه شامله علي 8 و 9 و10 وبعد كدا نرفعهم» — after Phase 10 is finished, do a comprehensive review of Phases 8, 9 and 10, then push them to GitHub.

Sequence from here: finish F10.2 → F10.7 (one F-ID at a time, local commits, no push), then a full review pass over Phases 8+9+10 before any push. The review covers: every feature's acceptance criteria re-verified against its plan (E-cases E8.x/E9.x/E10.x), full Pest suite green on final code, Pint/PHPStan/ESLint/Prettier/vue-tsc/Vitest/build clean, FEATURE_LEDGER and PROJECT_STATUS completeness, residuals listed per feature, snapshot scope (changed paths only, standing exclusions `.github/workflows/ci.yml` + `public/favicon.ico`), and MySQL pre-push checks. The joint push still happens on Hady's approval click, with the change list shown first — nothing pushed unseen. The Phase 9 and Phase 10 gate reviews and the Alpha Pilot gate follow the §117 order (after the joint push + CI green; Alpha Pilot stays explicitly OPEN and blocked).

## 120. F10.2 done (3 Dec 2026 ~04:40 EET)

Report library complete — one registry (39 definitions), one runner service (33 runners), one controller, one generic Inertia table page, `reports.view` permission (migration 000186 backfill). Verified: net sales 424.2000 / collections 319.2000 / receivables 40.0000 / payables 250.0000 / profit 160.2000 margin 36.00 / valuation 1436.0020, all reconciled against the ledgers in 12 tests (406 assertions). Full suite 1167 passed (9304 assertions); Pint PASS 1235; PHPStan OK L6; ESLint 0; Prettier clean; vue-tsc clean; Vitest 24; build 6.09s; migrate:fresh --seed clean (189 migrations, `reports.view` present, 118 tables); serve smoke 200. Deliberate-failure proof done (dropping the returns subtraction fails the summary test; restored, green).

Two defects worth remembering: grouping by display name is wrong — the CashAccount factory gives every account the same `name_ar`, so all aggregations now group by stable id with the name as a display-only label; and `date`-cast columns serialize as 'Y-m-d H:i:s' in sqlite, so day-close filters use `whereDate` (the F9.3 date lesson, again). PHPStan L6 on this feature was 137 errors at first pass — all in the new code: every runner needed a `@return ReportResult` shape docblock, and the `?->` + `??` pattern on non-nullable model properties is flagged, so labels come from precomputed `array<int, string>` maps per method.

Build-VM note: the VM reset overnight wiped PHP again mid-session (the pre-compaction full-suite run died with it). Restored PHP 8.4.28 with `~/workspace/scripts/reinstall-php.sh` (second restore; ~15 min this time, apt-get update through the proxy — never kill it mid-run, verify with `php -v` + `ls /usr/bin/php8.4`). The full suite was re-run fresh on a new sqlite file after the restore.

Next: F10.3 report correctness (accrual vs cash, Africa/Cairo boundaries; E10.2 + E10.3).

## 121. F10.3 done (3 Dec 2026 ~05:20 EET)

Report correctness — E10.2 + E10.3 verified, Phase 10 gate evidence in place. Two real defects found by the audit and fixed: (1) `DayCloseService::dayBounds` computed the range end as start + 24h in UTC, so on DST transition days the range leaked an hour of the neighbouring Cairo day (Egypt: last Friday April forward, last Thursday October back — 2026: Apr 24 is a 23h day, Oct 29 a 25h day); the end is now the next day's start-of-day computed in the local timezone first. Identical on every non-transition day. (2) `DashboardService::variances` filtered locked cash sessions with `whereDate('closed_at')` — a UTC-day filter on a UTC timestamp; now the `dayBounds` UTC range, like `ReportService::variances` already did.

Two new reports: `sales_cash_vs_accrual` (bridge: collections = net sales − unpaid − cheque settlements + pre-period collections + advances; refunds are a memo row only) and `gl_reconciliation` (sub-ledgers vs GL control accounts 1210/2110/1310/2210/1430 + cash by GL code; profit-gated as a whole). The slow-movers note now labels run-out days as an estimate — the library's only estimated figure. Verified: bridge 365 − 171 − 114 + 100 + 50 = 230; GL tie-out every row 0.0000; midnight, month/year and DST boundaries all land on their Cairo day. 10 new tests (203 assertions). Full suite 1177 passed (9507 assertions); Pint PASS 1236; PHPStan OK L6; ESLint 0; Prettier clean; vue-tsc clean; Vitest 24; build 4.67s; seed clean (189 migrations, no new migration); serve smoke 200. Deliberate-failure proof done both ways (manual journal to 1210 → variance −7.5000; dayBounds revert → DST test fails; restored, green). The F10.2 index counts moved in place (39 → 41, 36 → 37).

Found but NOT fixed here (out of scope): `CashReconciliationsController:109` still filters `whereDate` on a UTC timestamp — F11.3's home. Next: F10.4 exports.

## 122. F10.4 done (3 Dec 2026 ~12:30 EET)

Report exports (CSV / Excel / PDF) — E10.9 verified. One endpoint, three formats, one flow: request → authorize (non-member 404, `reports.view` 403, `sales.view_profit` 403 for profit-flagged reports) → count rows with the runner → small exports generate inline (200, ready), large ones queue (202, processing) via `GenerateReportExport` (tries 3, backoff 60, same file path on retry so no duplicates, no cross-tenant files). Download re-authorizes (requester only) and returns 410 Gone when expired or missing. Expiry is 24h; `report-exports:prune` (hourly schedule — the project's first) deletes expired files, marks records expired and sweeps orphans. Audit rows on request + download. No new permission; migration 000187 (`report_exports`).

The PDF engine took three attempts. dompdf 3.1.6 was installed first and renders Arabic reversed and unshaped ("البيان" → "نايبلا") — it has no complex-text layout. Headless Chromium refuses to start outside the runtime's browser tooling (Hatch WebGL domain policy). mPDF 8.3 is the engine: pure PHP, `useOTL` shaping, RTL-aware. The system's Noto Sans Arabic was refused by mPDF 8.3 ("contains MarkGlyphSets - Not tested yet"), so the font is XB Riyaz, bundled with mPDF and copied into `resources/fonts/` (OFL). Shaping verified manually: `pdftotext` extracts joined Arabic in the right order and a `pdftoppm` render shows joined, correctly ordered RTL text.

Installing mPDF in this VM was the hard part (see plan §6): `api.github.com` dist downloads stall at 0 bytes, `codeload.github.com` and `git ls-remote` went dead for hours, the Aliyun Packagist mirror is stale (mpdf stops at 8.2.7, fpdi at 2.6.4) and canonical-blocked packagist.org versions. What worked: the Tencent mirror is fresh — dist URLs read from its p2 metadata, zips downloaded from its CDN, seeded into the composer file cache under the SHA-1 of the lock file's api.github.com dist URL; then `composer install` used the cache. Also learned: an interrupted `composer require` silently reverted composer.json to dompdf — always grep it before an update. Recorded in ~/AGENTS.md.

Verified: 10 new tests (112 assertions) — CSV inline (net sales 180.0000), XLSX inline, queue path + job retry (identical bytes), authorization (incl. profit export 403 with no record created), expiry 410 + prune, cross-tenant 404, failed job, UI smoke, PDF inline. Full suite 1187 passed (9619 assertions); Pint PASS 1245; PHPStan OK L6; ESLint 0 errors; Prettier clean; vue-tsc clean; Vitest 24; build 6.19s; seed clean (190 migrations, 119 tables); serve smoke 200. MySQL pre-push checks pass (index 33 chars, `requested_by` nullable + `nullOnDelete`, JSON params). Next: F10.5 alert center.

## 123. F10.5 done (3 Dec 2026 ~13:30 EET)

Alert center (in-app notifications) — E10.6 verified. Four tables (`alert_rules`, `alerts`, `alert_recipients`, `alert_subscriptions`) + a PHP registry of 15 rules; one idempotent `AlertEvaluationService::evaluate(Business)` runs one query per rule reusing existing services, firstOrCreates OPEN alerts (service-enforced dedup — MySQL has no partial unique index), creates recipient rows, and RESOLVES open alerts whose entity no longer matches; it posts nothing. Recipients are subscribed (a missing subscription row means subscribed) AND hold the rule's permission via `PermissionService::userCan` (unscoped). The D4 refinement, caught by test 5: unsubscribing hides the rule's alerts at READ time via `Alert::scopeNotUnsubscribed` (index query, unreadCount, shared badge) — recipient rows are kept, so re-subscribing restores visibility, and an alert that fired while the user was unsubscribed has no recipient row and stays hidden. The center lists only the viewer's own recipient rows, with rule_key/status/unread filters and a `group=rule` mode; read endpoints are recipient-only (else 404); the `alertsUnreadCount` shared prop is 0 when there is no business/user/permission and never leaks. Deep links are stored at creation as plain paths. Thresholds (defaults): cheque_due 3 days, supplier_due 7 days, rma_open 14 days, old_custody 30 days (seeded from the business setting), count_variance 100, large_discount 20%, cash_variance 50. Triggers: `alerts:evaluate` command + hourly schedule (the project's second scheduled command) + manual POST evaluate (`alerts.manage`). Permissions `alerts.view` (owner/manager/accountant/cashier/warehouse) + `alerts.manage` (owner/manager). Rule management UI (PATCH enabled + thresholds; disabling does NOT resolve open alerts — documented on the page). Audit on rule changes only. `backup_missed` is registered UNAVAILABLE (no source in v1 — F12.11), greyed, never fires. Migrations 000188–000192 (alert tables + permission backfill) + 000193, which scopes the RMA/credit document-number uniques per business — a pre-existing defect AlertTest surfaced (two full fixtures in one test hit the global unique on `supplier_rmas`/`supplier_credits` document_number; same defect class as the F8.3 sales-invoice fix). Also fixed `ChequesController` invoice options: the selects lacked `total_amount`, so `outstandingAmount()` 500'd the cheques page whenever a posted invoice existed.

Verified: AlertTest 13 passed (555 assertions) — the loud fixture creates 16 open alerts across 14 available rules (cash_variance ×2, large_discount ×2, other 12 ×1); recipients owner/manager/accountant 16 each, cashier 9, warehouse 4; cashier unsubscribing from cheque_due → 8, owner still 16; quiet fixture 0 alerts; resolve test 16 → 13, re-fire creates a NEW row. Full suite 1200 passed (10186 assertions); Pint PASS 1264; PHPStan OK L6; ESLint 0 errors (17 pre-existing warnings); Prettier clean; vue-tsc clean; Vitest 24; build 3.88s; seed clean (196 migrations, 123 tables); serve smoke 200. MySQL pre-push checks pass (longest index name 48 chars, no `nullOnDelete` columns). Deliberate-failure proof: breaking the dedup lookup (STATUS_OPEN → STATUS_RESOLVED) fails the resolve test (0 open instead of 16); restored → green. Residuals: no SMS/email provider; the emailed digest is F10.7; backup_missed waits for F12.11. Next: F10.6 anti-fraud & exception reports.

## 124. F10.6 done (4 Dec 2026 ~03:30 EET)

Anti-fraud & exception reports (E10.7 verified) — 16 definitions inside the F10.2 report library (GROUP_ANTI_FRAUD; no new controller, page or permission): 14 runners + 1 link (`fraud_duplicate_references` → the existing duplicate-reference-warnings runner, never duplicated) + 1 unavailable (`fraud_voided_lines` — no voided-line record in v1, greyed with reason, never faked). Runners: cancelled invoices, discounts by cashier, price overrides, below-cost sales (profit-gated), returns without invoice, after-hours activity, cash variances by cashier, reversals after day-close, transactions outside cash session, manual stock adjustments, price/cost edits (profit-gated), archived/merged products, failed logins, suspicion scores. Thresholds are 4 new `business_settings` columns (migration 000194): `fraud_high_discount_percent` (int, default 20), `fraud_cash_variance_amount` (decimal 18,4, default 50.0000), `fraud_after_hours_start` ('08:00'), `fraud_after_hours_end` ('22:00') — wired in all four settings places (Fillable + casts + @property, Request rules, controller edit props, Settings Edit.vue + AR/EN labels). After-hours compares POSTED sales invoices + payments + POSTED purchase invoices' `created_at` in Africa/Cairo against [start, end); the overnight window (start > end) treats inside as t >= start OR t < end; start == end means never outside; exactly start is inside, exactly end is outside. Outside-session covers cashbox-account movements only, with the session window inclusive at both ends; a movement before the first session ever opened is outside. Failed-login attribution: `auth.login_failed`/`auth.login_locked` audit rows carry business_id NULL, so a row is shown only when `changes.email.new` belongs to a User with a BusinessMember row in THIS business — unknown emails are excluded, never guessed, and the report note states the rule. Reversals-after-close reads `day_close.backdated_override` audit rows, so it covers ALL backdated postings after a locked close, not only reversals (the note says so). The suspicion score uses FIXED weights (cancellation 3, price override 2, high discount 2, below-cost 3, no-invoice return 2, after-hours 1, cash variance 2, backdated override 3, outside-session 2, manual adjustment 1, price/cost edit 1, archived/merged 1, failed login 2), is informational ONLY — never blocking, never configurable — and the score runner EXCLUDES the below-cost component when the viewer lacks `sales.view_profit` (and says so). Every row carries a `url` (plain path under `/businesses/{id}/`); the generic Show page links the first column when `row.url` is a non-empty string; score rows carry no url. The branch filter applies where the source has a branch; audit-sourced runners are business-wide and their note says so. Read-only: no new postings.

Verified: FraudReportTest 16 passed (582 assertions) — cancelled 2 rows totals 200.0000 (manager cancels the cashier's sale, owner the second); discounts 2 rows totals 7.5000, percents 25/50, threshold lowered to 4 → 3 rows; overrides 2 rows (cashier requested, owner approved); below-cost 1 row loss 1.0000, cashier 403; returns-without-invoice 1 row 5.0000; after-hours 3 rows totals 530.0000; variances 1 row −75.0000, threshold raised to 100 → 0 rows; duplicate link redirects to duplicate_reference_warnings; reversals 1 row (owner); outside-session 3 rows amounts −15/25/80; adjustments 2 rows (cashier + manager); price/cost edits 3 rows (price-list / cost-adjustment / supplier-price sources), cashier 403; archived 1 row (owner); failed logins 2 rows (cashier email); scores cashier 23 / owner 16 / manager 4; the cashier's own score view is 20 (below-cost excluded). Index: 57 total, 4 unavailable, anti_fraud group 16 ids, cashier index 51, fraud_voided_lines show → 404. ReportTest updated in place (index 41 → 57, unavailable + fraud_voided_lines, link + fraud_duplicate_references, cashier 37 → 51). Full suite 1216 passed (10768 assertions); Pint PASS 1266; PHPStan OK L6; ESLint 0 errors (17 pre-existing warnings); Prettier clean; vue-tsc clean; Vitest 24; build 6.46s; seed clean (197 migrations, 123 tables); serve smoke 200. MySQL pre-push checks pass (migration 000194 creates no indexes and no `nullOnDelete` columns). Deliberate-failure proof: FRAUD_WEIGHTS 'cancelled' 3 → 99 fails the score test; restored to 3 → green. Two issues found and fixed during verification, not by the feature tests: ReportCorrectnessTest still asserted the F10.3 index counts (41/37) — fixed in place to 57/51; PHPStan L6 flagged 9 errors (maker_user_id `?int` → `int`, redundant null checks on the session window, `?? 0` on a complete FRAUD_WEIGHTS map, missing @var on the index collects) — all fixed, re-verified (Pint + the three report test files green, 38 passed). Debugging lessons recorded in the plan §6b: a missing `use` import makes `Foo::class` silently resolve to the current namespace (TenantScope bug — PHPStan does NOT catch it); Eloquent `update()` silently ignores `created_at` (backdate via query-builder update, and append `->setTimezone('UTC')` to Cairo-parsed Carbons); the cash-session window is inclusive at both ends (the noon cash sale became a genuine third outside-session row); the cashier template has no `sales.cancel_invoice` (the manager cancels). Residuals: `fraud_voided_lines` unavailable (no voided-line record in v1); the suspicion score is informational only; no SMS/email provider for fraud alerts. Environment note: the overnight VM restart wiped PHP a third time; the reinstall script's first two runs printed DONE with php8.4 never installed (install rc=100 after 40 lock retries — the system OS-intent replay held the dpkg lock while downloading docker.io at ~27 KB/s); PHP 8.4.28 was restored via the lock-free workaround (print-uris + curl download of the 16 .debs, tight-loop dpkg pounce winning the lock after 1716 tries) — recorded in ~/AGENTS.md. Next: F10.7 owner digest.

## 125. F10.7 done (4 Dec 2026 ~04:10 EET)

Owner digest (E10.8 verified) — the scheduled daily/weekly summary by email, plus a WhatsApp share-ready text; per-recipient schedule settings. `DigestBuilder` reuses `DashboardService::forPeriod` with the RECIPIENT as viewer (profit and per-account balances gated exactly as on the dashboard) and the fraud suspicion-score runner for the top 3, plus the recipient's own open-alert count and due cheques. Periods are complete Cairo days only: daily covers yesterday, weekly covers the 7 days ending yesterday. Recipients are opt-in (`digest_recipients`: business, user, frequency daily/weekly, weekday 0–6 for weekly, time HH:MM in the business timezone, enabled; one row per (business, user) — no row means no digest). Deliveries are the idempotency record (`digest_deliveries`: business, user, frequency, period_from/to, channel email, status sent/failed, sent_at, error, subject, whatsapp_text, payload JSON snapshot); the unique (business, user, frequency, period_from) means a SENT delivery refuses a second send (422 on manual send-now) while a FAILED one is reused on retry. The command `digest:send` runs hourly (the third scheduled command, with --business/--user options) and sends only due recipients (scheduled hour in the business timezone, weekday match for weekly) who still hold `digest.view`; per-recipient try/catch means one failure is logged and never blocks the others. This is the first Mailable in the app (`OwnerDigestMail`, Blade HTML AR/RTL + text view; Mailpit in dev). The WhatsApp text is generated and offered via a `wa.me` share link on the detail page — never auto-sent, and the email states that plainly. The UI is a digests index (history + recipients management) and a show page (frozen payload + WhatsApp text + share link) plus send-now. Permissions `digest.view` (owner/manager/accountant) + `digest.manage` (owner/manager) — catalog + templates + backfill; the owner gets both via `$all`. Audit on recipient create/update/delete and manual sends. Migrations 000195–000197.

Verified: DigestTest 14 passed (212 assertions) — daily due 08:30 sends 1 mail for period Dec 2 (net sales 80.0000, collections 130.0000 split cash 80 + instapay 50, expenses 500.0000, profit 32.0000, 1 open alert, top exceptions manager 3 / owner 2 — the cash sale's cashbox movement is outside any session, since no session was ever opened); not due 07:30 → nothing; weekly Saturday 08:30 sends the 7-day period Nov 28–Dec 4 (net 90.0000), Sunday → nothing; two runs in one hour → 1 delivery, 1 mail; disabled recipient → nothing; profit hidden from the cashier (null, mail HTML has no 32.0000) while the owner sees it; a cashbox-scoped manager sees only the cashbox and collections of 80.0000; send-now 201 then 422 for the same period; WhatsApp text shown with a wa.me link, no whatsapp channel anywhere, email carries the no-auto-send note; history 403 for the cashier, 404 for a non-member; recipients CRUD with validation (weekly without weekday, bad time, duplicate user, user without digest.view → 422; cashier 403); the daily digest excludes today's sale; accounts are separate rows (cashbox 1090.0000 = opening 1000 + both cash sales, bank 50.0000); a recipient who lost digest.view is skipped. Full suite 1230 passed (10992 assertions); Pint PASS 1282; PHPStan OK L6; ESLint 0 errors (17 pre-existing warnings); Prettier clean; vue-tsc clean; Vitest 24; build 7.51s; seed clean (200 migrations, 124 tables); serve smoke 200. MySQL pre-push checks pass (longest new index name 52 chars, no nullOnDelete). Deliberate-failure proof: `periodFor` daily → today fails the daily test; restored → green. Two issues found and fixed during verification: `DashboardService::accountBalances` returns a dict (`rows` + `combined_total`), not a flat list — the builder now freezes the rows list (this was the "Undefined array key balance" that made the first run send 0 mails); `gross_profit` is a breakdown array, not a string — the builder now freezes the `profit` string (null stays null). Also fixed: vue-tsc wanted `String(...)` around the invoice count in the `$t` call (the Rules.vue pattern). Residuals: production SMTP is unconfigured (Mailpit only in dev — a production send fails visibly per delivery, never silently); weekly is a rolling 7 days, not a calendar week; the hourly schedule means a recipient set for 08:30 is sent by the 08:00 run. Phase 10 is now COMPLETE (F10.1–F10.7). Next: the comprehensive review of Phases 8+9+10.

## 126. Comprehensive review of Phases 8+9+10 — PASSED (4 Dec 2026 ~04:00 EET)

Per Hady's 3 Dec 2026 03:58 decision (re-confirmed 4 Dec 02:03): after Phase 10,
review Phases 8, 9 and 10 completely — check EVERYTHING and confirm all is fine —
THEN push. Full findings in `docs/review/08-09-10-review.md`. **Verdict: PASS.**
E-cases: all 28 Done features re-verified — F8.1–F8.12 + F8.15 (E8.1–E8.19, with
F8.12 closing via dedicated tests per the Appendix E gap decision), F9.1–F9.8
(E9.1–E9.14, with F9.1 closing via dedicated tests), F10.1–F10.7 (E10.1–E10.9);
F8.13/F8.14 are deferred to Phase 16 per ADR-013, not open work. Full Pest suite
green on final HEAD `626613e`: **1230 passed (10992 assertions)**, 264.41s, log
`~/workspace/logs/review-full-suite.log`. Pint PASS 1282; PHPStan OK L6; ESLint 0
errors (17 pre-existing warnings); Prettier clean; vue-tsc clean; Vitest 24;
build 7.51s; seed clean (200 migrations, 124 tables); serve smoke 200. Ledger
complete (30 rows: 28 Done + 2 deferred; every plan file and every named test
file exists); PROJECT_STATUS complete (a section per feature + Phase 8 gate
§106). Residuals listed per feature — the shared one is real MySQL 8.4
verification, which waits for CI after the push. Snapshot scope, base local
commit `34024f6` (GitHub head `82b8207a`) → HEAD `626613e`: **498 changed
paths, 86,047 lines added / 196 deleted, 6.81 MiB, manifest 25,544 bytes**
(under the 1 MiB limit); exclusions clean (no `.github/workflows/ci.yml`, no
`public/favicon.ico`); no sensitive paths; no build artifacts. Largest files:
XB Riyaz fonts 2.20 MiB (F10.4) + composer.lock 0.38 MiB. Split fallback if the
transport rejects the single push: batch 1 Phases 8+9 (411 paths, 3.40 MiB),
batch 2 Phase 10 (100 paths, 4.12 MiB). MySQL pre-push checks pass (longest new
index name 52 chars, no nullOnDelete). Minor hygiene noted, not a blocker: the
F9.7 ledger row has a stray `|` inside a cell (11 cells instead of 9); the
F10.2 E-cell claims E10.1–E10.4 broadly while F10.1 owns E10.1/E10.4 and F10.3
owns E10.2/E10.3 — all four E-cases are covered and verified. Gates unchanged:
Phase 4 OPEN (accountant TBD), Alpha Pilot explicitly OPEN and blocked, Phase 9
+ Phase 10 gate reviews after the push + CI green. Next: the joint push on
Hady's approval click, with the change list shown first.

## 127. Joint push of Phases 8+9+10 — PUSHED (4 Dec 2026 ~05:07 EET)

Hady approved the push ("تمام ارفع ٣ مراحل", 4 Dec 2026 05:02 EET). Single
snapshot, changed paths only: **497 paths, 4.62 MiB, manifest 25,506 bytes**,
base local commit `34024f6` (GitHub head `82b8207a`) → local HEAD `4f317c8`
(34 unpushed local commits, `86d90ab`–`4f317c8`). Remote head verified after the
push: **`9c34d3db89bea8f386eac57329d8b20632aa48e3`** (message "DukkanOS: Phases
8, 9, 10 complete (snapshot) - sales, cash, collections, reports, alerts,
digest"); the remote head matched the recorded `82b8207a` before the push (no
concurrent writes). Spot-checked remotely: `DigestBuilder.php` (F10.7) is on
main with the exact local content. Sync record updated (19 entries). Two
things happened on the way to the push: (1) PHP 8.4 had been wiped a fourth
time by a platform-side VM reset — restored via the lock-free pounce in ~1
minute (PHP 8.4.28 verified, all extensions present); (2) the snapshot
transport carries UTF-8 text only and cannot push binary files, and the two
XB Riyaz font copies (2.20 MiB) were in the set — fixed in commit `ecdc709`
before pushing: `ReportExportService` now resolves XB Riyaz from mPDF's own
vendor bundle (its default fontdata already registers `xbriyaz` with useOTL,
and the `+` union had kept the default entry all along, so the copies were
never resolved); the copies were deleted from the repo and ReportExportTest
still passes 10/10 (112 assertions), Pint PASS, PHPStan OK. The review doc was
corrected for the new scope (commit `4f317c8`). Exclusions held (no
`.github/workflows/ci.yml`, no `public/favicon.ico`); no sensitive paths; no
binary files in the snapshot. Next: CI on real MySQL 8.4 (triggered by the
push) — read via the browser Actions page; Phase 9 + Phase 10 gate reviews
after CI green. CI run #15 (https://github.com/HadyAbdelmonem/dukkanos/actions/runs/47256668646, workflow ci.yml) checked 05:07 EET: IN PROGRESS — 5 jobs green already (PHPStan 41s, Vitest 24 passed, vue-tsc 33s, Vite build 27s, security audit 13s), 4 running (Pest on MySQL 8.4, Lint, migrate fresh + seed, E2E Playwright), no failures so far; 5 warning annotations (Node.js 20 deprecation notices, pre-existing).

CI run #15 — FAILED (checked 05:22 EET; run completed 05:18 EET, total 12m 4s). 8 of 9 jobs passed: Lint 1m 14s, PHPStan 41s, Vitest 24 passed 29s, vue-tsc 33s, Vite build 27s, migrate fresh + seed 1m 8s, security audit 13s, E2E Playwright 1m 13s. Only Backend tests (Pest on MySQL 8.4) failed — 11m 59s, 6 failed / 1224 passed (10914 assertions), exit code 2. The 6 failures, all green locally on SQLite (1230 passed), i.e. MySQL-only: (1) CashAccountsCenterTest "it shows the last reconciliation date and hides money from a user w…" — QueryException 1452 FK violation (CashAccountsCenterTest.php:274); (2) DayCloseTest "it reconciles the day per a…" — arrays not identical, 'sales_receipts'/'refunds' order swapped (DayCloseTest.php:370); (3) DayCloseTest "it drills down from every t…" — lines.0.categories.0.category expected 'sales_receipts', actual 'refunds' (DayCloseTest.php:568); (4) DigestTest "daily digest is sent when due…" — expected OwnerDigestMail mailable was not sent (DigestTest.php:74); (5) ExpensesTest "it validates category, vendor, branch and incurred date (E9.5)" — QueryException 1452 FK violation (tests/Pest.php:117; ExpensesTest.php:350); (6) SalesInvoicesTest "it lists cuttable cable rolls for the form picker" — QueryException 1452 FK violation (SalesInvoicesTest.php:714). No fix attempted; failure analysis is the next step. Phase 9 + Phase 10 gate reviews wait for CI green.

**CI #15 fix (4 Dec 2026, local commits `380b801` + `771e864`; fix snapshot pushed — see §129):** all 6 root-caused from the raw CI log (job-logs.txt) — every one a SQLite-coincidence the MySQL engine does not share. (1) `cash_reconciliations_counted_by_foreign`, `counted_by = 1` with no user 1 on MySQL: the CashReconciliation factory defaulted `counted_by` to the literal 1; MySQL's auto-increment survives rolled-back test transactions, so id 1 need not exist (CI ids were 83/95/1001). Fix: factory now uses `User::factory()`. (2)+(3) DayClose categories came back `[refunds, other_income, transfers_out, sales_receipts]` — exactly MySQL's JSON key order (object keys re-sorted on write by key length, then lexicographically: refunds 7, other_income 12, transfers_out 13, sales_receipts 14); totals were all correct, only the key order differed. Fix: `DayCloseLine` now imposes the canonical `DayCloseCategory::CATEGORIES` order on READ via a get-only accessor (the `array` cast still applies on write; the stored snapshot is unchanged), and the test expects the canonical order `[sales_receipts, refunds, transfers_out, other_income]`. (4) The digest mail WAS sent on MySQL — the failing assertion was the second `assertSent` with a callback (MailFake.php:93 is the callback path, not the count path): the callback compared the payload's `business_id` to the OWNER's user id; on SQLite the two counters coincide, on MySQL they drift. Fix: compare to the business id. (5) `branches_business_id_foreign`, `business_id = 95` with no such business: the test destructured `conversionProduct()` (which returns `[$product, ...]`) as `$otherBusiness` and fed the PRODUCT's id in as `business_id` — passing on SQLite only by cross-table id coincidence. Fix: a real second business via `Business::factory()->create()`. (6) `warehouses_branch_id_foreign`, `branch_id = 1` with no branch 1: the second warehouse used the Warehouse factory's literal-1 `branch_id` default. Fix: pass the fixture's real branch. Verified locally after the fixes: the 5 affected files 59 passed (959 assertions); **full suite 1230 passed (10992 assertions)** in 274.25s, log-equivalent run on `/tmp/dukkanos_ci15_full.sqlite`; Pint PASS on the changed files; PHPStan OK on the model + factory. No production logic changed except the DayCloseLine read-order accessor (totals, snapshot and drill-down URLs unchanged).

## 128. Decision: build Phases 11, 12, 13 next, then push them (Hady, 4 Dec 2026 ~05:12 EET)

"بعد ما تخلص كل حاجه كمل شغل علي ٣ مراحل كمان وهم ١١ و ١٢ و١٣ وبعد كدا ارفعهم" — after everything (CI #15 + Phase 9/10 gate reviews) is done, build Phases 11, 12 and 13, then push them. Scope from the Roadmap: Phase 11 — Financial statements & period close (6 F-IDs, incl. F11.3 point-in-time reconstruction of historical receivables/advances — the F10.3 residual's home); Phase 12 — UX hardening, printing, security, PDPL, hourly backups & DR (14 F-IDs, incl. F12.2 minimum printing, F12.7/F12.9 security essentials, F12.11 hourly encrypted backups — the Alpha Pilot pull-forwards); Phase 13 — Withholding/stamp taxes & e-invoice (5 F-IDs; e-invoice must follow current ETA requirements). Same rules as before: one F-ID at a time, full verification after each feature, local commits, no push until the review + his approval click with the change list shown first. Sequencing note (Roadmap Q14, line 615): the accountant reviewer must be named before Phase 11/12 sign-off — the build can proceed, but the Phase 11 and 12 gate reviews need the reviewer. The Alpha Pilot gate still stays explicitly OPEN until the reviewer is named and the Phase 12 pull-forwards are done.

## 129. CI #15 fix push — PUSHED (4 Dec 2026 ~09:35 EET)

Base local commit `4f317c8` (GitHub head `9c34d3db89be`) → local HEAD `761cab9`, **7 changed paths, 99 insertions / 7 deletions** (PROJECT_STATUS.md; DayCloseLine.php; CashReconciliationFactory.php; DayCloseTest.php; DigestTest.php; ExpensesTest.php; SalesInvoicesTest.php). New GitHub main head: **`fccbca1eb027b820ec9868875aced20efcc89a31`** (message "DukkanOS: fix MySQL-only CI failures (run #15) — day-close JSON order, factory FK defaults, test id mix-ups"). Remote head verified before (matched recorded `9c34d3db89be`, no concurrent writes) and after; `DayCloseLine.php` spot-checked remotely (accessor version present). Sync record updated to **20 entries**. Two service restarts interrupted the first two push attempts (no commit created either time — head stayed `9c34d3db89be`); the third attempt succeeded. The second restart also wiped PHP a FIFTH time (restored via the pounce script) and wiped /tmp (the manifest was rebuilt from ~/workspace). Exclusions held (no ci.yml, no favicon.ico); no sensitive paths; no binary files. **Next: CI run #16 on real MySQL 8.4 (triggered by this push), then Phase 9 + Phase 10 gate reviews after CI green.**

**CI run #16 — GREEN (4 Dec 2026, checked ~09:56 EET):** run [#16](https://github.com/HadyAbdelmonem/dukkanos/actions/runs/47290487391) on commit `fccbca1`, completed — Success, total duration 11m 21s. All 9 jobs passed on real MySQL 8.4: Backend tests (Pest, 11m 16s), Lint (Pint/ESLint/Prettier, 1m 14s), Static analysis (PHPStan, 50s), Frontend tests (Vitest, 28s — 13 files / 24 tests), Typecheck (vue-tsc, 20s), Build (Vite, 33s), Migrate fresh + seed (1m 22s), Security audit (10s), E2E smoke (Playwright, 1m 4s). The 6 MySQL-only failures from run #15 are fixed and verified on real MySQL 8.4. 19 non-blocking warnings in Annotations only (mostly Node.js 20 deprecation notices + Vue lint warnings on non-camelCase props / attribute ordering). **Next: Phase 9 + Phase 10 gate reviews.**

## 130. Phase 9 gate review — PASSED (4 Dec 2026 ~10:00 EET)

Phase 9 is complete: F9.1–F9.8 Done (F9.6 patch included), E9.1–E9.14 verified — F9.1 closes via dedicated tests per the Appendix E gap decision, like F7.9/F8.12; F9.2 E9.4, F9.3 E9.5, F9.4 E9.7, F9.5 E9.8, F9.6 E9.9/E9.10, F9.7 E9.11/E9.12, F9.8 E9.13/E9.14. Gate criterion (Roadmap §Phase 9): "all cash/bank/wallet account ledgers reconcile with movements and GL; cheque balances reconcile with GL; employee receivables reconcile with GL." It is met: F9.1's expected balance is opening + all posted/reversed movements per account; F9.2's session expected closing is float + the window's net movements and an approved close posts a balanced adjustment journal; F9.5's received cheque posts at receipt (Dr cheques under collection 1430 / Cr receivables) and a bounce mirrors the payment reversal; F9.7's custody (1421) and employee advances (1422) reconcile with GL; F9.8's expected_close equals opening + Σ categories exactly and the close posts nothing; F8.12's lifecycle test reconciles the Receivables GL against the sub-ledger at every step. The shared residual carried on every feature — real MySQL 8.4 verification — is now closed: CI run #16 is GREEN on real MySQL 8.4 (§129), and the comprehensive review §126 PASSED (1230 passed locally). Carried residuals (unchanged, not blockers): no per-branch day locks; no unlocking of a locked day; no queued exports; no automatic EOD scheduling; no drift-resolution workflow; no day-close data in F10 dashboards yet; `CashReconciliationsController:109` still filters `whereDate` on a UTC timestamp (F11.3's home); the F8.3 per-branch numbering collision still exists on payments + purchase_invoices; the F8.8 deposit-forfeiture account (`other_income` 4500) stays provisional pending the accountant reviewer's confirmation. Gates unchanged: Phase 4 OPEN (accountant TBD), Alpha Pilot explicitly OPEN and blocked. Next: Phase 10 gate (§131), then Phase 11 per Hady's 05:12 decision.

## 131. Phase 10 gate review — PASSED (4 Dec 2026 ~10:00 EET)

Phase 10 is complete: F10.1–F10.7 Done, E10.1–E10.9 verified — F10.1 owns E10.1/E10.4, F10.3 owns E10.2/E10.3, F10.5 E10.6, F10.6 E10.7, F10.7 E10.8, F10.4 E10.9. Gate criterion (Roadmap §Phase 10): "report totals reconcile with underlying ledgers." It is met: F10.1's dashboard tiles match their source ledgers for the selected business/branch/date range (E10.1) and every drill-down's detail rows sum to the displayed total (E10.4); F10.2's accrual-vs-cash labels keep unpaid transactions out of cash movement (E10.2) and Cairo-day boundaries include exactly the intended local day (E10.3); F10.3's `sales_cash_vs_accrual` + `gl_reconciliation` reports tie the sub-ledgers to the journals; F10.4 exports the same numbers (CSV/XLSX/mPDF); F10.5's alert counts, F10.6's suspicion scores and F10.7's digest all reuse the same `DashboardService::forPeriod` figures. The shared residual — real MySQL 8.4 verification — is closed by CI run #16 GREEN (§129); comprehensive review §126 PASSED. Carried residuals (unchanged, not blockers): production SMTP unconfigured (Mailpit only in dev — a production send fails visibly per delivery, never silently); weekly digest is a rolling 7 days, not a calendar week; an 08:30 recipient is sent by the 08:00 hourly run; the F10.3 `whereDate`-on-UTC-timestamp residual (F11.3's home). Gates unchanged: Phase 4 OPEN (accountant TBD — the reviewer must be named before the Phase 11/12 gate sign-offs, though the build does not wait), Alpha Pilot explicitly OPEN and blocked until the reviewer is named and the Phase 12 pull-forwards (F12.2 minimum printing, F12.11 hourly encrypted backups, F12.9 security essentials) are done. Next: Phase 11, starting with F11.1, per Hady's 05:12 decision.

## 132. F11.1 Financial statements — DONE (4 Dec 2026 ~12:15 EET)

First feature of Phase 11 (per Hady's 05:12 decision: build Phases 11, 12, 13, then push). Plan `docs/phase11/01-f11.1-plan.md`. NEW `FinancialStatementService` (trial balance, general ledger, income statement, balance sheet, cash flow) over POSTED journals only; Cairo-day bounds in PHP; amounts in base currency. Five registry definitions (GROUP_FINANCIAL, all `profit: true` — hidden server-side without `sales.view_profit`). Decisions D1–D9, including D9 (added mid-build after a real bug): figures signed by account TYPE, so drawings 3200 subtract from equity and sales returns 4200 subtract from revenue — the first version signed by `normal_balance` and showed BS 1190 instead of 990. Cash flow is the direct method by counterpart-leg classification (owner capital/drawings → financing, 16xx fixed assets → investing, rest operating; internal cash-to-cash transfers excluded). Verified figures: TB period 1858 = 1858, opening 32 = 32, closing 1710 = 1710; IS net income −468; BS 990 = 550 + 440; CF operating 130 / investing 0 / financing 900 / net change 1030 / opening 20 / closing 1050, tying to `CashAccountMovement::balanceFor`. E11.1, E11.2 verified (E11.7 is the Phase 11 gate accountant review — open). Tests: `tests/Feature/Business/FinancialStatementsTest.php` (7 tests, 123 assertions) + deliberate-failure proof (forced debit−credit signing fails the IS test; restored → green). No migrations, no new permissions, no audit rows. Report library grows 57 → 62 definitions; the index-count assertions in ReportTest, ReportCorrectnessTest and FraudReportTest updated accordingly.

Verification: Pest 1237 passed (11115 assertions); Pint PASS; PHPStan OK L6; ESLint 0 errors (17 pre-existing warnings); Prettier clean; vue-tsc clean; Vitest 24 passed; Vite build 6.63s; `migrate:fresh --seed` clean (200 migrations). Environment note: the run was interrupted twice — a service restart wiped PHP a SIXTH time (restored via the pounce script), and the first full-suite run failed 26 tests because the restore lacked gd/zip (`libgd3`/`libzip4t64` were missing from the deb closure, so image/xlsx tests failed — environment, not code). Fixed by downloading both libs into `~/workspace/php84-debs/` and `dpkg --configure -a`; the apache-module + metapackage debs moved to `php84-debs/not-needed-cli/` (they need apache2-bin/a SAPI we never install, and kept every pounce `dpkg -i` failing). Lesson recorded in `~/AGENTS.md`: verify a restore with `php -m` (gd + zip) and the function checks, not just `php -v`. Residuals (plan §6): indirect-method cash flow; multi-currency columns; comparative prior-period columns; statement footnotes; fixed-asset classification depends on 16xx codes until F11.5 adds a `fixed_assets` role; no statement scheduling. Gates unchanged: Phase 4 OPEN (accountant TBD — must be named before the Phase 11/12 gate sign-offs), Alpha Pilot explicitly OPEN and blocked. Next: F11.2 period close.

## 133. F11.2 Period close — DONE (4 Dec 2026 ~12:45 EET)

Second feature of Phase 11 (per Hady's 05:12 decision). Plan `docs/phase11/02-f11.2-plan.md`. NEW `CloseFiscalYearAction`: posts ONE balanced year-end journal (`YEC-`, source `year_end_closing`) that zeroes every revenue/expense account and moves the cumulative net income to retained earnings, then closes the year's last period — all in one transaction. Preconditions: 12 periods exist, the first 11 closed, the last open; a second run is refused (duplicate guard + unique index + PostingService idempotency as backstop). Retained earnings is a NEW system account (role `retained_earnings`, code 3400, equity, credit-normal, parent 3000) in the default chart + role catalog; migration 000198 backfills it for existing businesses (both seeders are idempotent; verified directly — a business seeded with a null actor gets 3400 + a resolving mapping). Reopen now REQUIRES a reason (3–500 chars, stored in the audit row). The enforcement seams were verified, not rebuilt: `PostingService` already refuses postings dated in a closed period; a reversal dated in a closed period is refused, while a reversal of a closed-period entry dated today (open period) is allowed (corrections must stay possible). The closing entry is dated when it is RUN (D9 — `created_at` is the posting time like every journal; only its `period_id` is the year's last period). Verified figures: YEC-0001 Dr 4100 1000 / Cr 5210 400 / Cr 3400 600; P&L zero after; balance sheet still balances with the cumulative-net-income row at 0.0000 and 3400 at 600.0000; a loss year debits 3400. E11.6 verified. Tests: `tests/Feature/Business/PeriodCloseTest.php` (10 tests, 63 assertions) + deliberate-failure proof (removing the duplicate guard fails the retry test; restored → green). Fixed during the build: a pre-existing duplicate `period_closed` lang key (the flash text shadowed the status label) — the flash key is now `period_closed_success`.

Verification: Pest 1247 passed (11183 assertions); Pint PASS 1288; PHPStan OK L6; ESLint 0 errors (5 warnings); Prettier clean; vue-tsc clean; Vitest 24 passed; Vite build 3.90s; `migrate:fresh --seed` clean (201 migrations). Residuals (plan §6): no per-period close checklist; no scheduled/automatic period close; no fiscal-year rollover helper; no retained-earnings breakdown by year; business currency only; a day-locked last day refuses the close for anyone without `day_close.post_backdated` (owner only). Gates unchanged: Phase 4 OPEN (accountant TBD — must be named before the Phase 11/12 gate sign-offs), Alpha Pilot explicitly OPEN and blocked. Next: F11.3 reconciliation center.

## 134. F11.3 Reconciliation center — DONE (4 Dec 2026 ~13:15 EET)

Third feature of Phase 11 (per Hady's 05:12 decision). Plan `docs/phase11/03-f11.3-plan.md`. NEW `ReconciliationService` (12 rows: receivables 1210, payables 2110, inventory 1310 current-only, customer advances 2210, supplier advances 1410, cheques received 1430 + issued 2300 current-only, cash grouped by mapped GL 1110/1120/1130, custody 1421, employee advances 1422) reconstructed as of ONE Cairo day: ledger timestamps compare `< asOfEnd` (next Cairo midnight in UTC), date columns `<= asOfDate`; inventory + cheques are current-only and flagged `current_only` (never a fake historical figure). GL side = posted lines only, signed by normal balance. Branch filter mirrors F11.1 D8 (null-branch entries only unfiltered; opening balances excluded under a branch filter; custody/employee rows `unavailable` under a branch filter since those ledgers carry no branch). Per-account cash balances gated on `cash_account.view_balances` for THAT account (restricted → null). Exceptions are CURRENT-state, 6 types: missing_posting, duplicate_posting (same document number AND an identical line set — an advance and its repayments deliberately share ADV-0001, so a shared number alone is NOT a duplicate), orphan_allocation, allocation_exceeds_payment, reversed_payment_open_journal, wrong_branch_mapping. The center is read-only (GET only, no mutation route, no new permission — gates on `reports.view`). D6 FIX: `CashReconciliationsController::show` now bounds movements by the Cairo-day UTC range from `DayCloseService::dayBounds` (was `whereDate` on a UTC timestamp — the F10.3 residual; a 00:30 Cairo movement = 22:30 UTC the day before now lands on the right day). UI: `Accounting/Reconciliation/Index.vue` (as-of + branch filter, rows table, exceptions list). Verified figures (as of Dec 9): receivables 20, payables 20, inventory 18, customer advances 100, supplier advances 50, cheques 40/40, cashbox 430, bank 0, custody 70, employee advances 60, total variance 0; the Dec 5 view excludes Dec 8 documents (receivables 10, cashbox 420). E11.3, E11.4, E11.5 verified. Tests: `tests/Feature/Business/ReconciliationCenterTest.php` (14 tests, 261 assertions) + deliberate-failure proof (disabling the duplicate-posting check fails its test; restored → green). Bugs found + fixed mid-build: (1) the purchase-invoice post already receives stock — a manual stock receipt double-counted inventory (78 vs GL 18); (2) employee-advance repayments are dated on `EmployeeAdvanceRepayment.repaid_at`, not on installments' `paid_at` (set only when an installment is FULLY paid); (3) query-string `branch_id` arrives as a string — cast in the controller; (4) the Inertia `movements` prop is a Collection, not an array.

Verification: Pest 1261 passed (11444 assertions); Pint PASS 1294; PHPStan OK L6; ESLint 0 errors (20 pre-existing warnings); Prettier clean; vue-tsc clean; Vitest 24 passed; Vite build 4.34s; `migrate:fresh --seed` clean (201 migrations, no new migration). Residuals (plan §6): no statement import/match (F11.4); inventory + cheques current-only for past as-of dates; allocation reversals after the as-of date are not unwound (D8); no scheduled runs or stored snapshots (computed live); base currency only; no export of the center page. Gates unchanged: Phase 4 OPEN (accountant TBD — must be named before the Phase 11/12 gate sign-offs), Alpha Pilot explicitly OPEN and blocked. Next: F11.4 bank & wallet statement reconciliation.

## 135. F11.4 Bank & wallet statement reconciliation — DONE (4 Dec 2026 ~13:25 EET)

Fourth feature of Phase 11 (per Hady's 05:12 decision). Plan `docs/phase11/04-f11.4-plan.md`. NEW `BankStatement` + `BankStatementItem` + `BankStatementMatch` (migrations 000199–000201; both match uniques enforce one-to-one). Import (D1): CSV `date,reference,description,amount` via native `fgetcsv` (BOM-tolerant, parentheses mean negative); the stated closing must equal opening + Σ lines (D5) and the period must not overlap another statement for the same account (D10); import posts NOTHING. Manual line entry on a draft statement (D2). Manual match (D3/D4): one line ↔ one movement, picked by the user (candidates listed — same account, same signed amount, ±3 days — never pre-selected); refused unless the movement is posted, same business + same cash account, and its signed amount EQUALS the line amount exactly (a bank fee of 98 against a 100 movement cannot be matched — the remedy is recording the fee as its own movement first); no auto-match anywhere. Unmatch allowed in draft. Complete (D8/D11): refused while any line is unmatched or while opening + Σ lines ≠ stated closing; a completed statement is read-only, no reopen. New permission `bank_statement.manage` (owner/manager/accountant — catalog + templates + backfill 000202); view gates on `cash_account.view_ledger` for THAT account. Report `unmatched_statement_items` is now a runner (was 'unavailable'): unmatched statement lines + posted movements on bank/wallet-type accounts with no match in the period (cashbox excluded — its reconciliation is the count workflow). UI: `Business/BankStatements/{Index,Create,Show}.vue`. Verified figures: a statement with lines +100 / −50 ties to the stated closing 50; the unmatched report shows 2 lines + 2 bank movements with totals 50/50 and never the 500 cashbox movement; matching the +100 line drops the report to 2 rows. Tests: `tests/Feature/Business/BankStatementReconciliationTest.php` (14 tests, 87 assertions) + deliberate-failure proof (disabling the equal-amount guard fails the fee test; restored → green). Bugs found + fixed mid-build: (1) Carbon 3 `createFromFormat` THROWS on a bad format instead of returning false — the CSV date parse is now guarded; (2) a child Action may not narrow `handle()` to `: void` — the base declares `: mixed`, and a `mixed` return must be explicit (`return null`); (3) `postJson` cannot carry a file — the import endpoint is tested with multipart `post()` + `assertSessionHasErrors`. The ReportTest/FraudReportTest unavailable-list assertions were updated in place (`unmatched_statement_items` is a runner now).

Verification: Pest 1275 passed (11537 assertions); Pint PASS 1313; PHPStan OK L6; ESLint 0 errors (20 pre-existing warnings); Prettier clean; vue-tsc clean; Vitest 24 passed; Vite build 5.09s; `migrate:fresh --seed` clean (202 migrations). Residuals (plan §7): XLSX statement import (CSV only in v1); no auto-match and no fuzzy matching (deliberate); no statement-line edit/delete; no reopen of a completed statement; base currency only; no scheduled import. Gates unchanged: Phase 4 OPEN (accountant TBD — must be named before the Phase 11/12 gate sign-offs), Alpha Pilot explicitly OPEN and blocked. Next: F11.5 fixed assets + depreciation — Roadmap says "build if owner confirms need", so it goes to Hady before building; F11.6 estimate labelling after that.

## 136. F11.5 Fixed assets + straight-line depreciation — DONE (4 Dec 2026 ~14:00 EET)

Fifth feature of Phase 11 (per Hady's 05:12 decision; owner confirmed the need 4 Dec 2026 ~13:26 EET by tapping the option on the F11.4 report — the Roadmap's "build if owner confirms need" condition is met). Plan `docs/phase11/05-f11.5-plan.md`. NEW `FixedAsset` + `FixedAssetDepreciation` (migrations 000203–000205 incl. permission + chart backfill). Chart +8 accounts (52 → 60/business): group 1600, leaves 1610 vehicles / 1620 equipment / 1630 furniture / 1640 computers, 1690 accumulated depreciation (credit-normal contra), 5310 depreciation expense, 5320 disposal loss; 3 new roles → mappings 38 → 41. Register: ONE journal (FAS-####) Dr asset leaf / Cr cash GL or Cr payables 2110 (credit); cost > 0, life ≥ 1 month, 0 ≤ salvage < cost. Depreciation: straight-line monthly slice (cost − salvage)/life at 4dp half-up, last month takes the remainder; starts the month AFTER acquisition; only PAST months; ONE journal per asset per month (DEP-####, row id as source_id) Dr 5310 / Cr 1690; a second run in the same month posts nothing. Disposal: ONE journal (DIS-####) Dr 1690 + Dr cash GL + Dr 5320 loss / Cr asset leaf, Cr 4500 gain; book value as of the last POSTED depreciation; refuses already-disposed and disposal before acquisition. Book value computed, never stored. Cash legs also write `CashAccountMovement` rows (new types `asset_purchase` / `asset_disposal`) in the same transaction as the journal, and the two types got their own day-close categories (`asset_purchases` / `asset_disposals`, 19 → 21). Command `assets:depreciate` runs monthly on the 1st at 02:00 for the previous Cairo month. Permissions `fixed_assets.view` + `fixed_assets.manage` (owner/manager/accountant). UI: `Accounting/FixedAssets/{Index,Create,Show}.vue` with the full depreciation schedule on Show. Verified figures: 1200/12 → 100/month; 1000/3 → 333.3333 + 333.3333 + 333.3334 with the asset fully depreciated after the last slice; disposal loss 1200/300/700 → Dr 1690 300 + Dr 1120 700 + Dr 5320 200 / Cr 1620 1200; disposal gain 1200/600/900 → Dr 1690 600 + Dr 1120 900 / Cr 1620 1200 + Cr 4500 300; BS as of Mar 31: 1620 = 1200.0000, 1690 = −100.0000 (the credit-normal contra subtracts through type signing — no statement change needed); CF Jan investing = −1200.0000. Tests: `tests/Feature/Business/FixedAssetsTest.php` (15 tests, 118 assertions) + deliberate-failure proof (breaking the last-month remainder rule fails the 1000/3 test; restored → green).

Verification: Pest 1290 passed (11679 assertions); Pint PASS 1332; PHPStan OK L6; ESLint 0 errors (20 pre-existing warnings); Prettier clean; vue-tsc clean; Vitest 24 passed; Vite build 4.24s; `migrate:fresh --seed` clean (208 migrations). First full-suite run failed 12 tests — both causes were my own follow-through gaps, not the feature: the chart count is 60 not 59 (the 1600 group itself counts), and the two new movement types had no day-close category (the exhaustive `forMovementType` map throws on unmapped types). Fixed (plan §6), second run green. Residuals (plan §7): no revaluation / declining-balance / component depreciation / impairment; no categories beyond the four fixed ones; no per-asset custom GL accounts; no pro-rata partial months; no barcode/serial tracking or maintenance log. Gates unchanged: Phase 4 OPEN (accountant TBD — must be named before the Phase 11/12 gate sign-offs), Alpha Pilot explicitly OPEN and blocked. Next: F11.6 estimate labelling.

## 137. F11.6 Estimate labelling — DONE (4 Dec 2026 ~14:10 EET)

Sixth and last feature of Phase 11 (per Hady's 05:12 decision). Plan `docs/phase11/06-f11.6-plan.md`. NEW `EstimateService::draftsInPeriod` — counts draft sales invoices / purchase invoices / sales returns / purchase returns whose creation date (Cairo day, UTC bounds) falls in the viewed period, optionally scoped to a branch; purchase returns have no branch of their own and are attributed through their linked purchase invoice. NEW shared Vue badge `Components/EstimateBadge.vue` (amber, reason as tooltip) + `lang/ar|en/estimates.php` (6 keys each). The badge lands in 6 places: the generic report page (which covers the F11.1 statements) and the executive dashboard when drafts exist in the period; point-in-time snapshots (aging, slow movers, variances) carry NO badge — a draft changes nothing until it posts; the reconciliation center's `current_only` rows (inventory, cheques); the suggested-purchase list (static badge — live-computed quantities); and the owner digest, where `DigestBuilder` freezes `has_estimates` in the payload at send time and the mail + Show page render it (a digest never changes after sending). No new permission, no audit rows, no figures changed anywhere — labelling is display-only. Tests: `tests/Feature/Business/EstimateLabellingTest.php` (8 tests, 37 assertions) + deliberate-failure proof (forcing the draft filter to 'posted' fails the report test; restored → green).

Verification: Pest 1298 passed (11716 assertions); Pint PASS 1336; PHPStan OK L6; ESLint 0 errors (20 pre-existing warnings); Prettier clean; vue-tsc clean; Vitest 24 passed; Vite build 4.37s; `migrate:fresh --seed` clean (208 migrations, none added). Residuals (plan §4): no estimate *values* (no forecasting); no labelling of quotations/orders (explicitly non-postings); a draft created outside the viewed period never triggers the badge. **Phase 11 is now COMPLETE (F11.1–F11.6).** Its gate — trial balance balances; all sub-ledgers and cash/wallet accounts tie to journal lines — is met by the F11.1–F11.6 verification, but the gate review itself still needs the accountant reviewer (TBD) before sign-off, per Q14. Gates unchanged: Phase 4 OPEN (accountant TBD — must be named before the Phase 11/12 gate sign-offs), Alpha Pilot explicitly OPEN and blocked. Next: Phase 12, starting F12.1.

## 138. F12.1 Localization QA — DONE (4 Dec 2026 ~14:20 EET)

First feature of Phase 12 (per Hady's 05:12 decision). Plan `docs/phase12/01-f12.1-plan.md`. NEW `LocalizationAuditTest` (7 tests, ~6500 assertions) — the lasting guard, pure file scans + one HTTP round-trip, no database: lang parity (45 files each, same key sets, non-empty values); every static `$t` key in Vue/TS exists in both locales; dynamic families resolve against their source of truth (`reports.title_*` × 62 registry ids, `reconciliation.status_*`/`exc_type_*` from the service source, `day_close.category_*` × 21); every static `trans()`/`__()` key in PHP/Blade exists in both locales; no physical direction utilities anywhere in `resources/js`; every button in Layouts + `components/ui` carries text or an `aria-label`; `GET /` renders `dir="rtl"` in Arabic and `dir="ltr"` after switching to English. The audit found and fixed **13 genuinely missing keys** that were rendering as raw keys on screen: `app.delete`, `app.currency`, `app.branch`, `app.none`, `app.actions.show`, `app.actions.delete`, `app.actions.filter`, `purchasing.total`, `payments.method_unsupported`, `payments.cash_account_foreign` (plus `app.remove` usage fixed to the existing `app.actions.remove`). Verified by inspection, no code change needed: RTL foundation (`<html dir>` by locale + shared `dir` prop + logical Tailwind properties), `format.ts` routes every `Intl.*` call through the app locale (ar-EG/en-GB) with the existing `format.test.ts` locking it, the POS footer already lists all five shortcuts (F2/F4/F6/F9/Esc), and login/reset/2FA/profile forms all carry `<label>` elements.

Verification: Pest 1305 passed (18192 assertions); Pint PASS 1336; PHPStan OK L6; ESLint 0 errors (5 warnings); Prettier clean; vue-tsc clean; Vitest 24 passed; Vite build 6.17s; `migrate:fresh --seed` clean (208 migrations, none added). Deliberate-failure proof: deleting `app.delete` from the EN file fails the audit test naming the key and its files; restored → green. Residuals (plan §5): the audit scans source, not rendered pixels — a visually broken RTL layout still needs eyes on a real device; print preview is E12.2 (F12.2); the user manual incl. a shortcuts chapter lands in F12.7. Gates unchanged: Phase 4 OPEN (accountant TBD), Alpha Pilot explicitly OPEN and blocked. Next: F12.2 printing.

## 139. F12.2 Printing — DONE (4 Dec 2026 ~15:30 EET)

Second feature of Phase 12 (per Hady's 05:12 decision). Plan `docs/phase12/02-f12.2-plan.md`. NEW A4 invoice print (`sales/invoices/print.blade.php`, route `businesses.sales.invoices.print`): logo header when set, invoice number/status/date, branch, customer, salesperson, lines table with discount + tax per line, totals, paid vs outstanding, a payments table (split method + destination account name + masked identifier), notes, footer text, `@page A4`. NEW 80 mm thermal receipt (`sales/invoices/receipt.blade.php`, route `businesses.sales.invoices.receipt`): `@page { size: 80mm auto }`, Cairo date/time, cashier, compact lines, totals, one line per payment split with the method + destination account name + its `masked_identifier` (e.g. `•••• 1234` — a full card number can never appear, the creation action rejects 13–19 digit runs), paid total, `change_due` when overpaid, outstanding when any, footer text. A draft invoice's receipt is refused (422); a cancelled invoice's receipt prints with a ملغى line. Both controller methods share a new private `paymentsFor()` (also reused by `show()`). Print + Receipt links on the invoice page (receipt link only when posted). NEW template settings (migration 000206): `print_footer_text` + `print_logo_path` on `business_settings`; logo upload (png/jpg ≤ 2 MB) stored on the public disk with the old file deleted on replace; both fields in Fillable/casts/@property, controller edit-props, request rules, and a new Printing section in Settings Edit.vue; settings update stays owner-gated. Statements print fixed: `PartyShow.vue` gains `@media print` CSS hiding the app header/footer and the print button + `@page A4` (it printed the whole shell before). Not rebuilt: the quotation/order/return/warranty/day-close blades and barcode labels — verified present. No new permission; printing is a read (no audit rows). Tests: `tests/Feature/Business/PrintingTest.php` (8 tests, 70 assertions) + deliberate-failure proof (100 mm `@page` fails the 80 mm test; restored → green).

Verification: Pest 1313 passed (18288 assertions); Pint PASS 1339; PHPStan OK L6; ESLint 0 errors (6 warnings); Prettier clean; vue-tsc clean; Vitest 24 passed; Vite build 5.48s; `migrate:fresh --seed` clean (209 migrations). Residuals (plan §5): old print blades do not render footer/logo; no logo on the 80 mm receipt; no re-print counter or print audit rows; 80 mm width is CSS (physical cut depends on the printer driver); no logo removal affordance yet. Gates unchanged: Phase 4 OPEN (accountant TBD), Alpha Pilot explicitly OPEN and blocked. Next: F12.3 sharing.

## 140. F12.3 Sharing — DONE (4 Dec 2026 ~15:55 EET)

Third feature of Phase 12 (per Hady's 05:12 decision). Plan `docs/phase12/03-f12.3-plan.md`. NEW `DocumentPdfService` (mPDF 8.3, same config as F10.4 — UTF-8, XB Riyaz): renders Blade HTML to a tmp PDF the caller downloads then deletes. NEW PDF downloads: invoice (`businesses.sales.invoices.pdf` — shares a new private `printData()` loader with `print()`; the A4 print Blade renders with `$pdf = true` so the logo resolves to the absolute public-disk path and the Print button hides), quotation (`businesses.sales.quotations.pdf`, same pattern), statement (`businesses.parties.statement.pdf` — new server-side Blade: party, period, opening, lines with running balance, closing). All download as `{document_number}.pdf` / `statement-{code}-{from}_{to}.pdf` (`application/pdf`, `deleteFileAfterSend`). NEW WhatsApp click-to-send links (never auto-sent): invoice page `whatsappUrl` (number — business — total — outstanding — status; null without a phone) + link next to the print links; statement page `whatsappUrl` (party — period — closing balance) + link next to the print button; the quotation link already existed (F8.7) — verified in tests. PDF + WhatsApp links added on QuotationShow.vue and PartyShow.vue. No new permission; PDFs are reads gated on `view` / `viewAny`. Tests: `tests/Feature/Business/SharingTest.php` (10 tests, 81 assertions) + deliberate-failure proof (renaming the statement PDF prefix fails the download test; restored → green).

Verification: Pest 1323 passed (18379 assertions); Pint PASS 1341; PHPStan OK L6; ESLint 0 errors (6 warnings); Prettier clean; vue-tsc clean; Vitest 24 passed; Vite build 6.37s; `migrate:fresh --seed` clean (209 migrations, none added). Pre-existing bug FIXED in this feature: `PartyStatementService::forParty` compared document timestamps against the `to` date at midnight, silently dropping every document issued after midnight on the `to` day — the range now compares calendar dates (Parties suite 36 passed). Residuals (plan §5): PDF is a fresh render per download (no cache/store); WhatsApp text is a summary, not the document; the PDF layout is the A4 print layout (mPDF CSS subset). Gates unchanged: Phase 4 OPEN (accountant TBD), Alpha Pilot explicitly OPEN and blocked. Next: F12.4 attachments UI.

## 141. F12.4 Attachments UI — DONE (4 Dec 2026 ~16:20 EET)

Fourth feature of Phase 12 (per Hady's 05:12 decision). Plan `docs/phase12/04-f12.4-plan.md`. The F2.7 backend already existed — this feature wired the three missing record pages to it. NEW `attachments()` MorphMany on `Payment` + `InternalTransfer` (mirrors Cheque/Expense); NEW `AttachmentPolicy::deleteAny(User, Business)` (checks `attachments.delete` — needed because `delete` takes a row and the show pages need the answer before any row exists). NEW `attach` + `destroyAttachment` on `PaymentsController` (gates record `view` + upload/delete, row scoped by business + attachable_type + id), `InternalTransfersController` (same), `SupplierRmasController` (gates record `update` + upload/delete). Routes: `businesses.payments.attachments.store`/`.destroy`, `businesses.internal-transfers.attachments.store`/`.destroy`, `businesses.purchasing.rmas.attachments.store`/`.destroy`. Vue: attachments section (list + ✕ delete + upload form) on Payments/Show.vue, InternalTransfers/Show.vue (both before `<LinkedRecords>`), RmaShow.vue (delete buttons in the existing list + upload form under it, visible even when the list is empty). Show pages carry TWO props `canUpload`/`canDelete` (owner all; manager view+upload, no delete; accountant view only; cashier neither) — better than the purchase-invoice page's single `canManage`, which shows managers a delete button that 403s. Lang added: `payments.attachments`/`upload_attachment`, `internal_transfers.attachments`/`upload_attachment` (ar+en); RMA reuses `attachments.title` + `purchasing.upload_attachment`. No new migration, no new permission. Tests: `tests/Feature/Business/AttachmentsUiTest.php` (8 tests, 80 assertions) + deliberate-failure proof (scoping the transfer destroy query to `Payment::class` fails the transfer delete test; restored → green).

Verification: Pest 1331 passed (18467 assertions); Pint PASS 1342; PHPStan OK L6; ESLint 0 errors (6 warnings); Prettier clean; vue-tsc clean; Vitest 24 passed; Vite build 4.42s; `migrate:fresh --seed` clean (209 migrations, none added). PHP wiped an 8th time during the test run (8.3.6) — restored via the pounce script in ~17s (8.4.28, gd+zip verified). Residuals (plan §5): expenses/cheques still have no per-record delete button (delete via the generic attachments index); no attachment preview (images/PDFs download, do not render inline); no per-record attachment count badge on index pages. Gates unchanged: Phase 4 OPEN (accountant TBD), Alpha Pilot explicitly OPEN and blocked. Next: F12.5 owner PWA read-only.

## 142. F12.5 Owner mobile view (PWA, read-only) — DONE (4 Dec 2026 ~19:10 EET)

Fifth feature of Phase 12 (per Hady's 05:12 decision). Plan `docs/phase12/05-f12.5-plan.md`. NEW installable PWA shell (hand-rolled, no new dependency): static `public/manifest.webmanifest` (DukkanOS, standalone, start_url /, theme #101820, icons /pwa/icon-192.png + /pwa/icon-512.png) + static `public/sw.js` (skipWaiting + clients.claim; cache-first ONLY for immutable /build/assets/* and the two icon routes, network-only for everything else) + `PwaFilesController` serving the manifest and worker with the right content types for setups where the web server does not serve public/ first. Icons are NOT committed PNGs (the snapshot is text-only): `PwaIconController` renders them on demand with GD (navy square + cyan bolt, no text) at `GET /pwa/icon-{192,512}.png` and caches them on the public disk. NEW mobile owner home `GET /businesses/{business}/mobile` (`businesses.mobile.show`, gates `dashboard.view`, `MobileHomeController` + `Business/MobileHome.vue`): today's KPIs via DashboardService, open alerts top 5, pending internal transfers with the approve button, recent approved price overrides read-only, links to the full dashboard/alerts/reports. Lang `mobile.*` (ar+en). The ONLY write the page exposes is the transfer approve POST. No new migration, no new permission. Tests: `tests/Feature/Business/PwaOwnerViewTest.php` (8 tests, 76 assertions) + deliberate-failure proof (manifest display browser fails the manifest test; restored → green).

Verification: Pest 1339 passed (18590 assertions); Pint PASS 1348; PHPStan OK L6; ESLint 0 errors (21 warnings — all pre-existing in files this feature did not touch; MobileHome.vue + sw.js are clean); Prettier clean; vue-tsc clean; Vitest 24 passed; Vite build 4.46s; `migrate:fresh --seed` clean (209 migrations, none added). **E1.9 REFINEMENT (spec conflict, resolved with the intent preserved):** the F1.7 guard `BrowserStorageTest` forbade ANY service-worker file and ANY serviceWorker reference — but E12.4 requires an installable PWA, which needs a worker. The guard now bans the worker from holding AUTHORITATIVE data instead of banning the worker: the SW exists but caches only assets/icons (asserted), and the single registration in app.blade.php is the only permitted serviceWorker reference (asserted, count == 1). **D-pending resolved:** discount approval is inline at the POS (F8.5) — no pending discount inbox exists and no decide endpoint was added (`ApprovalService::decide` has no HTTP route by design). **Correction:** the cashier DOES hold `dashboard.view` (RoleTemplates line 577) — the F10.1 notes were wrong; the cashier can open the mobile page but the approve gate refuses them. PHP wiped a 9th time (no php binary at all) — restored via the pounce script in ~16s (8.4.28, gd+zip verified). Residuals (plan §5): no push notifications; no offline mode; no offline fallback page; icons are a geometric mark; the install prompt is the browser's own. Gates unchanged: Phase 4 OPEN (accountant TBD), Alpha Pilot explicitly OPEN and blocked. Next: F12.6 offline tolerance & LAN ADR.

## 143. F12.6 Offline tolerance & LAN ADR — DONE (4 Dec 2026 ~19:20 EET)

Sixth feature of Phase 12 (per Hady's 05:12 decision). Plan `docs/phase12/06-f12.6-plan.md`. NEW connectivity indicator: `useConnectivity` composable + `ConnectivityBanner` (red strip while offline) mounted once in `AppLayout`. **The fix — stable idempotency key per draft:** `Pos.vue::confirmCheckout()` regenerated `crypto.randomUUID()` on EVERY attempt, so a retry after a lost response sent a NEW key and the server answered 422 `post_conflict` instead of returning the posted sale — the safe-replay path in `CheckoutSaleAction` was unreachable from the UI. The key is now minted in `openCheckout()` only when the draft changes, kept across retries, and minted again only for a new cart or a new draft. NEW submit states: `checkoutState` idle → submitting → failed, with a pending message, a failed state + RETRY button (same key) on a network error, and the success path only in `onSuccess` — the UI never claims the sale posted until the server confirms. Unsent-cart protection verified: the cart is a server-side draft; `saveCart()` already retries safely (PUT to the same draft id) — a test now proves the draft PUT is idempotent. NEW `docs/adr/ADR-015-lan-onprem.md` (short decision record: Q16/G11 already decided VDSL + hotspot fallback, so no LAN/on-prem ADR was needed — cloud default stands, 4G router is the cheaper next step, revisit trigger is a repeated dual failure). Lang `connectivity.*` (ar+en). No new migration, no new permission. Tests: `ConnectivityToleranceTest.php` (4 tests, 30 assertions) + `useConnectivity.test.ts` (2 tests) + deliberate-failure proof (reintroducing the old `randomUUID()` line fails the source-scan test; restored → green).

Verification: Pest 1343 passed (18635 assertions); Pint PASS 1351; PHPStan OK L6; ESLint 0 errors (21 warnings — all pre-existing); Prettier clean; vue-tsc clean; Vitest 26 passed; Vite build 4.43s; `migrate:fresh --seed` clean (209 migrations, none added). **E12.5 verified.** Inertia finding: `form.post()` returns NOTHING, so there is no promise to `.catch()` — the network-failure hook is the distinct visit event `onNetworkError`; `onError` is only for validation errors. Residuals (plan §5): a page reload while offline loses the unsent local cart edits (the server draft is intact); the indicator is the browser's view of connectivity, not a server heartbeat; no queued submissions — a failed checkout waits for the user to press retry. Gates unchanged: Phase 4 OPEN (accountant TBD), Alpha Pilot explicitly OPEN and blocked. Next: F12.7 onboarding & training.

## 144. F12.7 Onboarding & training — DONE (4 Dec 2026 ~19:30 EET)

Seventh feature of Phase 12 (per Hady's 05:12 decision). Plan `docs/phase12/07-f12.7-plan.md`. NEW sandbox (training) mode: `businesses.is_sandbox` (migration 000207) — a sandbox is a separate business, so tenant scoping isolates its documents from every live business by construction; marked with an amber training banner on every page (new shared `sandboxBusiness` prop) + a badge on the businesses index + a training checkbox on the create form. NEW `SeedDemoDataAction` (owner-only, `POST /businesses/{business}/demo-data`): chart + mappings + 2026 periods + 14% tax rate + branch + warehouse + category + unit + 5 demo products with Retail prices and stock + 2 customers + 1 supplier + cashbox (opening 5000) + bank account (opening 20000) + one POSTED sale (total 142.50, real journals + payment) + one draft left for the trainee — all through the same Actions the controllers use; refuses a live business and refuses a second run. NEW `SetupChecklistService` (8 steps computed from LIVE state, never stored booleans) + `Business/SetupChecklist.vue` (`GET /businesses/{business}/setup`). NEW Arabic-first user manual `Help/Manual.vue` (`GET /help/manual`, 8 sections from `manual.*` lang keys ar+en) + a Help link in the header + hint lines on the POS page and the dashboard. Digest guard (E12.6): `digest:send` skips sandbox businesses and the manual send-now refuses them. Tests: `OnboardingTrainingTest.php` (8 tests, 78 assertions) + deliberate-failure proof (removing the `is_sandbox` guard fails the live-business refusal test; restored → green).

Verification: Pest 1351 passed (18807 assertions); Pint PASS 1359; PHPStan OK L6; ESLint 0 errors (21 warnings — all pre-existing); Prettier clean; vue-tsc clean; Vitest 26 passed; Vite build 4.67s; `migrate:fresh --seed` clean (210 migrations, 1 added). **E12.6 verified.** Build correction: the seeder assumed default payment methods exist — a factory-built business has none (only CreateBusinessAction seeds them), so `firstOrFail()` on the cash method 404'd; the seeder now calls the idempotent `SeedDefaultPaymentMethodsAction` first. Residuals (plan §5): no sandbox reset button; the manual is text sections, not videos, with no PDF export; the demo catalog uses generic electrical-supplies items; the checklist covers setup state, not data quality (F12.8). Gates unchanged: Phase 4 OPEN (accountant TBD), Alpha Pilot explicitly OPEN and blocked. Next: F12.8 data quality tools.

## 145. F12.8 Data quality tools — DONE (4 Dec 2026 ~20:00 EET)

Eighth feature of Phase 12 (per Hady's 05:12 decision). Plan `docs/phase12/08-f12.8-plan.md`. NEW duplicate-customer detection + merge: `CustomerDuplicateService` (same normalized phone or same normalized name, active customers only) + `MergeCustomerAction` (mirrors the F3.6 product merge — the duplicate is archived with `merged_into_customer_id` (migration 000208) and one audit row; NO document is touched). The merge REFUSES a duplicate with an open balance (outstanding posted invoices or a non-zero opening balance) because the receivables sub-ledger is document-based: a GL transfer journal would not move the outstanding, and rewriting `customer_id` on posted invoices would be a history rewrite — the balance must be collected or settled first. NEW data-quality page (`GET /businesses/{business}/data-quality`) with Keep A / Keep B buttons. NEW opening-balances CSV import wizard: `gl_account_code,side,amount` → preview (row-level errors, totals, the equity plug, a warning when an opening entry was already posted) → one-time-token confirm posting via `PostOpeningBalancesAction`. NEW bulk edit customers (group, credit limit, payment terms, status; never archived, never the walk-in; all-or-nothing, one audit row per customer) + checkboxes and a panel on the customers index. Tests: `DataQualityTest.php` (7 tests, 94 assertions) + deliberate-failure proof (removing the open-balance guard fails the refusal test; restored → green).

Verification: Pest 1358 passed (18993 assertions); Pint PASS 1370; PHPStan OK L6; ESLint 0 errors (21 warnings — all pre-existing); Prettier clean; vue-tsc clean; Vitest 26 passed; Vite build 4.42s; `migrate:fresh --seed` clean (211 migrations, 1 added). Residuals (plan §5): a duplicate with an open balance cannot merge until collected/settled; the wizard imports GL lines only; no supplier duplicate merge; the data-quality page lists customer pairs only. Gates unchanged: Phase 4 OPEN (accountant TBD), Alpha Pilot explicitly OPEN and blocked. Next: F12.9 security hardening.

## 146. F12.9 Security hardening — DONE (4 Dec 2026 ~20:35 EET)

Ninth feature of Phase 12 (per Hady's 05:12 decision). Plan `docs/phase12/09-f12.9-plan.md`. NEW `SecureHeaders` middleware (X-Frame-Options DENY, X-Content-Type-Options nosniff, Referrer-Policy strict-origin-when-cross-origin, Permissions-Policy camera/mic/geolocation off) on every web response. Rate limits where no application-level throttle exists: `two-factor-confirm` (5/min, IP+user) + `password-reset` (5/min, IP+email). File-upload hardening gaps closed: row ceilings in the two CSV parsers — opening import 500 rows, bank statement 2000 rows. Dependency audit: `composer audit --locked` — no advisories; `npm audit` runs in CI (the VM proxy blocks the audit endpoint). Secrets scan: a test scans every tracked file for secret patterns and asserts `.env` is not tracked. NEW penetration-style `SecurityHardeningTest` (8 tests, 42 assertions): headers, rate limit per email, foreign-business 404s, foreign warehouse/cash-account refusals, cashier 403, 2FA enrollment redirect, upload abuse (double extension, PHP content, oversized image) → 422, secrets scan. **E12.7 verified.** Real finding during verification: login and the 2FA challenge already throttle inside their actions (5/60s per email+IP, localized lockout + audit row) — the first middleware limiters broke the two pre-existing throttle tests and were removed from those routes.

Verification: Pest 1366 passed (19039 assertions); Pint PASS 1372; PHPStan OK L6; ESLint 0 errors (21 warnings — all pre-existing); Prettier clean; vue-tsc clean; Vitest 26 passed; Vite build 4.11s; `migrate:fresh --seed` clean (211 migrations, none added). Residuals (plan §5): no CSP (Phase 16); no WAF; no account lockout; `npm audit` in CI only. Gates unchanged: Phase 4 OPEN (accountant TBD), Alpha Pilot explicitly OPEN and blocked. Next: F12.10 PDPL.

## 147. F12.10 Data protection (Egypt PDPL) — DONE, E12.8 OPEN (4 Dec 2026 ~21:10 EET)

Tenth feature of Phase 12 (per Hady's 05:12 decision). Plan `docs/phase12/10-f12.10-plan.md`. Data inventory (`docs/privacy/data-inventory.md`, 7 sections). Privacy notice page (`GET /businesses/{business}/privacy`, ar+en) with the shop name, what is collected and why, rights, the marketing rule, the retention period from settings, and a "pending legal review" note; linked from the business Show page. Marketing consent flag on customers (migration 000209; create/edit checkbox, show-page display, included in the export); no marketing sender exists yet — any future sender must gate on the flag. Customer data export (one JSON document: customer + contacts + addresses + invoices + payments + returns + warranties + collection promises; `parties.export_customer_data`, owner/manager/accountant; audited). Anonymization on request (`AnonymizeCustomerAction`: identity removed, contacts/addresses deleted, status archived; the posted invoices/journals/payments stay and keep pointing at the row; the audit row carries no personal data; refused with an open balance, for the walk-in, or when already archived; `parties.anonymize_customer`, owner only). Access logging: every full customer-record view writes `parties.customer_accessed`. Retention policy: `BusinessSettings.data_retention_years` (migration 000210, default 5, 1–10). Permissions backfill migration 000211. Tests: `DataProtectionTest.php` (6 tests, 74 assertions) + deliberate-failure proof (removing the open-balance guard fails the refusal test; restored → green).

Verification: Pest 1372 passed (19176 assertions); Pint PASS 1380; PHPStan OK L6; ESLint 0 errors (21 warnings — all pre-existing); Prettier clean; vue-tsc clean; Vitest 26 passed; Vite build 4.96s; `migrate:fresh --seed` clean (214 migrations, 3 added). **E12.8 stays OPEN: the mechanics are built and tested, but the gate needs qualified legal counsel to review the inventory, the notice text, the consent rule, the access logs, the retention period, and the export/anonymization workflow. No legal-compliance claim is made anywhere.** The accountant reviewer (Phase 4/11/12 sign-offs) is still TBD. Gates unchanged: Phase 4 OPEN, Alpha Pilot explicitly OPEN and blocked. Next: F12.11 hourly encrypted backups + retention + restore workflow.

## 148. F12.11 Hourly encrypted backups + retention + restore — DONE (4 Dec 2026 ~22:40 EET)

Eleventh feature of Phase 12 (per Hady's 05:12 decision). Plan `docs/phase12/11-f12.11-plan.md`. NEW backup engine: `BackupSnapshotService` (tenant tables = every table with a `business_id` column, minus `backup_points`/`backup_restores`; the whole tenant read inside one transaction, with a manifest of per-table row counts and attachment sha256s) + `BackupRunner` (a distributed lock per tenant-hour, the `(business_id, intended_at)` unique key as the idempotency guarantee; ZIP → tenant-key encryption → sha256 → upload → re-read and verify the checksum → retention prune; any failure marks the point `failed` with the reason) + `BackupKeyService` (the tenant key is derived at runtime from the raw APP_KEY via HKDF — no key material is stored anywhere and no key travels with the backup) + `BackupDestination` contract with `LocalBackupDestination` (local disk until R2/B2 is chosen) + `BackupRetentionService` (newest of each day = daily, newest of each month = monthly; keeps the newest 24 hourly + 30 daily + 12 monthly, never the newest known-good point — 30 hourly points over 30 hours → 26 kept, 4 deleted) + `BackupRestoreService` (preview with the RPO gap; staging verification in a scratch copy of the live database — decrypt, apply, reconcile row counts + attachment contents + a GL tie-out sample; production restore: staging first, a fresh forced pre-restore backup, the maintenance lock `businesses.restore_lock_at` (writes refused with 423, reads still work), one transactional restore, post-restore reconcile, auto-rollback to the pre-restore point on ANY failure, the lock always released) + `RunBackupsCommand` (`backups:run`, hourly schedule; a missed hour gets a `missed` point row, never a fabricated file, and the catch-up is the current hour's backup). NEW management center (`BackupController`: index with latest point / RPO gap / consecutive failures / restore history, Backup now, pause with an explicit RPO warning + audit row, resume, manual download, restore preview + confirm — restore is owner-only on top of `backup.manage`) + Vue `Business/Backups/Index.vue` + `RestorePreview.vue` + lang `backups.php` (ar+en) + migrations 000212–000216. Permissions `backup.view`/`backup.manage` (catalog + owner/manager templates + backfill migration 000216). The `backup_missed` alert rule is live now (critical, for holders of `backup.manage`), with the gap since the last successful backup in the title. Tests: `BackupTest.php` (13 tests, 73 assertions) + deliberate-failure proof (flipping the checksum comparison fails the valid-backup test; restored → green).

Verification: Pest 1385 passed (19335 assertions); Pint PASS 1400; PHPStan OK L6; ESLint 0 errors (21 warnings — all pre-existing); Prettier clean; vue-tsc clean; Vitest 26 passed; Vite build 4.56s; `migrate:fresh --seed` clean (219 migrations, 5 added). **E12.9–E12.21 verified.** Build corrections: `Schema::getTables()` returns arrays, not objects; SQLite ignores the foreign-key pragma inside a transaction, so the apply disables the keys BEFORE the transaction and falls back to a fixpoint apply (row-by-row retry) when already inside one — which also handles the self-referencing chart of accounts; the staging cleanup ran before the reconcile and is reordered; the staging reconcile checked attachment files on the live disk and now checks the snapshot's embedded contents (a file deleted after the backup must not fail the verification — restoring it is the point), while the post-restore reconcile still checks the live disk; the forced pre-restore backup shared the hourly point's storage path and overwrote it, so the path now carries the full timestamp and a forced point finds a free second; `Lock::acquire()` is not on the Lock contract (`->get()`); `diffInMinutes` is signed in Carbon 3 (both gaps use `abs()`). Full-suite fallout, both outdated expectations rather than regressions: the F10.5 AlertTest asserted `backup_missed` unavailable, and the CashAccountPermissionsTest asserted the manager does NOT hold `backup.manage` — both updated to the F12.11 reality. Residuals (plan §5): the destination is the local disk until R2/B2 is chosen (the contract is the seam); full-tenant restore only, no granular restore; the restore lock blocks writes, not reads; a pre-restore backup cannot bring back an attachment file that was already deleted before it (the snapshot skips missing files). Gates unchanged: Phase 4 OPEN (accountant TBD), Alpha Pilot explicitly OPEN and blocked — its hourly-backup pull-forward is now done, the accountant reviewer is still the blocker. Next: F12.12 Google Drive backup connector (stays disabled until its legal gate passes).

## 149. F12.12 Google Drive backup connector (strict legal gate) — DONE (4 Dec 2026 ~23:20 EET)

Twelfth feature of Phase 12 (per Hady's 05:12 decision). Plan `docs/phase12/12-f12.12-plan.md`. The connector is REAL code behind a CLOSED gate — it is NOT shipped, and no Drive integration is claimed anywhere. Built: `GoogleDriveBackupDestination` (the `BackupDestination` contract; the `{businessId}/{file}` path resolves the business + its connection + folder), `GoogleDriveHttpClient` (Drive REST API v3 over Laravel's HTTP client, no Google SDK; multipart upload, metadata/download/delete, quota; a 401 refreshes the token once and retries), `GoogleDriveOAuthService` (authorization URL with the narrowest scope `drive.file` + offline access + consent; code exchange → encrypted tokens + the `DukkanOS Backups/<Business Name>/` folder; disconnect revokes at Google and deletes the stored tokens while deleting NO Drive file; test upload round-trips a tiny file and deletes it), `DriveDestinationGate` (TWO locks: the deploy switch `BACKUP_DRIVE_ENABLED`, default false, AND a per-business recorded approval `BusinessSettings.drive_approval_ref` — either one alone still refuses), `DriveBackupCopyService` (after the local point succeeds, the same ciphertext is copied to the business's Drive folder; best-effort — any failure is audited and the local point stays succeeded), the `drive_connections` table (tokens encrypted at rest, never in the browser or logs; one-time OAuth state cached 10 minutes and verified on the callback), `backup_points.drive_file_id`/`drive_copied_at`, the Drive card on the backups center (gate text, approval field, connect/disconnect/test, folder, quota, last copy — no token field anywhere), and routes `businesses.backups.drive.*` (all owner-only on top of `backup.manage`). The runner calls the copy after every successful point; the restore NEVER reads from Drive.

Verification: Pest 1397 passed (19485 assertions); Pint PASS 1412; PHPStan OK L6; ESLint 0 errors (21 warnings — all pre-existing); Prettier clean; vue-tsc clean; Vitest 26 passed; Vite build 4.67s; `migrate:fresh --seed` clean (222 migrations, 3 added). **E12.22 verified** (the gate holds). E12.23 is NOT verified live — its live half is explicitly deferred until Google's written approval exists; the lifecycle is tested against a fake Drive client only. Tests: `DriveBackupTest.php` (12 tests, 102 assertions, with `DrvFakeDrive` — an in-memory fake Google that stores the uploaded bytes so a download returns exactly what was uploaded). Deliberate-failure proof: removing the gate check from the copy service fails the "closing the gate after connecting stops the copy" test; restored → green. (The first proof attempt — the "gate closed by default" test — did NOT fail: with no connection the connection check masked the missing gate; the "closing the gate" test is the one that proves the gate, and it was added for that reason.) Build corrections: the gate MUST read the settings with a fresh query (`settings()->first()`), never the loaded relation — the factory's `SeedDefaultAlertRulesAction` loads `settings` onto the model at creation time, so a model loaded before the approval was recorded kept answering "no approval" forever; the HTTP client's `Request::header()` returns an array (PSR-7 `getHeader()`), never a string; Pint's `fully_qualified_strict_types` wants imported short names. Residuals (plan §5): the Google Cloud project, OAuth consent screen, client credentials and Google's written approval do NOT exist — the gate cannot be opened in production until they do; no live Drive verification has been run; Drive is an offsite copy only, never a restore source; single-shot multipart upload (large files need the resumable protocol — a later phase); no Drive quota alert rule yet; the copy is synchronous best-effort inside the hourly run. Gates unchanged: Phase 4 OPEN (accountant TBD), Alpha Pilot explicitly OPEN and blocked. Next: F12.13 Performance & observability.

## 150. F12.13 Performance & observability — DONE (4 Dec 2026 ~23:50 EET)

Thirteenth feature of Phase 12 (per Hady's 05:12 decision). Plan `docs/phase12/13-f12.13-plan.md`. Built: request IDs (`RequestId` middleware, first in the web group — honours a valid incoming `X-Request-Id`, otherwise mints a UUID; on every response including error pages); structured logs (a `json` channel with Monolog's `JsonFormatter` plus a `LogContextProcessor` that adds `request_id`/`business_id`/`user_id` to every record — enabled with `LOG_CHANNEL=json`; the default stack stays `single`); slow-query review (`DB::listen` over the configured threshold, default 500 ms, logging a structured `slow_query` warning with the SQL, the duration and the binding COUNT — never the binding values — plus a `SlowQueryRecorder` the benchmarks read); an extended `/health` (database PDO ping + cache probe + queue table reachable + disk free space against the configured minimum + backup freshness from the `health:last_backup_run` key touched by `backups:run` — a down serving check returns 503 `degraded`, while a stale backup is REPORTED but never flips the serving status); and the 1M-movements half of the load test (`inventory:benchmark-movements`, default 1,000,000, same pattern as the F3.4 search benchmark — dedicated benchmark business, batches of 1000, refuses production — measuring the ledger balance, the paginated movements list and the source lookup, 20 runs each, p50/p95/max plus the slow-query count observed). The 50k-products search benchmark already existed (F3.4). No latency target is asserted anywhere (the roadmap specifies none). `docs/observability.md` is the runbook.

Verification: Pest 1405 passed (19535 assertions); Pint PASS 1418; PHPStan OK L6; ESLint 0 errors (21 warnings — all pre-existing); Prettier clean; vue-tsc clean; Vitest 26 passed; Vite build 5.29s; `migrate:fresh --seed` clean (222 migrations, none added). **E12.24 verified** (both volumes load-tested on sqlite — indicative only; p95/slow queries reviewed; indexes verified; request IDs; structured logs; health checks; actionable error reporting via the request id + structured log). Tests: `PerformanceObservabilityTest.php` (8 tests, 50 assertions). Deliberate-failure proof: removing the RequestId middleware fails the request-id test; restored → green. Build corrections: the sales-invoice number unique is `sales_inv_branch_number_unique` (migration 000126 replaced it), not `sales_invoices_number_unique`; Symfony's `HeaderBag::get()` returns string|null, never an array (the middleware's is_array guard was dead code); the Pest `artisan()` helper matches one Mockery expectation per `doWrite` call, so two substrings on the same output line can never both match — the benchmark test uses `Artisan::call` + `Artisan::output()`; `Log::spy()` + `shouldHaveReceived` is invisible to PHPStan — the slow-query test swaps in a Monolog logger with a `TestHandler`. Residuals (plan §5): the sqlite benchmark numbers are indicative only — the MySQL 8.4 measurement at the roadmap volumes must be re-run on the live VPS before the Alpha gate; no latency target exists; no third-party error reporting (no Sentry account/DSN); no alert rule fires on slow queries yet; the `json` channel is opt-in. Gates unchanged: Phase 4 OPEN (accountant TBD), Alpha Pilot explicitly OPEN and blocked. Next: F12.14 Support process — the last feature of Phase 12.

## 151. F12.14 Support process — DONE (5 Dec 2026 ~00:05 EET)

Fourteenth and last feature of Phase 12 (per Hady's 05:12 decision). Plan `docs/phase12/14-f12.14-plan.md`. Built: the in-app bug report (`SupportReport` — title, description, the page, severity, status open → in_progress → resolved → closed; the request id (F12.13), the app version, the user agent, the reporter and the time captured automatically; stored in-app AND written to the structured log with the request id) + the reports queue (owner/manager only — `support.manage`; any member can file — `support.report`) + the pilot checklist (`PilotChecklistService`: seven LIVE items computed from real state — opening balances posted, a staff member enrolled, the support contact set, the accountant reviewer named, a successful backup within the last two hours, printing configured, the owner's 2FA — plus three owner ATTESTATIONS stored in `business_settings.pilot_attestations` with the timestamp + the user — the guide was read, the rollback was rehearsed, the discrepancy log is rehearsed; the page shows done/total and "ready to sign" when all are done) + the runbook (`docs/support/runbook.md` + the same procedures on the support center: incident response, backup/restore, rollback, the daily discrepancy log, escalation). New permissions `support.report` (all templates) + `support.manage` (owner/manager) — in the catalog, the template lists AND a backfill migration. The contact fields are edited on the support page (owner only), not on the settings form.

Verification: Pest 1412 passed (19809 assertions); Pint PASS 1432; PHPStan OK L6; ESLint 0 errors (21 warnings — all pre-existing); Prettier clean; vue-tsc clean; Vitest 26 passed; Vite build 4.48s; `migrate:fresh --seed` clean (225 migrations, 3 added: 000220–000222). **Phase 12 COMPLETE** (F12.1–F12.14). The pilot checklist tool is done; the Phase 12 gate itself stays OPEN pending the separate gate review (accountant sign-off, legal review). Tests: `SupportProcessTest.php` (7 tests, 117 assertions). Deliberate-failure proof: removing the `support.manage` check from the status-change action lets the cashier change a report's status; restored → green. Build corrections: `CashAccount` is `App\Modules\Business\Models\CashAccount`; `AuditLog` is `App\Models\AuditLog`; an Inertia page's rendered `$t` text is not in the response body — `assertSee` cannot see it (the runbook test asserts the component + that the lang keys resolve in both locales); PHPStan trusts the model's @property types (the `BackupPoint::$intended_at` null check and the attestation `isset`/`is_string` guards were dead code — restructured); Pest's `->not` cannot be chained after `->toBeString()` on a `trans()` expectation — separate expects. Residuals (plan §5): no external ticketing system and no email notification for new reports — the in-app queue is the inbox; the checklist's "signed" state is a report, not a gate decision — the Phase 12 gate stays open; the runbook procedures are rehearsed by humans, not automated. Gates unchanged: Phase 4 OPEN (accountant TBD), Alpha Pilot explicitly OPEN and blocked. Next: Phase 13 — withholding/stamp taxes & e-invoice (F13.1–F13.5), starting with F13.1 VAT returns & reconciliation. The ETA's current requirements must be verified before building the e-invoice parts.

## 152. F13.1 VAT returns & reconciliation — DONE (5 Dec 2026 ~00:20 EET)

First feature of Phase 13 (extends F3.9 — the tax engine was NOT reworked). Plan `docs/phase13/01-f13.1-plan.md`. Built: a new `Tax` module with `VatReturnService::compute`, which compares two INDEPENDENT sources — the tax sub-ledger (the documents' tax amounts and their tax event dates: invoices use posted_at; returns use their posting journal's date — a draft created in December and posted in January is a January tax event; expenses use incurred_at; cancelled sales invoices and cancelled expenses are negative in the cancellation period) vs the GL (the journal lines on vat_input 1510 / vat_output 2410, summed exactly like the F11 trial balance). The return shows output/input by source and by rate, the carry-forward (Article 22: input in excess of output carries to the next month, never refunded in the return), the net payable, the GL totals, the differences (tolerance 0.01), and the journal lines on the VAT accounts with no matching document (manual journals) as the explanation. The rate breakdown groups each document's tax under the rate in force at its event date (exact: one rate per business per date, and exempt/zero-rated lines contribute 0 tax). Filing (`FileVatReturnAction`) stores a frozen `VatReturn` row (unique per business + period) — a filed return never changes; a second filing is refused (422). The monthly period + the due date (the last day of the following month) follow the ETA rules verified 4 Dec 2026 (standard rate 14%, Law 67/2016 as amended; monthly Form 10; the deduction limited to the tax due with the excess carried forward). No rate is hardcoded anywhere. `tax.manage` (owner/manager/accountant, F3.9) gates viewing and filing — no new permission.

Verification: Pest 1418 passed (19947 assertions); Pint PASS 1442; PHPStan OK L6; ESLint 0 errors (21 warnings — all pre-existing); Prettier clean; vue-tsc clean; Vitest 26 passed; Vite build 5.35s; `migrate:fresh --seed` clean (226 migrations, 1 added: 000223). Tests: `VatReturnTest.php` (6 tests, 41 assertions). **E13.1 + E13.2 verified** (effective-dated rules; the return ties to the sub-ledger and the GL; mixed rates, credit notes, and returns reconcile). Deliberate-failure proof: zeroing the GL side makes the tie test fail; restored → green. Build corrections: date-cast columns serialize as `Y-m-d H:i:s` in sqlite — period filters use `whereDate`; `Expense` has NO factory (created directly); the return factories default `warehouse_id => 1` (the fixture creates a real warehouse); the reversal sources are `sales_invoice_reversal` / `expense_cancel` (not the original document's source); joined columns on an Eloquent model are invisible to PHPStan — the unmatched-lines query uses `->toBase()`; a raw joined `created_at` is a string (`CarbonImmutable::parse`, not `::instance`); `collect()` on a `mixed` value needs a `@var` first; PHPStan considers `settings()->first()` non-nullable (the factory always seeds settings). Residuals (plan §5): no exempt/zero-rated NET breakdown (the lines do not snapshot the tax class — F13.5 can add it); no quarterly simplified-regime mode (a quarterly period is just a 3-month range); no e-invoice submission (F13.4) and no filing export formats (F13.5); the ETA facts were verified from secondary sources (PwC, practitioner guides), the ETA portal itself was not checked, and a tax/accounting specialist must review before commercial use. Gates unchanged: Phase 4 OPEN (accountant TBD), Alpha Pilot explicitly OPEN and blocked. Next: F13.2 Withholding/deduction taxes (خصم وإضافة).

## 153. F13.2 Withholding/deduction taxes (خصم وإضافة) — DONE (5 Dec 2026 ~00:45 EET)

Second feature of Phase 13. Plan `docs/phase13/02-f13.2-plan.md`. Built: config-driven withholding rules with effective dates (like TaxRate — categories supplies/contracting/services/commissions/professional, rate, minimum default 300.00; no rates seeded, none hardcoded — the Decree 405/2018 rates are shown in the UI form as suggestions only). A deduction attaches to the payment at recording time (`RecordPaymentAction` gains an OPTIONAL 7th arg; existing callers unaffected): the base is derived from the allocations (each allocated document's net-of-VAT × allocated/total — the VAT is excluded per the decree), the withheld amount is base × rate (half-up 2dp), a payment below the rule's minimum records normally with no deduction, the single split is reduced by the withheld amount (the cash that actually moves), and the journal adds the withholding line (Cr withholding_tax_payable 2420 for a supplier payment, Dr withholding_tax_receivable 1450 for a customer receipt) and balances. One `WithholdingDeduction` per payment (direction, party, category, rate, base, withheld, certificate reference + date, status, period_start = the Form 41 quarter start). The certificate is a free-text reference recorded afterwards. The remittance pays all pending payable deductions of a quarter from one cash account in one journal (Dr withholding payable / Cr cash) + a cash movement + a `WithholdingRemittance` row. The claim posts Dr income_tax_expense 5510 / Cr withholding receivable, so the GL credit balance falls. A reversal flips the original's journal (including the withholding line) and marks the deduction reversed. Three new chart accounts (1450, 2420, Taxes group 5500 + 5510) + a backfill migration; a new day-close category `tax_payments`. `tax.manage` gates everything — no new permission.

Verification: Pest 1425 passed (20126 assertions); Pint PASS 1460; PHPStan OK L6; ESLint 0 errors (21 warnings — all pre-existing); Prettier clean; vue-tsc clean; Vitest 26 passed; Vite build 5.43s; `migrate:fresh --seed` clean (228 migrations, 2 added: 000224–000225). Tests: `WithholdingTest.php` (7 tests, 46 assertions). **E13.3 verified** (supplier/contractor payment and customer receipt cases, the certificate reference, the tax-credit balance, the journal; unsupported combinations rejected instead of guessed). Deliberate-failure proof: removing the withholding line from `linesFor` makes the supplier-payment test fail (the journal refuses to post unbalanced); restored → green. Build corrections: the chart accounts live in `DefaultChartOfAccounts`, not in `SystemAccountRole` (a role without its chart row is unmapped); the income-tax account got its own Taxes group (5500/5510) — the 54xx group is FX losses; the submitted splits carry the FULL total and the reduction happens after the guards; a zero-tax invoice posts no VAT line; `CashAccountMovement` carries `signed_amount`; the cash account has `name_ar`/`name_en`, no `name`; a new movement type must be registered in `CashAccountMovement::TYPES` AND `DayCloseCategory` (a dedicated `tax_payments` category); several roles share one account, so journal lines are asserted by account CODE; `freshOrFail()` does not exist; the house `User` is `App\Modules\Identity\Models\User`. The chart counts moved 60 → 64 accounts, 41 → 44 mappings (the count tests were updated). Residuals (plan §5): non-resident withholding (Art. 56, 20%) is out of scope (the party master has no residency field); no Form 41 filing/export (F13.5); no Art. 60 advance-payment exemption flag on the party; the ETA facts were verified from secondary sources, the ETA portal itself was not checked, and a tax/accounting specialist must review before commercial use. Gates unchanged: Phase 4 OPEN (accountant TBD), Alpha Pilot explicitly OPEN and blocked. Next: F13.3 Stamp duty (ضريبة الدمغة).

## 154. F13.3 Stamp duty (ضريبة الدمغة) — DONE (5 Dec 2026 ~01:20 EET)

Third feature of Phase 13. Plan `docs/phase13/03-f13.3-plan.md`. Built: config-driven stamp duty rules with effective dates (like TaxRate / WithholdingRule — document_type sales_invoice/receipt/contract, calculation fixed/percentage, amount or rate, minimum document total, optional cap). No rates are seeded and none are hardcoded — the Stamp Tax Law 111/1980 figures appear only in the plan and in the UI as a hint (the advertising stamp tax was repealed in 2022 and must NOT be offered as a rule type). A sales invoice is assessed automatically at posting (the hook runs inside `PostSalesInvoiceAction`'s transaction, after the invoice is marked posted): the rule in force at the posting date is resolved, a total below the rule's minimum is not dutiable, otherwise the duty is a fixed amount per document or base × rate (half-up 2dp, capped) and the journal posts Dr stamp_duty_expense 5520 / Cr stamp_duty_payable 2430. The base is the invoice's GROSS total (the stamp duty is on the document value, VAT included). One `StampDutyAssessment` per document (unique business + document_type + document_id): rule, base, duty, status, period_start = the first day of the assessment month, journal_entry_id. A receipt or a contract is assessed manually from the UI (rule + base + reference) — it posts the same journal. A cancellation reverses the assessment (`CancelSalesInvoiceAction` calls `ReverseStampDutyAction`: the assessment is marked reversed and a reversal journal flips its lines). The remittance pays all pending assessments of one month from one cash account in one journal (Dr stamp duty payable / Cr cash) + a cash movement (new type `stamp_duty_remittance`, mapped to the `tax_payments` day-close category) + a `StampDutyRemittance` row. Two new chart accounts (2430, 5520) + a backfill migration. `tax.manage` gates everything — no new permission.

Verification: Pest 1432 passed (20279 assertions); Pint PASS 1478; PHPStan OK L6; ESLint 0 errors (21 warnings — all pre-existing); Prettier clean; vue-tsc clean; Vitest 26 passed; Vite build 4.17s; `migrate:fresh --seed` clean (230 migrations, 2 added: 000226–000227). Tests: `StampDutyTest.php` (7 tests, 46 assertions). **E13.4 verified** (configurable rules on applicable documents, journals, reports; rates remain configuration, not hard-coded). Deliberate-failure proof: removing the credit line from the assessment journal makes the fixed-duty test fail (the journal refuses to post unbalanced); restored → green. Build corrections: the chart counts moved 64 → 66 accounts, 44 → 46 mappings (the count tests were updated); a duplicate `withholding_remittance` match arm in `DayCloseCategory` was removed; the checkout endpoint returns a redirect (302), not 200; `->toBase()` on a joined query returns raw SQLite values ('5'), not the model's decimal:4 casts ('5.0000') — the test normalizes amounts with BigDecimal; a joined column on an Eloquent model is invisible to PHPStan — the journal-lines helper uses `->toBase()`. Residuals (plan §5): the automatic receipt assessment is a Phase 16 item (the `receipt` and `contract` rules are assessed manually until then); no securities / insurance / advertising rules; no filing/export format (F13.5); the ETA facts were verified from secondary sources, the ETA portal itself was not checked, and a tax/accounting specialist must review before commercial use — and must decide which of the pilot shop's documents are actually dutiable and at what rate. Gates unchanged: Phase 4 OPEN (accountant TBD), Alpha Pilot explicitly OPEN and blocked. Next: F13.4 E-invoice / e-receipt integration.

## 155. F13.4 E-invoice / e-receipt integration — DONE (5 Dec 2026 ~02:00 EET)

Fourth feature of Phase 13. Plan `docs/phase13/04-f13.4-plan.md`. Built: the ETA adapter pattern — `EinvoiceGateway` (submit / poll / cancel) + `EtaEinvoiceGateway` (the real HTTP client: OAuth2 `client_credentials` against `id.eta.gov.eg` (scope `InvoicingAPI`), the short-lived token cached for its TTL and refreshed once on a 401, JSON documents POSTed to the preprod `sdk.invoicing.eta.gov.eg` or production `api.invoicing.eta.gov.eg` base URL; a 202 means accepted for validation, a 4xx is a validation rejection with the ETA error codes (terminal), a 429 / 5xx / timeout is retryable) + `FakeEinvoiceGateway` (in-memory, deterministic, records its calls). The fake runs until the real gateway is explicitly enabled (config `einvoice.use_real_gateway` / env `ETA_USE_REAL_GATEWAY`, default false) — even with a connection configured. `EinvoiceConnection` (one per business): environment, client_id + client_secret encrypted, seller TIN (9 digits), ETA branch id, webhook_secret encrypted, status — a test-connection call proves the credentials. `EinvoiceSubmission` (one per document): channel b2b/b2c, status draft/built/submitted/cleared/rejected/cancelled, submission_uuid, document_uuid, qr_code, the stored payload (a retry resubmits this exact payload), attempts, last_error. `BuildEinvoiceDocumentAction` builds the ETA v1.0 JSON from the posted invoice/return: the seller block, the buyer block (TIN for B2B; anonymised for B2C — the e-receipt channel), the lines (`itemCode` = the product barcode/GS1 GTIN — a line without a barcode refuses the build, never guessed), the tax breakdown, the totals. The signer is `DocumentSigner` + the `NullDocumentSigner` (sandbox only); production submission without a signer is refused. `SubmitEinvoiceAction` is idempotent; `PollEinvoiceStatusAction` maps cleared/rejected (an unknown external status is logged and ignored); `RetryEinvoiceSubmissionsAction` + the hourly `einvoice:retry-submissions` command resubmit the stored payload (max 5 attempts) and refuse a retry that comes back with a different submission UUID. The webhook (`POST /einvoice/webhooks/{business}`, HMAC-SHA256 signature header — DukkanOS's own scheme, the ETA's official webhook format must be confirmed when the integration is configured): a bad signature → 401 + a log, an unknown submission UUID → 422 + a log, an unknown status → logged + ignored, a duplicate → a no-op. `CancelEinvoiceAction` cancels a submitted (not yet cleared) submission. The submission posts NO journal. `tax.manage` gates everything — no new permission.

Verification: Pest 1442 passed (20453 assertions); Pint PASS 1503; PHPStan OK L6; ESLint 0 errors (21 warnings — all pre-existing); Prettier clean; vue-tsc clean; Vitest 26 passed; Vite build 5.64s; `migrate:fresh --seed` clean (231 migrations, 1 added: 000228). Tests: `EinvoiceTest.php` (10 tests, 77 assertions). **E13.5 + E13.6 verified** (a timeout/retry or a duplicate webhook cannot duplicate external submissions, invoices, or journals; an invalid signature or an unknown external status is rejected/logged safely; payment method/reference details are preserved only where the official schema supports them — the ETA document carries no payment details). Deliberate-failure proof: with the fake gateway's dedup off, a retry comes back with a NEW submission UUID — the retry action refuses to record it; with dedup restored the same retry reuses the stored UUID (kept as a permanent test). Build corrections: the real gateway was used in tests whenever a connection existed — the resolver now returns it only when `einvoice.use_real_gateway` is explicitly enabled; the fake recorded a timed-out call as a submission — only successful submissions are recorded now; the two multi-column unique indexes got explicit short names (the defaults exceed MySQL's 64-char limit); the cancel() 429 check came after the 4xx check (PHPStan: unreachable) — reordered; the webhook test used `$this->call()` (invisible to PHPStan) — replaced with `postJson`. Residuals (plan §5): no ETA credentials, no sandbox account and no HSM/USB token exist — the real gateway is untested against the live ETA (the fake is what runs); the first live submission must be done in the ETA preprod sandbox with the shop's own credentials, and the real gateway must be enabled explicitly (`ETA_USE_REAL_GATEWAY=true`); the real HSM/CAdES signer is a Phase 16 item (production is refused until it exists); the e-receipt production endpoint is refused until its base URL is verified from the official docs; the ETA facts were verified from secondary sources, the ETA portal itself was not checked, and a tax/accounting specialist must review before commercial use. Gates unchanged: Phase 4 OPEN (accountant TBD), Alpha Pilot explicitly OPEN and blocked. Next: F13.5 Tax reports & exports.

## 156. F13.5 Tax reports & exports — DONE (5 Dec 2026 ~00:35 EET)

The last feature of Phase 13 — **Phase 13 is now COMPLETE**. Plan `docs/phase13/05-f13.5-plan.md`. Built: three tax reports in the F10.2 report library, implemented by a new `TaxReportService` (the `ReportResult` shape, so the F10.4 export flow renders CSV/XLSX/PDF exactly as the screen shows them): `tax_vat_return` (the computed return for the month — one row per (source, rate), the carry-forward rows, the GL rows, the differences, the exempt/zero-rated class-breakdown rows; the totals carry the net payable; the note carries the filing status, the due date and the estimate warning), `tax_form_41` (the quarterly withholding filing data — one row per deduction: party, tax id, category, base, rate, withheld, certificate, status, date; the note says the layout must be confirmed against the ETA portal's current Form 41 template before filing — the export is the filing data, not the filing itself), `tax_stamp_duty` (the monthly assessments + the remittance totals). The tax-class snapshot (the F13.1 residual): a nullable `tax_class` column on the four invoice/return line tables, filled at creation (sales from the computed line, purchases from the `TaxLineCalculator` breakdown, returns copied from the source line); old lines stay NULL — never silently treated as standard. `VatReturnService::compute` gains `class_breakdown` (the NET and the TAX per class — standard / exempt / zero_rated / unclassified — for output and input, from the same documents and the same event dates as the return itself; a line with no snapshot falls back to the product's CURRENT tax class and the breakdown is flagged `estimated`; expenses have no lines, so their net is `unclassified`). The registry gains a `tax` group + a `'tax' => true` flag: `visibleFor` hides the tax reports without `tax.manage`, and the export controller (store/show/download) requires `tax.manage` instead of `reports.view` for them — the cashier has reports.view but must never export tax filings; the accountant (tax.manage, no reports.view) CAN. A new `TaxReportController` (tax.manage) is the tax reports page — the three reports, the filed VAT returns and the tax export history. No new permission.

Verification: Pest 1449 passed (20541 assertions); Pint PASS 1509; PHPStan OK L6; ESLint 0 errors (21 warnings — all pre-existing); Prettier clean; vue-tsc clean; Vitest 26 passed; Vite build 5.95s; `migrate:fresh --seed` clean (232 migrations, 1 added: 000229). Tests: `TaxReportsTest.php` (7 tests, 40 assertions). **E13.7 verified** (exported data matches the source documents and the GL, applies permissions, clearly identifies estimates/incomplete data). Deliberate-failure proof: adding +1 to the Form 41 `total_withheld` fails the export test; restored → green. Build corrections: three report-library count tests asserted 62 reports — the library now has 65 (the cashier count stays 51); PHPStan flags `?->` on the left of `??` — replaced with the explicit ternary; the return-line snapshot copies from the source line. Residuals (plan §5): the exact ETA Form 41 file layout is unverified; the ETA facts were verified from secondary sources, the ETA portal itself was not checked, and a tax/accounting specialist must review before commercial use; the quarterly simplified VAT mode is still out of scope (Phase 16). Gates unchanged: Phase 4 OPEN (accountant TBD), Alpha Pilot explicitly OPEN and blocked. Next: the comprehensive review of Phases 11+12+13, the change list shown to Hady, and the push on his approval click.

## 157. Comprehensive review of Phases 11+12+13 — PASSED (5 Dec 2026 ~00:40 EET)

Review doc `docs/review/11-12-13-review.md`. Verdict: **PASS — ready for the
joint push on Hady's approval click.** 25 features Done, 0 deferred; every
E-case re-verified (E11.1–E11.7, E12.1–E12.24, E13.1–E13.7) with one
deliberate exception: **E12.8 (PDPL legal review) stays OPEN pending
qualified legal counsel** — the mechanics are built and tested, no
legal-compliance claim is made. Full Pest suite on the final HEAD
(`d966e85`): **1449 passed (20541 assertions), 0 failed**; Pint PASS 1509;
PHPStan OK L6; ESLint 0 errors (21 pre-existing warnings); Prettier clean;
vue-tsc clean; Vitest 26 passed; build 5.95s; `migrate:fresh --seed` clean
(232 migrations); serve smoke HTTP 200. Ledger: all 25 rows carry a plan
link, summary, test evidence, E-case entry, deliberate-failure proof and
completion note with real numbers; PROJECT_STATUS has a section per feature
(25, none missing). Hygiene (not a blocker): three ledger rows (F11.6,
F12.8, F12.13) have a stray `|` inside a cell and render with an extra
column. Gates: Phase 4 OPEN (accountant TBD); Alpha Pilot explicitly OPEN —
the Phase 12 pull-forwards are all DONE (F12.2 printing, F12.11 hourly
encrypted backups, F12.9 security essentials), so the accountant reviewer
is the remaining blocker; Phase 11/12/13 gate reviews happen after the
push + CI green. Snapshot scope (base local `e2f6f47` = GitHub head
`fccbca1` → HEAD `d966e85`): **437 changed paths**, 41,681 added / 194
deleted, 3.81 MiB total, manifest 20,003 bytes; exclusions clean (no
`.github/workflows/ci.yml`, no `public/favicon.ico`); no sensitive paths,
no binaries, no TODOs/stubs in the changed code; longest new index name
48 chars; no nullOnDelete-without-nullable. Real MySQL 8.4 verification
waits for CI after the push.

## 158. CI run #17 fix — stamp duty index name (5 Dec 2026 ~01:10 EET)

The joint Phases 11+12+13 push (GitHub `21fcba55`) triggered CI run #17
(https://github.com/HadyAbdelmonem/dukkanos/actions/runs/47440347328):
Lint, Vitest, vue-tsc, Vite build, security audit and the E2E smoke all
passed, but the **Migrate fresh + seed job FAILED** at migration
2026_12_04_000226_stamp_duty: MySQL error 1059 — the auto-generated
unique index name
`stamp_duty_assessments_business_id_document_type_document_id_unique`
is 67 characters, over MySQL's 64-character identifier limit (sqlite
passed silently). Root cause in the guard too: `IndexNameLengthTest`
took only the FIRST `Schema::create` table name in a file, so for the
three-table 000226 file it computed the name as
`stamp_duty_rules_...` (61 chars, fine) instead of the real
`stamp_duty_assessments_...` (67 chars). Fix (this commit): the unique
gets the explicit short name `sda_business_doc_unique` (24 chars), and
the guard test now resolves the table PER Schema block. Deliberate-
failure proof: the new guard fails on the old migration (flags the
67-char name) and passes with the fix; StampDutyTest + TaxReportsTest
15 passed. Full suite after the fix: **1449 passed (20541 assertions)**;
Pint PASS 1509; PHPStan OK L6. The fix was pushed as a follow-up
snapshot under the same approval (CI-fix pushes follow the CI #13
precedent); CI run #18 is the verification.

## 159. CI run #18 fix — 5 MySQL-only failures (5 Dec 2026 ~01:50 EET)

CI run #18 (https://github.com/HadyAbdelmonem/dukkanos/actions/runs/47444325953,
on the CI #17 fix `830a2acd`): the other 8 jobs all green, but the
**Backend tests job FAILED with 5 failures, 1444 passed (20519
assertions)** — all five pass on SQLite, all five MySQL-only:

1. **BackupTest "staging verify passes for a good point" + "restores
   the tenant to the point"** — `BackupRestoreService::stagingConnection()`
   returned the bare name `backup_staging` when the live DB is MySQL, but
   no `backup_staging` connection exists in `config/database.php`, so every
   staging verification threw "Database connection [backup_staging] not
   configured" and the restore rolled back. Fix: if the connection is
   configured, use it as-is (production path); else if the default is a
   file sqlite DB, copy it (existing test path); **else build a scratch
   sqlite DB from the migrations** (`tempnam` + config + `DB::purge` +
   `Artisan::call('migrate', ['--database' => $name, '--force' => true])`),
   with the path stored so `cleanupStaging` unlinks it.
2. **EstimateLabellingTest (FK 1452)** — `PurchaseReturnFactory` defaulted
   `purchase_invoice_id` to literal `1`; on MySQL id 1 does not exist after
   rolled-back transactions. Fix: all four FKs now real factories
   (`Business`, `PurchaseInvoice`, `Supplier`, `Warehouse`).
3. **VatReturnTest (FK 1452)** — `WarehouseFactory` defaulted `branch_id`
   to literal `1`. Fix: `business_id => Business::factory()`,
   `branch_id => Branch::factory()`.
4. **EinvoiceTest (retry `retried` = 0, expected 1)** — the fake gateway
   deduped by `md5(json_encode($document))`; the retry resubmits the STORED
   payload read back from a JSON column, and MySQL re-sorts JSON object keys
   on write, so the re-read document hashed differently and the dedup
   missed. Fix: the hash is computed over a canonicalized document
   (recursive ksort on associative levels; list order preserved). The real
   gateway uses idempotency keys, not payload hashes — no production impact.
5. **Cascade fix:** `PurchaseInvoiceFactory` `business_id`/`supplier_id`
   literal `1` → `Business::factory()`/`Supplier::factory()` (needed
   because PurchaseReturnFactory now creates an invoice through this default).

Verification (local, after a platform restart wiped PHP — restored via the
lock-free pounce, PHP 8.4.28 + gd/zip confirmed — and one Pint style issue
in the new staging code fixed): the 4 failing test files pass locally
(37 tests); **full suite 1449 passed (20541 assertions)**; Pint PASS 1509;
PHPStan OK L6. Local commit `f9f15fd` (5 files, +112/−9). The fix is pushed
as a follow-up snapshot under the same approval (CI-fix pushes follow the
CI #13 precedent); CI run #19 is the verification. Carried residual: the
remaining ~20 factories still defaulting FKs to literal `1` are untouched
— their tests pass on MySQL today (they override or id 1 exists).

**CI run #19 — GREEN (5 Dec 2026 ~04:52 EET, run
https://github.com/HadyAbdelmonem/dukkanos/actions/runs/47449575966,
total 17m 17s).** All 9 jobs Success on commit `f174a838`: Backend tests
(Pest on MySQL 8.4) 1449 passed (20541 assertions) in 990.89s; Lint 1m 9s;
PHPStan 55s; Vitest 19s; vue-tsc 31s; Vite build 18s; Migrate fresh +
seed 1m 39s; Security audit 12s; E2E smoke 1m 4s. The Backend job's
apparent 1h 14m stall with no log output (reported at 03:03 EET, stuck
after the AttachmentPermissionsTest backfill line) did NOT match the
final record — final job duration 17m 14s, so the stall was a
log-streaming/view artifact, not a real hang; no test failed and nothing
was cancelled or re-run. 19 non-failing warnings overall (mostly Node.js
20 deprecation notices for actions/checkout@v4 and actions/cache@v4).
Phases 11+12+13 are now verified on real MySQL 8.4. Per Hady's 01:14 EET
decision, Phase 14 starts now.

## 160. F14.1 — Currencies & exchange rates (5 Dec 2026 ~05:30 EET)

Plan: `docs/phase14/01-f14.1-plan.md`. A new `Fx` module: `ExchangeRate`
(migration 000230; rate decimal(18,8) = base units per 1 foreign unit;
unique business+currency+effective_from, explicit short name
`exr_business_cur_from_unique`); `RecordExchangeRateAction` (validates,
auto-closes previous open-ended rates, caps the new record before the
next later rate — ranges stay disjoint); `ExchangeRateResolver`
(mirrors `TaxRateResolver`); `CurrencyConverter` (toBase/fromBase,
HalfUp scale 4, base at 1, refuses unknown currencies); static
`Currencies` ISO list (17 codes); new permission `fx.manage`
(owner/manager/accountant, catalog + template lists + backfill 000231);
controller + routes `businesses.exchange-rates.*` + Vue page + ar/en
keys. **E14.1 verified** by `tests/Feature/Fx/ExchangeRatesTest.php`
(11 tests, 39 assertions): the date-pick, the auto-close, the cap, the
document keeping its stored rate (48.50000000 after a 50.25 rate is
recorded), the converter math, the refusal paths, the permission and
tenant-isolation checks. Deliberate-failure proof: removing the
resolver's effective_to filter AND flipping the order fails the
date-pick test; restored → green. Full verification: **Pest 1460 passed
(20623 assertions)**; Pint PASS 1524; PHPStan OK L6; ESLint 0 errors (21
pre-existing warnings); Prettier clean; vue-tsc clean; Vitest 26;
build 4.54s; migrate:fresh --seed clean (234 migrations). Residuals: no
provider adapter (manual entry only); no FX journals (F14.3); no
per-document rate enforcement yet (F14.2/F14.6); no stale-rate alerts.

## 161. F14.2 — Foreign-currency purchases (5 Dec 2026 ~06:15 EET)

Plan: `docs/phase14/02-f14.2-plan.md`. Purchase invoices can now be
created in a foreign currency (currency + optional explicit rate; the
rate is otherwise the rate in force today and is frozen on the draft;
a foreign currency with no rate in force is refused). Drafts may
change currency (the rate follows); a header-only edit keeps the
stored rate. Posting already passed the invoice currency + rate to
the journal, so the GL is correct in base. Payments resolve their
exchange rate at the payment date (the hardcoded 1 is gone):
same-currency settlement as before; base-currency settlement of a
foreign invoice converts each allocation at the payment-date rate
(allocations stay in the document currency); foreign ↔ foreign is
refused. Withholding is refused on cross-currency payments. New
`SupplierBalanceService`: per-currency outstanding with the base
equivalent at each document's stored rate. The statement carries
`currency` on every line + a `currency_balances` block; the legacy
single balance is unchanged. UI: currency selectors on the invoice
and payment forms, the stored rate on the invoice show page, the
per-currency block on the statement page. **E14.2 verified** by
`tests/Feature/Fx/ForeignPurchasesTest.php` (15 tests, 102
assertions): the USD invoice journal (base_credit 12125.0000), the
same-currency payment (rate 50.25, not 1), the base settlement
(allocate USD 100, pay EGP 5025, payables debit 5025 EGP), the
refusal paths, the per-currency balances (USD 150.0000 / base
7275.0000), the statement block, the legacy closing, tenant
isolation. Deliberate-failure proof: removing the conversion in
`linesFor` fails the base-settlement journal test; restored → green.
Full verification: **Pest 1475 passed (20745 assertions)**; Pint PASS
1526; PHPStan OK L6; ESLint 0 errors (21 pre-existing warnings);
Prettier clean; vue-tsc clean; Vitest 26; build 6.59s;
migrate:fresh --seed clean (234 migrations). Residuals: the payables
GL residual between the invoice rate and the payment rate is F14.3's
realized gain/loss input; inventory costs stay in the invoice
currency until F14.4; the statement's per-currency closing is exact
for same-currency activity (cross-currency settlements show in the
payment currency's column; the authoritative outstanding is the
SupplierBalanceService).

## 162. F14.3 — FX accounting: realized gain/loss + period-end revaluation (5 Dec 2026 ~06:50 EET)

Plan: `docs/phase14/03-f14.3-plan.md`. Realized FX: `RealizedFxService`
posts a separate journal (source_type `fx_realized`, base currency)
right after the payment journal, in the same transaction — per
allocation, D = settled amount × (payment-date rate − document
stored rate), on the settled portion only (payables: a rise is a
loss, a fall is a gain; receivables mirrored). The reversal flips
the original's realized lines exactly, never re-priced. Returns
fix: purchase and sales returns now post their journals in the
invoice's currency + stored rate (they posted foreign amounts at
rate 1, misstating the payable/receivable GL in base). Revaluation:
migration 000232 `fx_revaluations` (unique business+date+currency)
and `FxRevaluationService`: open payables, open receivables and
foreign cash (per role) are revalued at the rate in force on the
date (refused when none); one journal per currency; a zero
difference still creates the record so a re-run finds it; the
reversal posts the flipped lines the day after and refuses a
second reversal. Run + reverse require `fx.manage`. UI: the payment
show page shows the realized FX journal, and a Revaluations page
(run by date, list, reverse). **E14.3 + E14.4 verified** by
`tests/Feature/Fx/FxAccountingTest.php` (16 tests, 120
assertions): the realized loss on a partial settlement (100 ×
(50.25−48.50) = 175.00, payable GL landing exactly on the remaining
USD 150 at the document rate), the realized gain, the base
settlement, the no-entry cases, the realized gain on a USD receipt,
the reversal (net GL loss back to zero), the return journal in USD
at 48.50, the revaluation of payables (437.50 loss), receivables
(175.00 gain) and cash (175.00 gain), the reversing entry the next
day (payables back to 12125.00), the idempotent re-run, the
no-rate refusal, the `fx.manage` gate, tenant isolation.
Deliberate-failure proof: forcing the payment rate to the document
rate fails the settlement test; restored → green. Full
verification: **Pest 1491 passed (20895 assertions)**; Pint PASS
1534; PHPStan OK L6; ESLint 0 errors (21 warnings — all
pre-existing, after renaming the two snake_case `base_currency`
Inertia props to `baseCurrency`); Prettier clean; vue-tsc clean;
Vitest 26; build 7.42s; migrate:fresh --seed clean (235
migrations). Residuals: foreign customer/supplier advances are not
revalued (only open invoices + cash); a cash role with no GL
mapping is skipped in the revaluation; the sales-side currency
input still arrives with F14.6.

## 163. F14.4 — Inventory costing in base currency at transaction rate (5 Dec 2026 ~07:30 EET)

Plan: `docs/phase14/04-f14.4-plan.md`. The moving weighted
average is built from the stock movement's `unit_cost`, so the
conversion happens at the movement-writing seam: `PostPurchaseInvoiceAction`
now writes the auto-receipt movement's `unit_cost` as
`cost_snapshot × invoice exchange_rate` (the snapshot is the
per-base-unit cost in the invoice currency), and `PostPurchaseReturnAction`
converts the quarantine transfer-in the same way. The return's OUT
movement needs no conversion (an issue's `unit_cost` is overwritten
with the current average); the standalone receipt, sales issues
and returns, transfers and adjustments are already base; the
line `cost_snapshot` stays in the invoice currency. **E14.5
verified** by `tests/Feature/Fx/InventoryCostBasisTest.php` (6
tests, 62 assertions): a USD receipt at 48.50 lands the movement
at 1212.5000 and the average at 1212.5000 (stock value 12125.00 =
the inventory GL); a second receipt at 50.25 lands at 1256.2500
and the average becomes 1234.3750 (GL 24687.50); a partial sale
of 5 posts COGS 6171.8750 and the remaining stock value
18515.6250 = the inventory GL; the base-currency case is
unchanged; the quarantine transfer-in arrives at the base cost;
tenant isolation. Deliberate-failure proof: dropping the rate
multiplication fails the three foreign-cost tests; restored →
green. Full verification: **Pest 1497 passed (20957
assertions)**; Pint PASS 1535; PHPStan OK L6; ESLint 0 errors
(21 warnings — all pre-existing); Prettier clean; vue-tsc clean;
Vitest 26; build 6.59s; migrate:fresh --seed clean (235
migrations, none added). Residuals: stock received before F14.4
keeps its recorded average (only new receipts are base); purchase
orders are base-currency only, so a foreign order's receipt would
still arrive at the order cost.

## 164. F14.5 — Landed cost (5 Dec 2026 ~08:00 EET)

Plan: `docs/phase14/05-f14.5-plan.md`. A landed-cost document
links one or more POSTED purchase receipts, carries cost
components (freight, customs, clearing, insurance, other) in
the base currency, and allocates the total across the receipt
lines by value, quantity, weight or volume. Posting accrues
the total to the document's supplier (Dr Landed Cost Clearing
1550 / Cr Payables) and allocates it (Dr Inventory for the
still-on-hand portion + Dr COGS for the already-sold portion /
Cr Landed Cost Clearing); the clearing nets to zero and each
affected weighted average moves by the inventory portion. The
document is an allocatable document, so the payable settles
through the normal supplier payment flow and appears in the
statement and the per-currency balances. The allocation is
auditable (the method on the document, the basis value and
the inventory/COGS split on each row); the last non-zero-basis
line absorbs the rounding remainder so the allocations sum
exactly to the total. The partly-sold split is explicit and
the original sale's COGS is never rewritten. Cancelling
reverses both journals and restores the averages pro-rata.
Weight/volume live on the product (editable on the product
form). **E14.6, E14.7, E14.8 verified** by
`tests/Feature/LandedCost/LandedCostTest.php` (9 tests, 156
assertions): by value (1500 across two lines — 1071.4286 /
428.5714, averages 1319.6429 / 527.8571), by quantity, by
weight (285.7143 / 714.2857) and by volume (250 / 750), the
three-line rounding remainder (33.3333 / 33.3333 / 33.3334),
the partly-sold split (buy 10, sell 4, post 1000 → 600
inventory / 400 COGS, average 1312.5000, the sale journal
untouched), the settleable payable + payment settlement, the
zero-basis refusal, cancel-by-reversal with the average
restored, the `landed_cost.manage` gate + tenant isolation.
Deliberate-failure proof: dropping the remainder absorption
fails the rounding test; restored → green. Full verification:
**Pest 1506 passed (21236 assertions)**; Pint PASS 1553;
PHPStan OK L6; ESLint 0 errors (21 warnings — all
pre-existing); Prettier clean; vue-tsc clean; Vitest 26;
build 5.86s; migrate:fresh --seed clean (238 migrations).
Residuals: components are base-currency only (a foreign
freight bill is converted by the user before entry); one
supplier per document; the average restore on cancel is the
documented pro-rata rule (the GL reversal is always exact).
PHP was wiped by a platform restart during the build and was
restored with the lock-free pounce (8.4.28 + gd/zip confirmed).

## 165. F14.6 — Customer foreign-currency sales (5 Dec 2026 ~08:40 EET)

Plan: `docs/phase14/06-f14.6-plan.md`. A sales draft accepts a
currency + an optional exchange rate (the F14.2 rule): base by
default, a foreign currency needs a supported code and a rate
in force today (or an explicit rate), refused with no rate in
force; the rate is frozen on the draft. The price list is base
and the pricing engine works in base, so the incoming invoice
discount (entered in the invoice currency) is converted to base
before the engine runs, and the computed lines + totals are
converted back to the invoice currency after. Draft edits may
change the currency (the rate follows; a header-only edit keeps
the stored rate). **The posting recompute had to convert too**
(found while building): it recomputes the draft at posting in
base and writes the recomputed amounts onto the invoice + the
journal, so a foreign draft would have posted its base amounts
as if they were foreign — it now converts at the stored rate,
the COGS is converted for the journal lines, and the credit
check + the stamp-duty hook run on the base total.
`CreditControlService::outstandingFor` + `overdueOutstandingFor`
now compute per invoice ((total − active allocations − returns)
× the stored rate) and sum in base — they used to add foreign
totals to a base outstanding as if they were pounds. UI: a
currency selector + optional explicit rate on the sales invoice
form (the pricing preview converts to the selected currency),
and the stored rate on the show page. Verified by
`tests/Feature/Fx/ForeignSalesTest.php` (7 tests, 56
assertions): a USD draft converts the 2000.00 price to 41.2371
at 48.50 with the rate frozen; the USD post keeps the foreign
totals and posts the journal in USD at 48.50 with COGS 25.0000
(base 1212.5000); a USD settlement at 50.25 posts the realized
GAIN 72.1649 and the statement carries the USD line; the
customer outstanding + overdue are 1999.9994 in base, not
41.2371; a draft currency change re-prices at the new rate; a
foreign draft with no rate in force is refused; the warehouse
role gets 403. Deliberate-failure proof: dropping the conversion
in the create action fails the USD draft test; restored → green.
Full verification: **Pest 1513 passed (21300 assertions)**;
Pint PASS 1555; PHPStan OK L6; ESLint 0 errors (21 warnings —
all pre-existing); Prettier clean; vue-tsc clean; Vitest 26;
build 8.05s; migrate:fresh --seed clean (238 migrations, none
added). Two F14.3 tests regressed during the build and were
fixed by moving their fixture to the F14.6 flow (the draft's
currency set directly on the model is gone; the product is now
priced 485.00 base so the USD unit price is 10.0000). **Phase
14 is now complete (F14.1–F14.6).** Residuals: the per-line
rounding residue (2000.00 / 48.50 = 41.2371, and 41.2371 ×
48.50 = 1999.9994 — the GL and the base outstanding carry
1999.9994, the journal stays balanced in base); no foreign
price lists; `use_last_price` uses the last price as-is across
currencies; the POS sells in base only.

## 166. F15.1 — Customer installments (5 Dec 2026 ~09:15 EET)

Plan: `docs/phase15/01-f15.1-plan.md` (D1–D12). A plan sits on
a POSTED sales invoice: the contract balance is the invoice
outstanding minus the down payment, and the down payment is
recorded at creation as a normal receipt allocating to the
INVOICE (via `RecordPaymentAction`, key `ins-down-<uuid>`); one
active plan per invoice; drafts / fully-paid invoices are
refused. **No interest and no fees by default** (Hady's
recorded default): the late-fee policy is per-business
settings (`late_fee_percent` + `late_fee_grace_days`, both 0 by
default, migration 000238), snapshotted onto the plan at
creation; a fee is assessed only when the percent is > 0.
Schedule: equal installments, HalfUp scale 4, the LAST row
absorbs the remainder so Σ = the contract balance exactly;
first due = start + 1 interval (monthly = addMonthsNoOverflow,
weekly = addWeeks); the grace is a window before the fee, not
a due-date shift. Rows are allocatable documents
(`installment` resolver/lister, registered in
AppServiceProvider): payments allocate to one or more rows
through the normal payment flow, over-allocation is refused by
the payment guard, and the row status is COMPUTED
(pending/due/overdue/partial/paid) from the allocations + the
date — the stored status is only a cache, refreshed by
`InstallmentPlanRefresher` at read time (show/contract/settle)
and before restructure (a paid row whose cache was stale would
otherwise be restructured as open — found by the restructure
test). Late fee = row outstanding × percent, posted Dr
receivables / Cr other_income 4500 in the invoice currency at
the stored rate (source `installment_late_fee`, one assessment
per row); the waiver reverses it (source
`installment_late_fee_waiver`). Early settlement = one receipt
for the full remaining balance, plan → completed, NO
settlement discount (policy undefined, needs the accountant).
Restructure regenerates from the remaining balance, the old
open rows are kept as `restructured`, the new rows continue the
numbering, no journal. Cancel only with zero paid rows (a
cancelled plan frees the invoice for a re-plan — the
(business, invoice, status) unique index was deliberately NOT
created: a second cancelled/completed plan for the same invoice
must be possible). Alerts (D8): two F2 rules,
`installment_due` (warning, due within 3 days) and
`installment_overdue` (critical), one alert per open row with
a computed positive outstanding, recipients via
`installments.manage`; migration 000239 backfills both rules
for existing businesses (the seeder is idempotent). Ageing
report `installment_ageing` (GROUP_AGING, point in time): one
row per customer + invoice currency, buckets current / 1–30 /
31–60 / 61–90 / 90+ by days past the row due date, amounts in
the invoice currency with a base total at the stored rate;
gated on `installments.manage` in the library, the runner and
the export (the accountant may not have `reports.view`). The
contract print (A4 browser print) is generated from the stored
plan — customer, guarantor, invoice, down payment, schedule,
total, the fee policy in force + the grace. One permission
`installments.manage` (owner/manager/accountant; catalog +
templates + backfill migration 000237); the plan inherits the
invoice currency, so a USD plan is possible and the realized
FX applies through the payment flow. Verified by
`tests/Feature/Installments/InstallmentsTest.php` (16 tests,
166 assertions, `ins*` helpers): the schedule (100.00 / 3 =
33.3333 + 33.3333 + 33.3334, Σ = 100.0000; weekly steps by
weeks); the down payment posts the receipt and the receivable
lands on 90.0000; a payment to one row + a partial leaves it
`partial`; a payment to two rows; over-allocation refused; the
late fee at 5% / 7 days grace (assessed 1.2500 on the 34-day
overdue row, inside-grace refused, second assessment refused,
waiver reverses); early settlement completes the plan and the
receivable returns to 0.0000; the restructure (75.00 → 3 ×
25.0000, old rows kept, numbering continues); cancel with no
payments + re-plan; cancel with a paid row refused; the ageing
buckets (current 50.0000, 1–30 25.0000, 31–60 25.0000, total
100.0000); the contract renders the guarantor + schedule; the
alerts (2 overdue + 1 due-soon, the paid row's alert resolves);
the cashier gets 403 and tenants are isolated. Deliberate-
failure proof: dropping the remainder absorption fails the
schedule-total test; restored → green. Full verification:
**Pest 1529 passed (21619 assertions)**; Pint PASS 1580;
PHPStan OK L6; ESLint 0 errors (21 warnings — all
pre-existing); Prettier clean; vue-tsc clean; Vitest 26
passed; build 5.53s; migrate:fresh --seed clean (242
migrations, 4 added: 000236–000239). Build corrections: the
Business model has NO `paymentMethods()` relation (the
controller now queries `PaymentMethod` directly, with
`name_ar` as the display name); the restructure/cancel routes
are PATCH, not POST; the ageing `total_base` was never
accumulated into the totals map; the full-suite run caught 5
pre-existing count assertions that moved with the new registry
entries (AlertTest 15 → 17 rules, three report-library counts
65 → 66) plus the missing `reports.title_installment_ageing`
lang keys; one new ESLint warning (snake_case
`remaining_amount` top-level prop on the contract page) was
fixed by renaming the prop to `remainingAmount`. Residuals:
no settlement discount (needs the accountant's policy); no
foreign price lists; `use_last_price` is currency-blind; the
POS sells in base only; the fee policy is per-business, not
per-plan (the plan snapshots it at creation).

## 167. F15.2 — Projects / contractor accounts + BOQ (5 Dec 2026 ~11:00 EET)

Plan: `docs/phase15/02-f15.2-plan.md` (D1–D10). A project is
a client job (client, site, dates, status active / on_hold /
completed / cancelled, code PRJ-0001 via DocumentNumberService)
with a BOQ: item lines (product optional — a line with no
product is a service item — description, unit, quantity,
unit price). Nullable `project_id` (FK, nullOnDelete) was
added to quotations, sales orders, sales invoices, sales
returns and expenses (migration 000241); **payments link
DERIVED, never directly** — a receipt belongs to a project
through its allocations to the project's invoices, so a
receipt can never be double-counted against revenue in the
statement. An explicit `project_id` that disagrees with the
inherited one (order from a quotation, invoice from an
order, return from an invoice) is refused 422 — the chain
has one project; a link is accepted only on an ACTIVE
project of the same business (ProjectLinkGuard, D2). BOQ →
quotation (`CreateQuotationFromBoqAction`) builds a draft
quotation from the BOQ lines at the BOQ unit price — the
contracted price, NOT the price list (the pricing engine
would re-price it); tax per line comes from
TaxLineCalculator, the same calculator the engine uses;
lines with no product are skipped, a BOQ with no product
line at all is refused. The floor / below-cost policy is
NOT enforced on the conversion — the BOQ price is the
agreed contract price (the accountant reviewer should
confirm this rule). Progressive fulfillment
(ProjectFulfillmentService, D4): per BOQ line, delivered =
Σ base quantities on POSTED invoices of the project for
that product − Σ on POSTED returns; remaining = ordered −
delivered (may go negative on over-delivery, shown as
such, not clamped); line status pending / partial /
fulfilled; only posted invoices count (orders reserve
nothing). Statement + profitability
(ProjectStatementService, D5, all base currency): billed =
posted invoice totals, returns = posted return totals,
received = active allocations to those invoices, expenses
= posted (non-cancelled) project expenses, COGS = the net
COGS journal lines on the project's invoice journals
minus the COGS reversal on its return journals, read from
the GL so the profit reconciles with the ledger; profit =
(billed − returns) − COGS − expenses; received is
informational only and NEVER enters the profit.
Foreign-currency invoices convert at their stored rate.
Close / cancel (active or on_hold → completed /
cancelled, audited) block every new link through the
guard; documents already linked are untouched. No reopen
action in this version. One permission `projects.manage`
(owner / manager / accountant; catalog + templates +
backfill migration 000242). UI: Projects index / create /
show (BOQ table with ordered / delivered / remaining per
line, add-line form, statement + profitability, linked
documents, create-quotation-from-BOQ, close / cancel).
Verified by `tests/Feature/Projects/ProjectsTest.php` (8
tests, 87 assertions, `prj*` helpers): the project +
BOQ line with sequential code PRJ-0001; the BOQ →
quotation at the BOQ price (10 pieces × 10.00 =
100.0000); the project carried through quotation →
order → invoice; fulfillment (posted invoice delivers
10.000, a 4-piece return leaves 6.000 delivered /
4.000 remaining / partial); the mismatched explicit
project refused; the statement (billed 100.0000, COGS
60.0000, expense 10.0000 → profit 30.0000; a 40.0000
receipt shows as received and leaves the profit at
30.0000); closing blocks a new invoice (422) and a new
expense, and a second close is refused; the cashier
gets 403 and tenants are isolated. Deliberate-failure
proof: dropping the return subtraction fails the
fulfillment test; restored → green. Full verification:
**Pest 1536 passed (21839 assertions)** — one failure
in the first run (a `sales.unit_foreign` key I invented
in AddBoqLineAction, caught by the localization audit)
was fixed to the existing `sales.unit_unknown` and the
affected files re-run green (15 passed); Pint PASS 1601;
PHPStan OK L6; ESLint 0 errors (21 warnings — all
pre-existing); Prettier clean; vue-tsc clean; Vitest 26
passed; build 6.19s; migrate:fresh --seed clean (245
migrations, 3 added: 000240–000242). Build corrections:
the Product model has NO `name` column (it is
`name_ar` / `name_en`) — the controller now reads
`name_ar`; the resolver's resolved lines carry the
`product` model, not `product_id`; the sales-return
create endpoint returns the id at `salesReturn.id`, not
`id`; PHP was wiped by a platform restart during the
build and restored via the lock-free pounce (8.4.28 +
gd/zip confirmed). Residuals: no reopen action; the
floor / below-cost policy is not enforced on BOQ
conversion (needs the accountant's confirmation);
BOQ prices are base-currency (a foreign-currency
invoice still fulfills by QUANTITY); the BOQ is not a
stock reservation.

## 168. F15.3 — Consignment / بضاعة أمانة (5 Dec 2026 ~12:30 EET)

Plan: `docs/phase15/03-f15.3-plan.md` (D1–D10). **Phase 15
COMPLETE.** A consignment warehouse (`Warehouse::TYPE_CONSIGNMENT`,
added to `Warehouse::TYPES`) belongs to exactly one supplier —
the consignor, who owns the stock until it is sold (nullable
`supplier_id` on warehouses, migration 000243; the warehouse
create/update actions require the supplier for a consignment
type and refuse one on any other type). A consignment receipt
(`consignment_receipts` + `consignment_receipt_lines`,
migrations 000244, document `CR-0001`) receives stock into
that warehouse with NO journal and NO payable — the receipt
lines ARE the lots (`quantity_remaining`, agreed unit cost in
base currency only), and receiving writes one
`consignment_receipt` stock movement per line at the agreed
cost. A sale from a consignment warehouse posts the revenue
journal as normal (Dr receivables / Cr sales + Cr VAT) with
NO COGS / inventory lines, consumes the lots FIFO
(`ConsignmentLotService`, recorded in
`consignment_consumptions`), and in the SAME transaction
creates + posts a consignment purchase invoice
(`PostConsignmentPurchaseAction`, Dr COGS / Cr Payables, no
stock movement, no inventory) flagged `is_consignment`
(migration 000245) — one purchase-invoice line per lot drawn,
each naming its lot (migration 000247), so the payable is
exact per lot and reversible lot by lot. The payable is a
normal posted `purchase_invoice`, so the supplier sub-ledger,
the statement and the normal supplier payment flow all see
it, and settlement is the normal supplier payment. An
unsold return (`consignment_returns` + lines, document
`CRT-0001`) takes stock back from a SPECIFIC lot with NO
journal. A customer return (RESTOCK only — a quarantine or
damaged disposition would move the consignor's stock into
our warehouse) restores the lots in consumption order and
creates + posts a purchase return against the linked
consignment purchase invoice at the agreed cost (Dr
Payables / Cr COGS, no movements — the sales return already
restocked the warehouse); the purchase return's line_total
reduces the invoice's `returnedAmount()`, so GL and
sub-ledger agree. Cancelling a consignment sale is refused
— the sales return is the correction path. The stock
boundary is enforced in `RecordStockMovementAction` (D8):
into a consignment warehouse only a consignment receipt or
a sales-return restock; out of it only the sale or an
unsold return; ordinary purchase receipts into a
consignment warehouse are refused at creation. Two report
runners (`consignment_stock`, `consignment_due`, F10.2
registry — the library now has 68 reports), both gated on
`consignment.manage`. One permission `consignment.manage`
(owner / manager / accountant; catalog + templates +
backfill migration 000246). UI: Consignment index (stock +
receipts + returns), create/receive receipt, create/post
return, show pages. Verified by
`tests/Feature/Consignment/ConsignmentTest.php` (10 tests,
80 assertions, `cns*` helpers): the receipt creates lots
with no journal and no payable; the sale posts no COGS and
creates the payable at the agreed cost (60.0000 for 10 ×
6.00); FIFO across two lots (5 × 5.00 + 2 × 7.00 =
39.0000); the unsold return takes stock back with no
journal; the customer return restores the lots and reverses
the payable (24.0000 of 60.0000, outstanding 36.0000); a
supplier payment settles the payable; the boundary refuses
ordinary receipts, direct movements and short sales; the
cancel is refused; the gate (manager in, cashier 403,
cross-tenant 404); the two reports (stock 0 after a full
sale, due 60.0000). Deliberate-failure proof: reversing
the FIFO order fails the FIFO test; restored → green.
Full verification: **Pest 1547 passed (22054
assertions)** — the first run had 4 failures (the report
library count 66 → 68 in three tests, and the
`WarehousesTest` "refuses the consignment type until
Phase 15" test, which is now the new behavior: a
consignment warehouse IS creatable with a supplier and is
refused without one — the warehouse actions were updated
to enforce that); Pint PASS 1625; PHPStan OK L6; ESLint 0
errors (21 warnings — all pre-existing); Prettier clean;
vue-tsc clean; Vitest 26 passed; build 4.72s;
migrate:fresh --seed clean (249 migrations, 5 added:
000243–000247). Build corrections: the payable must be
built per LOT drawn, not from the FIFO-weighted average
(the weighted cost × quantity lost 0.0002 to rounding —
39.0000 came out 38.9998); the purchase invoice lines
needed a lot link (`consignment_receipt_line_id`) so a
return spanning two lots can reverse both; the instapay
method requires `external_reference` on the split;
`StockBalance::balanceFor` takes 4 arguments.
Residuals: no cable-roll consignment sales (refused at
posting); no foreign-currency consignment (refused at
posting); the consignment purchase invoice carries no tax;
a consignment sales return is restock-only.

## 169. Comprehensive review — Phases 14 + 15 (5 Dec 2026 ~08:50 EET)

Per Hady's 5 Dec 2026 01:14 EET decision (build Phases 14 and 15
COMPLETELY, then push them, with all tests), the comprehensive review ran
after F15.3: `docs/review/14-15-review.md`. **Verdict: PASS — ready for
the joint push under his advance approval.**

E-cases re-verified: F14.1 E14.1, F14.2 E14.2, F14.3 E14.3+E14.4, F14.4
E14.5, F14.5 E14.6+E14.7+E14.8, F14.6 no dedicated E-case (conditional
feature — closes via the dedicated ForeignSalesTest, 7 tests, 56
assertions), F15.1 E15.0+E15.1+E15.2+E15.3, F15.2 E15.0+E15.4+E15.5,
F15.3 E15.0+E15.6+E15.7. E15.0 (scope gate) is satisfied by Hady's own
order confirming all three Phase 15 sub-modules and F14.6. F15.1's
recorded default is honored: no interest and no fees by default.

Full verification on final HEAD `aed87f8` (review run, fresh sqlite
`/tmp/dukkanos_review1415_full.sqlite`, log
`~/workspace/logs/review1415_pest.log`): **Pest 1547 passed (22054
assertions), 0 failed, 391.02s** — the same count reached twice on the
final code (F15.3 verification + this review run). Pint PASS 1625;
PHPStan OK L6; ESLint 0 errors (21 warnings — all pre-existing);
Prettier clean; vue-tsc clean; Vitest 26 passed; build 5.92s;
migrate:fresh --seed clean (250 migration files, 250 applied). The only
changes after the F15.3 verification bar were documentation edits (the
ledger fix below) — no code.

Ledger + status completeness: 9 rows, all Done, each with plan link,
summary, test evidence, E-case entry (or the explicit no-dedicated-E-case
statement for F14.6), deliberate-failure proof and completion note with
real numbers; PROJECT_STATUS §§160–168. Ledger hygiene fixed during the
review: the three F15 Done rows had been appended at the end of the Phase
14 block, leaving the Phase 0-seeded "Not started" rows stale under the
Phase 15 header (the ledger claimed F15.1–F15.3 were both Done and Not
started) — the Done rows now sit under the Phase 15 header, the stale
duplicates are gone, and no feature carries conflicting statuses; the
F14.6 E-case cell was made explicit at the same time.

Gates: Phase 4 OPEN (accountant reviewer TBD); Alpha Pilot gate OPEN and
blocked (accountant reviewer is the remaining blocker — the Phase 12
pull-forwards are all DONE); Phase 14/15 gate reviews after the joint
push + CI green.

Snapshot scope (base local commit `631efd4`, GitHub head `f174a838`):
237 changed paths, 20,115 insertions / 158 deletions, 2.58 MiB content,
11,605-byte manifest; exclusions clean (no `.github/workflows/ci.yml`,
no `public/favicon.ico`); no binaries, no sensitive paths; 18 migrations
(000230–000247), 14 test files. The review commit adds this document and
this section, taking the pushed set to 238 paths.

MySQL pre-push checks: every new index/unique either has an explicit
short name or a generated name ≤ 55 chars (under 64); no `nullOnDelete()`
without `->nullable()` in 000230–000247; no TODO/FIXME/stub markers in
changed files (the single grep hit is ISO code `XXX` as a test fixture);
`IndexNameLengthTest` + `ForeignKeyNullabilityTest` green (part of the
1547). Real MySQL 8.4 verification waits for CI after the push.

## 170. CI run #20 — one MySQL-only failure, fixed (5 Dec 2026 ~09:50 EET)

CI run #20 (https://github.com/HadyAbdelmonem/dukkanos/actions/runs/47494414892)
on the Phases 14+15 push (`3d7b3fd6`): **8 of 9 jobs passed** (Lint,
PHPStan, Vitest, vue-tsc, Vite build, migrate:fresh + seed, security
audit, E2E smoke). The Backend job failed with **1 failed, 1546 passed
(22038 assertions)**: `ProjectsTest` — "a project is created with a BOQ
line and the code is sequential" — the project show page returned HTTP
500 on MySQL: `SQLSTATE[42S22]: Column not found: 1054 Unknown column
'name' in 'field list'` — `select id, name from products where
products.id in (...)`, from `ProjectController::show` line 108 loading
`boqLines.product:id,name`. The Product model has no `name` column (it
is `name_ar` / `name_en`); every other product eager-load in the
codebase already uses `name_ar` — this one line was missed in F15.2.

Why it passed locally: SQLite's double-quoted-string fallback. Eloquent
quotes identifiers with `"..."`, and when the quoted name matches no
column SQLite treats it as a string literal instead of erroring — the
query returned the literal `'name'` per row, the model loaded with
`name_ar` null, and the test (which did not assert the product name)
passed. Verified by direct query against the sqlite test schema.
Lesson recorded in `~/AGENTS.md`.

Fix: the eager load is now `boqLines.product:id,name_ar` (the progress
mapper already read `->name_ar`), and the test now asserts
`boq.0.product_name` equals the fixture product's `name_ar`, so SQLite
catches this class of bug too. Deliberate-failure proof: reverting the
column to `id,name` fails the strengthened test locally (1 failed at
line 288); restored → green. ProjectsTest: 8 passed (89 assertions).
Full verification on the fix (fresh sqlite, log
`~/workspace/logs/ci20_pest.log`): **Pest 1547 passed (22056
assertions)**; Pint PASS 1625; PHPStan OK L6; ESLint 0 errors (21
warnings — all pre-existing); Prettier clean; vue-tsc clean; Vitest 26
passed; build 4.75s; migrate:fresh --seed clean (250 migrations). The
first verification run was interrupted by a platform restart that wiped
PHP mid-suite (Pint + PHPStan had passed, Pest was partway); PHP was
restored via the lock-free pounce (8.4.28 + gd/zip confirmed) and the
full chain re-run from scratch. **Re-pushed 5 Dec 2026 ~10:05 EET under
the same approval (CI-fix pushes follow the CI #13 precedent): 4 paths,
remote head `f00c44ee`, snapshot sync entry 25.** CI run #21
(https://github.com/HadyAbdelmonem/dukkanos/actions/runs/47497345738)
**GREEN 5 Dec 2026 ~10:26 EET — all 9 jobs passed** (Backend Pest on
MySQL 8.4, Lint, PHPStan, Vitest, vue-tsc, Vite build, migrate:fresh +
seed, security audit, E2E smoke; 19m 11s). Phases 14+15 are now verified
on real MySQL 8.4. The Phase 14/15 gate reviews are the next step.

## 171. Phase 14 gate review — PASSED (5 Dec 2026 ~11:10 EET)

Phase 14 is complete: F14.1–F14.6 Done, E14.1–E14.8 verified — F14.1
E14.1, F14.2 E14.2, F14.3 E14.3+E14.4, F14.4 E14.5, F14.5
E14.6+E14.7+E14.8; F14.6 has no dedicated E-case (conditional feature
per Roadmap §6) and closes via its dedicated tests
(`tests/Feature/Fx/ForeignSalesTest.php`, 7 tests, 56 assertions).
Gate criterion (Roadmap §Phase 14 Tests): "rate edge cases, partial
settlements at different rates, revaluation reversal, landed-cost
allocation rounding, TB still balanced." It is met: rates are
effective-dated with history and every document retains the rate used
at posting (E14.1); foreign purchases settle partially in foreign or
base currency with per-currency supplier balances and no silent mixing
(E14.2); realized gain/loss posts per allocation on the settled portion
only (E14.3); period-end revaluation posts one journal per currency,
reverses the next day, and re-running is idempotent (E14.4); receipts
capitalize into base currency at the transaction rate and the moving
weighted average stays correct across rate changes and partial sales
(E14.5); landed cost allocates by value, quantity, weight or volume
with the total exactly equal to the source cost after rounding (last
non-zero-basis line absorbs the remainder) and the method auditable
(E14.6); partly-sold receipts get explicit documented cost adjustments
and posted history is never rewritten (E14.7); inventory valuation,
landed-cost clearing, FX gain/loss, payables and the trial balance stay
balanced after every scenario (E14.8). The shared residual — real
MySQL 8.4 verification — is closed: CI run #21 is GREEN (§170), and
the comprehensive review §169 PASSED (1547 passed locally). Carried
residuals (unchanged, not blockers): the F14.6 per-line rounding
residue (2000.00 / 48.50 = 41.2371, GL and base outstanding carry
1999.9994, journal balanced in base); no foreign price lists;
`use_last_price` is currency-blind across currencies; the POS sells in
base only; no provider adapter (manual rate entry) and no rate-staleness
alerts; foreign↔foreign settlement refused; withholding refused
cross-currency. Gates unchanged: Phase 4 OPEN (accountant TBD), Phase
11 OPEN, Phase 12 OPEN, Phase 13 gate review pending, Alpha Pilot
explicitly OPEN and blocked. Next: Phase 15 gate (§172).

## 172. Phase 15 gate review — PASSED (5 Dec 2026 ~11:10 EET)

Phase 15 is complete: F15.1–F15.3 Done, E15.0–E15.7 verified — F15.1
E15.0+E15.1+E15.2+E15.3, F15.2 E15.0+E15.4+E15.5, F15.3
E15.0+E15.6+E15.7. Gate criterion (Roadmap §Phase 15 Tests): "schedule
math with rounding, late fees, BOQ progress, consignment settlement
and returns", plus the E15.0 scope gate (each sub-module confirmed in
Section 6). E15.0 is satisfied by Hady's own 5 Dec 2026 01:14 EET order
confirming all three sub-modules (and F14.6). It is met: the schedule
generates from down payment, count, interval, grace and the fee policy
with the last row absorbing the remainder so Σ = the contract balance
exactly, and due/overdue transitions follow allocations + date (E15.1);
cash/bank/wallet payments allocate to one or more rows, with partial,
early settlement, late fee and restructure, and the GL reconciles
(E15.2); over-allocation and duplicate payments are rejected,
permissions govern fee/restructure actions, and no interest or fees run
contrary to approved policy — the policy is zero by default per Hady's
recorded default (E15.3); the BOQ lifecycle runs project → quotation →
progressive fulfillment with ordered = delivered + remaining, and
returns reduce delivered quantities (E15.4); project statements and
profit reconcile with received shown informational only and never
double-counted, and closing blocks new activity (E15.5); consignment
receipts create no ordinary payable, with supplier ownership and the
agreed cost identified per lot (E15.6); consignment sales create the
payable at the agreed cost, unsold returns reduce consignment stock,
settlement clears the payable, and stock, payable, reports and journals
reconcile (E15.7). The shared residual — real MySQL 8.4 verification —
is closed: CI run #21 GREEN (§170); comprehensive review §169 PASSED.
Carried residuals (unchanged, not blockers): no settlement discount
(needs the accountant's policy); the floor/below-cost policy is NOT
enforced on BOQ → quotation conversion (needs the accountant's
confirmation); no project reopen action; BOQ prices are base-currency
(a foreign-currency invoice still fulfills by QUANTITY); the BOQ is not
a stock reservation; no cable-roll or foreign-currency consignment
sales (refused at posting); the consignment purchase invoice carries no
tax; a consignment sales return is restock-only. The two
accountant-dependent residuals (settlement-discount policy, BOQ floor
policy) are carried the same way the F8.8 provisional forfeiture was
carried through the Phase 8/9/10 gates — they do not block this phase
gate; they are items for the accountant reviewer. Gates unchanged:
Phase 4 OPEN (accountant TBD), Phase 11 OPEN, Phase 12 OPEN, Phase 13
gate review pending, Alpha Pilot explicitly OPEN and blocked. Next:
Alpha Pilot launch readiness (§173).

## 173. Alpha Pilot Launch Readiness (5 Dec 2026 ~11:15 EET)

Recorded per Hady's 5 Dec 2026 instruction: run the Phase 14/15 gate
reviews (§171/§172, both PASSED), keep Phase 16 deferred per ADR-013
until after the Alpha Pilot, and list exactly what remains before the
pilot can start in the shop.

### Phase gates — Phases 0–15

| Phase | Gate status |
|---|---|
| Phase 0 — Foundations | APPROVED (1 Dec 2026, decisions G1–G17) |
| Phase 1 — Scaffold & CI | NOT fully met — F1.3 CI is satisfied in practice (CI runs #11–#21 green on GitHub Actions); E1.1 Docker half + E1.7 remain open and close at deployment on the VPS (his 1 Dec 2026 decision: no Docker in the build VM) |
| Phase 2 — Identity, security, tenants | PASSED (§29) |
| Phase 3 — Catalog & units | APPROVED (push `a2d5de9b`) |
| Phase 4 — Accounting core | OPEN — accountant reviewer Q14 TBD (the gate itself) |
| Phase 5 — Payments & cash | APPROVED (§78) |
| Phase 6 — Inventory & warehouses | APPROVED (§78) |
| Phase 7 — Stock operations | PASSED (§91) |
| Phase 8 — Sales & POS core | Gate review §106 — criterion met |
| Phase 9 — Cash, cheques, custody, day close | PASSED (§130) |
| Phase 10 — Dashboards, reports, alerts | PASSED (§131) |
| Phase 11 — Financial statements & period close | OPEN — accountant sign-off needed (E11.7) |
| Phase 12 — UX, printing, security, PDPL, backups, support | OPEN — accountant sign-off + legal review (E12.8) |
| Phase 13 — Withholding/stamp taxes & e-invoice | OPEN — gate review §174 (feature work complete + verified; held open pending tax specialist + accountant review) |
| Phase 14 — Foreign currency & landed cost | PASSED (§171) |
| Phase 15 — Installments, projects/BOQ, consignment | PASSED (§172) |

### Alpha Pilot prerequisites (Roadmap §Alpha Pilot Gate) — status

1. Hourly encrypted tenant-isolated backups + **successful restore
   drill** vs approved provider object storage — PARTLY DONE. The
   mechanics are built and tested (F12.11: hourly scheduler, retention,
   integrity verification, staging restore, pre-restore backup,
   rollback). Provider now confirmed: **Cloudflare R2** (5 Dec 2026,
   §175). Still open: the drill itself — there is no production
   storage yet to drill against. Needs Hady: drill runs after deploy.
2. Minimum printing — DONE (F12.2: 80 mm Arabic receipt + basic A4
   invoice + preview).
3. Minimum reports — DONE (F10.2 subset: stock on hand, item card,
   daily sales, customer/supplier balances and aging, per-account
   cash/bank/wallet statements, day-close report).
4. Accountant review of posting rules for Phases 4–9 (Q14) — OPEN.
   Needs Hady: name the reviewer.
5. Security essentials — DONE (F12.9, E12.7 verified; owner 2FA, rate
   limits, no secrets in repo).
6. Short Arabic setup/usage guide + rollback plan — DONE as artifacts
   (F12.7 manual; `docs/support/runbook.md` with rollback). The
   rehearsal is a checklist attestation (see below).
7. Pilot opening balances + stock import reconciled/approved, with
   provenance and a cutover snapshot — OPEN (no pilot business or live
   data exists yet). Needs Hady: import + reconcile + approve after
   deploy.
8. Staff roles, approval paths, support contact, incident/rollback
   procedure, daily discrepancy log rehearsed — OPEN. Needs Hady:
   enroll staff, set the support contact, rehearse.
9. Data privacy/consent + retention reviewed; no production data in a
   sandbox — OPEN (E12.8 PDPL review pending qualified legal counsel).
   Needs Hady: legal counsel review.

### The 10-item Pilot Checklist (Support page, F12.14)

Seven LIVE items computed from real pilot-business state + three owner
ATTESTATIONS (stored with timestamp + user). The checklist REPORTS; it
never signs a gate. All ten are currently undone for the pilot simply
because the pilot business does not exist yet — the checklist is
per-business:

| # | Item | Source | Maps to |
|---|---|---|---|
| 1 | Opening balances posted | live (posted `opening_balances` journal) | prereq 7 |
| 2 | A staff member enrolled | live (active member besides owner) | prereq 8 |
| 3 | Support contact set | live (`support_contact_name`) | prereq 8 |
| 4 | Accountant reviewer named | live (`accountant_reviewer`) | prereq 4 |
| 5 | Successful backup within the last 2 hours | live (latest succeeded `BackupPoint`) | prereq 1 |
| 6 | Printing configured | live (print footer text set) | prereq 2 |
| 7 | Owner 2FA confirmed | live (`two_factor_confirmed_at`) | prereq 5 |
| 8 | Guide read | attestation (owner ticks) | prereq 6 |
| 9 | Rollback rehearsed | attestation (owner ticks) | prereq 6/8 |
| 10 | Discrepancy log rehearsed | attestation (owner ticks) | prereq 8 |

### Exact items needed from Hady before launch

1. Name the accountant reviewer (Q14) — unlocks the Phase 4 gate, the
   Phase 11/12 sign-offs, Alpha prerequisite 4, and the two open
   policies (installment settlement discount; BOQ floor/below-cost).
2. Instruct/confirm the PDPL legal-counsel review (E12.8) —
   prerequisite 9.
3. Backup provider — **DECIDED: Cloudflare R2** (5 Dec 2026, §175);
   the restore drill still runs after deploy.
4. Provision the VPS (Ubuntu 24.04, Docker Compose, Cloudflare SSL)
   and confirm the deployment target — closes E1.1/E1.7 and is where
   the restore drill runs.
5. After deploy: create the pilot business, import the opening balances
   + stock, reconcile and approve them — prerequisite 7.
6. Enroll staff with roles; set the support contact name + phone.
7. Set the print footer text; confirm the 80 mm receipt + A4 invoice
   print in the shop.
8. Confirm owner 2FA on the pilot business.
9. Tick the three attestations on the Support page: guide read,
   rollback rehearsed, discrepancy log rehearsed.
10. Run the private, closed 2-week shadow pilot on the first test
    shop: the old system stays the source of truth; each day compare
    sales totals, cash/wallet balances and key stock quantities; log
    every discrepancy as a bug with root cause.

### Judgment flags (not pilot blockers — Hady's call)

- Tax specialist review of Phase 13 (ETA e-invoice, withholding,
  stamp duty) is **strictly required before commercial/public
  signups** (§174/§175). The private closed shadow pilot may run
  without it, since the old system is the source of truth.
- Q14 as written covers posting rules for Phases 4–9. **Approved 5 Dec
  2026: the accountant's scope is extended to the new Phase 13–15
  posting rules** (§175), and the sign-off is strictly required before
  public signups. The reviewer is still TBD — the gate stays locked
  until named.
- Google Drive backup stays DISABLED by default behind its closed
  legal gate (no Google approval exists) — no action needed; hourly
  backups run on the chosen provider storage.

### Phase 16 — deferred (confirmed 5 Dec 2026)

Phase 16 stays deferred per ADR-013 until after the Alpha Pilot is
validated: F16.1 POS suggestions, F16.2 deferred conditionals
(advanced promotion engine F3.13/F8.13, delivery board F8.14, full
warranty/service tickets F8.15), F16.3 HR & payroll, F16.4 AI
supplier-invoice import, F16.5/F16.6 full offline POS & multi-branch
consolidation, F16.7 SaaS & platform extensions (after pilot validation
only). FEATURE_LEDGER.md F16 rows remain Not started; nothing in Phase
16 is built or exposed.

## 174. Phase 13 gate review — OPEN (5 Dec 2026 ~11:20 EET)

Phase 13 is complete as a build: F13.1–F13.5 Done, E13.1–E13.7
verified — F13.1 E13.1+E13.2, F13.2 E13.3, F13.3 E13.4, F13.4
E13.5+E13.6, F13.5 E13.7. Gate criterion (Roadmap §Phase 13 Tests):
"rate changes by effective date, rounding with tax, mixed-rate
invoices, returns with tax, submission retry/idempotency." The
technical evidence meets it: effective-dated tax rules apply the
correct rule per document date and posted historic documents retain
their original calculation (E13.1); the VAT return ties the tax
sub-ledger to the GL input/output accounts with mixed rates, credit
notes and returns reconciling, Art. 22 carry-forward, and filing
freezes the return (E13.2); withholding attaches at payment on the net
excluding VAT (minimum EGP 300, accounts 1450/2420/5510, quarterly
remittance + claim) with unsupported rule combinations rejected instead
of guessed (E13.3); stamp duty is auto-assessed on sales invoices at
posting on the gross total (accounts 2430/5520, monthly remittance)
with rates as configuration, never hard-coded (E13.4); the e-invoice
adapter runs the real HTTP gateway behind the explicit
`ETA_USE_REAL_GATEWAY` switch (fake runs until then), encrypted
per-business credentials, ETA v1.0 JSON with itemCode = the product
barcode, idempotent submit, polling, hourly retries that refuse a
different UUID, HMAC webhook, cancel, no journal posted (E13.5);
timeouts, retries and duplicate webhooks cannot duplicate external
submissions, invoices or journals, and an invalid signature or unknown
external status is rejected/logged safely (E13.6); tax reports and
exports match the source documents and the GL, are gated on
`tax.manage`, and clearly flag estimates/incomplete data (E13.7). The
shared residual — real MySQL 8.4 verification — is closed: CI run #19
GREEN on real MySQL 8.4 (§157 review PASSED, 1449 passed).

**Verdict: the gate stays OPEN.** The Roadmap's Phase 13 header states
"a tax/accounting specialist must review before commercial use", and
E13.7 states "Accountant review remains mandatory". By the Phase 11
precedent (E11.7 is the Phase 11 gate accountant review — open), a
mandatory specialist/accountant review written into the gate means the
gate cannot pass until it happens. The gate is held open pending (1)
the **tax specialist review** of the Phase 13 tax work (VAT returns,
withholding, stamp duty, e-invoice, tax reports) and (2) the
**accountant review** of the tax postings. This is a review gate, not a
build failure: the feature work is complete and verified, and the
closed shadow pilot may run (see §175) — but **no commercial/public
signups** until both reviews pass. Carried residuals (unchanged, not
blockers for the pilot): no ETA credentials/sandbox account/HSM exist —
the real e-invoice gateway is untested against the live ETA; the exact
Form 41 file layout is unverified; ETA facts verified from secondary
sources only (portal not checked); non-resident withholding out of
scope; no filing/export formats beyond the three tax reports. Gates
unchanged: Phase 4 OPEN (accountant TBD), Phase 11 OPEN, Phase 12
OPEN, Phases 14+15 PASSED (§171/§172), Alpha Pilot explicitly OPEN and
blocked until §175's commercial gates pass. Next: the SaaS commercial
gates (§175), then the VPS provisioning for the closed pilot.

## 175. DukkanOS is a public multi-tenant SaaS platform — commercial gates (5 Dec 2026 ~11:20 EET)

Clarification recorded per Hady's 5 Dec 2026 instruction: DukkanOS is
a **public multi-tenant SaaS platform**, not a single-shop internal
tool. Consequence: the commercial, legal and tax compliance gates are
strictly enforced before public signups open. The platform is
tenant-ready (business_id scoping everywhere, tenant-isolated backups,
per-tenant settings); the SaaS-specific build items (F16.7
subscriptions/plans/entitlements, platform admin, public API) remain
Phase 16, deferred until after the pilot.

### Accountant reviewer (Q14) — TBD, scope extended

- **Reviewer: TBD.** Hady has not named the accountant reviewer yet;
  the gate stays locked until a name is recorded. Nothing in this
  section invents one.
- **Scope extension APPROVED (5 Dec 2026):** the accountant review
  covers the original Q14 scope (posting rules for Phases 4–9) **and**
  the Phases 13–15 posting rules (VAT, withholding, stamp duty, FX,
  landed cost, installments, consignment) **and** the two open
  policies (installment settlement discount; BOQ floor/below-cost).
- **Accountant sign-off is strictly required before commercial/public
  signups** — alongside the Phase 13 tax-specialist review (§174) and
  the PDPL legal review below. The three together are the commercial
  launch gate.

### Tax specialist review (Phase 13) — strictly required

Per §174, the tax specialist review of the Phase 13 tax work is
strictly required before commercial/public signups. The closed shadow
pilot may run without it (old system remains the source of truth).

### PDPL legal counsel review (E12.8) — stays OPEN

E12.8 stays OPEN until a qualified lawyer reviews the **Terms of
Service, Privacy Policy, and tenant data processing terms** prior to
the public SaaS launch. No legal-compliance claim is made before that
review. (E12.8 is also Alpha prerequisite 9 in §173.)

### Cloud backup provider — Cloudflare R2 (confirmed)

**Cloudflare R2** is confirmed for encrypted per-tenant hourly off-site
backups, alongside Cloudflare SSL. This closes the Phase 0 provider
choice (R2/B2 was open). The restore drill still runs after deploy
(Alpha prerequisite 1 in §173).

### Default platform policy decisions (5 Dec 2026)

- **Installment early-settlement discount: 0% by default**,
  configurable per tenant later. The current build has no settlement
  discount at all, which matches the 0% default. Per-tenant
  configurability is a future addition, not built.
- **Below-cost BOQ lines: BLOCK by default**, unless overridden by the
  tenant owner. **Enforcement is NOT yet implemented in F15.2** — the
  current behavior is no floor enforcement (see the §172 residual).
  This is a follow-up build: it needs the override mechanism designed
  (per-tenant setting and/or owner override at conversion) and tested.
  Recorded here as a decided default pending implementation; the code
  does not yet enforce it, and this section does not claim otherwise.

### Pilot vs public signups

- **Public signups: LOCKED** until the three commercial gates pass:
  accountant sign-off (extended scope), tax specialist review
  (§174), PDPL legal review (E12.8).
- **Private closed 2-week shadow pilot on the first test shop:
  ALLOWED** in the meantime — one branch, old system as source of
  truth, daily compare of sales totals, cash/wallet balances and key
  stock, every discrepancy logged as a bug with root cause.

## 176. CI run #22 GREEN on the docs push (5 Dec 2026 ~11:39 EET)

Run #22 (https://github.com/HadyAbdelmonem/dukkanos/actions/runs/47504436977)
on the docs snapshot `968fb19b` (§174/§175): **all 9 jobs passed**
(Backend Pest on MySQL 8.4: 1547 passed, 22056 assertions; Lint,
PHPStan, Vitest 26, vue-tsc, Vite build, migrate:fresh + seed, security
audit, E2E smoke; 10m 24s). The remote repository at `968fb19b` is
verified on real MySQL 8.4. Recorded locally; rides with the next
snapshot push.

## 177. Catalog i18n bug — stray bare value broke the whole `catalog.*` namespace (5 Dec 2026 ~14:10 EET)

Spotted from Hady's screenshot of the business page on his local
machine: the nav pill showed the raw key `catalog.products` (and
`catalog.categories` / `catalog.brands` the same) instead of Arabic.
Root cause: `lang/ar/catalog.php:18` carried a stray bare value
`'الكتالوج',` with no key — a leftover from F3.1 (`cd7b77d`) — and the
same stray line existed in `lang/en/catalog.php:18` (`'Catalog',`).
The PHP translator is unaffected by this (a keyed lookup still works),
but the `laravel-vue-i18n` Vite plugin parses the PHP files with
`php-parser`, and its `parseItem` only merges an array into an object
when EVERY item has a key; one keyless item leaves the whole array as
a JS list of single-key objects, so the flattener emitted
`catalog.0.catalog`, `catalog.1.roll_cut_positive`, ... (232 mangled
keys) and every `$t('catalog.*')` in the frontend rendered the raw
key — business page pills, Products page title, Categories/Brands
table headers, BulkPrices header. Verified against the generated
`lang/php_ar.json` (232 mangled keys, no `catalog.products`) and by
reproducing the parse with the loader directly. Fix: removed the stray
line from both files. Regression test added to
`tests/Feature/LocaleTest.php`: every lang file (ar + en) is scanned
recursively and any bare STRING value inside an array that also has
string keys fails the test — the rule is precise on purpose, because
purely numeric arrays are legitimate lists (`digest.weekdays` 0–6)
and numeric keys mapping to arrays are legitimate too (`errors.php`
403/404/419/500 → title/message). Deliberate-failure proof: restoring
the stray line fails the test (1 failed); removed → 6 passed (154
assertions). Pint PASS on the test file. Frontend rebuild verified:
the built bundle `public/build/assets/php_ar-*.js` now contains
`catalog.products: المنتجات` with zero mangled keys. Full suite on the
fix: **Pest 1549 passed (22189 assertions)**. Local commit pending
push — Hady pulls + rebuilds (`npm.cmd run build`) to see it.

## 178. Business page redesign — pill soup replaced by grouped cards (5 Dec 2026 ~15:45 EET)

Hady reported from his local run: a scrollbar at the bottom of the
business page, a broken arrow, and the section menus "stuck together"
with no usable design — he wants each thing in its own box, stacked
one under the other, easy to fill in. Root cause found in
`resources/js/Pages/Business/Show.vue`: the header carried EIGHTEEN
links/buttons in a single non-wrapping flex row (`flex shrink-0
gap-2`, no `flex-wrap`) inside a `max-w-3xl` column — on any normal
screen the row overflowed the page horizontally, which is the bottom
scrollbar, and the pills sat crammed together with no grouping, which
is the "stuck together" menus. Fix: the header now keeps only the two
real actions (edit business, archive); the 18 links moved into a new
"أقسام النشاط التجاري" section of THREE labelled cards stacked
vertically — الإعدادات والتنظيم (setup, edit settings, members,
roles, audit, privacy, attachments + the sandbox demo-data button),
الكتالوج (products, categories, brands, units, price lists, bulk
prices, search), المالية (cash accounts, approval rules) — each card
a white rounded box with its links in a roomy 2-/3-column grid.
Two new keys (`business.nav_sections`, `business.nav_finance`, ar +
en). The settings summary grid is now single-column on phones
(`grid-cols-1 sm:grid-cols-2`). Verification: `php -l` clean on both
lang files, `vue-tsc` typecheck clean, ESLint clean on Show.vue,
`npm run build` 7.67s, BusinessTest show test 1 passed (14
assertions), LocaleTest 6 passed (154 assertions). The built bundle
contains the new group titles. NOT yet verified visually in a browser
— Hady will judge it live after pull + rebuild. OPEN: the "broken
arrow" — there is no chevron/arrow icon anywhere in the Vue code
(grepped) and the screenshots Hady sent with his message did not
arrive in this chat, so the arrow is unidentified; asked him to
resend the screenshots and point at the arrow. Local commit pending
push together with the i18n fix (§177).

## 179. Header overflow on narrow screens — the real bottom scrollbar (5 Dec 2026 ~16:05 EET)

Hady's screenshots still would not deliver, so the app was inspected
directly in this VM instead: a local run (Playwright + Chromium) of
the real pages, logged in as the Test User, business created through
the UI exactly like Hady did. Two separate horizontal-overflow causes
found. (1) Desktop: the 18-pill row (§178, fixed). (2) Narrow
screens: the `AppLayout` header nav — `flex items-center gap-4`
with NO wrapping — measured 631px wide at a 390px viewport and forced
the whole page to 751px wide, i.e. the bottom scrollbar on a phone or
narrow window. Fix: `flex-wrap` on the header container and on the
nav, so the links flow onto extra lines instead of pushing the page
wider. Verified: business page at 390px now scrollW 390
(hScroll false, was 751) and at 1280px scrollW 1280; the mobile
screenshot shows the header wrapping into tidy lines with every link
visible. The "broken arrow" is most plausibly the logout arrow icon
in that same header — it was measured off-screen (left −114px) while
the nav overflowed, i.e. cut off / half-visible; it is back on screen
after the fix. Hady to confirm after pull + rebuild whether that was
the arrow he meant. Also observed during the visual run: creating a
business redirects the owner to 2FA enrollment (QR + 6-digit code) and
every business page redirects there until enrollment is confirmed —
Hady must already have completed it, since he reached the business
page. Verification: `npm run build` 6.10s, ESLint clean on AppLayout,
BusinessTest 7 passed (61 assertions). Local commit pending push
together with §177 + §178.

## 180. Catalog list pages restyled — Products / Brands / Categories (5 Dec 2026 ~16:20 EET)

Hady's screenshots showed the three catalog list pages were completely
unstyled: no Tailwind classes on ANY element (bare h1/form/label/
input/select/button/table). On the Products page the whole toolbar ran
together with zero gaps (`catalog.create_productcatalog.label_templates
بحث في المنتجاتcatalog.importcatalog.export`), and the filter selects
were bare text with a detached native chevron — that is the "broken
arrow": a select with no border or padding, so its chevron floats on
bare text instead of sitting inside a proper box. The Brands page
showed the same crammed create row. Fix (logic/routes/labels all
unchanged, classes + structure only, following the Members page
pattern): Products — title row with a dark "منتج جديد" button, a
spaced actions row (import/export/search/label templates), a labels
card (copies input + print button), a filters card (three styled
selects + تصفية button), a styled table inside a bordered card with
horizontal-scroll containment, styled pagination. Brands / Categories
— create form in a card (label above input, error text, dark submit),
styled table card, styled pagination. Verification: `vue-tsc`
typecheck clean, ESLint clean on all three files, `npm run build`
8.04s, BrandTest + CategoryTest + ProductTest 18 passed (96
assertions). Visual check in this VM (Playwright, real pages):
Products/Brands/Categories at 1280px and Products at 390px all have
zero horizontal overflow; the screenshots show spaced buttons, the
selects as proper bordered boxes with their chevrons inside, and all
labels in Arabic (the §177 i18n fix live in the build). The Members
page Hady sent needs no change — it already follows this pattern and
was the model. Local commit pending push together with §177–§179.

## 181. Sidebar navigation + full-program overflow sweep (5 Dec 2026 ~16:25 EET)

Hady approved the batch and asked for (1) a check of the whole
program, (2) the bottom scrollbar gone everywhere, (3) the menus on
the side, organized, with dropdown groups. Sidebar built in
`resources/js/Layouts/AppLayout.vue`: the top nav row is gone; the
menus now live in a sidebar on the side (right in RTL, `md:w-64`,
sticky by layout) with grouped, collapsible sections — the business
name at the top, then الإعدادات / الكتالوج / المالية (the same 18
links, each group folding via its chevron), then عام (home,
businesses, invites, help) and حسابي (profile, sessions, 2FA,
logout). Business-aware: the business groups appear only on
`/businesses/{id}/...` pages, derived from the URL + the page's
business prop; the current link is highlighted. On mobile the sidebar
hides behind a القائمة toggle in the slim header (language switch
stays in the header). The business page's stacked nav-cards section
was removed (the sidebar replaces it); the sandbox demo-data button
moved back into the page header. Three new keys in `app.nav`
(general/account/menu, ar + en). Overflow sweep in this VM
(Playwright, real pages, 14 routes × 1280px + 390px = 28 checks):
ZERO horizontal overflow anywhere — the bottom scrollbar is gone on
every checked page. Verification so far: `php -l` clean, `vue-tsc`
typecheck clean, ESLint clean, `npm run build` 7.01s, BusinessTest +
LocaleTest 13 passed (215 assertions). Full program check (full Pest
suite) running in the background at commit time; Pint + PHPStan +
ESLint + Vitest follow after it. Local commit pending push together
with §177–§180 — Hady reviews the sidebar screenshot first.

## 182. UI font — IBM Plex Sans Arabic + IBM Plex Sans (5 Dec 2026 ~16:30 EET)

Hady asked for a clear font fit for customers and what accounting
programs use best. Researched (Dec 2026 guides, tested in real
dashboards): financial/fintech type needs tabular figures — equal
-width digits so amount columns align — and the Arabic UI needs a
face that stays clear at 14px in dense tables with a matching Latin
alphabet. The consensus pick for dashboards/dense Arabic UI is
**IBM Plex Sans Arabic** (clear at small sizes, narrow so more text
fits a table cell, Latin digits tabular by default, pairs natively
with IBM Plex Sans for English, OFL free for commercial use).
Ruled out: Tajawal / Almarai / Readex Pro (proportional digits only
— price columns do not line up); Cairo is a headings font, not the
UI face. This also settles the webfont choice deferred at F12.2
(app.css carried a note that Instrument Sans is Latin-only and the
Arabic fell back to Segoe UI/Tahoma). Implementation: self-hosted via
`@fontsource/ibm-plex-sans-arabic` + `@fontsource/ibm-plex-sans`
(weights 400/500/600/700), imported in `resources/css/app.css`,
`--font-sans` set to the Plex stack, `font-variant-numeric:
tabular-nums` on body so every number column aligns. No CDN
dependency — the font works offline (F12.6) and Vite bundles the
files into public/build (80 Plex woff2 files in the build).
Verification: build 10.91s, Prettier clean, Playwright real-page
check — `document.fonts.check('IBM Plex Sans Arabic')` true, body
font-family starts with IBM Plex Sans Arabic, tabular-nums applied,
no horizontal overflow; screenshots show the new letterforms.
(The standalone "IBM Plex Sans" family reports not-loaded in the
check because the Arabic family already supplies the identical Plex
Latin glyphs, so the browser never needs the second file.)
Full program check: full Pest suite **1549 passed (22199
assertions)** on the sidebar tree; Pint + PHPStan + ESLint + Vitest
running at commit time. Local commit pending push together with
§177–§181 — Hady reviews the font preview first.

## 183. Full program check COMPLETE — one real bug found and fixed (5 Dec 2026 ~16:40 EET)

The full check Hady asked for (§181) finished: full Pest suite
**1549 passed (22199 assertions)**; Pint **PASS, 1625 files**;
PHPStan **0 errors**; ESLint **0 errors, 21 warnings — all
pre-existing, none in the changed files** (Reconciliation props,
CashSessions attribute order, PartyShow block order, Products/Show
props, one test file); `npm run build` green; Vitest **27 passed**
after one fix. The check earned its keep: Vitest caught a real bug
my sidebar introduced — `AppLayout.vue` read `page.url` directly,
and the AppLayout unit test mounts with a minimal `usePage` mock
that has no `url`, so the layout crashed with `TypeError: Cannot
read properties of undefined (reading 'match')`. Fix: the layout
now reads the URL defensively (`page.url ?? ""`) and the test mock
carries a `url`, plus a new test asserting the business sidebar
groups (settings / catalog / finance) render on a business page.
Verification after the fix: Vitest 14 files / 27 tests all passed,
`vue-tsc` clean, ESLint clean on the touched files, build 5.76s.
Local commit pending push together with §177–§182.

## 184. UI batch push DONE (5 Dec 2026 ~16:40 EET)

Hady approved the push ("ارفع كل الإصلاحات دلوقتي"). Pushed 9
local commits (1dfe791 + 8c16cb6 + 0078508 + 9e558e0 + 9730458 +
41009ef + ab401a6 + 25a1293 + 75b1160), 17 files, 831,734 bytes:
catalog i18n fix (§177), business page redesign (§178), header wrap
(§179), catalog list styling (§180), sidebar navigation (§181),
IBM Plex Sans Arabic font (§182), AppLayout url-crash fix (§183),
plus the CI #22 record. Remote head verified before the push
(968fb19b) and after: new head
**ea6455e3915b63717fc8c55c2b2856a0c20fbfc4**. Sync entry 27
appended. CI run for the new head pending (check the Actions page);
a CI failure after a green local suite follows under the same
approval per the CI #13 precedent.

## 185. Select arrows to the right + locale switch actually switches (5 Dec 2026 ~17:00 EET)

Hady's screenshot (audit filters) showed the three select chevrons
on the far LEFT of their boxes, detached from the right-aligned
text, and the English button did nothing. Two fixes, both verified
in this VM on the real audit page. (1) Arrows: native `<select>`
arrows sit on the left in RTL. A global rule in `resources/css/
app.css` now hides the native arrow (`appearance: none`) and draws
a custom chevron on the physical RIGHT of every select (right in
both directions — in LTR the native arrow is on the right too),
with right padding keeping the text clear of it; the rule is
unlayered on purpose so it beats the `px-3` utility. (2) Locale
switch: the POST to `/locale/en` succeeded (302) and the session
stored English — the server side was fine (LocaleTest asserts
exactly this) — but the page stayed Arabic. Root cause: the
frontend translations (laravel-vue-i18n) read the active language
from `<html lang>` ONCE at app mount, and an Inertia page swap
never reloads them, so the session changed and the strings did
not. Fix: `switchLocale` in AppLayout now reloads the document
after the switch succeeds. Verification: computed style shows the
custom chevron at right 12px with 40px right padding; clicking
English now renders `lang="en" dir="ltr"` with h1 "Audit log",
and clicking العربية returns to Arabic — no console errors.
Typecheck + ESLint clean, build 6.66s, Prettier clean, Vitest 27
passed, LocaleTest 6 passed. Local commit pending push.

## 186. All unstyled pages restyled (5 Dec 2026 ~17:25 EET)

Hady: the unstyled pages (his screenshots: Products/Create,
Units/Index, product search) were still bare, and he asked for
ALL pages of that kind to be fixed, not just those three. A grep
audit found 47 Vue files with zero Tailwind classes plus 9
barely-styled ones. All 54 files restyled to the house pattern
(Members/Index model: container, title row, white form/table
cards, labelled inputs, dark primary buttons, EmptyState) —
template/classes only, no logic, route, prop, v-model, handler,
label, or translation key changed. Groups: Accounting 12
(Chart/Journals/Mappings/OpeningBalances/Periods/PostingMatrix/
Reconciliation, incl. Journals/Index), Business 16 (Backups,
CashAccounts, PaymentMethods, Payments, PrivacyNotice, Support,
Einvoice ×3, Inventory ×4), Catalog 19 (incl. the three
screenshotted pages), Parties 7 (incl. Suppliers/Index).
Deliberately left alone: Catalog/Labels/Print.vue (mm-exact print
sheet — Tailwind classes could disturb the print layout) and
Business/LinkedRecords/Show.vue (already styled). Flags: Einvoice
pages have no AppLayout (group-wide, not a one-off — adding it
is a separate decision); Chart/Create's form carries `name_en`
with no input for it; Products/Edit has a duplicated
`reorder_quantity` error div (pre-existing copy-paste); Party
Show EmptyStates reuse the section-heading key (no "none yet"
key exists). Verification: typecheck clean, ESLint 0 errors
(21 pre-existing warnings, unchanged count), build 5.64s,
Prettier clean on all touched files; Pest Catalog 190 passed,
Parties 49, Accounting 76, Business 478 (793 total, 0 failed);
Playwright sample of 7 pages (Products/Create, Units, Search,
Chart, Customers/Create, CashAccounts/Create, Backups) at
1280px and 390px — zero horizontal overflow, no console errors.
Local commits only, no push (Hady approves pushes).

## 187. Full program check on the Part A batch (5 Dec 2026 ~17:50 EET)

Full check on HEAD `1a5cd5a` (Part A fixes + Chart/Edit name_en
follow-up), run in order, no push. Typecheck clean (vue-tsc,
0 errors); ESLint 0 errors, 21 warnings — the same pre-existing
21, count unchanged (the one warning file inside the batch,
Accounting/Reconciliation/Index.vue, carries prop-name-casing
warnings on props the template-only restyle did not touch);
build 7.02s; Vitest 14 files, 27 tests, all passed. Full Pest
suite (one process, SQLite `/tmp/dukkanos_fullcheck_b.sqlite`):
**1550 passed, 22223 assertions, 0 failed** in 398.35s (~6.6
min) — 1549 → 1550 is the one new LocaleTest case. Pint PASS
(1625 files); PHPStan level 6, 0 errors. Playwright sweep
(fresh seeded SQLite DB, serve on 8123, login + 2FA enroll via
TOTP): **35 routes × 2 viewports (1280px + 390px) = 70 checks**,
0 HTTP ≥ 400, 0 console/page errors, **1 overflow**:
`/businesses/1/audit` at 390px (scrollWidth 515 vs 390). Cause:
the audit table is 515px wide and its wrapper is
`overflow-hidden` with no `overflow-x-auto`
(`Business/Audit/Index.vue:209`); the file is untouched since
F2.6 and is not in this batch — open finding, deliberately not
fixed here (needs Hady's call; the obvious fix is adding
`overflow-x-auto` to that wrapper). Route adjustments from the
planned list (verified against `route:list`): catalog pages live
at `/businesses/1/categories`, `/brands`, `/units` (no
`/catalog/` prefix); einvoice pages at
`/businesses/1/einvoice-submissions` and
`/businesses/1/einvoice-connection`. Part A render checks, all
pass: Einvoice Index + Connection both show the sidebar
(`aside` visible, grouped nav) and header (h1 "الفاتورة
الإلكترونية / الإيصال الإلكتروني"); Chart/Create shows the
`#name_en` input with label "الاسم بالإنجليزية"; Products/Edit
renders exactly one `reorder_quantity` error div after a
server-side validation failure ("حقل reorder quantity يجب ألا
يقل عن 0.") — note the input's native `min="0"` blocks the
submit in the browser, so the server error only renders when
native validation is bypassed; Customers/Show and
Suppliers/Show show the new "none yet" texts (contacts,
addresses, supplier product codes). MySQL pre-push check
(skill): no migrations in the batch (`git diff 75b1160..HEAD`,
0 migration files); no PHP query code changed (only lang files,
LocaleTest, Vue templates); no eager-load column lists in
changed files; the LocaleTest additions are pure translation
assertions with no literal FK ids and no cross-table id
comparisons. CI on real MySQL 8 remains the final gate — local
green is not MySQL verification. Screenshots:
`~/workspace/dukkanos-einvoice-sidebar-2026-12-05.png`,
`~/workspace/dukkanos-chart-create-name-en-2026-12-05.png`,
`~/workspace/dukkanos-audit-390-overflow-2026-12-05.png`.
Local commit only, no push (Hady approves pushes).

## 188. Audit page 390px overflow fixed (5 Dec 2026 ~18:00 EET)

The §187 sweep found exactly one overflow: `/businesses/1/
audit` at 390px (scrollWidth 515 vs 390). The table wrapper was
the first suspect, but measuring the real page showed the wrapper
was already contained — the true culprit was the filter form's
`grid grid-cols-2`, whose min-content (two date inputs side by
side + selects) is 482px wide and cannot shrink. Fix, both in
`Business/Audit/Index.vue` and matching the house pattern:
table wrapper `overflow-hidden` → `overflow-x-auto` (same as
Brands/Index), filter grid `grid-cols-2` →
`grid-cols-1 sm:grid-cols-2`. Verified in the VM: audit page
scrollWidth 390 at 390px and 1280 at 1280px, zero overflow,
no console errors; AuditViewerTest + AuditLoggerTest 16 passed.

## 189. UI batch 2 push DONE (5 Dec 2026 ~18:15 EET)

Hady approved the push ("تمام ارفع كل التعديلات"). Pushed 10
local commits (e391443 + 3b001fc + ade1686 + a4bb311 + 98cc407 +
2513485 + 4d99ff8 + 1a5cd5a + 177002c + 80f3b6f), 63 files,
997,111 bytes: select arrows to the right + locale reload (§185),
54-page restyle (§186), the 4 pre-existing fixes + Chart/Edit
name_en (§187), the audit 390px overflow fix (§188), plus the
full-check record. Remote head verified before the push
(ea6455e3) and after: new head
**f6cc3f8ed0ebea7cbb32e31f7c0844dd4fc9abb2**. Sync entry 28
appended. CI run for the new head pending (check the Actions
page); a CI failure after a green local suite follows under the
same approval per the CI #13 precedent.

## 190. Platform Roadmap Phase 17 implemented, unverified (13 Dec 2026)

Hady approved continuing with full caution on the third branch
(`dukkanos-platform`, based on the ui-redesign tree with its
uncommitted changes left untouched — nothing reverted,
committed or pushed). Phase 17 only (F17.1–F17.9); Phases
18–22 not started, no subscription/billing/trial/SMS code.

Delivered: `users.is_platform_owner` granted only by
`PlatformOwnerSeeder` (`PLATFORM_OWNER_EMAIL`, audited, never
mass-assignable); one `platform` gate + `PlatformPolicy` +
`EnsurePlatformOwner` middleware (shop user 403 page and JSON,
refusal audited, `business_id` null); metadata-only console on
its own layout (overview counts, shops list/detail, users,
cross-business activity; every read/write/failure audited);
one-transaction idempotent shop provisioning (business +
settings + roles + accounting foundation + owner user + Owner
membership + default branch/warehouse/cashbox + idempotency
ledger; same key+payload replays, different payload 409;
credentials shown once, never stored/logged); one business
per provisioned owner (`businesses.provisioned_owner_id`
unique — deliberately not the dropped F2.3 `owner_user_id`;
legacy multi-shop owners grandfathered with a null stamp);
suspend/activate (login refused, live sessions killed +
remember tokens rotated with the platform session preserved,
business routes 403, archive/unarchive/invite-accept cannot
escape a suspension, repeats are audited-once no-ops);
business creation and `/setup` locked to the platform owner
(endpoint 403 + chooser entries hidden). Arabic UI, Dukkan
branding, dd/mm/yyyy dates. ADRs P17-ADR-01..08 in
`docs/adr/` (06–08 recorded for Phases 18/20, not built).
FEATURE_LEDGER Phase 17 rows: all `Implemented (unverified)`.

Commands run (SQLite, this VM): PlatformConsoleTest 21
passed (325 assertions, E17.1–E17.6 + adversarial cases);
Business+Platform suites 569 passed with 2 failures in
OwnerMigrationTest caused by reusing the dropped
`owner_user_id` name — fixed by renaming to
`provisioned_owner_id`, after which OwnerMigrationTest +
Platform pass (23 tests); Identity+Architecture 44 passed;
Localization+MemberInvite+AuditViewer 45 passed;
BusinessTest/SetupWizardTest/BusinessCreationSeedingTest 18
passed (actors updated to the platform owner, F17.9 behaviour
change). Migration `2026_12_13_000002` migrate:fresh +
rollback + migrate verified on a scratch SQLite file. Pint
clean on touched files, PHPStan level 6 clean on touched
paths, Prettier clean, ESLint clean, `vue-tsc` clean, Vite
build succeeds. Vitest: 186 passed, 1 failed
(DateFormatGuard caught native date inputs in the new
activity filters) — fixed with `DateField`, guard test then
passes; full Vitest not re-run after the fix.

NOT verified: the Phase 17 rendered browser gate (console
empty state → create shop → owner signs in → suspend →
refused → reactivate → audit feed, with screenshots) has not
run; real MySQL 8.4 CI has not run; the seeder has not been
run against any live database; no deploy. The phase is not
complete until the rendered gate and CI pass and Hady
approves. Open decisions Q-1/Q-2 (subdomain transport, SMTP)
belong to Phases 18/19 and were not needed here; Q-3/Q-4/Q-5
defaults were implemented as recorded in the ADRs.

## 191. Platform Roadmap Phase 18 implemented, unverified (13 Dec 2026)

Hady approved continuing with full caution on the third branch
(`dukkanos-platform`; the uncommitted base + Phase 17 work left
untouched — nothing reverted, committed or pushed). Phase 18
only (F18.1–F18.7); Phases 19–22 not started, no
subscription/billing/trial/SMS code.

Transport decision (Q-1, P18-ADR-01): **the shop address is the
path prefix `/s/<slug>`** — no wildcard TLS is available on the
current hosting, so real subdomains are NOT live. The slug stays
in `businesses.subdomain`; `ResolveShopSlug` runs before auth on
every `/s/{shopSlug}/...` route, reads the slug from the path
only (forged `Host`/`X-Forwarded-Host` cannot switch tenants),
404s unknown/reserved/malformed slugs, redirects mixed-case and
retired slugs to the canonical address. Business routes are
registered both at the legacy root and under the address
(`shop.` names); chooser/create/setup/invites/platform/webhook
stay root-only and 404 under `/s/<slug>`. One tenant source
(P18-ADR-02): a `{business}` that disagrees with the slug 404s
even for a member of both shops, asserted in the slug
middleware, `ResolveTenantContext`, `ResolvesBusiness` and the
Inertia shared props; the raw-`Business`-lookup audit is
recorded in the ADR. Sign-in at `/s/<slug>/login` refuses
non-members with a clear Arabic message after the password
check (audited), refuses suspended-shop members, and the
password-reset link carries the shop. Post-login landing
(P18-ADR-03): platform owner → console (always), exactly one
accessible business → its dashboard under `/s/<slug>`, several
→ chooser listing shop addresses; deep intended URLs still win,
including through the two-factor detour. Slug is immutable from
the shop side; rename is platform-console only, audited, old
slug redirects for 30 days (`business_slug_redirects`,
migration `2026_12_13_000003`, which also backfills legacy null
slugs). Live server-side slug availability backs the
create/rename forms; concurrent duplicates resolve to
validation errors via the unique index. Arabic UI, Dukkan
branding, dd/mm/yyyy dates. ADRs P18-ADR-01..03 in `docs/adr/`.
FEATURE_LEDGER Phase 18 rows: all `Implemented (unverified)`.

Commands run (SQLite, this VM): ShopAddressTest 26 passed (149
assertions, E18.1–E18.5 + adversarial cross-tenant cases);
Platform+Identity suites 90 passed (825 assertions; identity
landing expectations updated from `/` to the F18.5 targets);
Business+Architecture 550 passed with 1 failure in
ReconciliationCenterTest's route-uniqueness assertion (the same
read-only route now also exists under `/s/<slug>`) — assertion
updated to expect both registrations and the single test
re-run green. Migration `2026_12_13_000003` migrate:fresh +
rollback + migrate verified on a scratch SQLite file, including
the legacy-slug backfill (name slug, Arabic-name slug,
reserved-name `shop-<id>` fallback). Pint clean on touched
files, PHPStan level 6 clean on touched paths, Prettier clean
on touched files, ESLint clean, `vue-tsc` clean, Vite build
succeeds, full Vitest 191 passed (46 files, incl. new
ShopAddress util tests).

NOT verified: the Phase 18 rendered gate (shop A and shop B
dashboards at their addresses, single-business landing, unknown
slug 404, suspended refusal — screenshots with the URL visible)
has not run; E18.6 is adapted to the deployed app serving
`/s/<slug>` over HTTPS and that evidence is still owed; real
MySQL 8.4 CI has not run; no deploy. The phase is not complete
until the rendered gate and CI pass and Hady approves.

## 192. Platform Roadmap Phase 19 implemented, unverified (13 Dec 2026)

Phase 19 (invitations + real email) implemented on the third
branch `dukkanos-platform`, uncommitted, on top of the preserved
base + Phase 17 + Phase 18 work. No commit, no push, no deploy.
Decisions: P19-ADR-01..03 in `docs/adr/`.

Invitations are token rows (`business_invitations`, migration
`2026_12_13_000004` with `mail_logs`): email, optional name,
role, branch/warehouse/cash-account scope, SHA-256 token hash
(raw token only in the emailed link), 7-day expiry
(`INVITATION_EXPIRY_DAYS`). Inviting creates no account and no
membership. Acceptance at `/invitations/{token}` (also under
`/s/<slug>`, wrong-shop tokens treated as invalid) creates the
account for an unknown email (verified email, shared password
policy), or requires sign-in as the invited email for an
existing account (root sign-in with the invitation as intended
URL, because F18.4 refuses non-members at the shop sign-in;
confirmation also possible from "my invitations"). Replay,
expired, revoked, replaced, wrong-email (submitted or
signed-in), suspended-shop and already-member acceptances are
refused distinctly and create nothing. Legacy invited-member
rows keep their old accept/decline path. Resend reissues the
token (rate-limited 5/email/hour, 30/business/hour); revoke
kills the link immediately; invite/replace/resend/revoke/
decline/account-created/accepted are all audited. Only a
current Owner may invite, resend, revoke, replace or promote
to Owner, with an explicit confirmation audited
(`owner_invite_confirmed`); the Manager template's full
permission set does not bypass this (Q-6 default, P19-ADR-03),
and an owner of another shop cannot become Owner here
(one owner, one shop, re-checked at acceptance).

Email is real and honest (P19-ADR-02): the `dukkan-api` mailer
posts to Resend/Postmark over HTTPS (Render free blocks SMTP),
configured by `MAIL_MAILER=dukkan-api`, `MAIL_API_PROVIDER`,
`MAIL_API_KEY` (or `RESEND_API_KEY`/`POSTMARK_API_KEY`),
optional `MAIL_API_ENDPOINT`/`MAIL_API_TIMEOUT`, and
`MAIL_FROM_ADDRESS` on a provider-verified domain. Invitations,
resends and password resets share it; invitation/reset mail is
Arabic with the shop name in the subject and the link under the
shop address, expiry dd/mm/yyyy. `mail_logs` records
sent/failed/not_sent with provider message id and error;
`MAIL_MAILER=log` (and `array` outside tests, or a missing API
key) is always `not_sent`, the invite/resend screens flash an
explicit not-sent warning instead of success, the pending list
shows the mail state with resend, and the failover mailer no
longer falls back to `log`. Password reset keeps its generic
anti-enumeration reply while recording not_sent/failed
internally and creating no token when mail cannot leave. The
console shop page gained the F19.8 setup checklist (owner
account, address, foundation, roles, team joined, pending
invitations, mail transport) reflecting real rows, plus the
pending-invitations list (never the token/hash).

Commands run (SQLite, this VM): InvitationTest 19 tests
(E19.1–E19.6 + F19.6/F19.8, incl. adversarial owner-escalation,
wrong-shop token, replay and mail-honesty cases with HTTP
fakes); affected suites Platform + Identity + Architecture +
member/permission/localization tests 142 passed (15053
assertions) — legacy expectations updated for the Phase 19
model (invitation row instead of invited membership, unknown
email now invited, `ResetPasswordNotification` instead of the
framework class). Migration `2026_12_13_000004` migrate:fresh +
rollback step + migrate verified on a scratch SQLite file.
Pint clean on touched files, PHPStan clean on touched paths,
Prettier clean on touched frontend files, ESLint clean,
`vue-tsc` clean, full Vitest 191 passed (46 files), Vite build
succeeds.

NOT verified: E19.7 — no real provider account, verified
sending domain, real inbox or deployed link has been used, so
no real message has been received; the rendered gate
(invite → inbox → set-password → dashboard screenshots) has
not run; real MySQL 8.4 CI has not run; no deploy, no live
mail configuration. Going live needs the owner's provider
account + verified domain + the env values above. The phase
is not complete until E19.7, the rendered gate and CI pass and
Hady approves. FEATURE_LEDGER Phase 19 rows: all
`Implemented (unverified)`.

## 193. Platform Roadmap Phase 20 implemented, unverified (13 Dec 2026)

Implemented on `dukkanos-platform` only, preserving the
uncommitted base + Phases 17–19; no commit, no push, Phase 21
not started. Design record: `docs/adr/P20-ADR-01-attribution-columns.md`
(plus Phase 17 ADRs P17-ADR-07/08).

What landed: migration `2026_12_13_000005_document_attribution`
adds `posted_by` + `posted_by_backfilled_at` (+ `posted_at`
where missing) to 16 posting-document tables and `approved_at`
beside the existing `approved_by` on 6 tables — the money
confirmer reuses `approved_by`, no `confirmed_by` column.
`HasDocumentAttribution` stamps the poster server-side in the
same save/transaction on every transition into an effective
status (quotation sent and sales-order confirmed count as
making-effective, superseding the Q-8 creator-only default);
payments and cash movements confirm at recording.
`RejectAttributionPayload` middleware rejects any attribution
field in a write payload (nested, camelCase, `_id` suffix)
with 422; `salesperson_id` remains selectable. One Arabic
attribution block (`AttributionBlock.vue`, name + role +
timestamp dd/mm/yyyy, inferred badge, `no-print`) renders on
16 document screens plus the stock-adjustments list and the
cash-movements ledger; the audit document view shows the same
block with the document timeline, and posting audit payloads
carry status + `posted_by`. Reports: `sales_by_cashier` and
`receipts_by_cashier` relabelled to name `created_by`, plus 13
new by-user reports each naming the column they group by
(library 68 → 81). Backfill sets `posted_by = created_by` with
`posted_by_backfilled_at` on effective documents only
(drafts/cancelled stay null), one `attribution.backfilled`
audit row per business with per-table counts; `down()` drops
every added column. `attribution:check` is the read-only
consistency command. Attribution never reaches print/PDF
templates (grep-verified; print/receipt test asserts no names).

Commands run (SQLite, isolated files, this VM): AttributionTest
7 tests / 129 assertions (E20.1–E20.7 adversarial: three-person
invoice, forged payloads in five shapes, no-permission poster,
transaction rollback, backfill scope, print exclusion, command);
affected suites — reports/printing/audit/localization 83 passed
+ 3 library-count tests fixed to 81/63 and re-run green;
sales/payments/transfers/adjustments/expenses/cash movements
187 passed; purchasing/journals/consignment/platform 17–19
167 passed. AttributionBlock + AuditShow + DateFormatGuard
Vitest 4 passed; `vue-tsc --noEmit` clean; Vite build succeeds;
Pint and PHPStan clean on Phase 20 files; Prettier applied to
touched Vue/TS. Migration migrate:fresh → rollback step →
migrate verified on a scratch SQLite file (an initial down()
index-drop bug was found by this check and fixed);
`attribution:check` on that empty migrated DB: all types
inspected=0, sales agreement total=0.0000 OK.

NOT verified: no live/production database was migrated, so
real backfill counts are unknown — the migration audits them
per business when it runs on real data, and backfilled values
are labelled inferred, never observed. No rendered/browser
screenshot gate, no real MySQL 8.4 CI run, no deploy. The
phase is not complete until the rendered gate, CI and Hady's
approval pass. FEATURE_LEDGER Phase 20 rows: all
`Implemented (unverified)`.

## 194. Platform Roadmap Phase 21 implemented, unverified (13 Dec 2026)

Implemented on `dukkanos-platform` only, preserving the
uncommitted base + Phases 17–20; no commit, no push. Design
records: `docs/adr/P21-ADR-01-team-session-privacy.md`,
`docs/adr/P21-ADR-02-login-history-and-2fa.md`. Phase 22
(subscriptions/billing/trials/SMS OTP) not built; the only
"subscription" hits in `app/` are the pre-existing Phase 10
alert subscriptions, not SaaS billing.

What landed: the team (members) screen now shows each member's
shop-scoped active-session count and last activity with a
sessions link (F21.1; role change/remove were already on that
screen). `Business/Members/Sessions.vue` lists a member's
active sessions for this shop — parsed device/browser/OS, IP,
started, last activity, new-device and 2FA-pending badges —
plus the retained login history, with revoke-one and
revoke-all (optional reason) behind confirmations (F21.2).
Visibility is shop-scoped by sign-in attribution (shop address,
else sole active membership, else unattributed): another
shop's sessions/history are never listed, counted or revocable
here, and a foreign reference answers "not found". The raw
session id (a bearer credential) is never stored in history,
shown to another person, or audited — only a SHA-256 hash and
an opaque 16-char reference; the self-service sessions screen
is unchanged in scope and its audit row now also stores the
reference. Revocation deletes the session row (next request
refused as guest), rotates the remember token so a recaller
cannot resurrect the device, closes the history row, and
audits actor/target/references/reason under the business.
Guardrails (F21.4): Cashier 403 everywhere; Manager views and
revokes staff but never an Owner; platform-owner sessions are
hidden from shop screens and revocation is refused with a
message; own current session refused with a message and
excluded from revoke-all. The platform console stays
metadata-only — a test asserts its dashboard/users/shop
payloads contain no IP, device, session id/reference or user
agent.

Login history (F21.3): migration `2026_12_13_000006` adds
`login_history` (user, nullable business attribution, hashed
session reference, IP, user agent, parsed device, new-device
flag, 2FA required/satisfied, logged in/out, ended reason,
revoked by). Rows are written on password sign-in and
invitation acceptance, and by a marker-guarded post-response
middleware for remember-me restores and any other
authenticated path; closed on logout, self/team revocation
and shop suspension. Retention 90 days
(`LOGIN_HISTORY_RETENTION_DAYS`), pruned daily by the
scheduled `login-history:prune`. New-device flag (F21.5):
IP or parsed device unseen for the user in 30 days within the
same attribution scope — badged only, no blocking/challenge/
email. 2FA interplay: the row is written before the challenge
detour with `two_factor_required`, so a pending session is
visible, badged and revocable (revoking ends the challenge
too); satisfying the challenge or confirming enrollment
rotates the session id and stamps `two_factor_satisfied_at`,
carrying the history row to the new id. Dates render
dd/mm/yyyy via the global `$datetime`; Arabic first, Dukkan
branding, English parity in `lang/{ar,en}/members.php`.

Commands run (SQLite, isolated files, this VM): TeamSessionsTest
16 tests / 191 assertions (E21.1–E21.4 + cross-shop privacy,
manager/cashier/foreign authority, guardrails, real shop
sign-in + logout closing, new-device window, 2FA pending →
rotate + stamp, prune boundary, console metadata-only,
remember-me recording); UserAgentParserTest 4; Identity +
Platform + Unit/Identity 149 passed; member/localization/
sharing suites 32 passed. Migration `2026_12_13_000006`
migrate:fresh → rollback step → migrate on a scratch SQLite
file; `attribution:check` passed on that DB;
`login-history:prune` ran clean. FINAL full verification:
full Pest on its own SQLite file (`/tmp/dukkanos_p21_full.sqlite`)
2074 passed (34519 assertions, 602.77s; first full run was
2073 passed + the 1 legacy CashAccountTest failure fixed
above, then re-run fully green); full Vitest 196 passed
(48 files, incl. TeamSessions 3); Vite build succeeds;
Pint `--test` PASS (1798 files); PHPStan full `[OK] No
errors`; ESLint full 0 errors (43 pre-existing warnings, none
in Phase 21 files); Prettier `--check .` clean (one Phase 17
file, `Platform/Users.vue`, formatted); `vue-tsc --noEmit`
clean. Two pre-existing defects surfaced only by the first
full-suite run and were fixed: a test-helper name collision
(`attBusiness` in Phase 20's AttributionTest vs the older
AttachmentsUiTest — renamed to `attr20Business`/`attr20Draft`)
that fatally blocked loading the whole suite, and a legacy
CashAccountTest expectation that inviting creates a membership
immediately (Phase 19 model: invitation row carrying the
scope, membership at acceptance).

NOT verified: the rendered two-browser gate (second device
signs in, owner sees and revokes it, revoked device refused
on its next click, screenshots) has not run; no real MySQL
8.4 CI run; no deploy; no live database migrated, so existing
live sessions have no history rows until their next sign-in
(they are visible to the owner only when the member's sole
shop is his, per P21-ADR-01). The phase is not complete until
the rendered gate, CI and Hady's approval pass.
FEATURE_LEDGER Phase 21 rows: all `Implemented (unverified)`.


## Platform branch defect fixes + deploy notes (13 Dec 2026)

- Attribution migration is re-runnable (per-column guards) and
  backfills only creators that still exist; documents whose
  creator was deleted keep `posted_by`/`approved_by` null by
  design, counted as `skipped_creator_deleted` in the
  `attribution.backfilled` audit payload, and the screen words
  it explicitly. CI #52 green 9/9 on real MySQL 8.4.
- Shop address transport live: `/s/<slug>` path prefix (not a
  subdomain). Moving to `shop.<domain>` needs wildcard DNS +
  wildcard TLS + site mapping; middleware contract unchanged.
- Required post-deploy: back up DB, migrate on a copy first,
  set `PLATFORM_OWNER_EMAIL` to Hady's account email and run
  `php artisan db:seed --class=PlatformOwnerSeeder` (safe to
  re-run; grants only that account), configure real mail
  (SMTP on alwaysdata or dukkan-api + verified From domain),
  `php artisan optimize:clear`.
- Existing sessions have no login-history row until next
  sign-in; team screen may look empty until members sign in.
- Route registration is doubled by design (legacy + shop
  prefix); future non-business routes must respect
  `ShopAddress::$registeringPrefixedRoutes`.
