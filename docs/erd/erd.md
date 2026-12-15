# DukkanOS — Entity Relationship Diagram (Phase 0)

| Field | Value |
|---|---|
| Document | `docs/erd/erd.md` |
| Phase | Phase 0 — Discovery & decisions |
| Date | 2026-12-01 |
| Status | Draft — for owner approval at the Phase 0 gate |
| Sources | `DukkanOS_ROADMAP_v3.4.2.md` §2, §5, Phases 2–16; `DukkanOS_TECHNICAL_BASELINE_v1.0.md` §§4, 5, 8 |
| How to render | Paste the `erDiagram` block below into any Mermaid renderer (Mermaid Live Editor, GitHub, GitLab, or a Markdown preview with Mermaid support). The diagram is a Phase 0 planning model: table and column names are the intended names, to be confirmed by the migration for each feature. It is not a migration. |

## Conventions used in this ERD

- **Primary keys** are `bigint unsigned` internally (Roadmap §2, D-05).
  The diagram writes `bigint` for brevity.
- **Tenant key:** every tenant-owned table carries `business_id`
  (Roadmap §1: tenant-ready schema, global scope and policies from
  day one). Tables without `business_id` are either global reference
  data (`units` are per-business in practice — see note below) or
  system tables.
- **Money** is `DECIMAL(18,4)` stored, 2-decimal display, never float
  (Roadmap §2, D-06). **Quantities** are `DECIMAL(18,3)` in base unit
  (D-07). **Exchange rates** are `DECIMAL(18,8)` (D-08). The diagram
  records the precision as a quoted comment on each money/quantity
  attribute.
- **Historical snapshots:** document lines and stock movements store
  `unit_id`, `unit_quantity`, `conversion_factor_snapshot`, and
  `base_quantity` as immutable posting-time values (D-25). These
  columns appear on every line/movement entity.
- **Lifecycle:** documents are Draft → Posted → Cancelled-by-reversal;
  posted documents are immutable (D-21). `status` columns use enums
  in application code, never free-form strings.
- **Append-only ledgers:** `stock_movements`, `cash_account_movements`,
  `journal_entries`, and `audit_logs` are append-only. Corrections
  are new reversal/adjustment rows, never edits.
- **Units:** `units` carries `business_id` because conversion factors
  and unit definitions are per business; the roadmap's global unit
  list, if any, is a seed of per-business rows, not a shared table
  that one tenant can edit for another.
- **Phase labels:** each entity group is preceded by a Mermaid
  comment (`%% Phase N — label`). The entity-to-phase table in §2 is
  the authoritative mapping; the comments are a reading aid.
- **Conditional entities** (Phase 13–16) are marked
  `(conditional)` in the table and in a comment. They are part of
  the model so later phases need no redesign, but they are not
  built until the owner confirms them.

