# Phase 0 — Repository Audit and Environment State

| Field | Value |
|---|---|
| Document | `docs/phase0/01-repository-audit.md` |
| Phase | Phase 0 — Discovery & decisions |
| Date | 2026-12-01 |
| Status | Draft — for owner approval at the Phase 0 gate |
| Sources read in full | `DukkanOS_ROADMAP_v3.4.2.md` (1,046 lines), `DukkanOS_TECHNICAL_BASELINE_v1.0.md` (294 lines), `00_AI_AGENT_RULES.md` (50 lines) |
| Roadmap authority | `DukkanOS_ROADMAP_v3.4.2.md` is the single source of truth for scope, phase order, fixed decisions, and acceptance criteria. Where any other document conflicts with it, the roadmap wins. |
| Code written in this phase | None. Phase 0 writes documentation only. No application code, scaffold, migration, or dependency was installed. |

## 1. What was inspected

The inspection was performed on 2026-12-01 in the repository directory
`~/workspace/dukkanos/` on this Linux VM, and covers the repository tree,
the three specification files, and the tooling available on this VM and on
the owner's Windows development machine (facts about the Windows machine
are owner-supplied and recorded as such; they were not re-probed from
this VM).

Commands used for the inspection:

- `ls -R ~/workspace/dukkanos` — full repository tree listing.
- `wc -l -c` and `sha256sum` on each specification file — size and
  integrity record.
- `git status` in the repository directory — confirms whether a git
  repository exists.
- `php -v`, `node -v`, `npm -v`, `git --version` — installed runtime
  versions on this VM.
- `command -v composer mysql mysqld docker php node npm pnpm git` —
  presence check for the tools Phase 1 needs.
- `php -m` — PHP extension inventory on this VM.

No code was executed from the repository (there is none), no database
was connected to, and no package was installed during this audit.

## 2. Repository state: empty — no prior code to preserve

| Check | Finding |
|---|---|
| Git repository | **None.** `git status` reports `fatal: not a git repository`. No `.git` directory exists. No commit history, branches, or remote exist to preserve. |
| Application code | **None.** No `composer.json`, `package.json`, `artisan`, `app/`, `routes/`, `resources/`, `database/`, `tests/`, or `vendor/`/`node_modules/` exists. |
| README | **None existed before Phase 0.** `README.md` is absent. A README is a Phase 0/Phase 1 deliverable and must be created; it must reference `DukkanOS_ROADMAP_v3.4.2.md` as the canonical roadmap (see §4). |
| `PROJECT_STATUS.md` / `FEATURE_LEDGER.md` / `BACKLOG.md` | **None exist yet.** They are Phase 0 deliverables produced alongside this audit by the Phase 0 documentation work; they must be created before the Phase 0 gate, not assumed to exist. |
| Specification files | Present at the repository root (see §3). They are the only files in the repository. |
| Pre-created directories | `archive/`, `docs/adr/`, `docs/erd/`, `docs/phase0/`, `docs/user-manual/` exist and are **empty**. They match the layout required by Roadmap §5 and were not populated by this audit except for the Phase 0 documents themselves. |
| Old roadmap versions | **None present.** No file in the repository references any roadmap version other than v3.4.2. There is nothing to archive as a superseded version. |
| Secrets / credentials / dumps | **None found.** No `.env`, key file, or data dump exists in the repository. Nothing needs to be scrubbed. |
| Work to preserve | **Nothing.** The repository is a clean starting point. The owner's separate, unrelated project (the electrical-tools-store Laravel/Filament shop) lives outside this repository and is not affected by DukkanOS work. |

Conclusion: Phase 1 starts from a genuinely empty repository. There is no
legacy code to migrate, no incompatible work to reconcile, and no
hidden state. The only risk is the opposite one — that an empty start
tempts ad-hoc scaffolding. Phase 1 must therefore follow the exact
setup plan in §7 and record every installed version in the lockfiles.

## 3. Specification files present

| File | Size | Lines | SHA-256 (recorded 2026-12-01) |
|---|---|---|---|
| `DukkanOS_ROADMAP_v3.4.2.md` | 155,065 bytes | 1,046 | `38fb82eb0f50560c8cd8ee5455dcca7369f28b1cfd2caab5bdde87e611238d77` |
| `DukkanOS_TECHNICAL_BASELINE_v1.0.md` | 24,760 bytes | 294 | `07b5aae0005da62e4847fc3ef871630d166ab0b0ec2186db79d82c4749be53dd` |
| `00_AI_AGENT_RULES.md` | 4,453 bytes | 50 | `0d3971262113842f2f9261d6711b2550d81eac5128cfc37b4b3322d97e4e598a` |

