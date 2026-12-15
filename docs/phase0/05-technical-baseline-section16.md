# DukkanOS — Technical Baseline, Section 16 Deliverables (Phase 0)

> **Document:** `docs/phase0/05-technical-baseline-section16.md`
> **Status:** Phase 0 draft — awaiting owner approval at the Phase 0 gate. No application code has been written under this document.
> **Sources:** `DukkanOS_ROADMAP_v3.4.2.md` (canonical — wins on any conflict), `DukkanOS_TECHNICAL_BASELINE_v1.0.md` (§16 in particular), `00_AI_AGENT_RULES.md`.
> **Scope:** Phase 0 only. This document records decisions, versions, conventions, commands, checklists, and plans. It creates no `composer.json`, `package.json`, PHP, Vue, migration, or scaffold files.

## Version-verification rule (read first)

Every version in this document was checked against official release information on **1 December 2026** (see §1 for which entries that covers). **Every version must be re-verified live at the Phase 1 scaffold** against the official release notes and compatibility requirements current on that day, and the exact installed versions must be recorded in `composer.lock` and `package-lock.json` (both committed). If a live check contradicts a target below, stop, record the discrepancy, and resolve it by ADR or owner approval — do not silently substitute a different major version.

Two hard exclusions follow from the 1 December 2026 verification:

- **Do not target Laravel 12.** It is security-only until 24 February 2027.
- **Do not use PHP 8.6.** It was released 19 November 2026 and is not listed as supported by Laravel 13.

## 1. Pinned framework / runtime / package version compatibility matrix

Status key: **Verified 1 Dec 2026** = confirmed from official release/support information on that date. **Verify live at scaffold** = target range recorded in Phase 0; the exact patch/minor must be confirmed against official sources at scaffold time.

| Component | Target version / range (1 Dec 2026) | Requires | Support status (1 Dec 2026) | Verification step at scaffold |
|---|---|---|---|---|
| Laravel | **13.x** (latest stable 13.x patch at scaffold) | PHP 8.3–8.5 | **Verified 1 Dec 2026:** released 17 Mar 2026; bug fixes until Q3 2027, security fixes until 17 Mar 2028 | Check `laravel.com/docs/releases`; record exact version in `composer.lock` |
| PHP | **8.4 recommended** (supported range 8.3–8.5) | — | **Verified 1 Dec 2026:** 8.3–8.5 supported by Laravel 13; PHP 8.6 (released 19 Nov 2026) is **not** listed as supported — do not use it | `php -v`; confirm Laravel 13 requirement for the exact patch; record exact version |
| MySQL | **8.4 LTS** | InnoDB, `utf8mb4`, `utf8mb4_unicode_ci` | **Verified 1 Dec 2026:** 8.4 is the current LTS line | `SELECT VERSION();` + `SHOW VARIABLES LIKE 'character_set_server'`; confirm SQL mode, charset, collation; record exact version |
| Node.js (builds) | **22 LTS minimum** | npm bundled with Node 22 | **Verified 1 Dec 2026:** Node 22 is LTS; Tailwind v4 requires Node 20+ | `node -v` on the build machine; record exact version. Owner Windows system Node is pinned **v12.3.1 and must never be upgraded system-wide** — Windows builds use portable Node at `C:\node22` only (see §1.1) |
| npm | Bundled with Node 22 LTS (10.x/11.x — record exact) | Node 22 LTS | Verify live at scaffold | `npm -v`; single JS package manager for the project — do not switch to pnpm mid-project |
| Composer | Latest stable 2.x at scaffold | PHP 8.3–8.5 | Verify live at scaffold | `composer --version`; record exact version |
| Vue | **3.5.x** | TypeScript 5.x, Vite 8 | Verify live at scaffold | Check `vuejs.org` release notes; record exact version in `package-lock.json` |
| TypeScript | **5.x** (latest stable 5.x at scaffold; strict mode on) | — | Verify live at scaffold | `npx tsc --version`; confirm `strict: true` in `tsconfig.json`; do not use a beta/RC |
| Inertia (Laravel adapter) | `inertiajs/inertia-laravel` **^3.7** | Laravel 13 | Verify live at scaffold | Check `inertiajs.com` compatibility table for Laravel 13 |
| Inertia (Vue adapter) | `@inertiajs/vue3` **^3.11** | Vue 3.5 | Verify live at scaffold | Check `inertiajs.com` compatibility table for Vue 3.5 |
| Inertia (Vite plugin) | `@inertiajs/vite` **^3.0** | Vite 8 | Verify live at scaffold | Check `inertiajs.com` compatibility table for Vite 8 |
| Vite | **8.x** | Node 20+ (Node 22 LTS used) | Verify live at scaffold | Check `vite.dev` release notes; record exact version |
| Tailwind CSS | **4.3.x** (`tailwindcss` + `@tailwindcss/vite`) | Vite 8, Node 20+ | Verify live at scaffold | Check `tailwindcss.com` release notes; confirm `@tailwindcss/vite` plugin version matches |
| Pinia | **3.x** | Vue 3.5 | Verify live at scaffold | Check `pinia.vuejs.org`; use only for genuinely shared cross-page state (§3) |
| Pest (backend tests) | `pestphp/pest` **^4.0** (primary — confirm at Phase 1 gate) | PHP 8.3+, PHPUnit 12 | Verify live at scaffold | Check `pestphp.com` Laravel 13 compatibility; record exact version |
| PHPUnit (via Pest) | `phpunit/phpunit` **^12.0** | PHP 8.3+ | Verify live at scaffold | Installed as a Pest dependency; do not write tests in two styles without a reason |
| Larastan | `larastan/larastan` **^3.0** | PHPStan 2.x, Laravel 13 | Verify live at scaffold | Check Larastan compatibility matrix for Laravel 13 |
| PHPStan | `phpstan/phpstan` **^2.0** | PHP 8.3+ | Verify live at scaffold | Check `phpstan.org` release notes |
| Laravel Pint | `laravel/pint` **^1.0** | PHP 8.3+ | Verify live at scaffold | Check Pint release notes |
| ESLint | **^9.0** (flat config) + `eslint-plugin-vue` + `typescript-eslint` | Node 22 LTS | Verify live at scaffold | Check ESLint/Vue plugin compatibility with Vue 3.5 + TS 5.x |
| Prettier | **^3.0** + `prettier-plugin-tailwindcss` | Node 22 LTS | Verify live at scaffold | Check Prettier + Tailwind plugin compatibility with Tailwind v4 |
| Vitest | **^3.0** | Node 22 LTS, Vue 3.5 | Verify live at scaffold | Check `vitest.dev` compatibility with Vue Test Utils |
| Vue Test Utils | `@vue/test-utils` **^2.5** | Vue 3.5 | Verify live at scaffold | Check `test-utils.vuejs.org` compatibility |
| Playwright | **^1.50** (latest stable 1.5x at scaffold) | Node 22 LTS | Verify live at scaffold | Check `playwright.dev` release notes; record exact version + browser builds used |
| Docker Compose | **v2** (local development only) | Docker Engine | Verify live at scaffold | `docker compose version`; local Docker is **not** the production data source (Roadmap F1.7) |
| Redis | **7.x/8.x** (local Docker only; optional at runtime) | — | Verify live at scaffold | Present in Phase 1 Docker Compose per Roadmap F1.1; core business correctness must **not** depend on cache availability (Baseline §2) |