```mermaid
erDiagram
    %% Phase 1 — App shell and shared primitives
    BUSINESSES {
        bigint id PK
        string name
        string activity_preset
        string base_currency "EGP default"
        string timezone "Africa/Cairo default"
        string status
        datetime created_at
        datetime updated_at
    }
    DOCUMENT_SEQUENCES {
        bigint id PK
        bigint business_id FK
        bigint branch_id FK
        string document_type
        string prefix
        bigint last_number
        datetime created_at
        datetime updated_at
    }
    IDEMPOTENCY_KEYS {
        bigint id PK
        bigint business_id FK
        string operation_type
        string idempotency_key
        string request_hash
        string operation_scope
        string stored_result_ref
        datetime created_at
        datetime expires_at
    }

    %% Phase 2 — Identity, business, branches, permissions, files
    BRANCHES {
        bigint id PK
        bigint business_id FK
        string name_ar
        string name_en
        string status
        datetime created_at
        datetime updated_at
    }
    BUSINESS_SETTINGS {
        bigint id PK
        bigint business_id FK
        string currency
        string timezone
        string fiscal_year_start
        boolean negative_stock_allowed "default false"
        string return_policy
        string shortage_policy "business loss default"
        string rounding_mode "half-up per line"
        bigint approval_threshold_amount "DECIMAL(18,4)"
        datetime created_at
        datetime updated_at
    }
    BRANCH_SETTINGS {
        bigint id PK
        bigint branch_id FK
        string setting_key
        string setting_value
        datetime created_at
        datetime updated_at
    }
    USERS {
        bigint id PK
        string name
        string email
        string password_hash
        string phone
        string locale "ar default"
        boolean totp_enabled
        datetime created_at
        datetime updated_at
    }
    BUSINESS_MEMBERS {
        bigint id PK
        bigint business_id FK
        bigint user_id FK
        string status
        datetime invited_at
        datetime joined_at
        datetime created_at
        datetime updated_at
    }
    ROLES {
        bigint id PK
        bigint business_id FK
        string name
        string template "owner manager cashier accountant warehouse custom"
        datetime created_at
        datetime updated_at
    }
    PERMISSIONS {
        bigint id PK
        string name
        string scope "tenant branch warehouse cash_account"
        string description
        datetime created_at
    }
    ROLE_PERMISSIONS {
        bigint id PK
        bigint role_id FK
        bigint permission_id FK
        datetime created_at
    }
    MEMBER_ROLES {
        bigint id PK
        bigint business_member_id FK
        bigint role_id FK
        bigint branch_id FK
        bigint warehouse_id FK
        bigint cash_account_id FK
        datetime created_at
        datetime updated_at
    }
    AUDIT_LOGS {
        bigint id PK
        bigint business_id FK
        bigint user_id FK
        string entity_type
        bigint entity_id
        string action
        text before_values
        text after_values
        datetime created_at
    }
    ATTACHMENTS {
        bigint id PK
        bigint business_id FK
        string attachable_type
        bigint attachable_id
        string file_path "private storage"
        string file_type
        bigint file_size
        bigint uploaded_by FK
        datetime deleted_at "soft delete only"
        datetime created_at
        datetime updated_at
    }

    %% Phase 3 — Catalog, units, pricing, VAT basics, Arabic search
    CATEGORIES {
        bigint id PK
        bigint business_id FK
        bigint parent_id FK
        string name_ar
        string name_en
        string status
        datetime created_at
        datetime updated_at
    }
    BRANDS {
        bigint id PK
        bigint business_id FK
        string name
        string logo_path
        boolean is_active
        datetime created_at
        datetime updated_at
    }
    PRODUCTS {
        bigint id PK
        bigint business_id FK
        bigint category_id FK
        bigint brand_id FK
        string name_ar
        string name_en
        string search_text "normalised, index only"
        string sku
        string product_type "stock service variant"
        string status "active archived"
        decimal minimum_stock "DECIMAL(18,3)"
        decimal reorder_quantity "DECIMAL(18,3)"
        bigint default_supplier_id FK
        datetime created_at
        datetime updated_at
    }
    PRODUCT_VARIANTS {
        bigint id PK
        bigint product_id FK
        string name
        string sku
        string barcode
        boolean is_active
        datetime created_at
        datetime updated_at
    }
    PRODUCT_ATTRIBUTES {
        bigint id PK
        bigint product_id FK
        string attribute_name
        string attribute_type "text number boolean select date"
        string attribute_value
        datetime created_at
        datetime updated_at
    }
    PRODUCT_ALIASES {
        bigint id PK
        bigint product_id FK
        string alias "normalised for search"
        datetime created_at
    }
    UNITS {
        bigint id PK
        bigint business_id FK
        string name_ar
        string name_en
        string symbol
        int precision
        datetime created_at
        datetime updated_at
    }
    PRODUCT_UNITS {
        bigint id PK
        bigint product_id FK
        bigint unit_id FK
        string unit_role "base selling purchasing"
        decimal conversion_factor "DECIMAL(18,8)"
        datetime created_at
        datetime updated_at
    }
    PRICE_LISTS {
        bigint id PK
        bigint business_id FK
        string name
        string status
        datetime created_at
        datetime updated_at
    }
    PRODUCT_PRICES {
        bigint id PK
        bigint business_id FK
        bigint product_id FK
        bigint variant_id FK
        bigint unit_id FK
        bigint price_list_id FK
        decimal price "DECIMAL(18,4)"
        decimal minimum_price "DECIMAL(18,4)"
        decimal target_margin_percent "DECIMAL(18,4)"
        datetime created_at
        datetime updated_at
    }
    PRICE_HISTORY {
        bigint id PK
        bigint business_id FK
        bigint product_id FK
        bigint changed_by FK
        string change_type "price cost price_floor"
        decimal old_value "DECIMAL(18,4)"
        decimal new_value "DECIMAL(18,4)"
        string reason
        datetime created_at
    }
    SUPPLIER_PRODUCT_CODES {
        bigint id PK
        bigint business_id FK
        bigint product_id FK
        bigint supplier_id FK
        string supplier_code
        string supplier_name
        datetime created_at
        datetime updated_at
    }
    PRODUCT_RELATIONS {
        bigint id PK
        bigint business_id FK
        bigint product_id FK
        bigint related_product_id FK
        string relation_type "substitute complement accessory compatible upgrade"
        int rank_order
        string notes
        datetime created_at
        datetime updated_at
    }
    TAX_RATES {
        bigint id PK
        bigint business_id FK
        string name
        decimal rate "DECIMAL(18,4)"
        date effective_from
        date effective_to
        string tax_class "standard exempt zero_rated"
        datetime created_at
        datetime updated_at
    }
    CABLE_ROLLS {
        bigint id PK
        bigint business_id FK
        bigint product_id FK
        bigint warehouse_id FK
        bigint purchase_receipt_id FK
        string roll_code "barcode"
        decimal original_length "DECIMAL(18,3) metres"
        decimal remaining_length "DECIMAL(18,3) metres"
        decimal cost_per_metre "DECIMAL(18,4)"
        string status "available opened depleted damaged quarantined"
        datetime created_at
        datetime updated_at
    }
    CABLE_ROLL_HISTORY {
        bigint id PK
        bigint cable_roll_id FK
        string event_type "receipt cut transfer damage return scrap"
        decimal length_change "DECIMAL(18,3)"
        decimal remaining_after "DECIMAL(18,3)"
        bigint source_document_id
        string source_document_type
        bigint created_by FK
        datetime created_at
    }
    PROMOTION_RULES {
        bigint id PK
        bigint business_id FK
        string name
        datetime valid_from
        datetime valid_to
        string scope_type
        decimal discount_value "DECIMAL(18,4)"
        string discount_type "fixed percent override buy_x_get_y bundle tiered"
        int priority
        string stacking_policy "exclusive stack"
        boolean is_active
        datetime created_at
        datetime updated_at
    }

    %% Phase 4 — Accounting core
    CHART_OF_ACCOUNTS {
        bigint id PK
        bigint business_id FK
        bigint parent_id FK
        string code
        string name_ar
        string name_en
        string account_type
        string normal_balance "debit credit"
        boolean is_system
        boolean is_active
        datetime created_at
        datetime updated_at
    }
    ACCOUNT_MAPPINGS {
        bigint id PK
        bigint business_id FK
        string system_role
        bigint gl_account_id FK
        datetime created_at
        datetime updated_at
    }
    ACCOUNTING_PERIODS {
        bigint id PK
        bigint business_id FK
        string fiscal_year
        date period_start
        date period_end
        string status "open closed"
        datetime created_at
        datetime updated_at
    }
    JOURNAL_ENTRIES {
        bigint id PK
        bigint business_id FK
        bigint branch_id FK
        bigint period_id FK
        string source_type
        bigint source_id
        string document_number
        string currency
        decimal exchange_rate "DECIMAL(18,8)"
        string status "posted reversed"
        bigint reversed_by_id FK
        bigint created_by FK
        datetime created_at
        datetime updated_at
    }
    JOURNAL_ENTRY_LINES {
        bigint id PK
        bigint journal_entry_id FK
        bigint gl_account_id FK
        bigint party_id
        string party_type
        decimal debit "DECIMAL(18,4)"
        decimal credit "DECIMAL(18,4)"
        string currency
        decimal base_debit "DECIMAL(18,4)"
        decimal base_credit "DECIMAL(18,4)"
        datetime created_at
    }

    %% Phase 5 — Parties, cash accounts, payments and ledger engine
    CUSTOMER_GROUPS {
        bigint id PK
        bigint business_id FK
        string name
        bigint default_price_list_id FK
        datetime created_at
        datetime updated_at
    }
    CUSTOMERS {
        bigint id PK
        bigint business_id FK
        bigint group_id FK
        string name
        string phone "normalised 01x plus20"
        string tax_id
        decimal credit_limit "DECIMAL(18,4)"
        int payment_terms_days
        bigint default_price_list_id FK
        string status "active blocked"
        boolean is_walk_in
        decimal opening_balance "DECIMAL(18,4)"
        datetime created_at
        datetime updated_at
    }
    CUSTOMER_ADDRESSES {
        bigint id PK
        bigint customer_id FK
        string label
        string address_text
        boolean is_default
        datetime created_at
        datetime updated_at
    }
    SUPPLIERS {
        bigint id PK
        bigint business_id FK
        string name
        string phone
        string tax_id
        int payment_terms_days
        decimal opening_balance "DECIMAL(18,4)"
        string status
        datetime created_at
        datetime updated_at
    }
    CASH_ACCOUNTS {
        bigint id PK
        bigint business_id FK
        bigint branch_id FK
        string name_ar
        string name_en
        string account_type "cashbox bank instapay vodafone_cash wallet card_clearing custody"
        string currency
        string masked_identifier
        string status "active frozen archived"
        boolean allow_negative
        decimal opening_balance "DECIMAL(18,4)"
        date opening_date
        datetime created_at
        datetime updated_at
    }
    PAYMENT_METHODS {
        bigint id PK
        bigint business_id FK
        string name_ar
        string name_en
        string method_type "cash instapay vodafone_cash wallet bank card cheque credit custom"
        boolean is_active
        boolean split_eligible
        boolean reference_required
        bigint default_cash_account_id FK
        datetime created_at
        datetime updated_at
    }
    PAYMENTS {
        bigint id PK
        bigint business_id FK
        bigint branch_id FK
        string document_number
        string payment_type "receipt payment"
        bigint party_id
        string party_type "customer supplier"
        decimal total_amount "DECIMAL(18,4)"
        string currency
        decimal exchange_rate "DECIMAL(18,8)"
        string status "draft posted reversed"
        string idempotency_key
        bigint created_by FK
        bigint approved_by FK
        datetime created_at
        datetime updated_at
    }
    PAYMENT_SPLITS {
        bigint id PK
        bigint payment_id FK
        bigint payment_method_id FK
        bigint cash_account_id FK
        decimal amount "DECIMAL(18,4)"
        string external_reference
        datetime created_at
    }
    PAYMENT_ALLOCATIONS {
        bigint id PK
        bigint payment_id FK
        string allocatable_type "sales_invoice purchase_invoice"
        bigint allocatable_id FK
        decimal allocated_amount "DECIMAL(18,4)"
        string status "active reversed"
        bigint reversed_by_id FK
        datetime created_at
        datetime updated_at
    }
    CASH_ACCOUNT_MOVEMENTS {
        bigint id PK
        bigint business_id FK
        bigint branch_id FK
        bigint cash_account_id FK
        string movement_number
        string direction "in out"
        decimal signed_amount "DECIMAL(18,4)"
        string currency
        string movement_type
        string source_type
        bigint source_id
        string source_number
        bigint counterparty_id
        string counterparty_type
        bigint payment_method_id FK
        string external_reference
        datetime transaction_at
        datetime recorded_at
        string posting_status "draft pending posted voided reversed"
        bigint reversal_id FK
        bigint created_by FK
        bigint approved_by FK
        datetime created_at
        datetime updated_at
    }
    CASH_TRANSFERS {
        bigint id PK
        bigint business_id FK
        bigint source_account_id FK
        bigint destination_account_id FK
        decimal amount "DECIMAL(18,4)"
        string status "draft submitted dispatched received completed cancelled"
        bigint created_by FK
        bigint approved_by FK
        datetime created_at
        datetime updated_at
    }

    %% Phase 6 — Warehouses, inventory, reservations
    WAREHOUSES {
        bigint id PK
        bigint business_id FK
        bigint branch_id FK
        string name
        string warehouse_type "sellable quarantine damaged in_transit consignment"
        string status
        datetime created_at
        datetime updated_at
    }
    STOCK_MOVEMENTS {
        bigint id PK
        bigint business_id FK
        bigint warehouse_id FK
        bigint product_id FK
        bigint variant_id FK
        bigint cable_roll_id FK
        string movement_type
        string source_type
        bigint source_id
        string source_number
        bigint unit_id FK
        decimal unit_quantity "DECIMAL(18,3)"
        decimal conversion_factor_snapshot "DECIMAL(18,8)"
        decimal base_quantity "DECIMAL(18,3)"
        decimal unit_cost "DECIMAL(18,4)"
        bigint reversal_id FK
        bigint created_by FK
        datetime created_at
    }
    STOCK_BALANCES {
        bigint id PK
        bigint business_id FK
        bigint warehouse_id FK
        bigint product_id FK
        bigint variant_id FK
        decimal on_hand "DECIMAL(18,3)"
        decimal reserved "DECIMAL(18,3)"
        decimal average_cost "DECIMAL(18,4)"
        datetime updated_at
    }
    STOCK_RESERVATIONS {
        bigint id PK
        bigint business_id FK
        bigint warehouse_id FK
        bigint product_id FK
        bigint variant_id FK
        bigint sales_order_id FK
        decimal quantity "DECIMAL(18,3)"
        string status "active released expired"
        datetime expires_at
        datetime created_at
        datetime updated_at
    }
    STOCK_COUNTS {
        bigint id PK
        bigint business_id FK
        bigint warehouse_id FK
        string status "draft counting review approved applied"
        bigint created_by FK
        bigint approved_by FK
        datetime created_at
        datetime updated_at
    }
    STOCK_COUNT_LINES {
        bigint id PK
        bigint stock_count_id FK
        bigint product_id FK
        bigint variant_id FK
        decimal snapshot_quantity "DECIMAL(18,3)"
        decimal counted_quantity "DECIMAL(18,3)"
        decimal variance_quantity "DECIMAL(18,3)"
        string variance_reason
        datetime created_at
        datetime updated_at
    }
    STOCK_ADJUSTMENTS {
        bigint id PK
        bigint business_id FK
        bigint warehouse_id FK
        string reason_code
        string status "draft submitted approved posted"
        bigint created_by FK
        bigint approved_by FK
        datetime created_at
        datetime updated_at
    }

    %% Phase 7 — Purchasing, RMA, supplier pricing
    PURCHASE_ORDERS {
        bigint id PK
        bigint business_id FK
        bigint branch_id FK
        bigint supplier_id FK
        string document_number
        string status "draft approved partially_received received closed cancelled"
        datetime created_at
        datetime updated_at
    }
    PURCHASE_ORDER_LINES {
        bigint id PK
        bigint purchase_order_id FK
        bigint product_id FK
        bigint variant_id FK
        bigint unit_id FK
        decimal unit_quantity "DECIMAL(18,3)"
        decimal conversion_factor_snapshot "DECIMAL(18,8)"
        decimal base_quantity "DECIMAL(18,3)"
        decimal unit_cost "DECIMAL(18,4)"
        datetime created_at
        datetime updated_at
    }
    PURCHASE_INVOICES {
        bigint id PK
        bigint business_id FK
        bigint branch_id FK
        bigint supplier_id FK
        bigint purchase_order_id FK
        string document_number
        string status "draft posted cancelled_by_reversal"
        decimal freight_amount "DECIMAL(18,4)"
        string freight_allocation "by_value by_quantity"
        decimal total_amount "DECIMAL(18,4)"
        string currency
        decimal exchange_rate "DECIMAL(18,8)"
        string idempotency_key
        bigint created_by FK
        datetime created_at
        datetime updated_at
    }
    PURCHASE_INVOICE_LINES {
        bigint id PK
        bigint purchase_invoice_id FK
        bigint product_id FK
        bigint variant_id FK
        bigint unit_id FK
        decimal unit_quantity "DECIMAL(18,3)"
        decimal conversion_factor_snapshot "DECIMAL(18,8)"
        decimal base_quantity "DECIMAL(18,3)"
        decimal unit_cost "DECIMAL(18,4)"
        decimal discount_amount "DECIMAL(18,4)"
        decimal tax_amount "DECIMAL(18,4)"
        decimal line_total "DECIMAL(18,4)"
        decimal cost_snapshot "DECIMAL(18,4)"
        datetime created_at
        datetime updated_at
    }
    PURCHASE_RECEIPTS {
        bigint id PK
        bigint business_id FK
        bigint purchase_invoice_id FK
        bigint warehouse_id FK
        string document_number
        string status "draft posted"
        datetime received_at
        datetime created_at
        datetime updated_at
    }
    SUPPLIER_RMA {
        bigint id PK
        bigint business_id FK
        bigint supplier_id FK
        bigint purchase_invoice_line_id FK
        bigint customer_return_id FK
        string document_number
        string status "draft logged sent replaced credited repaired rejected closed"
        string defect_reason
        string defect_description
        date warranty_expiry
        datetime created_at
        datetime updated_at
    }

    %% Phase 8 — Sales, POS, orders, deposits, returns
    SALES_INVOICES {
        bigint id PK
        bigint business_id FK
        bigint branch_id FK
        bigint customer_id FK
        bigint salesperson_id FK
        string document_number
        string status "draft posted cancelled_by_reversal"
        string currency
        decimal exchange_rate "DECIMAL(18,8)"
        decimal total_amount "DECIMAL(18,4)"
        decimal paid_amount "DECIMAL(18,4)"
        decimal outstanding_amount "DECIMAL(18,4)"
        string idempotency_key
        bigint created_by FK
        datetime created_at
        datetime updated_at
    }
    SALES_INVOICE_LINES {
        bigint id PK
        bigint sales_invoice_id FK
        bigint product_id FK
        bigint variant_id FK
        bigint cable_roll_id FK
        bigint unit_id FK
        decimal unit_quantity "DECIMAL(18,3)"
        decimal conversion_factor_snapshot "DECIMAL(18,8)"
        decimal base_quantity "DECIMAL(18,3)"
        decimal unit_price "DECIMAL(18,4)"
        decimal discount_amount "DECIMAL(18,4)"
        decimal tax_amount "DECIMAL(18,4)"
        decimal line_total "DECIMAL(18,4)"
        decimal cost_snapshot "DECIMAL(18,4)"
        string unit_display_name_snapshot
        datetime created_at
        datetime updated_at
    }
    QUOTATIONS {
        bigint id PK
        bigint business_id FK
        bigint customer_id FK
        string document_number
        string status "draft sent accepted expired rejected"
        date valid_until
        decimal total_amount "DECIMAL(18,4)"
        datetime created_at
        datetime updated_at
    }
    SALES_ORDERS {
        bigint id PK
        bigint business_id FK
        bigint customer_id FK
        bigint quotation_id FK
        string document_number
        string status "draft confirmed partially_fulfilled fulfilled cancelled"
        decimal total_amount "DECIMAL(18,4)"
        datetime created_at
        datetime updated_at
    }
    SALES_ORDER_LINES {
        bigint id PK
        bigint sales_order_id FK
        bigint product_id FK
        bigint variant_id FK
        bigint unit_id FK
        decimal unit_quantity "DECIMAL(18,3)"
        decimal conversion_factor_snapshot "DECIMAL(18,8)"
        decimal base_quantity "DECIMAL(18,3)"
        decimal unit_price "DECIMAL(18,4)"
        decimal fulfilled_quantity "DECIMAL(18,3)"
        datetime created_at
        datetime updated_at
    }
    CUSTOMER_DEPOSITS {
        bigint id PK
        bigint business_id FK
        bigint customer_id FK
        bigint sales_order_id FK
        bigint cash_account_id FK
        decimal amount "DECIMAL(18,4)"
        string status "held applied refunded forfeited"
        datetime created_at
        datetime updated_at
    }
    SALES_RETURNS {
        bigint id PK
        bigint business_id FK
        bigint sales_invoice_id FK
        bigint customer_id FK
        string document_number
        string status "draft posted cancelled_by_reversal"
        string return_type "linked no_invoice"
        string disposition "restock damaged quarantine"
        string reason
        decimal total_amount "DECIMAL(18,4)"
        bigint created_by FK
        datetime created_at
        datetime updated_at
    }
    SALES_RETURN_LINES {
        bigint id PK
        bigint sales_return_id FK
        bigint sales_invoice_line_id FK
        bigint product_id FK
        bigint variant_id FK
        bigint unit_id FK
        decimal unit_quantity "DECIMAL(18,3)"
        decimal conversion_factor_snapshot "DECIMAL(18,8)"
        decimal base_quantity "DECIMAL(18,3)"
        decimal cost_snapshot "DECIMAL(18,4)"
        datetime created_at
        datetime updated_at
    }
    WARRANTIES {
        bigint id PK
        bigint business_id FK
        bigint customer_id FK
        bigint sales_invoice_id FK
        bigint product_id FK
        string serial_number
        date coverage_start
        date coverage_end
        string terms
        string claim_status "none open in_review approved rejected closed"
        datetime created_at
        datetime updated_at
    }

    %% Phase 9 — Cash, expenses, cheques, collections, day close, custody
    CASH_SESSIONS {
        bigint id PK
        bigint business_id FK
        bigint branch_id FK
        bigint cash_account_id FK
        bigint opened_by FK
        bigint closed_by FK
        decimal opening_float "DECIMAL(18,4)"
        decimal expected_close "DECIMAL(18,4)"
        decimal counted_close "DECIMAL(18,4)"
        decimal variance_amount "DECIMAL(18,4)"
        string status "open closed locked"
        boolean blind_count
        datetime opened_at
        datetime closed_at
        datetime created_at
        datetime updated_at
    }
    CASH_HANDOVERS {
        bigint id PK
        bigint cash_session_id FK
        bigint outgoing_user_id FK
        bigint incoming_user_id FK
        decimal outgoing_count "DECIMAL(18,4)"
        decimal incoming_count "DECIMAL(18,4)"
        datetime outgoing_at
        datetime incoming_at
        datetime created_at
    }
    EXPENSES {
        bigint id PK
        bigint business_id FK
        bigint branch_id FK
        bigint category_id FK
        bigint supplier_id FK
        string document_number
        decimal amount "DECIMAL(18,4)"
        decimal tax_amount "DECIMAL(18,4)"
        string status "draft incurred partially_paid paid"
        boolean is_recurring
        datetime created_at
        datetime updated_at
    }
    EXPENSE_CATEGORIES {
        bigint id PK
        bigint business_id FK
        string name
        bigint gl_account_id FK
        datetime created_at
        datetime updated_at
    }
    CHEQUES {
        bigint id PK
        bigint business_id FK
        string direction "received issued"
        bigint party_id
        string party_type "customer supplier"
        string cheque_number
        string bank_name
        date due_date
        decimal amount "DECIMAL(18,4)"
        string status "in_hand deposited collected bounced returned endorsed cancelled"
        datetime created_at
        datetime updated_at
    }
    COLLECTION_PROMISES {
        bigint id PK
        bigint business_id FK
        bigint customer_id FK
        date promise_date
        decimal amount "DECIMAL(18,4)"
        string status "open kept broken"
        string notes
        bigint created_by FK
        datetime created_at
        datetime updated_at
    }
    COLLECTION_NOTES {
        bigint id PK
        bigint business_id FK
        bigint customer_id FK
        string channel "call whatsapp sms email visit"
        string note_text
        bigint created_by FK
        datetime created_at
    }
    EMPLOYEE_CUSTODY {
        bigint id PK
        bigint business_id FK
        bigint employee_user_id FK
        string ledger_type "custody advance shortage"
        decimal amount "DECIMAL(18,4)"
        string status "open settling settled returned carried"
        bigint created_by FK
        bigint approved_by FK
        datetime created_at
        datetime updated_at
    }
    DAY_CLOSES {
        bigint id PK
        bigint business_id FK
        bigint branch_id FK
        date business_date
        string status "draft closed locked"
        bigint closed_by FK
        datetime created_at
        datetime updated_at
    }
    DAY_CLOSE_LINES {
        bigint id PK
        bigint day_close_id FK
        bigint cash_account_id FK
        decimal opening_balance "DECIMAL(18,4)"
        decimal expected_close "DECIMAL(18,4)"
        decimal actual_close "DECIMAL(18,4)"
        decimal variance_amount "DECIMAL(18,4)"
        datetime created_at
        datetime updated_at
    }

    %% Phase 10 — Reports, dashboard, alerts, anti-fraud, owner digest
    REPORTS {
        bigint id PK
        bigint business_id FK
        string report_key
        string basis "accrual cash"
        string parameters_json
        bigint generated_by FK
        datetime created_at
    }
    ALERTS {
        bigint id PK
        bigint business_id FK
        string alert_type
        string entity_type
        bigint entity_id
        string severity
        string status "unread read"
        datetime triggered_at
        datetime created_at
        datetime updated_at
    }
    ALERT_SUBSCRIPTIONS {
        bigint id PK
        bigint user_id FK
        string alert_type
        boolean enabled
        datetime created_at
        datetime updated_at
    }
    OWNER_DIGESTS {
        bigint id PK
        bigint business_id FK
        string frequency "daily weekly"
        string channel "email whatsapp_text"
        datetime last_sent_at
        datetime created_at
        datetime updated_at
    }

    %% Phase 11 — Financial statements and period close
    FIXED_ASSETS {
        bigint id PK
        bigint business_id FK
        string name
        decimal acquisition_cost "DECIMAL(18,4)"
        int useful_life_months
        string depreciation_method "straight_line"
        string status
        datetime created_at
        datetime updated_at
    }

    %% Phase 12 — UX hardening, printing, security, PDPL, hourly backups
    BACKUPS {
        bigint id PK
        bigint business_id FK
        datetime intended_at
        datetime actual_at
        string status "success failed missed"
        bigint size_bytes
        string checksum
        string storage_location
        int gap_minutes
        datetime created_at
    }
    BACKUP_RESTORE_LOGS {
        bigint id PK
        bigint backup_id FK
        bigint business_id FK
        string restore_type "staging production"
        string status
        bigint performed_by FK
        datetime created_at
        datetime updated_at
    }
    DATA_SUBJECT_REQUESTS {
        bigint id PK
        bigint business_id FK
        bigint customer_id FK
        string request_type "export anonymisation"
        string status
        datetime created_at
        datetime updated_at
    }

    %% Phase 13 — Withholding, stamp taxes and e-invoice (conditional)
    WITHHOLDING_RULES {
        bigint id PK
        bigint business_id FK
        string applies_to "supplier_payment customer_receipt"
        decimal rate "DECIMAL(18,4)"
        date effective_from
        date effective_to
        datetime created_at
        datetime updated_at
    }
    E_INVOICE_SUBMISSIONS {
        bigint id PK
        bigint business_id FK
        string source_type
        bigint source_id
        string external_id
        string status "draft submitted approved signed rejected"
        datetime created_at
        datetime updated_at
    }

    %% Phase 14 — Foreign currency and landed cost (conditional)
    CURRENCIES {
        bigint id PK
        string code "EGP USD"
        string name
        datetime created_at
    }
    EXCHANGE_RATES {
        bigint id PK
        string currency_code
        decimal rate "DECIMAL(18,8)"
        date effective_date
        datetime created_at
    }
    LANDED_COST_DOCUMENTS {
        bigint id PK
        bigint business_id FK
        string document_number
        string allocation_method "by_value by_quantity by_weight by_volume"
        decimal total_cost "DECIMAL(18,4)"
        string status "draft posted"
        datetime created_at
        datetime updated_at
    }

    %% Phase 15 — Installments, projects/BOQ, consignment (conditional)
    INSTALLMENT_PLANS {
        bigint id PK
        bigint business_id FK
        bigint customer_id FK
        bigint sales_invoice_id FK
        decimal down_payment "DECIMAL(18,4)"
        int installment_count
        string interval_type
        decimal total_amount "DECIMAL(18,4)"
        string status "active completed restructured defaulted"
        datetime created_at
        datetime updated_at
    }
    INSTALLMENT_SCHEDULE {
        bigint id PK
        bigint installment_plan_id FK
        date due_date
        decimal amount "DECIMAL(18,4)"
        decimal paid_amount "DECIMAL(18,4)"
        string status "due paid overdue"
        datetime created_at
        datetime updated_at
    }
    PROJECTS {
        bigint id PK
        bigint business_id FK
        bigint customer_id FK
        string name
        string site_address
        string status "active completed closed"
        datetime created_at
        datetime updated_at
    }
    BOQ_ITEMS {
        bigint id PK
        bigint project_id FK
        bigint product_id FK
        decimal ordered_quantity "DECIMAL(18,3)"
        decimal delivered_quantity "DECIMAL(18,3)"
        decimal remaining_quantity "DECIMAL(18,3)"
        datetime created_at
        datetime updated_at
    }
    CONSIGNMENT_RECEIPTS {
        bigint id PK
        bigint business_id FK
        bigint supplier_id FK
        bigint warehouse_id FK
        decimal agreed_cost "DECIMAL(18,4)"
        string status "open settled returned"
        datetime created_at
        datetime updated_at
    }

    %% Phase 16 — Advanced modules and SaaS (conditional)
    LOYALTY_ACCOUNTS {
        bigint id PK
        bigint business_id FK
        bigint customer_id FK
        bigint points_balance
        datetime created_at
        datetime updated_at
    }
    SUBSCRIPTIONS {
        bigint id PK
        bigint business_id FK
        string plan_name
        string status "active suspended closed"
        date current_period_end
        datetime created_at
        datetime updated_at
    }

    %% Relationships — Phase 1 and 2
    BUSINESSES ||--o{ BRANCHES : has
    BUSINESSES ||--o{ BUSINESS_SETTINGS : configures
    BUSINESSES ||--o{ DOCUMENT_SEQUENCES : numbers
    BUSINESSES ||--o{ IDEMPOTENCY_KEYS : deduplicates
    BUSINESSES ||--o{ BUSINESS_MEMBERS : employs
    BRANCHES ||--o{ BRANCH_SETTINGS : configures
    USERS ||--o{ BUSINESS_MEMBERS : joins
    BUSINESS_MEMBERS ||--o{ MEMBER_ROLES : holds
    ROLES ||--o{ MEMBER_ROLES : assigned_to
    ROLES ||--o{ ROLE_PERMISSIONS : grants
    PERMISSIONS ||--o{ ROLE_PERMISSIONS : granted_by
    BUSINESSES ||--o{ ROLES : defines
    BUSINESSES ||--o{ AUDIT_LOGS : records
    USERS ||--o{ AUDIT_LOGS : performs
    BUSINESSES ||--o{ ATTACHMENTS : owns

    %% Relationships — Phase 3
    BUSINESSES ||--o{ CATEGORIES : categorises
    CATEGORIES ||--o{ CATEGORIES : parent_of
    BUSINESSES ||--o{ BRANDS : lists
    BUSINESSES ||--o{ PRODUCTS : catalogues
    CATEGORIES ||--o{ PRODUCTS : contains
    BRANDS ||--o{ PRODUCTS : brands
    PRODUCTS ||--o{ PRODUCT_VARIANTS : has
    PRODUCTS ||--o{ PRODUCT_ATTRIBUTES : describes
    PRODUCTS ||--o{ PRODUCT_ALIASES : aliased_as
    PRODUCTS ||--o{ PRODUCT_UNITS : sold_by
    UNITS ||--o{ PRODUCT_UNITS : defines
    BUSINESSES ||--o{ PRICE_LISTS : offers
    PRODUCTS ||--o{ PRODUCT_PRICES : priced_by
    PRODUCT_VARIANTS ||--o{ PRODUCT_PRICES : priced_by
    UNITS ||--o{ PRODUCT_PRICES : priced_by
    PRICE_LISTS ||--o{ PRODUCT_PRICES : lists
    PRODUCTS ||--o{ PRICE_HISTORY : changes
    PRODUCTS ||--o{ SUPPLIER_PRODUCT_CODES : coded_by
    SUPPLIERS ||--o{ SUPPLIER_PRODUCT_CODES : codes
    PRODUCTS ||--o{ PRODUCT_RELATIONS : relates_from
    PRODUCTS ||--o{ PRODUCT_RELATIONS : relates_to
    BUSINESSES ||--o{ TAX_RATES : taxes_with
    PRODUCTS ||--o{ CABLE_ROLLS : stocked_as
    WAREHOUSES ||--o{ CABLE_ROLLS : stores
    CABLE_ROLLS ||--o{ CABLE_ROLL_HISTORY : tracks
    BUSINESSES ||--o{ PROMOTION_RULES : promotes_with

    %% Relationships — Phase 4
    BUSINESSES ||--o{ CHART_OF_ACCOUNTS : charts
    CHART_OF_ACCOUNTS ||--o{ CHART_OF_ACCOUNTS : parent_of
    BUSINESSES ||--o{ ACCOUNT_MAPPINGS : maps
    CHART_OF_ACCOUNTS ||--o{ ACCOUNT_MAPPINGS : mapped_to
    BUSINESSES ||--o{ ACCOUNTING_PERIODS : closes
    JOURNAL_ENTRIES ||--o{ JOURNAL_ENTRY_LINES : contains
    CHART_OF_ACCOUNTS ||--o{ JOURNAL_ENTRY_LINES : posts_to
    ACCOUNTING_PERIODS ||--o{ JOURNAL_ENTRIES : contains

    %% Relationships — Phase 5
    BUSINESSES ||--o{ CUSTOMER_GROUPS : groups
    CUSTOMER_GROUPS ||--o{ CUSTOMERS : contains
    BUSINESSES ||--o{ CUSTOMERS : serves
    CUSTOMERS ||--o{ CUSTOMER_ADDRESSES : located_at
    BUSINESSES ||--o{ SUPPLIERS : buys_from
    BUSINESSES ||--o{ CASH_ACCOUNTS : holds
    BRANCHES ||--o{ CASH_ACCOUNTS : holds
    BUSINESSES ||--o{ PAYMENT_METHODS : accepts
    PAYMENTS ||--o{ PAYMENT_SPLITS : splits_into
    PAYMENT_METHODS ||--o{ PAYMENT_SPLITS : paid_by
    CASH_ACCOUNTS ||--o{ PAYMENT_SPLITS : receives
    PAYMENTS ||--o{ PAYMENT_ALLOCATIONS : allocates
    CASH_ACCOUNTS ||--o{ CASH_ACCOUNT_MOVEMENTS : moves
    PAYMENT_METHODS ||--o{ CASH_ACCOUNT_MOVEMENTS : moved_by
    CASH_ACCOUNTS ||--o{ CASH_TRANSFERS : sends_from
    CASH_ACCOUNTS ||--o{ CASH_TRANSFERS : receives_into

    %% Relationships — Phase 6
    BUSINESSES ||--o{ WAREHOUSES : stores_in
    BRANCHES ||--o{ WAREHOUSES : contains
    WAREHOUSES ||--o{ STOCK_MOVEMENTS : records
    PRODUCTS ||--o{ STOCK_MOVEMENTS : moves
    WAREHOUSES ||--o{ STOCK_BALANCES : balances
    PRODUCTS ||--o{ STOCK_BALANCES : balances
    SALES_ORDERS ||--o{ STOCK_RESERVATIONS : reserves
    WAREHOUSES ||--o{ STOCK_COUNTS : counts
    STOCK_COUNTS ||--o{ STOCK_COUNT_LINES : lists
    WAREHOUSES ||--o{ STOCK_ADJUSTMENTS : adjusts

    %% Relationships — Phase 7
    SUPPLIERS ||--o{ PURCHASE_ORDERS : supplies
    PURCHASE_ORDERS ||--o{ PURCHASE_ORDER_LINES : lists
    PRODUCTS ||--o{ PURCHASE_ORDER_LINES : orders
    SUPPLIERS ||--o{ PURCHASE_INVOICES : invoices
    PURCHASE_ORDERS ||--o{ PURCHASE_INVOICES : converts_to
    PURCHASE_INVOICES ||--o{ PURCHASE_INVOICE_LINES : lists
    PRODUCTS ||--o{ PURCHASE_INVOICE_LINES : bills
    PURCHASE_INVOICES ||--o{ PURCHASE_RECEIPTS : receives
    WAREHOUSES ||--o{ PURCHASE_RECEIPTS : receives_into
    PURCHASE_INVOICE_LINES ||--o{ SUPPLIER_RMA : returned_by
    SALES_RETURNS ||--o{ SUPPLIER_RMA : triggers

    %% Relationships — Phase 8
    CUSTOMERS ||--o{ SALES_INVOICES : buys_on
    SALES_INVOICES ||--o{ SALES_INVOICE_LINES : lists
    PRODUCTS ||--o{ SALES_INVOICE_LINES : sells
    CABLE_ROLLS ||--o{ SALES_INVOICE_LINES : cut_from
    CUSTOMERS ||--o{ QUOTATIONS : quoted_to
    QUOTATIONS ||--o{ SALES_ORDERS : converts_to
    CUSTOMERS ||--o{ SALES_ORDERS : orders
    SALES_ORDERS ||--o{ SALES_ORDER_LINES : lists
    SALES_ORDERS ||--o{ CUSTOMER_DEPOSITS : secures
    CUSTOMERS ||--o{ CUSTOMER_DEPOSITS : pays
    CASH_ACCOUNTS ||--o{ CUSTOMER_DEPOSITS : receives
    SALES_INVOICES ||--o{ SALES_RETURNS : returned_by
    CUSTOMERS ||--o{ SALES_RETURNS : returns
    SALES_RETURNS ||--o{ SALES_RETURN_LINES : lists
    SALES_INVOICE_LINES ||--o{ SALES_RETURN_LINES : reverses
    CUSTOMERS ||--o{ WARRANTIES : holds
    SALES_INVOICES ||--o{ WARRANTIES : covers
    PRODUCTS ||--o{ WARRANTIES : covers

    %% Relationships — Phase 9
    CASH_ACCOUNTS ||--o{ CASH_SESSIONS : sessions
    CASH_SESSIONS ||--o{ CASH_HANDOVERS : hands_over
    BUSINESSES ||--o{ EXPENSES : incurs
    EXPENSE_CATEGORIES ||--o{ EXPENSES : categorises
    BUSINESSES ||--o{ CHEQUES : tracks
    CUSTOMERS ||--o{ COLLECTION_PROMISES : promises
    CUSTOMERS ||--o{ COLLECTION_NOTES : noted_on
    BUSINESSES ||--o{ EMPLOYEE_CUSTODY : custodies
    BRANCHES ||--o{ DAY_CLOSES : closes
    DAY_CLOSES ||--o{ DAY_CLOSE_LINES : summarises
    CASH_ACCOUNTS ||--o{ DAY_CLOSE_LINES : summarises

    %% Relationships — Phase 10 to 16
    CURRENCIES ||--o{ EXCHANGE_RATES : rated_by
    BUSINESSES ||--o{ REPORTS : reports
    BUSINESSES ||--o{ ALERTS : raises
    USERS ||--o{ ALERT_SUBSCRIPTIONS : subscribes_to
    BUSINESSES ||--o{ OWNER_DIGESTS : digests
    BUSINESSES ||--o{ FIXED_ASSETS : owns
    BUSINESSES ||--o{ BACKUPS : backs_up
    BACKUPS ||--o{ BACKUP_RESTORE_LOGS : restores
    BUSINESSES ||--o{ DATA_SUBJECT_REQUESTS : requests
    BUSINESSES ||--o{ WITHHOLDING_RULES : withholds_by
    BUSINESSES ||--o{ E_INVOICE_SUBMISSIONS : submits
    BUSINESSES ||--o{ LANDED_COST_DOCUMENTS : lands
    CUSTOMERS ||--o{ INSTALLMENT_PLANS : pays_by
    SALES_INVOICES ||--o{ INSTALLMENT_PLANS : financed_by
    INSTALLMENT_PLANS ||--o{ INSTALLMENT_SCHEDULE : schedules
    CUSTOMERS ||--o{ PROJECTS : commissions
    PROJECTS ||--o{ BOQ_ITEMS : quantifies
    PRODUCTS ||--o{ BOQ_ITEMS : specifies
    SUPPLIERS ||--o{ CONSIGNMENT_RECEIPTS : consigns
    WAREHOUSES ||--o{ CONSIGNMENT_RECEIPTS : holds_consignment
    CUSTOMERS ||--o{ LOYALTY_ACCOUNTS : earns
    BUSINESSES ||--o{ SUBSCRIPTIONS : subscribes
```

