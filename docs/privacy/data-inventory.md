# DukkanOS — Data inventory (personal data)

F12.10, PDPL (Egypt Law 151/2020). **This document is pending legal
review (E12.8).** It lists every personal-data category the app
stores, where it lives, why it is kept, how long, and who can see it.
Nothing here is a legal-compliance claim.

## 1. Customers and their contacts

| Data | Where | Purpose | Retention | Access |
|---|---|---|---|---|
| Customer name, phone, tax ID, notes, tags | `customers.name/phone/tax_id/notes/tags` | Identify the customer on invoices, receipts, collections | `business_settings.data_retention_years` (default 5) with the accounting records | Staff holding `parties.manage` |
| Marketing consent flag | `customers.marketing_consent` | Record whether the customer agreed to marketing messages | Same as the customer row | Staff holding `parties.manage` |
| Opening balance | `customers.opening_balance` + its `customer_opening` journal | The customer's balance at onboarding | Same as the customer row | Staff holding `parties.manage` |
| Contact persons | `customer_contacts` (name, role, phone, email) | Reach the right person at a business customer | Same as the customer row; deleted on anonymization | Staff holding `parties.manage` |
| Addresses | `customer_addresses` (label, governorate, city, address) | Deliveries | Same as the customer row; deleted on anonymization | Staff holding `parties.manage` |

## 2. Suppliers

| Data | Where | Purpose | Retention | Access |
|---|---|---|---|---|
| Supplier name, phone, tax ID | `suppliers.*` | Purchase orders, payments, returns | Retention period with the accounting records | Staff holding `parties.manage` |

## 3. Transactional records that name a person

Sales invoices, payments, returns, warranties, collection promises
and cheques name the customer or supplier they belong to. They are
**accounting records**: they are kept for the retention period and
are NOT deleted on an anonymization request — the identity on them
is replaced by the placeholder `عميل محذوف البيانات` (the customer
row stays, archived, so the records keep their link).

## 4. Staff (users)

| Data | Where | Purpose | Retention | Access |
|---|---|---|---|---|
| User name, email, phone | `users.*` | Accounts, 2FA, audit trail | While the account exists | The user themself; the owner |
| Failed-login and 2FA events | `audit_logs` (`auth.*`) | Fraud detection | Retention period | Owner / manager / accountant |
| Session data | `sessions` table | Keeping staff signed in | Session lifetime | Nobody reads it directly |

## 5. Access logs

- Every full view of a customer record writes `parties.customer_accessed`
  (actor + customer id, no personal data).
- Every data export writes `parties.customer_data_exported`.
- Every anonymization writes `parties.customer_anonymized` (customer
  id + actor only — the old name/phone never enter the audit trail).
- Writes, approvals, reversals and cancellations are audited by
  action (see `docs/` for the audit catalogue).

## 6. What the app does NOT store

- No card numbers (the cash-account form rejects 13–19 digit runs
  at creation; only a masked suffix is kept).
- No passwords in plain text (bcrypt hashes only).
- No tracking cookies; no third-party analytics.
- No customer data leaves the tenant: every query is scoped by
  `business_id`, and a foreign business id returns 404.

## 7. Data-subject requests

- **Access / export:** the owner, manager or accountant exports
  the customer's data as one JSON document from the customer page
  (`parties.export_customer_data`).
- **Anonymization:** the owner anonymizes the customer from the
  customer page (`parties.anonymize_customer`, owner only). Refused
  while the customer has an open balance, and never for the walk-in
  customer.
- **Marketing consent:** recorded at creation/edit; no marketing
  sender exists in the app yet, and any future sender MUST gate on
  this flag.
