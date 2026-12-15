# DukkanOS — Technical Baseline v1.0

> Companion technical guide for `DukkanOS_ROADMAP_v3.4.2.md` and `00_AI_AGENT_RULES.md`.
> This document standardizes the technology stack, architecture, package-selection rules, coding conventions, performance practices, security expectations, and verification workflow. It is **not** a replacement for the product roadmap or its acceptance criteria.


## 1. Source-of-truth hierarchy

1. `DukkanOS_ROADMAP_v3.4.2.md` is authoritative for product scope, phase order, fixed business decisions, feature completeness, acceptance tests, and go/no-go gates.
2. `00_AI_AGENT_RULES.md` governs AI-agent workflow, session setup, feature execution, reporting, and handoff.
3. This file (`DukkanOS_TECHNICAL_BASELINE.md`) governs technology choices and technical implementation conventions.
4. `docs/adr/` records approved changes to decisions.
5. `PROJECT_STATUS.md` and `FEATURE_LEDGER.md` record the actual repository state and evidence; they are not substitutes for the above requirements.

If documents conflict, stop and report the conflict. Do not silently change scope or architectural decisions. Follow the hierarchy above unless the conflict requires clarification or an approved ADR.


## 2. Approved stack (do not substitute without an ADR)

### Backend
- Laravel: latest stable major/minor that is supported and compatible at project scaffold time. Verify official release/support information before installation; record exact version.
- PHP: supported version required by the chosen Laravel release; record exact version and extensions.
- MySQL: MySQL 8+ (verify server version, SQL mode, charset/collation).
- Backend business logic: PHP, Laravel, Actions/Services, domain-specific classes, policies, validation, and database transactions.

### Frontend
- Vue 3.
- TypeScript (`strict` enabled; do not introduce plain JavaScript modules for application code except configuration or justified interoperability).
- Composition API; prefer `<script setup lang="ts">`.
- Inertia.js using the Laravel-compatible adapter/version verified during scaffold.
- Vite as the build tool.
- Tailwind CSS for utility styling, with one documented version compatible with the selected starter kit/build.
- Pinia only for shared client state that genuinely needs to persist across pages/components. Prefer local component state for local UI state.

### Infrastructure and supporting services
- Redis is optional initially and introduced only when a measured/useful requirement needs it (cache, queues, locks, rate-limiting, etc.); do not make core business correctness depend on cache availability.
- Queue worker for slow/non-request work (exports, email, backup orchestration, large report generation, integrations), with retries, failure handling, idempotency, and monitoring.
- Cloud-hosted deployment over HTTPS. Browser is never the authoritative store for inventory, balances, posted accounting, or access-control decisions.
- Laravel session-based web authentication for the Inertia application. Separate API authentication only when an API client/integration is actually introduced.

### Explicitly not part of the baseline
- No React, Angular, or a second frontend framework in the same application.
- No microservices architecture for the pilot; use a modular monolith.
- No replacing MySQL with another database without an approved ADR and data migration analysis.
- No state-changing business rules implemented solely in Vue/client-side code.
- No unnecessary packages just because they are popular or suggested by an AI.


## 3. Version and dependency policy

Do not blindly use the newest package version. Before scaffolding or adding/upgrading dependencies:
1. Check official release notes/docs and compatibility requirements.
2. Confirm compatibility with the current PHP, Laravel, Vue, TypeScript, Inertia, and Vite versions.
3. Prefer stable releases; no alpha/beta/RC/nightly package in production without explicit approval.
4. Record exact installed versions in `composer.lock` and the JavaScript lockfile; commit both.
5. Do not upgrade dependencies opportunistically in the middle of a feature. Handle upgrades in a dedicated task with tests and a changelog/ADR as appropriate.
6. Avoid abandoned packages, duplicate packages, or packages that overlap with framework features.
7. Every added dependency must have a written reason: requirement it fulfills, alternatives considered, maintenance/security status, and why native framework capability is insufficient.
8. Do not copy/paste package installation commands from outdated tutorials. Verify current official instructions.
9. Never use a package API based on guesswork. Read its official docs and inspect installed version/source when needed.


## 4. Architecture rules: modular monolith