## 2. Entity-to-phase table

| Entity | Phase | Notes |
|---|---|---|
| `businesses` | 1–2 | Tenant root. Every tenant-owned row references it directly or through a tenant-owned parent. |
| `document_sequences` | 1 (F1.5) | Concurrency-safe document numbering per business/branch/type. |
| `idempotency_keys` | 4–5 (cross-cutting) | Unique key scoped by tenant + operation type + key; stores canonical `request_hash`, never raw sensitive payload. |
| `branches` | 2 (F2.3) | Pilot: one branch; schema is branch-ready. |
| `business_settings` | 2 (F2.3) | Currency, timezone, fiscal year, negative-stock, return, rounding, approval thresholds, shortage policy. |
| `branch_settings` | 2 (F2.3) | Per-branch overrides. |
| `users` | 2 (F2.1) | People, not tenants: one user may belong to several businesses via `business_members`. |
| `business_members` | 2 (F2.4) | Membership of a user in a business. |
| `roles`, `permissions`, `role_permissions`, `member_roles` | 2 (F2.4, F2.9) | Templates Owner/Manager/Cashier/Accountant/Warehouse + custom roles; scopes by branch, warehouse, and individual cash account. |
| `audit_logs` | 2 (F2.6) | Append-only; who/what/when/before/after. |
| `attachments` | 2 (F2.7) | Polymorphic; private storage, signed URLs, soft-delete only. |
| `categories`, `brands`, `products`, `product_variants`, `product_attributes`, `product_aliases` | 3 (F3.1, F3.4) | Hierarchical categories; flexible attributes; aliases for Arabic search. |
| `units`, `product_units` | 3 (F3.2) | Per-product base/selling/purchasing units with conversion factors. |
| `price_lists`, `product_prices`, `price_history` | 3 (F3.3) | Prices keyed by (product/variant, unit, price list); full price/cost history. |
| `supplier_product_codes` | 3 (F3.5) | Per-supplier code/name for invoice matching. |
| `product_relations` | 3 (F3.11) | Substitute/complement/accessory/compatible/upgrade; POS suggestions in Phase 16. |
| `tax_rates` | 3 (F3.9) | Effective-dated rates; per-product tax class on products. |
| `cable_rolls`, `cable_roll_history` | 3 (F3.12) + 6 (F6.12) | Roll identity, original/remaining length in metres, cost per metre, immutable history. Pilot scope. |
| `promotion_rules` | 3 (F3.13, conditional) | Data foundation only in Phase 3; the execution engine is Phase 16 unless pulled forward. |
| `chart_of_accounts`, `account_mappings`, `accounting_periods` | 4 (F4.1–F4.3) | Egyptian-friendly template; system-role mapping; open/closed periods. |
| `journal_entries`, `journal_entry_lines` | 4 (F4.4) | Balanced, source-linked, idempotent per source; reversal links. |
| `customer_groups`, `customers`, `customer_addresses` | 5 (F5.1) | Includes the restricted walk-in system customer. |
| `suppliers` | 5 (F5.2) | |
| `cash_accounts` | 5 (F5.4) | Cashbox, bank, InstaPay, Vodafone Cash, wallet, card clearing, custody — separate accounts, never merged. |
| `payment_methods` | 5 (F5.5) | Distinct from cash accounts; routing rules per method. |
| `payments`, `payment_splits`, `payment_allocations` | 5 (F5.6) | Split payments, partial payments, multi-invoice allocation, unapplied credit. |
| `cash_account_movements` | 5 (F5.7) | Canonical append-only ledger; balance = opening + inflows − outflows. |
| `cash_transfers` | 5 (F5.8) | Paired legs, optional in-transit leg, P&L neutral. |
| `warehouses` | 6 (F6.1) | Types: sellable, quarantine/defective, damaged, in-transit; consignment added in Phase 15. |
| `stock_movements`, `stock_balances` | 6 (F6.2) | Append-only ledger + projection; ledger-derived balance must equal the projection. |
| `stock_reservations` | 6 (F6.8) | Available = on-hand − reserved; expiry and release. |
| `stock_counts`, `stock_count_lines` | 6 (F6.6) | Snapshot → count → variance review → approve → apply. |
| `stock_adjustments` | 6 (F6.4) | Reason-coded, permissioned, optionally approved. |
| `purchase_orders`, `purchase_order_lines` | 7 (F7.2) | |
| `purchase_invoices`, `purchase_invoice_lines` | 7 (F7.1) | Freight allocation fields live on the invoice. |
| `purchase_receipts` | 7 (F7.3) | Partial receipts supported. |
| `supplier_rma` | 7 (F7.7) | Defective/warranty returns to supplier. |
| `sales_invoices`, `sales_invoice_lines` | 8 (F8.1–F8.3) | Cost snapshot and unit snapshot on every line. |
| `quotations` | 8 (F8.7) | Draft/sent/accepted/expired/rejected with revision history. |
| `sales_orders`, `sales_order_lines` | 8 (F8.8) | Fulfilment tracking; links to reservations and deposits. |
| `customer_deposits` | 8 (F8.8) | Customer advance (liability), never revenue until earned. |
| `sales_returns`, `sales_return_lines` | 8 (F8.9) | Linked and no-invoice returns; disposition restock/damaged/quarantine. |
| `warranties` | 8 (F8.15, basic pilot) | Registration/card/claim status; full service tickets are Phase 16. |
| `cash_sessions`, `cash_handovers` | 9 (F9.2) | Physical drawer only; blind count; dual-count handover. |
| `expenses`, `expense_categories` | 9 (F9.3) | Incurred vs paid distinction; recurring schedule. |
| `cheques` | 9 (F9.5) | Received and issued; full lifecycle including bounce and endorsement. |
| `collection_promises`, `collection_notes` | 9 (F9.6) | Promise-to-pay, call log, broken-promise flag, reminder history. |
| `employee_custody` | 9 (F9.7) | Custody, advances, and shortage charging on Employee Receivables/Custody accounts. |
| `day_closes`, `day_close_lines` | 9 (F9.8) | Per-account, per-method close with variance. |
| `reports`, `alerts`, `alert_subscriptions`, `owner_digests` | 10 (F10.2, F10.5, F10.7) | Report definitions are metadata; report data is always derived from ledgers, never stored as truth. |
| `fixed_assets` | 11 (F11.5, conditional) | Straight-line depreciation; built only if the owner confirms need. |
| `backups`, `backup_restore_logs` | 12 (F12.11) | Hourly restore points; retention 24 hourly / 30 daily / 12 monthly by default. |
| `data_subject_requests` | 12 (F12.10, PDPL) | Export/anonymisation requests; accounting retention respected. |
| `withholding_rules`, `e_invoice_submissions` | 13 (conditional) | Config-driven, effective-dated; adapter pattern for e-invoice. |
| `currencies`, `exchange_rates`, `landed_cost_documents` | 14 (conditional) | Rate history; landed-cost allocation by value/quantity/weight/volume. |
| `installment_plans`, `installment_schedule` | 15 (F15.1, conditional) | Schedule math with rounding remainder allocation. |
| `projects`, `boq_items` | 15 (F15.2, conditional) | Ordered = delivered + remaining. |
| `consignment_receipts` | 15 (F15.3, conditional) | Stock without an ordinary payable. |
| `loyalty_accounts` | 16 (F16.5, conditional) | Advanced inventory/retail. |
| `subscriptions` | 16 (F16.7, conditional) | SaaS plans/entitlements; no SaaS-admin features before Phase 16. |