Reading confirmation: all three files were read completely in this
session (roadmap lines 1–1,046, baseline lines 1–294, agent rules
lines 1–50), including Section 0 (Completeness Contract), Section 2
(Fixed Decisions), Section 6 (defaults), Phase 0, Section 4 quality
rules, and Appendix E (acceptance test pack, 196 unique `E#.#` IDs).
The roadmap contains 139 unique feature IDs (`F1.1`–`F16.7`), verified
by extraction from the file itself; the per-phase counts are recorded
in `docs/phase0/08-phase-plan.md`.

## 4. Version and repository alignment check

Roadmap §6 ("Version and repository alignment", required before Phase 0)
requires checking `README.md` and `00_AI_AGENT_RULES.md` for old roadmap
version references, stale scope or feature IDs, and any instruction
conflicting with Appendix E traceability, Section 2 fixed decisions,
Section 6 defaults, or the Phase 0 ADRs, and updating them to reference
v3.4.2 cleanly.

| Check | Result |
|---|---|
| `README.md` references to an old roadmap version | Not applicable — no `README.md` exists. **Action required before the Phase 0 gate:** create `README.md` referencing `DukkanOS_ROADMAP_v3.4.2.md` as the canonical roadmap, `00_AI_AGENT_RULES.md` as the workflow source, and `DukkanOS_TECHNICAL_BASELINE_v1.0.md` as the technical constraints source. No other roadmap version may be cited as current. |
| `00_AI_AGENT_RULES.md` references to an old roadmap version | **None found.** The file contains no version number and no roadmap filename reference at all. It is version-neutral and does not conflict with v3.4.2. |
| `00_AI_AGENT_RULES.md` vs Appendix E traceability | No conflict. The file requires tests, evidence, and status updates per feature; it does not contradict the Appendix E requirement to map `E#.#` IDs in `FEATURE_LEDGER.md`. One gap is noted, not a conflict: the file does not mention Appendix E IDs by name. **Recommendation:** add one line to `00_AI_AGENT_RULES.md` (or record in `PROJECT_STATUS.md`) stating that every feature's evidence must include its applicable Appendix E IDs. This is an additive clarification, not a change to the file's rules. |
| `00_AI_AGENT_RULES.md` vs Section 2 fixed decisions | No conflict. Its engineering rules (modular monolith, thin controllers, decimal-safe money, transactions, idempotency, tenant authorization, audit, AR/EN) match Section 2 and Baseline §§4–5. |
| `00_AI_AGENT_RULES.md` vs Section 6 defaults | No conflict. It contains no business defaults of its own. |
| Stale scope / feature IDs anywhere | **None found.** The only feature-ID references in the repository are inside `DukkanOS_ROADMAP_v3.4.2.md` itself. |
| Older roadmap files to archive | **None present.** `archive/` is empty and stays empty unless an older roadmap is supplied later; if one is, it must be placed there and marked reference-only. |

Alignment verdict: **aligned, with one creation task outstanding**
(the missing `README.md`). No existing file required correction.
The alignment report required by the roadmap is recorded here and must
be copied into `PROJECT_STATUS.md` at the Phase 0 gate.

## 5. Environment state

### 5.1 This VM (where Phase 0 documentation was produced)

