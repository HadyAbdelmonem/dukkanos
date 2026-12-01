# ADR-010 — Printing: browser print is the pilot default (mandatory Phase 0 ADR)

- **Status:** Approved — Phase 0 gate, 1 Dec 2026 (owner: Hady Abdelmonem)
- **Date:** 2026-12-01
- **Deciders:** Owner (approver); senior product engineer / architect (author)
- **Roadmap references:** Roadmap §2 (Phase 0 ADR 5), §6 Q13, F12.2, F3.8, Appendix C; Baseline §15
- **Related ADRs:** ADR-001 (stack), ADR-005 (hosting), ADR-013 (conditional scope)

## Context

The shop prints A4 invoices and 80 mm thermal receipts, plus barcode
labels and statements. The pilot target hardware is an 80 mm thermal
printer + A4 printer + USB barcode scanner (§6 Q13). The roadmap fixes
browser HTML/CSS printing as the pilot default, with print preview and
Arabic font/RTL validation — and explicitly promises no silent printing.
A local ESC/POS bridge (e.g. QZ Tray) is only introduced if a documented
requirement justifies the local installation, security, signing/trust, and
device support. This ADR is the mandatory Phase 0 ADR 5.

## Decision

1. **Pilot default: browser HTML/CSS print.** A4 and 80 mm layouts are
   print stylesheets + print preview in the app. No silent printing is
   promised: the user reviews the preview and confirms the browser print
   dialogue.
2. **Arabic-correct output.** An embedded, tested Arabic font and RTL
   layout are validated for both sizes: correct glyph shaping, RTL order,
   totals, tax/discount detail, split payment methods with masked
   destination account names, and correct page breaks (E12.2). Barcode
   labels print in Code128/EAN13 with Arabic text (F3.8).
3. **Templates are settings, not code.** Logo, footer text, and template
   choices (F12.2) are business settings, so the owner can change them
   without a deploy.
4. **ESC/POS bridge is conditional, not default.** QZ Tray or another
   vetted option is introduced only if a documented requirement justifies
   it — cutter control, cash-drawer kick, silent print, or device control —
   and only after a separate ADR covering local installation, security,
   signing/trust, and device support. Until then, the bridge does not
   exist in the system and is not claimed as a feature.
5. **Minimum printing is an Alpha Pilot gate item.** The subset required
   before the pilot (80 mm Arabic receipt showing split methods and masked
   receiving accounts + basic A4 invoice + print preview) is built and
   verified before pilot authorisation (Alpha Pilot Gate; E12.2).
6. **Sharing is separate from printing.** PDF generation and WhatsApp
   share links (F12.3) target the correct document and enforce
   authorisation/expiry; a share link is not a print path and a "sent"
   claim is never made without provider confirmation.

## Consequences

- **Positive:** no local software to install, sign, or trust on shop
  machines for the pilot; printing works from any supported device and
  browser; preview lets the cashier catch errors before paper is wasted.
- **Positive:** the 80 mm receipt is the same artefact the cashier already
  reviews on screen, so what is previewed is what prints.
- **Negative / cost:** no silent printing, no automatic cutter/drawer
  control, and no guarantee about a specific printer model's driver
  behaviour — the cashier confirms each print. If the shop's workflow
  needs silent printing, that is a real, separately approved project
  (the ESC/POS ADR), not a configuration tweak.
- **Constraint:** print CSS must be tested on the actual printer models
  (§6 Q13) before hardware acceptance; "looks right in the browser" is not
  acceptance.

## Alternatives considered

- **ESC/POS bridge from day one (QZ Tray)** — rejected as the default.
  It requires local installation on every POS machine, a signing/trust
  story, and device support work, with no documented pilot requirement
  for cutter/drawer/silent-print behaviour. It remains the documented
  escalation path.
- **Native printer drivers / OS-level printing only** — rejected. It is
  device-specific, untestable in CI, and gives no preview or template
  control.
- **Cloud print service** — rejected for the pilot. It adds a vendor,
  a data path for invoice contents, and a dependency for a function the
  browser already performs.
- **PDF-only (no thermal layout)** — rejected. The 80 mm receipt is a
  pilot requirement; a PDF that does not fit the thermal roll is not a
  receipt.

## Security / privacy / cost implications

- Print output contains customer names, amounts, and masked account names
  — never full wallet numbers, PINs, or sensitive details (F8.2, E8.4).
  Printed receipts are handled as business documents, not as a data
  export channel.
- A future ESC/POS bridge would run local code with device access: its ADR
  must cover code signing, trust, update, and the exact permissions the
  bridge holds. That review is the reason the bridge is gated, not a
  formality.
- Cost in the pilot is zero additional software: browser print + embedded
  font. The bridge, if ever adopted, adds licensing/operational cost that
  its ADR must state.

## Migration / rollback

- Greenfield: print stylesheets, preview, and templates are built in
  Phase 12 (F12.2), with the Alpha minimum pulled forward to the pilot
  gate.
- If the ESC/POS bridge is later adopted, browser print remains as the
  fallback path; the bridge is additive and its ADR records the rollback
  (disable the bridge, return to browser print) before it ships.

## Tests / evidence required

- E12.2: A4 and 80 mm receipt totals, Arabic glyph rendering, split
  payment methods, masked account names, tax/discount detail, barcode
  labels, correct page breaks; shared PDF/WhatsApp links target the
  correct document and enforce authorisation/expiry.
- Alpha Pilot Gate: minimum printing (80 mm receipt + A4 invoice +
  preview) verified before pilot authorisation.
- F3.8: label batches from selection and from a purchase receipt print
  the correct unit/variant barcode with Arabic text and no cross-product
  substitution.
- Hardware acceptance: print on the actual confirmed printer models
  (§6 Q13) — recorded with model names in `PROJECT_STATUS.md`.

## Conflicts / questions

- **Actual printer models.** §6 Q13 requires confirming the actual
  printer model before hardware acceptance. The pilot target (80 mm
  thermal + A4 + USB scanner) is recorded, but the models are not yet
  named. Status: **OPEN — owner decision required at Phase 0 gate**
  (confirm the exact printer/scanner models).
- **Embedded Arabic font choice.** The font must be embedded and tested;
  the specific font is selected with the Phase 12 print implementation
  and recorded then. Status: **OPEN — decided with F12.2, recorded in
  `PROJECT_STATUS.md`.**

## Approval status

Proposed — awaiting owner approval at Phase 0 gate. Not approved.
