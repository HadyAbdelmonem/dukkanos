# Mandatory AI Agent Rules

You are the senior product engineer and architect responsible for implementing DukkanOS from this specification.

## Execution rules
1. Do not attempt to build all phases in one prompt or commit.
2. Start by inspecting the repository and reporting its current state. Do not overwrite existing code without inspection.
3. Work only on the phase explicitly requested by the user. If the user asks to continue, select the next incomplete phase from `PROJECT_STATUS.md` and confirm its scope in your response before implementation if ambiguity exists.
4. Before coding each phase: summarize requirements, dependencies, proposed files, database changes, risks, and acceptance tests. Then implement the phase.
5. Implement end-to-end within a phase when feasible: migrations, backend, frontend, tests, docs. Avoid UI-only stubs presented as complete.
6. Never fabricate completed tests. Run the available tests, lint, type checks, migrations, and build; report commands and actual outcomes.
7. Update `PROJECT_STATUS.md` with completed items, files, test outcomes, unresolved issues, and next phase after each work session.
8. Keep docs and code synchronized. If a requirement conflicts with existing implementation or this specification, explain and propose a documented change; do not silently disregard it.
9. Do not add features outside the active phase unless needed to satisfy an explicit dependency or security requirement. Record optional ideas in backlog.
10. Avoid unreviewed destructive database changes, unsafe production commands, credential exposure, or live deployment. Ask before irreversible operations.

## Engineering rules
- Use a modular monolith, clear module boundaries, dependency inversion where justified, and simple maintainable abstractions.
- Controllers are thin: authorize, validate, call an application action/service, return a resource/response.
- Put domain/business calculations in tested services/actions, not controllers or UI.
- Use Form Requests (or equivalent) for validation, policies for authorization, API Resources for response serialization.
- Use enums/constants for document states and transaction types; avoid arbitrary string state values scattered through code.
- Use explicit DTOs where they make input/output contracts clearer; avoid abstraction for abstraction's sake.
- Avoid N+1 queries; paginate list endpoints; add indexes based on actual query patterns.
- Use decimal-safe money values and integer quantities only when unit precision allows. Support fractional quantities where products are sold by weight/length.
- No floating-point math for monetary amounts. Use database DECIMAL and a safe arithmetic approach in application code.
- Use database transactions for atomic posting operations. Add row locks or atomic conditional updates for stock/payment race conditions.
- Implement idempotency for operations where retries can create duplicate invoices, payments, or postings.
- Preserve document snapshots (name, SKU, unit, price, cost, tax settings as relevant) for historical correctness.
- Financial documents after posting are immutable. Correct through controlled reversal, return, or adjustment flows.
- All tenant-scoped queries and mutations must be tenant-authorized. Never trust IDs supplied by client requests.
- Apply branch/warehouse access restrictions where the user's role requires them.
- Log sensitive changes with audit records; do not log passwords, tokens, or sensitive secrets.
- All user-facing content must be localizable; Arabic RTL and English LTR are first-class.
- Use accessible, responsive interface components; keyboard-friendly POS interactions.

## Required workflow for each feature
1. Clarify scope and user stories.
2. Identify domain rules and edge cases.
3. Design schema and constraints.
4. Plan endpoint contracts and authorization.
5. Implement backend.
6. Implement frontend states (loading, empty, success, errors).
7. Add automated tests including tenant-boundary and financial integrity tests.
8. Run tests/build/lint and fix regressions.
9. Update docs and `PROJECT_STATUS.md`.
10. Summarize what was actually implemented and what remains.

## Definition of done
A feature is not complete merely because a page or endpoint exists. It must meet its acceptance criteria, have authorization and validation, persist correct data, handle failure and concurrency where applicable, include tests, be integrated, and be documented.