### 1.1 PHP extensions (required at scaffold, with reason)

| Extension | Reason |
|---|---|
| `intl` | Locale-aware number/date/currency formatting; Arabic collation support |
| `mbstring` | Multibyte-safe Arabic string handling (search normalization, F1.6) |
| `bcmath` | Decimal-safe money arithmetic backing `brick/math` (never float) |
| `pdo_mysql` | MySQL 8.4 driver |
| `gd` | Product images / attachment thumbnails |
| `zip` | Excel import/export (PhpSpreadsheet) and backup archives |
| `fileinfo` | Upload validation by real content type, not extension alone |
| `openssl` | Encryption, signed URLs, TOTP secrets |
| `curl` | HTTP client for later integrations (e-invoice, Phase 13) — server-side only |
| `tokenizer`, `xml`, `ctype`, `json`, `filter` | Laravel framework requirements |
| `opcache` | Production performance (verify enabled in production config at deployment) |
| `pcntl` | Queue-worker signal handling (Linux containers) |
| `redis` | Optional — only if Redis is adopted for queues/cache after a measured need; not required for core correctness |

### 1.2 Database, charset, and timezone (fixed)

- **Engine:** MySQL 8.4 LTS, InnoDB, `utf8mb4`, collation `utf8mb4_unicode_ci`. Verify server version, SQL mode, charset, and collation at scaffold and record them. **Do not change collation without an ADR** (Arabic search strategy is governed by ADR-009; `ngram_token_size` is an environment constraint, not a required server modification).
- **Money:** `DECIMAL(18,4)` storage, 2-decimal display, half-up rounding per line (Roadmap §2). **No binary floating point anywhere in money or posted quantities.**
- **Quantity:** `DECIMAL(18,3)` in base unit. **Exchange rates:** `DECIMAL(18,8)`.
- **Primary keys:** `bigint unsigned` internally; documents also carry a human-readable, concurrency-safe document number.
- **Timestamps:** stored UTC (`APP_TIMEZONE=UTC`); displayed in the business timezone, `Africa/Cairo` by default; document/business-day grouping uses the business timezone and explicit business-date rules, never implicit UTC.
- **Currency:** base currency per business, EGP default; documents carry `currency` + `exchange_rate` from Phase 4.

## 2. Folder / module conventions