- Keep a single Laravel deployable application for the pilot, organized into clear business modules/domains.
- Keep controllers thin: authorization, request orchestration, response composition only. Do not place business rules, accounting calculations, stock rules, or long workflows in controllers.
- Implement core business operations in dedicated Actions/Services and domain/value objects where they improve clarity and testability.
- Use Form Requests (or an equally consistent validated-request pattern) for input validation.
- Use Policies/Gates and explicit permissions for authorization; never rely on hiding a UI button as security.
- Use Laravel Resources or consistent DTO/response mapping for structured output; avoid leaking raw model internals.
- Use Events/Listeners only when they make coupling lower and side effects explicit. Important financial/stock writes must not become an untraceable chain of listeners.
- Keep domain modules and dependency boundaries clear. Modules may share common primitives, but avoid circular dependencies and cross-module direct table manipulation.
- Business services should be callable from web/Inertia now and API endpoints later; do not couple them to HTTP or Vue.
- Do not create a generic framework inside the application. Use straightforward Laravel conventions unless a concrete need justifies abstraction.

Suggested organization (adapt to existing repository; don't mass-restructure without a task):
- `app/Domain/` or `app/Modules/` for module logic, Actions, Services, DTOs, and domain policies.
- `app/Http/Controllers/` for thin controllers.
- `app/Http/Requests/` for validation.
- `app/Policies/` for authorization.
- `resources/js/Pages/` for Inertia pages.
- `resources/js/Components/` for reusable Vue components.
- `resources/js/Layouts/` for app layouts.
- `resources/js/types/` for shared frontend types.
- `docs/adr/` for architecture decisions.
Use the structure consistently once Phase 0 confirms and documents it.


## 5. Financial, inventory, and transaction correctness

The roadmap's fixed decisions and posting rules are mandatory. Technical implementation must additionally follow these safeguards:
- Never use binary floating-point (`float`, JS `number` calculations, PHP float) as the authoritative representation of money or posted quantities. Use database DECIMAL and decimal-safe arithmetic/validated integer minor units where appropriate.
- Client totals are previews only. Recalculate and validate price, discount, tax, quantity, balances, and totals on the server at commit/posting time.
- Use database transactions for multi-row business operations that must succeed or fail together.
- Lock affected rows for concurrency-sensitive posting/stock/cash operations; use a consistent resource-lock order and bounded retry of the **whole** transaction on recognized deadlock/serialization failures. Reuse a safe idempotency key; never retry partial work.
- Use unique constraints and idempotency protection against double-submits, network retries, and duplicated events.
- Posted financial documents and stock movements must not be silently overwritten or hard-deleted. Corrections use the roadmap-defined reversal/adjustment workflow and audit trail.
- Validate tenant/business, branch, warehouse, and ownership scope in every query and action. Never trust a client-provided record ID without scope and authorization checks.
- Preserve historical unit, conversion, price, tax, and other required snapshots at transaction time; changing master data must not rewrite history.
- Every money/stock-affecting feature must have reconciliation tests (and practical concurrency/duplicate-request coverage where applicable).
- Do not call external services inside a DB transaction/row-lock window. Use an outbox or post-commit queued pattern when reliable external delivery is needed.


## 6. Frontend standards (Vue 3 + TypeScript)

- Use Vue 3 Composition API and `<script setup lang="ts">` by default.
- Define types/interfaces for domain-facing props, emitted events, form payloads, page props, and API/Action results. Avoid `any`; if unavoidable, contain it, explain it, and add a TODO only if it is not part of a delivered feature (delivered features must not contain TODOs per roadmap).
- Keep components focused: page composition, reusable UI, domain-specific widgets, and form components have distinct roles.
- Do not place financial calculations, permission decisions, stock validation, or posting rules in frontend components.
- Use typed composables for reusable UI behavior; do not turn composables into hidden business logic.
- Use local state by default; Pinia for cross-page/shared state only. Don't mirror server state unnecessarily.
- Inertia server props should be typed and limited to the data needed by the page. Do not send entire models or sensitive fields.
- Use consistent form handling and display validation errors returned from the server; frontend validation improves UX but is not authoritative.
- Keep accessibility in mind: keyboard operation, labels, focus, contrast, and clear error messages.
- Arabic/English, RTL/LTR, locale formatting, responsive layout, and screen states are requirements—not last-minute styling.
- Large tables must use server pagination, search/filter/sort with safe query handling; add virtualization only when profiling or realistic data shows it is useful.
- Avoid unnecessary watchers, deep watchers, global event buses, and duplicated state. Use computed values and explicit events.
- Use reusable design-system components, but don't build abstractions before two or more real use cases establish the pattern.


## 7. UI and package selection rules

- Use a small, consistent component system; establish it in Phase 0 after checking compatibility and maintenance.
- Before selecting a table/grid, chart, date picker, select, notification, upload, or keyboard-navigation package: verify license, maintenance, Vue 3 + TypeScript support, RTL/accessibility, bundle impact, and current compatibility.
- Do not install multiple packages solving the same problem.
- Do not bring a full UI framework and Tailwind-based custom design system together unless the ADR justifies the combination and its design constraints.
- For business-critical tables, prioritize pagination, keyboard/accessibility, predictable sorting/filtering, and data density over animation or flashy effects.
- Icons: choose one icon set/library and standardize it; don't mix icon packs per page.
- Charts: lazy-load where practical and use charts only when they support a business decision.
- Avoid large animation libraries unless a clear user experience requirement exists.
- Any package must be imported and used through its supported public API; do not modify vendor source to bypass behavior.


## 8. Database and query conventions

- Use migrations for every schema change. Never edit production schema manually as the source of truth.
- Use foreign keys, unique constraints, appropriate indexes, and database-enforced integrity where possible.
- Review query plans for expensive queries and verify indexes against actual filter/sort/search patterns.
- Avoid N+1 queries; eager-load deliberately and select only needed columns.
- Avoid loading all rows to filter, sort, total, or paginate in PHP/Vue.
- Use server-side pagination for operational lists. Set sensible limits and prevent unbounded queries.
- Use safe, parameterized query construction; never concatenate user input into raw SQL.
- Treat soft deletes carefully for accounting records; use the roadmap's lifecycle/reversal rules.
- Maintain and test Arabic/English search strategy and indexes; do not silently change DB collation/tokenization without an ADR and test evidence.
- Seed demo data with repeatable seeders/factories; never use real personal/business financial data in test fixtures.


## 9. Performance approach

Optimize from measurements, not guesswork. Do not prematurely add complex caching or infrastructure.
- Establish a baseline using representative shop data sizes (catalog, customers, suppliers, invoices, stock movements, users, and multiple concurrent operators).
- Profile slow endpoints/queries and front-end rendering; keep measured results with the phase report.
- Pagination, eager loading, selective columns, proper indexes, bounded request payloads, and avoiding repeated work come first.
- Cache only data with a clear invalidation strategy. Never cache authoritative stock availability, cash balances, or posted financial results in a way that can allow stale values to authorize a transaction.
- Queue long tasks and return progress/status where needed; keep interactive posting operations synchronous only when transactionally necessary and reasonably fast.
- Avoid premature microservices, premature Redis adoption, unnecessary websocket/live-update infrastructure, and oversized frontend bundles.
- Set realistic performance budgets after measuring on the target hosting environment; document the budget and test it.


## 10. Security and privacy baseline

- Use Laravel security features and current official guidance; do not implement cryptography, authentication, password hashing, or session security from scratch.
- Protect against authorization failures, tenant/branch/warehouse scope leaks, mass assignment, SQL injection, XSS, CSRF, unsafe file uploads, insecure redirects, and abuse of login/forgot-password endpoints.
- Validate uploads by content/size/type, store private files outside public paths, and serve them through authorized access.
- Keep secrets in environment/secret-management systems. Never commit `.env`, credentials, API keys, tokens, private customer data, or production dumps.
- Use HTTPS, secure cookie settings, least privilege for DB/app/backup credentials, rate limits, and secure headers appropriate to deployment.
- Audit security-sensitive operations: permissions, user/role changes, financial corrections, stock adjustments, exports, and access to sensitive data as required by roadmap.
- Avoid logging passwords, tokens, full payment secrets, or sensitive customer information. Sanitize/structure logs.
- Security-sensitive packages must be checked for maintenance, known advisories, and compatibility before adoption.
- Any external integration must use server-side credentials, minimum required permissions, timeouts, retry/backoff, safe idempotency, and explicit error handling.


## 11. Testing and quality gates

Use the testing tools selected and recorded in Phase 0; the default preference is the Laravel ecosystem's supported test runner and Vue/TypeScript test tooling that is compatible with the pinned versions.

- Every feature must include tests according to the roadmap: unit, feature, permission, tenant isolation, edge-case, and reconciliation/concurrency tests where applicable.
- Test financial and stock calculations with decimal edge cases, rounding, boundaries, Arabic/English input, and invalid values.
- Test duplicate requests/idempotency, simultaneous operators, rollback behavior, lock contention, and failure paths for relevant workflows.
- Frontend tests cover user interaction, validation display, loading/empty/error/permission states, and important keyboard/accessibility behavior.
- Add static analysis and formatting/lint checks; establish strict but practical settings at Phase 0 and avoid disabling rules just to pass.
- Do not change, skip, delete, or weaken a failing test to hide a defect. Diagnose and fix the underlying problem.
- Run the relevant tests and quality commands after each feature, then the required phase suite before certification. Report actual commands, counts, and failures; never claim commands ran when they did not.


## 12. Recommended tool categories (select/pin in Phase 0; avoid package sprawl)

This is a shortlist of **categories and defaults**, not permission to install every item. Verify each package's current status and compatibility before selecting.

- PHP dependency manager: Composer.
- JS dependency manager: choose npm/pnpm in Phase 0 and use one consistently; commit its lockfile. Do not switch managers mid-project.
- PHP formatter: Laravel Pint (or another documented standard if already established).
- PHP static analysis: PHPStan with Laravel-aware extensions (e.g., Larastan) if compatible; define baseline/level and ratchet upward rather than ignoring errors broadly.
- JS/TS linting: ESLint with Vue + TypeScript configuration.
- Formatting: Prettier with Vue/TypeScript/Tailwind-compatible config, if selected; don't create competing formatters.
- Backend tests: PHPUnit or Pest—choose one primary style in Phase 0; don't mix without a reason.
- Frontend tests: Vitest and Vue Test Utils if compatible/needed for component behavior.
- Browser/E2E: Playwright if it materially supports required end-to-end and regression scenarios.
- Shared state: Pinia only when needed.
- UI primitives: select a maintained, accessible Vue 3-compatible set or build a small project-owned layer; record the choice and don't mix systems.
- Icons: choose a single maintained icon source.
- Observability: Laravel logs and a suitable error-monitoring service may be added after privacy, cost, and deployment review.

The AI agent must propose a short Phase 0 dependency table (package, pinned version, purpose, official URL, license, maintenance/compatibility notes, approval status) and wait for/obtain the required approval before adding nonessential dependencies. Core scaffold dependencies may be installed as part of Phase 0 after versions and compatibility are verified.


## 13. Code style and maintainability

- Follow Laravel, Vue, TypeScript, and project conventions; keep names explicit and consistent.
- Use descriptive names and small functions with one clear responsibility.
- Avoid premature abstractions, speculative flexibility, duplicated business rules, and magic values.
- Put shared constants/enums and rules in a central typed/domain location rather than repeating strings/numbers.
- Add comments to explain *why* a non-obvious decision exists, not narrate every line.
- Never hide exceptions or use broad catch-and-ignore behavior. Translate exceptions at a clear boundary and log safely.
- Do not generate huge files/components for convenience; split logically without fragmenting simple functionality.
- Keep public interfaces stable; if changed, update call sites, tests, and docs together.
- Preserve the existing coding style once established unless there is a documented reason to change.


## 14. AI-agent rules when implementing

At the beginning of every session:
1. Read the roadmap, this baseline, `00_AI_AGENT_RULES.md`, `PROJECT_STATUS.md`, `FEATURE_LEDGER.md`, and relevant ADRs. If files are missing, report that and create them only according to the roadmap/workflow; don't invent repository state.
2. Inspect the git working tree, recent commits, installed framework/package versions, relevant code, migrations, tests, and existing conventions before editing.
3. Confirm the exact Phase/Feature ID and its acceptance tests. Do not implement multiple feature IDs simultaneously.
4. Never rewrite the roadmap or fixed decisions to fit an implementation.
5. If a requirement is unclear, inspect source docs and existing code; if still materially ambiguous, stop and ask instead of guessing.
6. Add only dependencies needed for the current feature; verify official docs and compatibility before use.
7. Implement the complete feature, including backend, UI, localization, authorization, audit, tests, and docs where required by roadmap.
8. Run relevant checks and record exact results; update the ledger/status only with truthful evidence.
9. Perform the roadmap's adversarial review and acceptance mapping before declaring Done.
10. Summarize files changed, migrations, test commands/results, acceptance IDs completed/remaining, risks, and next eligible feature.

Do not claim a file was read, a source was consulted, a command ran, a test passed, a migration was applied, or an external integration was verified unless that happened in the current environment/session.


## 15. Architecture and dependency changes (ADR required)

An ADR is required before:
- Switching frontend framework or frontend architecture (Vue/Inertia to React/SPA or other).
- Introducing microservices, a separate frontend deployment, or a major new runtime/service.
- Replacing MySQL or changing a major data/tenant strategy.
- Introducing a new core library/framework that significantly affects application architecture.
- Changing authoritative money/quantity representation, posting semantics, or transaction/concurrency model.
- Adding an external integration with sensitive permissions/data or significant cost/security implications.

An ADR should include: context, problem, options considered, selected choice, rationale, tradeoffs, security/privacy/cost implications, migration/rollback strategy, tests/evidence, and approval status. Never treat a generated ADR as approved until the project owner explicitly approves it.


## 16. Phase 0 deliverables before feature implementation

Phase 0 must produce and confirm:
- Exact framework/runtime/package versions and compatibility matrix.
- Laravel + Vue 3 + TypeScript + Inertia starter setup.
- PHP extensions, DB version, charset/collation, timezone strategy, and environment configuration.
- Frontend package manager and lockfile.
- Project folder/module conventions and import aliases.
- Auth, permission, tenancy/branch scoping, and testing approach.
- Chosen UI primitives, icon library, table strategy, form validation strategy, and date/number/currency localization strategy.
- Formatter, linter, static-analysis, backend/frontend/unit/integration/E2E test commands.
- Baseline security checklist, deployment/backup/restore approach, and CI checks.
- Performance baseline plan and representative seed data.
- Dependency register with official links, license, compatibility, and reason for each nontrivial package.
- Initial ADRs for decisions not fully specified by the roadmap/baseline.

Do not start Phase 1 features until Phase 0 deliverables are documented and the roadmap's gate is satisfied.


## 17. Official references (start here; verify live version before implementation)

- Laravel documentation: https://laravel.com/docs
- Laravel releases: https://laravel.com/docs/releases
- Laravel starter kits: https://laravel.com/docs/starter-kits
- Inertia documentation: https://inertiajs.com
- Vue documentation: https://vuejs.org/guide/
- TypeScript documentation: https://www.typescriptlang.org/docs/
- MySQL documentation: https://dev.mysql.com/doc/
- Vite documentation: https://vite.dev/guide/
- Tailwind CSS documentation: https://tailwindcss.com/docs
- Pinia documentation: https://pinia.vuejs.org/
- Pest documentation: https://pestphp.com/docs
- PHPUnit documentation: https://docs.phpunit.de/
- Vitest documentation: https://vitest.dev/guide/
- Vue Test Utils documentation: https://test-utils.vuejs.org/
- Playwright documentation: https://playwright.dev/docs/intro
- Laravel Pint: https://laravel.com/docs/pint
- PHPStan: https://phpstan.org/user-guide/getting-started

These links are reference starting points, not a guarantee that a specific version is compatible. Verify compatibility and current official instructions during Phase 0.


## 18. Quick AI implementation instruction

When asked to implement DukkanOS, treat the Roadmap as the product requirements source, this Technical Baseline as the technical constraints source, and `00_AI_AGENT_RULES.md` as the workflow source. Do not introduce React, Angular, another database, microservices, extra UI frameworks, or new packages without the required documented decision/approval. Before coding, inspect the current repo and versions; then work on exactly one Feature ID, fully implement and verify it, and report real evidence. Do not guess, skip, silently simplify, or claim unverified success.