## 3. Integrity rules the schema must enforce

These rules are stated here so that each feature's migration can be
checked against them; they are not optional design preferences.

1. **Tenant isolation:** `business_id` on every tenant-owned table,
   enforced by a global scope and by policies — never by trusting a
   client-supplied ID (F2.5).
2. **Uniqueness:** unique keys on (`business_id`, `sku`),
   (`business_id`, `barcode`) where barcodes are unique per business,
   (`business_id`, `document_type`, `document_number`) per document
   family, (`business_id`, `warehouse_id`, `product_id`,
   `variant_id`) on `stock_balances`, and (`business_id`,
   `operation_type`, `idempotency_key`) on `idempotency_keys`.
3. **Referential integrity:** foreign keys on all relationships
   above. Posted documents reference their sources; reversal rows
   reference the original (`reversed_by_id` / `reversal_id`).
4. **Append-only ledgers:** `stock_movements`,
   `cash_account_movements`, `journal_entries` (+ lines), and
   `audit_logs` accept inserts only from application actions. No
   application workflow updates or deletes their rows.
5. **No silent rewrites:** changing a product, unit, conversion,
   price, or tax rate creates history (`price_history`,
   `cable_roll_history`, new tax-rate effective rows) and never
   rewrites posted lines or movements.
6. **Money and quantity types:** `DECIMAL(18,4)` for money,
   `DECIMAL(18,3)` for quantities, `DECIMAL(18,8)` for exchange
   rates and conversion factors. No `float`/`double` column stores
   money or posted quantities.