This document follows **Roadmap §5** exactly (the roadmap wins over Baseline §4's looser suggestion of `app/Domain/` or `app/Modules/` and `resources/js/Pages/` — see §8).

```
dukkanos/
├── app/
│   ├── Modules/<Module>/{Models,Actions,DTOs,Requests,Resources,Policies,Events,Routes}
│   │   └── Example: app/Modules/Catalog/{Models,Actions,DTOs,Requests,Resources,Policies,Events,Routes}
│   └── Shared/{Money,Quantity,Tenancy,Sequences,Audit,Posting,Arabic}
├── resources/js/
│   ├── modules/<module>/{pages,components,types,stores}
│   └── {components/ui,layouts,composables,i18n,utils}
├── database/
│   ├── migrations/        # Laravel default location; files prefixed by module, e.g. 2026_xx_xx_xxxxxx_create_catalog_products_table.php
│   ├── seeders/           # repeatable seeders/factories per module; never real personal or financial data in fixtures
│   └── factories/
├── tests/
│   ├── Unit/              # mirrors app/Modules + app/Shared
│   ├── Feature/           # mirrors app/Modules; includes permission, tenant-isolation, reconciliation, concurrency tests
│   └── Browser/           # Playwright E2E (also under e2e/ if Playwright config requires it — decide at Phase 1 gate)
├── docs/
│   ├── adr/               # architecture decision records (numbered, see Phase 0 ADR set)
│   ├── erd/               # Mermaid ERDs per phase
│   ├── phase0/            # this document and sibling Phase 0 deliverables
│   └── user-manual/       # Arabic + English
├── PROJECT_STATUS.md      # living status + verification reports
├── FEATURE_LEDGER.md      # every F-ID with status + evidence (Appendix A)
├── BACKLOG.md             # ideas not in scope
├── README.md              # setup + one-command run (created in Phase 0; run command documented in Phase 1 — see §8)
└── DukkanOS_ROADMAP_v3.4.2.md / 00_AI_AGENT_RULES.md / DukkanOS_TECHNICAL_BASELINE_v1.0.md
```

### 2.1 Module list (names are fixed by the roadmap phases)

`Identity`, `Catalog`, `Accounting`, `Parties`, `Payments`, `Inventory`, `Purchasing`, `Sales`, `Cash`, `Reports`, `Tax`, `Currency`, `Commercial` (installments/projects/consignment), `Platform` (Phase 16). A module is created only when its phase starts; do not pre-create empty module shells.

### 2.2 Naming conventions

- **Classes:** PascalCase. **Models:** singular (`Product`, `SaleInvoice`). **Actions:** verb-first + `Action` suffix (`PostSaleInvoiceAction`); one Action = one business operation, callable from web/Inertia now and API endpoints later, never coupled to HTTP or Vue. **Services:** `Service` suffix only for multi-step orchestrations that genuinely span Actions. **DTOs:** `Dto` suffix. **Form Requests:** `*Request`. **Resources:** `*Resource`. **Policies:** `*Policy`. **Enums:** PHP backed enums for document states and transaction types — no arbitrary string state values scattered through code.
- **Database:** `snake_case` tables (plural) and columns; `business_id` on **every** tenant-owned table; foreign keys, unique constraints, and indexes on every migration; no raw SQL string concatenation of user input.
- **Routes:** kebab-case URIs, grouped per module under `app/Modules/<Module>/Routes`, registered from the module's route file; route names `module.action` (e.g. `catalog.products.index`).
- **Frontend:** kebab-case Vue file names; `PascalCase` component names; pages under `resources/js/modules/<module>/pages`; shared UI under `resources/js/components/ui`; types under `resources/js/types` and per-module `types/`.
- **Import aliases (verify at scaffold, record in `vite.config` + `tsconfig.json`):** `@/` → `resources/js`, `@modules/` → `resources/js/modules`.

### 2.3 Thin-controller rule (non-negotiable)

A controller does exactly four things: authorize (Policy/permission), validate (Form Request), call **one** Action/Service, return an Inertia response or Resource. It contains no business rules, no accounting calculations, no stock rules, no money math, and no long workflows. The same prohibition applies to Vue components: no financial calculations, no permission decisions, no stock validation, no posting rules in the frontend. Client totals are previews only; the server recalculates and validates price, discount, tax, quantity, balances, and totals at commit/posting time.

### 2.4 Where the shared primitives live

- `app/Shared/Money/` — `Money` value object backed by `brick/math` (`DECIMAL(18,4)`, half-up per-line rounding, decimal-string JSON serialization; never float).
- `app/Shared/Quantity/` — `Quantity` value object (`DECIMAL(18,3)` base unit, conversion-factor snapshots on lines/movements).
- `app/Shared/Tenancy/` — tenant context middleware, global scope, business/branch/warehouse scope enforcement.
- `app/Shared/Sequences/` — concurrency-safe document-number service.
- `app/Shared/Audit/` — audit-log helper (who, what, when, before/after; immutable).
- `app/Shared/Posting/` — `PostingService` (balanced-journal validation, period-open check, idempotent per source) and the posting matrix.
- `app/Shared/Arabic/` — `ArabicNormalizer` (Appendix B cases) and the search-text builder used by F3.4.

Events/Listeners are used only when they lower coupling and keep side effects explicit. Financial/stock writes must never become an untraceable chain of listeners. Modules may share `app/Shared/` primitives but must not have circular dependencies or cross-module direct table manipulation.

## 3. Chosen UI primitives / icons / tables / validation / localization

Each choice below is a single decision (not a menu), justified against Baseline §7 and the roadmap. Every choice is marked **Phase 0 decision — confirm at Phase 1 gate**; if the Phase 1 scaffold check finds an incompatibility, the change is recorded by ADR, not silently substituted.

### 3.1 UI primitives — small project-owned Tailwind component layer

**Decision (Phase 0 — confirm at Phase 1 gate):** build a small project-owned component layer in `resources/js/components/ui` (Button, Input, Select, Textarea, Modal/Dialog, Toast, Confirm, Badge, Pagination, DateInput, FileUpload, EmptyState, Skeleton) styled with Tailwind CSS v4 utilities, using **Reka UI** headless primitives only where accessible behaviour is genuinely needed (Dialog, Menu, Combobox). Everything else uses native HTML elements. No full UI framework is installed alongside Tailwind.

**Justification:** Baseline §7 forbids bringing a full UI framework together with a Tailwind-based custom design system unless an ADR justifies it, and requires RTL/accessibility verification for any component choice. A project-owned layer gives full control over RTL layout (not just `text-align`), Arabic typography, keyboard operation, and focus/contrast behaviour, keeps the bundle small, and avoids a second design system. Reka UI is used narrowly (not as a framework) because accessible dialog/menu/combobox behaviour is hard to hand-roll correctly; if Reka UI is incompatible with Vue 3.5 / Tailwind 4.3 at scaffold, the fallback is native elements only, recorded by ADR. **Do not build abstractions before two or more real use cases establish the pattern** (Baseline §6). Charts are lazy-loaded only where a chart supports a business decision (Phase 10); no chart library is chosen in Phase 0. No large animation library is adopted.

### 3.2 Icon library — Lucide

**Decision (Phase 0 — confirm at Phase 1 gate):** one icon set only — **Lucide** (`lucide-vue-next`). No other icon pack is used anywhere.

**Justification:** Lucide is a single maintained set with first-class Vue 3 support, consistent 24px stroke style, tree-shakeable imports (only used icons ship), and a permissive ISC licence. One set keeps the visual language consistent across all modules and avoids per-page icon mixing (Baseline §7). Directional icons (arrows, chevrons) follow one mirroring rule in RTL: they flip with layout direction unless the icon denotes a fixed physical direction; the rule is documented in the UI layer and verified in the localization audit (F12.1).

### 3.3 Table strategy — server-paginated project table component

**Decision (Phase 0 — confirm at Phase 1 gate):** one project-owned `DataTable` component for all operational lists, backed exclusively by **server-side pagination, search, filter, and sort**. Page sizes 25 / 50 / 100 (default 25). No third-party data-grid package is installed.

**Justification:** business-critical tables need predictable sorting/filtering, data density, keyboard/accessibility, and permission-scoped rows over animation (Baseline §7). Server pagination is mandatory (Baseline §6/§8): never load all rows to filter, sort, total, or paginate in PHP/Vue; never return unbounded result sets. **Virtualization is not adopted in Phase 0/1** — it is introduced only when profiling on realistic data (50,000 products) shows it is useful. Every table shows loading, empty, error, and permission-denied states (Roadmap §0.1.6).

### 3.4 Form validation strategy — Form Requests authoritative, Inertia `useForm` for display

**Decision (Phase 0 — confirm at Phase 1 gate):** **Laravel Form Requests are the single authoritative validation layer** — one Form Request per write operation, covering every field, type, range, and cross-field rule, plus tenant/branch/warehouse scope checks. The frontend uses Inertia `useForm` to submit and to display server-returned validation errors per field. Client-side checks are UX-only (required-field hints, format hints) and are never authoritative.

**Justification:** Roadmap §0.1.3 and Baseline §4 require Form Requests; Baseline §6 states frontend validation improves UX but is not authoritative, and the server must recalculate/reject forged prices, discounts, tax, and totals (Appendix E, E8.1). Error messages are localized (AR/EN) via Laravel language files; error bags map to the exact field; a failed submission never leaves a half-posted document (one DB transaction per posting, Roadmap §2).

### 3.5 Date / number / currency localization strategy

**Decision (Phase 0 — confirm at Phase 1 gate):** **Laravel language files (`lang/ar`, `lang/en`) + `vue-i18n`** for all user-facing strings; **Arabic (RTL) is the default locale, English (LTR) is fully supported**; **all strings go through i18n** — no hard-coded user-facing strings. Numbers, dates, and currency are formatted with **`Intl.NumberFormat` / `Intl.DateTimeFormat`** on the client and PHP `NumberFormatter`/`Carbon` with locale on the server.

**Rules that follow from the roadmap:**

- Money and quantity travel across JSON/PHP/DB/JS as **decimal strings or exact decimal representations — never binary floating point**. Display is 2 decimals for money; storage is `DECIMAL(18,4)` / `DECIMAL(18,3)`.
- Timestamps are stored UTC and shown in the business timezone (**`Africa/Cairo` default**); date filters use business-day boundaries in that timezone (Appendix E, E10.3).
- Arabic-Indic digits are normalized for search/storage matching, but display formatting follows the active locale; switching locale never mutates stored values (E1.5).
- RTL correctness is verified as component order and input direction, not just `text-align` (F12.1); every screen is walked in both locales at the localization audit.

## 4. Formatter / linter / static-analysis / test commands

All commands run from the repository root. **CI (GitHub Actions, Roadmap F1.3) is the hard gate; pre-commit hooks are advisory only.** No command below is claimed to have run in Phase 0 — there is no application code yet, and these commands are specified here so Phase 1 can execute them verbatim.

### 4.1 Commands

| Command | What it gates |
|---|---|
| `composer validate` | `composer.json` / lockfile integrity |
| `./vendor/bin/pint --test` | PHP formatting (Laravel Pint). Fix with `./vendor/bin/pint`. Gates: CI lint job; a formatting failure blocks the merge |
| `./vendor/bin/phpstan analyse` | Static analysis (PHPStan 2 + Larastan 3). **Start at level 6 at scaffold; ratchet upward toward 8 by V1** — do not disable rules or add blanket ignores to pass. Gates: CI static-analysis job |
| `npm run lint` | ESLint (Vue + TypeScript flat config). Gates: CI lint job |
| `npm run format:check` | Prettier (with Tailwind plugin) — check only in CI. Fix with `npm run format`. Gates: CI lint job |
| `npm run typecheck` | `vue-tsc --noEmit` (TypeScript strict + Vue SFC type-check). Gates: CI type-check job; a type error blocks the merge |
| `./vendor/bin/pest` | Backend tests (Pest; PHPUnit underneath). Unit + feature + permission + tenant-isolation + reconciliation + concurrency tests. Gates: CI backend-test job; **no failing tests anywhere, no skipped/weakened tests** (Roadmap §0.2) |
| `./vendor/bin/pest --coverage` | Coverage report (informational at Phase 1; a coverage gate threshold is OPEN — confirm at Phase 1 gate, §8) |
| `npm run test` | Frontend tests (`vitest run` + Vue Test Utils). Gates: CI frontend-test job |
| `npx playwright test` | Browser/E2E tests (critical journeys: POS checkout, split payment, day close, backup/restore). Gates: CI E2E job (runs on pull requests and nightly; exact trigger is OPEN — confirm at Phase 1 gate) |
| `npm run build` | Vite production build (Tailwind v4 + Inertia). Gates: CI build job; a failed build blocks the merge |
| `php artisan migrate:fresh --seed` (test DB) | Migrations run fresh on the CI MySQL 8.4 service database. Gates: CI migrate-fresh job (Roadmap F1.3) |
| `composer audit` and `npm audit` | Dependency vulnerability audit. Gates: CI security-audit job; high/critical findings block the merge (threshold is OPEN — confirm at Phase 1 gate) |

**During a phase** (Roadmap §4.2): after each significant task (migration, posting Action, UI flow) run the relevant subset immediately; before phase certification run the full suite (all phases so far), lint, type-check, build, `migrate:fresh`, and migrate-on-existing-data, and report the real commands and real outcomes in `PROJECT_STATUS.md`.

### 4.2 Pre-commit hooks — native git hooks (chosen)

**Decision (Phase 0 — confirm at Phase 1 gate):** use **native git hooks** — a versioned `scripts/git-hooks/` directory (executable `pre-commit` running Pint `--test` on staged PHP files and `npm run lint` on staged JS/Vue/TS files) enabled once per clone with `git config core.hooksPath scripts/git-hooks`. **Husky is not adopted.**

**Justification:** Husky adds a Node-based install step that runs on every clone and depends on a working Node runtime at install time. The owner's Windows environment pins system Node at v12.3.1 and builds only through portable Node at `C:\node22`; a Node-dependent hook installer is a needless failure point in exactly that environment. Native hooks have no runtime dependency, work identically on Windows/Linux, and are fully versioned. Hooks are advisory by design — a developer can bypass them locally — so **CI remains the only enforcement gate**, which is also what Roadmap F1.3 requires. If the team later prefers Husky, the change is recorded by ADR.

### 4.3 CI jobs (GitHub Actions — Roadmap F1.3)

One workflow, jobs: `backend-tests` (Pest on MySQL 8.4 service DB), `lint` (Pint `--test` + ESLint + Prettier check), `static-analysis` (PHPStan), `frontend-tests` (Vitest), `typecheck` (`vue-tsc --noEmit`), `build` (`npm run build`), `migrate-fresh` (fresh migration + seed on test DB), `security-audit` (`composer audit` + `npm audit`), `e2e` (Playwright). Every job runs on pull requests; the full workflow runs on push to `main`. **CI-enforcement proof (Appendix E, E1.2):** deliberately introduce a failing backend test, a lint violation, a frontend type error, and a failed build in isolated checks — each must make CI fail; restore the code and confirm green CI. That check is a Phase 1 gate item, not a Phase 0 claim.

## 5. Security baseline checklist and backup baseline

### 5.1 Security baseline checklist (Baseline §10 + Roadmap F12.9 / E12.7 / E2.x)

Every item is a Phase 1+ implementation requirement; the checklist is the audit list for F12.9 and the E12.7 security review. Nothing here is claimed as implemented in Phase 0.

**Authentication and sessions**

- [ ] Laravel session-based web auth for the Inertia app; rate-limited login (`throttle` on login + forgot-password); password reset with expiry and single-use tokens; session list/revoke; logout invalidates the session; revoked sessions cannot continue using protected endpoints (E2.1).
- [ ] TOTP 2FA (enroll, verify, reject incorrect/expired codes, one-time recovery codes, revoke/re-enroll); **enforced for the Owner role by default** (E2.2). TOTP package choice is OPEN — confirm at Phase 2 (§7, §8).
- [ ] No custom cryptography, password hashing, or session security — Laravel defaults only (Baseline §10).

**Authorization and tenant/branch/account scope**

- [ ] Global tenant scope + middleware derive `business_id` from the authenticated context; **never trust `business_id`, branch, warehouse, account, or owner/user IDs from request payloads** (E2.4).
- [ ] Policy + permission check on **every** endpoint and action; tenant, branch, warehouse, and individual `cash_account` scope enforced server-side (E2.3, E2.5, E2.6, E5.19). Hiding a UI menu is not security.
- [ ] Maker-checker: approval thresholds per action; a maker cannot self-approve where policy forbids it; approval records reason, approver, and timestamp; threshold changes are audited (E2.7, F2.9).
- [ ] Account-data leakage tests pass: unauthorized users cannot reach balances, movement details, payment references, report totals, search snippets, exports, Inertia props, or crafted direct URLs (E2.6, E5.19).

**Input and output safety**

- [ ] Mass assignment: explicit `$fillable` allowlists on every model; never `$guarded = []`.
- [ ] SQL injection: parameterized queries only; no user input concatenated into raw SQL.
- [ ] XSS: Blade escaping by default; Inertia props contain no unsanitized HTML; no untrusted content rendered as raw HTML.
- [ ] CSRF: Laravel CSRF protection on all state-changing routes (Inertia handles the token; verify 419 behaviour, E1.5).
- [ ] Insecure redirects: allowlist for post-login / share-link redirects; no open-redirect parameters.

**Files and uploads**

- [ ] Upload allowlist by content type (verified by `fileinfo`, not extension), size, and type; malformed files rejected (E2.9).
- [ ] Private storage outside public paths; files served only through authorized, tenant-scoped, **signed URLs with expiry**; cross-tenant and unauthorized downloads blocked; upload/delete audited; deleted attachments soft-deleted only (E2.9, F2.7).
- [ ] **Never request or store wallet PINs, bank passwords, card CVV, or full card numbers** (Roadmap §2, F5.4). Masked account identifiers / phone suffixes only.

**Secrets, headers, and transport**

- [ ] Secrets live in environment / secret management only. **Never commit `.env`, credentials, API keys, tokens, private customer data, or production dumps.** `.env` is excluded from version control and verified by a secrets scan in CI.
- [ ] HTTPS only in production; secure cookies (`Secure`, `HttpOnly`, `SameSite=Lax`); least-privilege DB/app/backup credentials.
- [ ] Secure headers: HSTS, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`. Content-Security-Policy exact policy is OPEN — confirm at Phase 1 gate (§8), because Inertia/Vite inline assets constrain the policy.
- [ ] Rate limits on login, forgot-password, and (later) API/webhook endpoints.

**Audit and logging**

- [ ] Audit log is immutable: sensitive changes record actor, action, timestamp, entity, and before/after values; a normal application user cannot edit/delete audit records; reversal creates a new audit trail (E2.8).
- [ ] Audited operations include: permissions and user/role changes, financial corrections, stock adjustments, exports, payment reversals, approvals, backup pause/restore, and access to sensitive data (Baseline §10).
- [ ] Logs never contain passwords, tokens, full payment secrets, or sensitive customer information; logs are structured and sanitized.

**Dependencies and review**

- [ ] `composer audit` + `npm audit` in CI (see §4.1); security-sensitive packages checked for maintenance, known advisories, and compatibility before adoption.
- [ ] Penetration-style tests for IDOR / tenant / branch / account isolation pass (E12.7); no secrets appear in logs, commits, or browser storage (E1.9).
- [ ] External integrations (when introduced) use server-side credentials, minimum permissions, timeouts, retry/backoff, safe idempotency, and explicit error handling — never inside a DB transaction / row-lock window.

### 5.2 Backup baseline (Roadmap F12.11, F12.12; Appendix E, E12.9–E12.21)

The backup engine is built in Phase 12 and **pulled forward in full before the Alpha Pilot gate** (Roadmap, Alpha Pilot prerequisites). The baseline below is fixed now so Phase 1–9 design never assumes a weaker guarantee.

- **Cadence:** strict **one recoverable restore point every hour per enabled tenant**; scheduled via distributed locks and idempotency keys so workers never overlap or silently skip an hour. Missed runs during downtime trigger an immediate catch-up job and an alert, and the delay is recorded — a missed run is never displayed as successful (E12.9–E12.11).
- **RPO target:** **≤ 1 hour** (E12.21). RTO target is OPEN — confirm with the hosting/backup provider at Phase 1 gate (§8).
- **Consistency and encryption:** transaction-consistent DB snapshot + attachment manifest (no broken media links after restore); excludes sessions, caches, OAuth secrets, and encryption keys; **encrypted before upload** with unique tenant-scoped data-encryption keys; KMS/key-wrapping kept separate from backup objects; compressed and checksum-verified before and after upload (E12.12–E12.14).
- **Retention:** default **24 hourly, 30 daily, 12 monthly** restore points (configurable within limits); never delete the newest known-good point or break incremental chains; history shows intended/actual times, status, size, checksum, age of latest backup, gap in minutes, and consecutive failure count; pausing requires an explicit RPO warning and an audit log (E12.17).
- **Disaster recovery:** provider-controlled offsite DR copy maintained independently of any customer-connected storage, with portable tenant export support. Restore requires authorized Owner/support + 2FA; staging restore with checksum/manifest/schema/reconciliation verification first; restore preview showing affected records and RPO gap; a fresh pre-restore backup; read-only maintenance lock; atomic/blue-green restore; post-restore integrity checks; automatic rollback on failure (E12.18–E12.20). MVP restore granularity is a full tenant snapshot.
- **Tenant isolation:** one tenant's backup destination, manifest, keys, and restore process never include another tenant's data; an unauthorized operator/user cannot decrypt another tenant's backup (E12.15).
- **Google Drive (F12.12) — DISABLED:** the per-customer Google Drive backup connector stays **feature-flagged/disabled** until written approval from Google and the required OAuth/security verification are documented (E12.22). Until then, hourly backups run on the approved provider object storage with manual tenant download. A successful object-storage backup must never be described as Google Drive integration success. The backup provider itself is OPEN — name it at the Phase 1 gate (§8); do not invent one in Phase 0.
- **Failure handling:** OAuth revocation/expiry, wrong scope, deleted destination, quota exhaustion, API rate limits, and network interruption produce a clear failure status, retry/backoff, alert, and audit — never a false success (E12.16).

## 6. Performance baseline plan

Optimize from measurements, not guesswork (Baseline §9). No latency target is invented where the roadmap has not specified one (Appendix E, E12.24).

### 6.1 Representative seed data (Phase 1 baseline dataset)

The Phase 1 seed set is built to these sizes and used for every baseline measurement. The two roadmap-pinned sizes are fixed; the remaining sizes are Phase 0 targets, marked for confirmation at the Phase 1 gate.

| Dataset | Size | Source |
|---|---|---|
| Products | **50,000** | Roadmap F3.4 / E3.8 / E12.24 — fixed |
| Stock movements | **1,000,000** | Roadmap E12.24 — fixed |
| Customers | 10,000 | Phase 0 target — confirm at Phase 1 gate |
| Suppliers | 5,000 | Phase 0 target — confirm at Phase 1 gate |
| Sale/purchase invoices | 100,000 | Phase 0 target — confirm at Phase 1 gate |
| Cash-account movements | 200,000 | Phase 0 target — confirm at Phase 1 gate |
| Journal entries / lines | 100,000 / 400,000 | Phase 0 target — confirm at Phase 1 gate |
| Users (multiple roles) | 50 concurrent operators in load scenarios | Phase 0 target — confirm at Phase 1 gate |
| Branches / warehouses | 2 branches, stock in more than one warehouse | Appendix E, E0 fixture minimum |

Seed data is generated with repeatable seeders/factories; it contains no real personal or financial data.

### 6.2 Budgets (only roadmap-pinned budgets are hard gates)

| Operation | Budget | Source |
|---|---|---|
| Arabic product search | **p95 < 200 ms** on 50,000 products | Roadmap F3.4, E3.8 — hard gate |
| Barcode scan lookup | **< 50 ms** | Roadmap F3.4, E3.8 — hard gate |
| All other interactive operations | Budgets set **after measurement** on the target hosting environment in Phase 1, documented, and tested — not guessed in Phase 0 | Baseline §9, E12.24 |

### 6.3 Method

1. **Phase 1:** seed the baseline dataset, profile slow endpoints/queries and frontend rendering, record measured results with the phase report (which queries, which indexes, p50/p95, dataset size, hardware).
2. **First optimizations, in order:** server pagination, eager loading, selective columns, proper indexes verified against actual filter/sort/search patterns, bounded request payloads, avoiding repeated work.
3. **Caching rules:** cache only data with a clear invalidation strategy. **Never cache authoritative stock availability, cash balances, or posted financial results in a way that can allow stale values to authorize a transaction.**
4. **Long work goes to queues:** exports, email, backup orchestration, large report generation, and integrations run on the queue worker with retries, failure handling, idempotency, and monitoring; interactive posting operations stay synchronous only when transactionally necessary and reasonably fast.
5. **Re-measure every phase:** the Phase 1 baseline is re-run at each phase gate; regressions block the phase (Roadmap §4.2). Slow-query review, structured logs, request IDs, health checks, and error reporting are in place by Phase 12 (F12.13); the load test at roadmap volumes (50,000 products, 1,000,000 movements) is a Phase 12 gate (E12.24) and is not required for Alpha unless pilot scope or risk requires it.
6. **Explicitly deferred:** premature microservices, premature Redis adoption, websocket/live-update infrastructure, and oversized frontend bundles (Baseline §9).

## 7. Dependency Register

**Rule (Baseline §3, §12):** every added dependency must have a written reason — requirement it fulfils, alternatives considered, maintenance/security status, and why native framework capability is insufficient. No package without a purpose is installed. Stable releases only; no alpha/beta/RC/nightly in production without explicit owner approval. `composer.lock` and `package-lock.json` are committed. No opportunistic upgrades mid-feature — upgrades are a dedicated task with tests and a changelog/ADR.

Approval status key: **Approved-core** = approved for the Phase 1 scaffold (subject to the live re-verification rule at the top of this document). **Proposed — confirm at Phase N** = not installed until that phase confirms compatibility and need. **Deferred** = explicitly not adopted now.

| Package | Pinned version / range | Purpose (requirement) | Official URL | License | Maintenance / compatibility notes | Approval status |
|---|---|---|---|---|---|---|
| `laravel/framework` | ^13.0 | Backend framework, routing, ORM, queues, auth (Roadmap §2) | https://laravel.com | MIT | Current supported major, verified 1 Dec 2026 (see §1). Alternative: none — fixed decision | Approved-core |
| `inertiajs/inertia-laravel` | ^3.7 | Server-side Inertia adapter (Roadmap §2) | https://inertiajs.com | MIT | Verify Laravel 13 compatibility live at scaffold | Approved-core |
| `@inertiajs/vue3` | ^3.11 | Vue 3 Inertia adapter (Roadmap §2) | https://inertiajs.com | MIT | Verify Vue 3.5 compatibility live at scaffold | Approved-core |
| `@inertiajs/vite` | ^3.0 | Vite plugin for Inertia (Roadmap §2) | https://inertiajs.com | MIT | Verify Vite 8 compatibility live at scaffold | Approved-core |
| `vue` | ^3.5 | Frontend framework, Composition API, `<script setup lang="ts">` (Roadmap §2) | https://vuejs.org | MIT | Current stable 3.5.x line; verify exact patch at scaffold | Approved-core |
| `typescript` | ^5.9 (latest stable 5.x) | Strict typing for all application code (Baseline §2, §6) | https://www.typescriptlang.org | Apache-2.0 | `strict: true`; no plain-JS application modules except config / justified interop | Approved-core |
| `vite` | ^8.0 | Build tool (Roadmap §2) | https://vite.dev | MIT | Requires Node 20+; Node 22 LTS used | Approved-core |
| `laravel-vite-plugin` | ^2.0 — verify at scaffold | Laravel ↔ Vite integration | https://laravel.com/docs/vite | MIT | Confirm the 2.x line is Vite-8 compatible at scaffold; if not, record the fallback by ADR — do not silently substitute | Approved-core |
| `tailwindcss` | ^4.3 | Utility styling (Roadmap §2) | https://tailwindcss.com | MIT | v4 requires Node 20+; CSS-first config in v4 | Approved-core |
| `@tailwindcss/vite` | ^4.3 | Tailwind Vite plugin | https://tailwindcss.com | MIT | Version must match `tailwindcss` | Approved-core |
| `pinia` | ^3.0 | Shared client state — only where state genuinely persists across pages/components (Baseline §2) | https://pinia.vuejs.org | MIT | Local component state is the default; do not mirror server state | Approved-core |
| `brick/math` | **^1.0 (installed 1.0.0, 1 Dec 2026)** | Decimal-safe money/quantity arithmetic backing `Money`/`Quantity` value objects (Roadmap §2: no floats) | https://github.com/brick/math | MIT | Uses `bcmath`; alternative `bcmath` directly was considered — `brick/math` gives a tested immutable decimal API. **1.0 change:** `RoundingMode` is now a PHP enum — cases are `HalfUp`/`Down`/`Unnecessary`, not the old `HALF_UP`/`DOWN`/`UNNECESSARY` constants (F1.5 fix, 1 Dec 2026) | Approved-core |
| `pestphp/pest` | ^4.0 | Primary backend test runner (Roadmap §2 allows Pest or PHPUnit) | https://pestphp.com | MIT | Recommendation recorded in Phase 0; **final confirmation at the Phase 1 gate**. Do not mix Pest and PHPUnit styles without a reason | Approved-core |
| `phpunit/phpunit` | ^12.0 | Test framework underneath Pest | https://phpunit.de | BSD-3-Clause | Installed as a Pest dependency; not a second test style | Approved-core |
| `larastan/larastan` | ^3.0 | Laravel-aware PHPStan extension | https://github.com/larastan/larastan | MIT | Verify Laravel 13 + PHPStan 2 compatibility live at scaffold | Approved-core |
| `phpstan/phpstan` | ^2.0 | Static analysis (Baseline §11, §12) | https://phpstan.org | Verify at scaffold | Start at level 6, ratchet upward (§4.1); no blanket ignores | Approved-core |
| `laravel/pint` | ^1.0 | PHP formatter (Baseline §12) | https://laravel.com/docs/pint | MIT | Laravel code-style preset; single PHP formatter — no competing formatter | Approved-core |
| `eslint` (+ `eslint-plugin-vue`, `typescript-eslint`) | ^9.0 (flat config) | JS/TS/Vue linting (Baseline §12) | https://eslint.org | MIT | Flat config only; verify plugin compatibility with Vue 3.5 + TS 5.x at scaffold | Approved-core |
| `prettier` (+ `prettier-plugin-tailwindcss`) | ^3.0 | JS/TS/Vue formatting, Tailwind class sorting (Baseline §12) | https://prettier.io | MIT | Single JS formatter — no competing formatter; verify Tailwind plugin compatibility with Tailwind v4 at scaffold | Approved-core |
| `vitest` | ^3.0 | Frontend unit/component tests (Roadmap §2) | https://vitest.dev | MIT | With Vue Test Utils; verify compatibility at scaffold | Approved-core |
| `@vue/test-utils` | ^2.5 | Vue component testing (Roadmap §2) | https://test-utils.vuejs.org | MIT | Verify Vue 3.5 compatibility at scaffold | Approved-core |
| `playwright` | ^1.50 (latest stable 1.5x) | Browser/E2E tests (Roadmap §2) | https://playwright.dev | Apache-2.0 | Record exact version + browser builds used; E2E runs on PRs and nightly (§4.1) | Approved-core |
| `lucide-vue-next` | 0.x (latest stable at scaffold) | Single icon set (§3.2) | https://lucide.dev | ISC | Tree-shakeable; verify exact version at scaffold; no second icon pack | Approved-core |
| `vue-i18n` | ^11.0 — verify at scaffold | Client i18n, AR/EN, RTL/LTR (§3.5) | https://vue-i18n.intlify.dev | MIT | Confirm the 11.x line supports Vue 3.5 at scaffold; if not, record the fallback by ADR | Approved-core |
| `reka-ui` | ^2.0 — verify at scaffold | Headless primitives for Dialog/Menu/Combobox only (§3.1) | https://reka-ui.com | MIT — verify at scaffold | Narrow use only; if incompatible with Vue 3.5 / Tailwind 4.3 at scaffold, fallback is native elements only, recorded by ADR | Proposed — confirm at Phase 1 gate |
| `spatie/laravel-permission` | ^6.0 — verify at scaffold | Persisted role/permission model for F2.4/F2.9 (see decision note below) | https://spatie.be/docs/laravel-permission | MIT | Verify Laravel 13 compatibility at Phase 2; per-business scoping must be proven by E2.3/E2.5 | Proposed — confirm at Phase 2 |
| `maatwebsite/excel` | ^3.1 — verify at Phase 3 | CSV/Excel import/export, F3.7 (preview, row-level errors, Arabic template) | https://laravel-excel.com | MIT | Laravel 13 compatibility is **unverified** — do not install in Phase 1; confirm at Phase 3 or select an alternative by ADR | Proposed — confirm at Phase 3 |
| `pragmarx/google2fa-laravel` | Verify at Phase 2 | TOTP 2FA for F2.2 (Owner enforced by default) | https://github.com/antonioribeiro/google2fa-laravel | Verify at scaffold | Alternative: `pragmarx/google2fa` + project-owned Laravel bridge; final choice at Phase 2; do not install in Phase 1 | Proposed — confirm at Phase 2 |
| `spatie/laravel-backup` | ^9.0 — verify at Phase 12 | Backup engine candidate for F12.11 (hourly encrypted tenant-isolated restore points) | https://spatie.be/docs/laravel-backup | MIT | Candidate only — backup provider, KMS, and engine choice are OPEN (§8); confirm at Phase 12 / Alpha pull-forward; do not install in Phase 1 | Proposed — confirm at Phase 12 / Alpha pull-forward |

### 7.1 Decision note — `spatie/laravel-permission` vs Laravel native Gates/Policies

**Recommendation (Phase 0 — confirm at Phase 2):** adopt `spatie/laravel-permission` as the **persisted role/permission store and management layer**, with Laravel native **Policies/Gates remaining the enforcement layer**.

**Reason:** Roadmap F2.4 requires role templates (Owner, Manager, Cashier, Accountant, Warehouse), custom roles, branch/warehouse scopes, and an invite flow; F2.9 requires independently defined permissions per cash-account action plus maker-checker thresholds. Native Gates/Policies provide authorization primitives but no persisted role model, no assignment UI, and no cached permission checks — building that from scratch duplicates a tested package. Spatie provides the persisted model, caching, and assignment helpers.

**Limits of the decision:** Spatie permissions are checked **inside Policies** (and Form Requests where applicable) — never as UI-only hiding, and never as a replacement for Policies. Spatie's model is global by default, so per-business scoping must be solved at Phase 2 (its teams feature vs a business-scoped wrapper) and **proven by the tenant-isolation tests E2.3/E2.5**. If scoping cannot be proven, the fallback is native Gates/Policies with a project-owned role model, recorded by ADR. The package is **not installed in Phase 1**.

### 7.2 Explicitly not adopted (Phase 0)

| Item | Reason |
|---|---|
| React / Angular / second frontend framework | Forbidden by Baseline §2 and Roadmap §2 — Vue 3 + Inertia only |
| Microservices / separate frontend deployment | Forbidden for the pilot — modular monolith (Baseline §2, Roadmap §1) |
| Any database other than MySQL 8.4 | Forbidden without an approved ADR and migration analysis (Baseline §2) |
| Husky (pre-commit hooks) | Native git hooks chosen instead (§4.2) — avoids a Node-dependent install step on the owner's pinned-Node Windows environment |
| Full UI framework (e.g. PrimeVue, Vuetify, Element Plus) | Forbidden alongside Tailwind without a justifying ADR (Baseline §7); project-owned layer chosen (§3.1) |
| Chart library | No chart library is chosen in Phase 0; charts are lazy-loaded only where a business decision needs one (Phase 10) |
| pnpm / other JS package manager | npm is the single JS package manager (§1); do not switch mid-project |
| `maatwebsite/excel`, TOTP package, backup package | Proposed, not installed — see §7 rows and §8 |

## 8. Open decisions / conflicts

No placeholder markers are used in this document. Every undecided item is listed here as **OPEN** with the phase at which it must be confirmed. Nothing in this section is a silent resolution — conflicts are recorded, not hidden.

### 8.1 Open decisions

1. **OPEN — confirm at Phase 1 gate:** exact patch/minor versions of every package in §1 and §7 (recorded in `composer.lock` / `package-lock.json` at scaffold; any live-check contradiction is resolved by ADR or owner approval).
2. **OPEN — confirm at Phase 1 gate:** final test-runner confirmation — Pest (recommended in Phase 0) vs PHPUnit (Roadmap §2: "Pick Pest or PHPUnit in Phase 1").
3. **OPEN — confirm at Phase 1 gate:** production hosting provider and approved provider object storage for backups (F12.11). Local Docker Compose is development only; no provider is named in the roadmap or baseline, and none is invented here.
4. **OPEN — confirm at Phase 1 gate:** RTO target for backup/restore (RPO ≤ 1 hour is fixed by the roadmap).
5. **OPEN — confirm at Phase 1 gate:** queue driver for the pilot — recommendation is the database queue driver until a measured need justifies Redis, even though Redis is present in local Docker Compose (see §8.2.3). Cache/queue must degrade safely without Redis.
6. **OPEN — confirm at Phase 1 gate:** local mail catcher — recommendation is **Mailpit** (Roadmap F1.1 says "mail catcher" without naming one).
7. **OPEN — confirm at Phase 1 gate:** PHPStan start level (recommendation: 6, ratcheting toward 8 by V1) and the test-coverage gate threshold (coverage is reported from Phase 1; no threshold is invented before measurement).
8. **OPEN — confirm at Phase 1 gate:** Content-Security-Policy exact policy (Inertia/Vite inline assets constrain it); other secure headers are fixed in §5.1.
9. **OPEN — confirm at Phase 1 gate:** Playwright E2E trigger (recommendation: pull requests + nightly) and the Playwright browser builds used.
10. **OPEN — confirm at Phase 1 gate:** representative seed sizes beyond the two roadmap-pinned sizes (50,000 products, 1,000,000 movements) — see §6.1 targets.
11. **OPEN — confirm at Phase 2:** TOTP package final choice (`pragmarx/google2fa-laravel` vs `pragmarx/google2fa` + project-owned bridge) and the `spatie/laravel-permission` per-business scoping approach (teams feature vs business-scoped wrapper).
12. **OPEN — confirm at Phase 3:** Excel import/export package and its Laravel 13 compatibility (`maatwebsite/excel` is proposed, unverified).
13. **OPEN — confirm at Phase 12 / Alpha pull-forward:** backup engine package, backup provider, and KMS/key-management design (F12.11); Google Drive stays disabled regardless (F12.12).
14. **OPEN — confirm before Phase 0 approval (owner + accountant):** the named independent accountant/bookkeeper (Roadmap §6 Q14) and the §6.1 confirmations (opening balances and date, chart-of-accounts template, fiscal year and close policy, price/discount authority limits, tax classes, units/precision for cables, freight allocation policy, credit limits, payment-account mapping, document numbering, return/warranty policy, drawer float/handover, custody policy, stock-count procedure, pilot branch/users/devices). Any unresolved item affecting schema, posting, tax, security, or inventory correctness is a **Phase 0 blocker** and must be recorded, not guessed.
15. **OPEN — confirm before Phase 0 approval (owner):** shop internet reliability assessment (Roadmap §6 Q16) — if unstable, an ADR comparing dual-ISP/router/4G backup and LAN/on-prem options is required (F12.6); full offline POS stays Phase 16.

### 8.2 Conflicts / questions found while reading the package

1. **Test-runner timing wording.** Baseline §12 says choose Pest or PHPUnit "in Phase 0"; Roadmap §2 says "Pick Pest or PHPUnit in Phase 1". **Resolution:** no substantive conflict — the recommendation (Pest) is recorded in Phase 0, final confirmation happens at the Phase 1 gate. Recorded here so the wording difference is not silently ignored.
2. **Folder layout wording.** Baseline §4 suggests `app/Domain/` **or** `app/Modules/` and `resources/js/Pages/`; Roadmap §5 mandates `app/Modules/<Module>/...` and `resources/js/modules/<module>/...`. **Resolution by source-of-truth hierarchy (Baseline §1):** the roadmap wins; §2 of this document follows Roadmap §5.
3. **Redis: optional vs scaffolded.** Baseline §2 says Redis is optional initially; Roadmap F1.1 includes Redis in the Phase 1 Docker Compose (app, MySQL, Redis, mail catcher). **Resolution:** Redis is present in local Docker for parity, but core business correctness must not depend on cache availability, and the pilot queue driver defaults to database until a measured need (§8.1.5).
4. **Quantity representation wording.** `00_AI_AGENT_RULES.md` says "use decimal-safe money values and integer quantities only when unit precision allows"; Roadmap §2 fixes quantity at `DECIMAL(18,3)`. **Aligned, not a conflict:** fractional quantities are required (cable sold by the meter, F6.12); integers are used only where a unit's precision allows it.
5. **Appendix E numbering quirk.** In the roadmap file, E3.15 and E3.16 are listed before E3.1. Cosmetic ordering only — the IDs are unique and the mapping to F-IDs is handled in the `FEATURE_LEDGER.md` Phase 0 deliverable, not here.
6. **README / alignment check.** At the time this document was drafted, no `README.md` existed yet in `~/workspace/dukkanos/`; the repo README was created as a sibling Phase 0 deliverable (`README.md`, referencing `DukkanOS_ROADMAP_v3.4.2.md` as canonical) and the version/repository alignment check is reported in `PROJECT_STATUS.md`. This document does not claim that check.
7. **Laravel 13 target vs "latest stable at scaffold".** Baseline §2 says "latest stable major/minor that is supported and compatible at project scaffold time". The Laravel 13.x target in §1 is consistent with that rule as verified 1 December 2026 — and the re-verification rule at the top of this document is what keeps it consistent if the live check at scaffold says otherwise.
8. **Specialist-required flags (not technical decisions, recorded for the owner):** VAT rates and tax applicability must be verified against current official Egyptian rules and reviewed by an accountant before activation (F3.9 — no hard-coded rates); e-invoice/ETA integration (Phase 13) requires a tax/accounting specialist review before commercial use; Egypt PDPL compliance (F12.10, Law 151/2020) requires legal review; Google Drive backup requires written Google consent (F12.12). None of these is decided in this document.

---

## Phase 0 gate statement

This document satisfies Technical Baseline §16 items: version compatibility matrix (§1), folder/module conventions (§2), UI primitives / icons / table / validation / localization strategy (§3), formatter/linter/static-analysis/test commands (§4), security and backup baselines (§5), performance baseline plan (§6), dependency register (§7), and open decisions / conflicts (§8). **Do not start Phase 1** until the owner approves this document together with the sibling Phase 0 deliverables (repository audit, user stories, Section 2/Section 6 confirmations, ERD, ADRs, risk register, F-ID audit, seeded `FEATURE_LEDGER.md`, `PROJECT_STATUS.md` with the alignment report).

---

## Phase 0 gate addendum (1 Dec 2026 — owner: Hady Abdelmonem)

Phase 0 is **APPROVED** (full record: `PROJECT_STATUS.md` §8, G1–G17). The
following §8 OPEN items are now decided: backend test runner **Pest**; JS package
manager **npm**; mail catcher **Mailpit**; queue driver **database/Redis via Docker
Compose**; hosting **Linux VPS (Ubuntu 24.04), Docker Compose (Nginx, PHP 8.4-FPM,
MySQL 8.4, Redis), behind Cloudflare SSL**; backup target **S3-compatible object
storage (Cloudflare R2 or Backblaze B2)** — final choice between R2/B2 still open;
**RTO ≤ 2 hours** (RPO ≤ 1 hour fixed). Still OPEN after the gate: exact patch
versions (verify live at scaffold), PHPStan/coverage thresholds, CSP, Playwright
trigger, seed sizes, TOTP package choice, Spatie per-business scoping (Phase 2),
Excel package confirmation (Phase 3), backup engine confirmation (Phase 12 /
Alpha pull-forward), accountant + §6.1 confirmations, internet assessment
(resolved as VDSL + hotspot fallback; revisit only if reliability proves worse).