| Tool | Version / status | Verified how |
|---|---|---|
| Operating system | Linux VM (Muse sandbox) | Runtime environment |
| PHP CLI | **8.3.6** (NTS) | `php -v` |
| PHP extensions relevant to Laravel | Present: `bcmath`, `ctype`, `exif`, `fileinfo`, `gd`, `intl`, `json`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`, `zip` (57 extensions loaded in total) | `php -m` |
| Node.js | **24.22.1** | `node -v` |
| npm | **10.9.4** | `npm -v` |
| pnpm | Not installed | `command -v pnpm` — missing |
| Git | **2.43.0** | `git --version` |
| Composer | **Not installed** | `command -v composer` — missing |
| MySQL client / server | **Not installed** | `command -v mysql mysqld` — missing |
| Docker | **Not installed** | `command -v docker` — missing |

Consequences for Phase 1:

- This VM **cannot** run `composer create-project`, cannot run a local
  MySQL server, and cannot run Docker Compose as it stands. Phase 1
  must either install Composer and Docker on this VM (or use a machine
  that has them), or scaffold on the owner's Windows machine where
  Composer already exists — see §5.2 and §7.
- PHP 8.3.6 on this VM is within the Laravel 13 supported range
  (PHP 8.3–8.5) and has the required extensions, so it can run the
  application and its test suite once Composer dependencies are
  installed. It is **not** the recommended production runtime
  (PHP 8.4 is — see §6); the difference must be recorded, not ignored.
- Node 24.22.1 on this VM exceeds the Node 22 LTS minimum for builds,
  so frontend builds can run here. The owner's Windows machine is a
  different story — see §5.2.

### 5.2 Owner's local Windows development machine (owner-supplied facts)

| Item | Value | Notes |
|---|---|---|
| OS / stack | Windows + XAMPP 8.5.12 | Development convenience only. |
| PHP | **8.5.12** | Within Laravel 13 range (8.3–8.5). |
| Database | **MariaDB 10.11.16** (via XAMPP) | **MariaDB is NOT MySQL 8.** This is the single most important environment fact in this audit. |
| Composer | **2.8.5** | Available; this is currently the only machine with Composer. |
| Git | **2.37.2** | Available. |
| System Node.js | **v12.3.1 — pinned, must NEVER be upgraded system-wide** | Company projects depend on Node v12. Any instruction that upgrades system Node, or that assumes `node`/`npm` on `PATH` is modern, is forbidden. |
| Portable Node | **Node 26 at `C:\node22`** (standalone binary, invoked by full path) | The only Node to use for DukkanOS frontend install/build on Windows. For Vite builds the directory must be prepended to `PATH` for that PowerShell session only (`$env:Path = "C:\node22;" + $env:Path`), because Vite resolves `node` from `PATH`. |
| Other local project | `almotaheda_site` and `electrical-tools-store` under `E:\xampp_app\htdocs\` | Unrelated to DukkanOS; DukkanOS must not share their database, storage, or configuration. |

Consequences for Phase 1:

- **MariaDB drift is a first-class risk (see Risk R-11 in
  `docs/phase0/07-risk-register.md`).** MariaDB 10.11 differs from
  MySQL 8.4 in full-text/ngram behaviour, JSON handling, collations,
  and some SQL semantics — exactly the areas the Arabic-search ADR
  and the decimal/rounding rules depend on. Local development on
  XAMPP/MariaDB is acceptable for day-to-day work **only if** every
  phase gate, and at minimum the Phase 1 gate, is verified against
  real MySQL 8.4 running in Docker. A feature that passes on MariaDB
  and has never run on MySQL 8.4 is **not verified**.
- All Windows setup commands for DukkanOS must use the portable Node
  path and must never touch the system Node v12.3.1 installation.
- The Windows machine has Composer, so the initial Laravel scaffold
  can be created there; the scaffold must then be committed to git
  and verified on this VM / in Docker against MySQL 8.4 before the
  Phase 1 gate is claimed.

### 5.3 Production / hosting environment

No production host, domain, TLS certificate, object-storage provider,
mail provider, or backup provider has been selected yet. That is
expected at Phase 0: the roadmap requires a cloud-hosted HTTPS
deployment with the authoritative database and private files on server
infrastructure, and the Baseline requires the deployment/backup/restore
approach to be documented in Phase 0. The selection itself is
**OPEN — owner decision required** (provider, region, and cost
approval), and is recorded as such in
`docs/phase0/03-decisions-section2-section6.md`. No hosting decision
is assumed in this audit.

## 6. Pinned stack for Phase 1 (to be re-verified live at scaffold)

These are the shared, verified stack facts adopted for Phase 0
planning. They are planning pins, **not** installed versions: nothing
has been installed yet, and every version below must be re-verified
against the official release pages at Phase 1 scaffold time, with the
exact installed versions recorded in `composer.lock` and the JavaScript
lockfile.

| Component | Pinned for Phase 1 planning | Basis / notes |
|---|---|---|
| Laravel | **13.x** (current supported major; released 17 Mar 2026; security fixes until 17 Mar 2028) | Do **not** target Laravel 12 — it is security-only until 24 Feb 2027. |
| PHP runtime (recommended) | **PHP 8.4** | Within Laravel 13 range 8.3–8.5. This VM has 8.3.6 and the owner's Windows machine has 8.5.12; both are acceptable for development, but the reference runtime for verification is PHP 8.4. |
| Database | **MySQL 8.4 LTS** | Via Docker Compose for local development and CI. MariaDB is not a substitute for verification. Charset/collation to be confirmed at scaffold (see §7). |
| Vue | **3.5.x** | Composition API, `<script setup lang="ts">`. |
| TypeScript | Strict mode enabled | No plain-JavaScript application modules except configuration or justified interop. |
| Inertia.js | **v3** (`inertia-laravel ^3.7`, `@inertiajs/vue3 ^3.11`) | Laravel-compatible adapter verified at scaffold. |
| Vite | **8** | Build tool. |
| Tailwind CSS | **4.3.x** | One documented version, compatible with the starter/build. |
| Node for builds | **Node 22 LTS minimum** | This VM: 24.22.1 (acceptable). Windows: portable Node 26 at `C:\node22` only. |
| JS package manager | **npm** (decision to confirm at scaffold; use one manager consistently and commit its lockfile) | npm is present on both machines; pnpm is not installed anywhere. Do not switch managers mid-project. |
| Queue / cache | Redis optional, introduced only on a measured need | Core correctness must never depend on cache availability. Docker Compose includes Redis for development parity (Roadmap F1.1). |
| Mail (dev) | Mail catcher in Docker Compose (e.g. Mailpit) | Exact tool to confirm at scaffold. |
| Testing | Pest (preferred) or PHPUnit — one primary style, decided in Phase 1; Vitest + Vue Test Utils; Playwright for E2E | Roadmap §2 and Baseline §12. Decision recorded in Phase 1, not assumed here. |
| Static analysis / formatting | Laravel Pint, PHPStan with Larastan, ESLint (Vue + TypeScript), Prettier | Levels/baselines set in Phase 1. |
| Decimal arithmetic | `brick/math` or `bcmath` | Decided at scaffold; never binary float for money. |

## 7. Exact initial setup recommendation for Phase 1 (plan — not executed)

Phase 1 must execute the following, in order, and record the real
outcome of each step. Nothing in this section was run during Phase 0.

### Step 1 — Initialise git (owner's Windows machine or this VM)

```bash
cd ~/workspace/dukkanos        # or the Windows checkout path
git init
git add DukkanOS_ROADMAP_v3.4.2.md DukkanOS_TECHNICAL_BASELINE_v1.0.md 00_AI_AGENT_RULES.md docs/
git commit -m "Phase 0: DukkanOS specification and planning documents"
```

Create the remote repository (private, owner-controlled) and push only
after the owner reviews the Phase 0 documents. Branching: `main` is
the only branch until Phase 1 work starts; feature work uses
short-lived branches merged after the phase verification protocol.

### Step 2 — Scaffold Laravel 13 (Windows machine, which has Composer)

```powershell
# Windows PowerShell — portable Node must be on PATH for this session only
$env:Path = "C:\node22;" + $env:Path
composer create-project laravel/laravel dukkanos "13.*"
cd dukkanos
php artisan --version
```

Verify at this point, from the official Laravel release pages, that
13.x is still the current supported major and record the exact
installed Laravel and PHP versions. If 13.x is superseded by a newer
supported major at scaffold time, stop and record an ADR — do not
silently substitute.

### Step 3 — MySQL 8.4 via Docker Compose (local development)

Create `docker-compose.yml` with services: `app` (PHP 8.4), `mysql`
(MySQL **8.4** LTS image, not MariaDB), `redis` (optional, for queue/
cache parity), and a mail catcher. Confirm and record in Phase 1:

- MySQL server version (`SELECT VERSION();` must report 8.4.x).
- SQL mode, default charset/collation (recommended starting point:
  `utf8mb4` with `utf8mb4_unicode_ci`; confirm against the search ADR
  before locking it in — collation affects Arabic search behaviour).
- Timezone handling: store timestamps in UTC; display in the business
  timezone (`Africa/Cairo` default).

### Step 4 — Frontend toolchain (Windows: portable Node only)

```powershell
$env:Path = "C:\node22;" + $env:Path
C:\node22\npm.cmd install
C:\node22\npm.cmd run build
```

Install Vue 3.5.x, TypeScript (strict), Inertia v3, Vite 8, and
Tailwind CSS 4.3.x, verifying each against its official compatibility
documentation. Commit `package-lock.json`. Never run a bare `npm`
that resolves to system Node v12.3.1 on Windows.

### Step 5 — Baseline configuration

- Copy `.env.example` to `.env` locally; **never commit `.env`**.
  `.env.example` must document every required variable with safe
  example values only.
- Set `APP_TIMEZONE=UTC` for storage; business timezone is a
  per-business setting displayed in the UI, not the server timezone.
- Configure session auth, queue connection, private filesystem disk,
  and mail catcher.
- Add Pint, PHPStan/Larastan, ESLint, Prettier, Pest/PHPUnit, Vitest,
  and Playwright configurations; record the exact commands in
  `PROJECT_STATUS.md`.

### Step 6 — Verification commands (Phase 1 gate)

The following must all pass on real MySQL 8.4 before the Phase 1 gate
is claimed. Record the exact command and its real output.

```bash
php artisan migrate:fresh --seed
php artisan test            # or: ./vendor/bin/pest
npm run build
npm run typecheck           # TypeScript strict check
npm run lint                # ESLint
./vendor/bin/pint --test
./vendor/bin/phpstan analyse
```

Plus the CI workflow (GitHub Actions) running the same commands on
every push, and the mandatory device-switching test (E1.7): create a
product, invoice, payment, and cash movement on Device A, sign in on
Device B, and verify identical server state.

## 8. Risks arising from this audit

| # | Risk | Cross-reference |
|---|---|---|
| A-1 | MariaDB (owner Windows) vs MySQL 8.4 drift, especially Arabic full-text/ngram search and collations | Risk R-11, `docs/phase0/07-risk-register.md` |
| A-2 | No Composer / Docker / MySQL on this VM — Phase 1 cannot be executed here without installing them | Risk R-10; §5.1, §7 |
| A-3 | System Node v12.3.1 on Windows — any setup instruction that uses bare `node`/`npm` will fail or corrupt the build | Risk R-10; §5.2 |
| A-4 | No production host, backup provider, or object storage selected yet | **OPEN — owner decision required**; Risk R-07 |
| A-5 | No README existed; alignment reporting depends on `PROJECT_STATUS.md` being created and kept current | §4 |
| A-6 | Single-developer bottleneck: one owner-developer, one AI agent, no second reviewer for financial logic | Risk R-09 |

## 9. Conflicts / questions

1. **No README existed before Phase 0.** This is a gap, not a
   conflict. Resolution: create `README.md` before the Phase 0 gate
   (see §4). Owner to confirm the repository visibility (private is
   assumed; confirm explicitly).
2. **Roadmap F1.1 lists Redis in Docker Compose, while Baseline §2
   calls Redis "optional initially".** These are compatible if read
   together (Redis present for development parity, core correctness
   never dependent on it), but the distinction must be written into
   the Phase 1 setup notes so nobody treats Redis as required
   infrastructure. Recorded here rather than silently resolved.
3. **PHP version spread across machines (8.3.6 here, 8.5.12 on
   Windows, 8.4 recommended).** All three are inside the Laravel 13
   supported range, so this is not a blocker. The reference runtime
   for gate verification is PHP 8.4; if PHP 8.4 cannot be provided
   in Docker, the Phase 1 report must state which version the gate
   actually ran on.
4. **No conflict was found** between `00_AI_AGENT_RULES.md` and
   `DukkanOS_ROADMAP_v3.4.2.md` or the Technical Baseline. The agent
   rules file is version-neutral; see the alignment table in §4.

## 10. Audit sign-off

- Repository: empty, no code to preserve, no secrets present.
- Specification package: complete and read in full (three files,
  hashes recorded in §3).
- Alignment: no old-version references found; one creation task
  outstanding (README.md).
- Environment: recorded for both machines; tool gaps and the
  MariaDB/MySQL distinction are explicit and carried into the risk
  register.
- Phase 0 gate: this audit is one input to the gate. Phase 1 must
  not start until the owner approves the full Phase 0 package.