7. **Soft deletes:** used only where the roadmap specifies them
   (attachments; archived products/categories). Posted documents and
   ledger rows are never soft-deleted as a correction mechanism —
   they are reversed.

## 4. Conflicts / questions

1. **Mermaid attribute types:** Mermaid's `erDiagram` does not
   support parameterised types such as `DECIMAL(18,4)` directly, so
   this diagram uses the plain type `decimal` with the precision
   recorded as a quoted comment on the attribute. The migration for
   each feature must use the full `DECIMAL(18,4)` / `DECIMAL(18,3)`
   / `DECIMAL(18,8)` types from §3 rule 6. This is a notation
   limitation, not a design decision.
2. **Polymorphic references** (`attachable_type`/`attachable_id`,
   `party_type`/`party_id`, `source_type`/`source_id`) cannot be
   expressed as Mermaid foreign keys. They are shown as plain
   columns; the application must enforce their integrity in the
   Action/Service layer and cover them with tenant-isolation tests.
3. **No conflict was found** between this ERD and the roadmap: every
   entity traces to a named feature, and no entity adds a module the
   roadmap does not contain. Conditional entities are included so
   that Phases 13–16 need no redesign, per Roadmap §2 (documents
   carry currency + rate from Phase 4).
4. **Currency reference:** `EXCHANGE_RATES.currency_code` references
   `CURRENCIES.code` by value (ISO code), not by a numeric foreign
   key. The application must validate the code against `CURRENCIES`
   on write; the ERD shows the relationship as `rated_by` for
   readability.
