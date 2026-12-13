<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, reactive, ref, watch } from "vue";
import { useForm, usePage } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import { Pencil, Printer, Search, Trash2 } from "lucide-vue-next";
import AppLayout from "../../../Layouts/AppLayout.vue";
import PaymentSplitEntry from "../../../Components/PaymentSplitEntry.vue";
import { formatDate, formatMoney, formatNumber } from "../../../utils/format";
import { scrollBehavior } from "../../../utils/scroll";
import { isComboboxNavKey, nextActiveIndex } from "../../../utils/combobox";
import { localizedName } from "../../../utils/localizedName";

// Sales invoice form (F8.3, rebuilt Phase B1):
// one dense RTL page — sticky action bar,
// customer first (with the credit strip),
// header defaults, a labeled line grid with
// in-cell product search, then totals +
// payment side by side, notes and collapsed
// additional data last. All amounts are
// recomputed on the server; the pricing
// preview is display only and the form never
// sends a tax amount or a total.
//
// Payload contract (regression-fixed): the
// invoice discount travels ONLY as
// invoice_discount_type + invoice_discount_value
// (the requests prohibit the legacy
// amount/percent keys alongside them), and a
// line discount travels as discount_percent
// XOR discount_amount by its type. The list
// price is never written into
// unit_price_override — an override exists
// only when the user typed a price by hand
// (price_edited), so repricing on customer
// change and the cashier refusal keep working.
type LastPricePoint = {
    unit_price: string;
    unit_quantity: string;
    date: string;
    document_number: string;
    invoice_id: number;
};

type LastPriceHistory = {
    last: LastPricePoint | null;
    average: string | null;
    last_three: LastPricePoint[];
};

type DiscountType = "percent" | "amount";
type AdjustmentDirection = "discount" | "addition";
type PaymentType = "cash" | "credit" | "partial";

type LineInput = {
    // UI-only fields (stripped by the submit
    // transform / preview payload builder):
    _uid: number;
    price_edited: boolean;
    sku: string;
    available_qty: string | null;
    lookup_price: string;
    // Backend fields:
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    discount_type: DiscountType;
    adjustment_direction: AdjustmentDirection;
    discount_value: string;
    unit_price_override: string;
    is_tax_inclusive: boolean | null;
    cable_roll_id: number | null;
    use_last_price: boolean;
};

type StoredLine = {
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    discount_percent: string;
    discount_amount?: string | null;
    discount_type?: string | null;
    adjustment_direction?: string | null;
    unit_price_override?: string | null;
    is_tax_inclusive: boolean;
    cable_roll_id: number | null;
    use_last_price: boolean;
    product: { id: number; name_ar: string; sku: string } | null;
    variant: { id: number; name: string } | null;
    unit: { id: number; name_ar: string } | null;
    // Eloquent serializes the relation in
    // snake_case: cable_roll, not cableRoll.
    cable_roll: { id: number; roll_code: string } | null;
};

type Roll = {
    id: number;
    roll_code: string;
    remaining_length_m: string;
    warehouse_id: number;
};

type PreviewLine = {
    product_id: number;
    variant_id: number | null;
    unit_id: number;
    unit_quantity: string;
    unit_price: string;
    gross: string;
    adjustment_direction?: string;
    line_discount: string;
    allocated_invoice_discount?: string;
    net: string;
    tax: string;
    rate: string;
    line_total: string;
};

type PriceViolation = {
    type: string;
    line_index: number;
    product_name: string;
    effective_price?: string;
    average_cost?: string;
    discount_percent?: string;
    limit?: string;
};

type CreditPosition = {
    outstanding: string;
    limit: string;
    overdue_outstanding: string;
    unpaid_amount: string;
    would_exceed_limit: boolean;
    has_overdue: boolean;
    needs_approval: boolean;
};

type Preview = {
    price_list: { id: number; name: string };
    lines: PreviewLine[];
    gross_total: string;
    line_discount_total: string;
    invoice_discount_total: string;
    net_total: string;
    tax_total: string;
    total: string;
    warnings: PriceViolation[];
    violations: PriceViolation[];
    credit: CreditPosition | null;
};

type LookupProduct = {
    id: number;
    sku: string;
    name_ar: string;
    name_en: string | null;
    barcode: string | null;
    unit_price: string | null;
    available_qty: string | null;
    unit_id: number | null;
    unit_name: string | null;
};

const props = defineProps<{
    business: { id: number; name: string };
    // The business-level VAT default (business_settings.tax_inclusive).
    // A new invoice follows it; an existing invoice keeps its own flag.
    defaultTaxInclusive?: boolean;
    invoice: {
        id: number;
        document_number?: string | null;
        status?: string | null;
        created_at?: string | null;
        customer_id: number;
        warehouse_id: number | null;
        branch_id: number | null;
        salesperson_id: number | null;
        discount_amount: string;
        invoice_discount_type?: string | null;
        invoice_discount_value?: string | null;
        invoice_adjustment_direction?: string | null;
        payment_type?: string | null;
        paid_amount?: string | null;
        due_date?: string | null;
        cash_account_id?: number | null;
        payment_method_id?: number | null;
        payment_splits?:
            | {
                  payment_method_id: number;
                  cash_account_id: number;
                  amount: string;
                  external_reference?: string | null;
              }[]
            | null;
        is_tax_inclusive: boolean;
        currency: string;
        exchange_rate: string;
        notes: string | null;
        lines: StoredLine[];
    } | null;
    customers: {
        id: number;
        name: string;
        code: string;
        is_walk_in: boolean;
        phone?: string | null;
        credit_limit?: string | null;
        payment_terms_days?: number | null;
    }[];
    warehouses: { id: number; name: string }[];
    branches: { id: number; name_ar: string; name_en?: string | null }[];
    salespeople: { id: number; name: string }[];
    currencies: string[];
    baseCurrency: string;
    products: { id: number; name_ar: string; name_en?: string | null; sku: string }[];
    productUnits: {
        product_id: number;
        unit_id: number;
        unit_name: string;
        unit_role: string;
        conversion_factor: string;
    }[];
    productVariants: { id: number; product_id: number; name: string }[];
    canEditPrice?: boolean;
    cashAccounts?: { id: number; name_ar: string; name_en?: string | null; type?: string }[];
    paymentMethods?: { id: number; name: string; code?: string; requires_reference?: boolean }[];
    default_customer_credit_limit?: string | number | null;
}>();

const page = usePage();
const locale = computed(() => (page.props as { locale?: string }).locale ?? "ar");

let nextUid = 1;

function storedLineToInput(line: StoredLine): LineInput {
    const discountType: DiscountType = line.discount_type === "amount" ? "amount" : "percent";
    // The entered value lives in discount_amount
    // for amount lines and discount_percent for
    // percent lines (there is no discount_value
    // column — reading it silently zeroed the
    // prefill).
    // Stored amounts are signed (negative =
    // addition); the entered value is unsigned
    // and the direction travels separately.
    const discountValue =
        discountType === "amount"
            ? String(Math.abs(Number(line.discount_amount ?? "0")))
            : (line.discount_percent ?? "0");
    const override = line.unit_price_override ?? "";
    return {
        _uid: nextUid++,
        price_edited: override !== "",
        sku: line.product?.sku ?? "",
        available_qty: null,
        lookup_price: "",
        product_id: line.product_id,
        variant_id: line.variant_id,
        unit_id: line.unit_id,
        unit_quantity: line.unit_quantity,
        discount_type: discountType,
        adjustment_direction: line.adjustment_direction === "addition" ? "addition" : "discount",
        discount_value: trimDecimal(discountValue),
        unit_price_override: override,
        is_tax_inclusive: line.is_tax_inclusive,
        cable_roll_id: line.cable_roll_id,
        use_last_price: line.use_last_price ?? false,
    };
}

function blankLine(): LineInput {
    return {
        _uid: nextUid++,
        price_edited: false,
        sku: "",
        available_qty: null,
        lookup_price: "",
        product_id: 0,
        variant_id: null,
        unit_id: null,
        unit_quantity: "1",
        discount_type: "percent",
        adjustment_direction: "discount",
        discount_value: "0",
        unit_price_override: "",
        is_tax_inclusive: null,
        cable_roll_id: null,
        use_last_price: false,
    };
}

const initialPaymentType: PaymentType =
    props.invoice?.payment_type === "credit" || props.invoice?.payment_type === "partial"
        ? props.invoice.payment_type
        : "cash";

// A new cash invoice starts on the walk-in
// customer (عميل الكاش) when one exists,
// not on whoever sorts first alphabetically.
const defaultCustomerId =
    props.invoice?.customer_id ??
    props.customers.find((customer) => customer.is_walk_in)?.id ??
    props.customers[0]?.id ??
    0;

const form = useForm({
    customer_id: defaultCustomerId,
    warehouse_id: props.invoice?.warehouse_id ?? props.warehouses[0]?.id ?? null,
    branch_id: props.invoice?.branch_id ?? props.branches[0]?.id ?? null,
    salesperson_id: props.invoice?.salesperson_id ?? null,
    payment_type: initialPaymentType,
    paid_amount: props.invoice?.paid_amount ?? "",
    due_date: props.invoice?.due_date ? props.invoice.due_date.slice(0, 10) : "",
    cash_account_id: props.invoice?.cash_account_id ?? props.cashAccounts?.[0]?.id ?? null,
    payment_method_id:
        props.invoice?.payment_method_id ??
        props.paymentMethods?.find((method) => method.code === "cash")?.id ??
        props.paymentMethods?.[0]?.id ??
        null,
    invoice_discount_type: (props.invoice?.invoice_discount_type === "percent"
        ? "percent"
        : "amount") as DiscountType,
    // The entered value, not discount_amount
    // (the computed money amount — wrong for a
    // percent discount).
    invoice_discount_value: trimDecimal(props.invoice?.invoice_discount_value ?? "0"),
    invoice_adjustment_direction: (props.invoice?.invoice_adjustment_direction === "addition"
        ? "addition"
        : "discount") as AdjustmentDirection,
    is_tax_inclusive: props.invoice?.is_tax_inclusive ?? props.defaultTaxInclusive ?? false,
    currency: props.invoice?.currency ?? props.baseCurrency,
    exchange_rate: props.invoice?.exchange_rate ?? "",
    notes: props.invoice?.notes ?? "",
    submit_action: "draft" as "draft" | "post",
    approval: null as { approver_email: string; approver_password: string; reason: string } | null,
    // Committed table rows only; the entry
    // row above the table is separate state
    // and joins these on Enter.
    splits: (props.invoice?.payment_splits ?? []).map((split) => ({
        payment_method_id: split.payment_method_id,
        cash_account_id: split.cash_account_id,
        amount: trimDecimal(split.amount),
        external_reference: split.external_reference ?? "",
    })) as {
        payment_method_id: number;
        cash_account_id: number;
        amount: string;
        external_reference: string;
    }[],
    lines: (props.invoice !== null
        ? props.invoice.lines.map(storedLineToInput)
        : []) as LineInput[],
});

// One line in backend shape: the discount is
// percent XOR amount, the override is null
// unless typed by hand, and no UI-only field
// leaks into the payload.
function linePayload(line: LineInput): Record<string, unknown> {
    return {
        product_id: line.product_id,
        variant_id: line.variant_id,
        unit_id: line.unit_id,
        unit_quantity: line.unit_quantity,
        discount_type: line.discount_type,
        adjustment_direction: line.adjustment_direction,
        ...(line.discount_type === "percent"
            ? { discount_percent: line.discount_value === "" ? "0" : line.discount_value }
            : { discount_amount: line.discount_value === "" ? "0" : line.discount_value }),
        unit_price_override:
            line.price_edited && line.unit_price_override !== "" ? line.unit_price_override : null,
        is_tax_inclusive: line.is_tax_inclusive,
        cable_roll_id: line.cable_roll_id,
        use_last_price: line.use_last_price,
    };
}

// The submit payload: invoice discount as
// type + value ONLY (no amount/percent keys —
// the requests prohibit them together), and
// the paid amount normalized per payment type
// (cash pays the server-computed total,
// credit pays 0, partial pays the typed sum).
form.transform((data) => ({
    customer_id: data.customer_id,
    warehouse_id: data.warehouse_id,
    branch_id: data.branch_id,
    salesperson_id: data.salesperson_id,
    payment_type: data.payment_type,
    paid_amount:
        data.splits.length > 0
            ? String(data.splits.reduce((sum, split) => sum + Number(split.amount || 0), 0))
            : data.payment_type === "partial"
              ? data.paid_amount
              : data.payment_type === "credit"
                ? "0"
                : null,
    splits: data.splits,
    due_date: data.payment_type === "cash" ? null : data.due_date === "" ? null : data.due_date,
    cash_account_id: data.cash_account_id,
    payment_method_id: data.payment_method_id,
    invoice_discount_type: data.invoice_discount_type,
    invoice_discount_value: data.invoice_discount_value === "" ? "0" : data.invoice_discount_value,
    invoice_adjustment_direction: data.invoice_adjustment_direction,
    is_tax_inclusive: data.is_tax_inclusive,
    currency: data.currency,
    exchange_rate: data.exchange_rate === "" ? null : data.exchange_rate,
    notes: data.notes,
    submit_action: data.submit_action,
    approval: data.approval,
    lines: data.lines.map(linePayload),
}));

// --- Display helpers -------------------------------------------------

function trimDecimal(value: string | null | undefined): string {
    if (value === null || value === undefined || value === "") {
        return "0";
    }
    if (!value.includes(".")) {
        return value;
    }
    return value.replace(/0+$/, "").replace(/\.$/, "") || "0";
}

function money(value: string | number | null | undefined): string {
    if (value === null || value === undefined || value === "" || Number.isNaN(Number(value))) {
        return "—";
    }
    return formatMoney(String(value), form.currency || props.baseCurrency, locale.value);
}

function qtyText(value: string | null | undefined): string {
    if (value === null || value === undefined || value === "") {
        return "—";
    }
    return formatNumber(Number(value), locale.value);
}

// No invoice-date field exists on the backend
// (the date is derived at posting), so the
// header shows today — or the draft's creation
// date in edit mode — read-only.
const invoiceDateText = computed(() =>
    formatDate(props.invoice?.created_at ?? new Date(), locale.value),
);

// Server validation errors, rendered next to
// their fields plus a summary (they were
// previously never shown at all).
const errorEntries = computed(() =>
    Object.entries(form.errors as Record<string, string | undefined>).filter(
        (entry): entry is [string, string] => entry[1] !== undefined && entry[1] !== "",
    ),
);

function fieldError(key: string): string | undefined {
    return (form.errors as Record<string, string | undefined>)[key];
}

function lineError(index: number, field: string): string | undefined {
    return fieldError(`lines.${index}.${field}`);
}

const inputClass =
    "w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-brand-700 focus:outline-none focus:ring-1 focus:ring-brand-700";
const labelClass = "flex flex-col gap-1 text-sm font-medium text-slate-700";
const cellLabelClass = "mb-1 block text-xs font-semibold text-slate-600";

// --- Lines -----------------------------------------------------------

function unitsFor(productId: number) {
    return props.productUnits.filter((unit) => unit.product_id === productId);
}

function variantsFor(productId: number) {
    return props.productVariants.filter((variant) => variant.product_id === productId);
}

function baseUnitOf(productId: number) {
    const units = unitsFor(productId);
    return units.find((unit) => unit.unit_role === "base") ?? units[0];
}

function clearPriceOverride(line: LineInput): void {
    line.unit_price_override = "";
    line.price_edited = false;
}

function onProductChange(line: LineInput): void {
    line.variant_id = null;
    line.unit_id = baseUnitOf(line.product_id)?.unit_id ?? null;
    line.cable_roll_id = null;
    line.use_last_price = false;
    // A typed price belonged to the previous
    // product — never carry it over.
    clearPriceOverride(line);
    void fetchRolls(line);
    void fetchLastPrice(line);
}

function onLineOptionChange(line: LineInput): void {
    // A different variant or unit has its own
    // price and history — the applied/typed
    // price is stale.
    line.use_last_price = false;
    clearPriceOverride(line);
    void fetchLastPrice(line);
}

// Entry row state: search + edit price/qty/
// adjustment here, Enter drops the line into
// the table below (form.lines). Editing a
// table row loads it back up here (removed
// from the table, reinserted at its index on
// Enter — never duplicated).
const entry = ref<LineInput>(blankLine());
const editingIndex = ref<number | null>(null);
const entryError = ref<string | null>(null);
const entryQtyInput = ref<HTMLInputElement | null>(null);

function resetEntry(): void {
    entry.value = blankLine();
    editingIndex.value = null;
    entryError.value = null;
}

function commitEntry(refocus = true): boolean {
    const line = entry.value;
    if (line.product_id === 0 || line.unit_id === null) {
        entryError.value = trans("sales.entry_product_required");
        return false;
    }
    if (!(Number(line.unit_quantity) > 0)) {
        entryError.value = trans("sales.entry_quantity_positive");
        return false;
    }
    const value = Number(line.discount_value || 0);
    if (Number.isNaN(value) || value < 0) {
        entryError.value = trans("sales.entry_value_negative");
        return false;
    }
    if (
        line.discount_type === "percent" &&
        line.adjustment_direction === "discount" &&
        value > 100
    ) {
        entryError.value = trans("sales.entry_discount_percent_range");
        return false;
    }
    if (
        line.discount_type === "percent" &&
        line.adjustment_direction === "addition" &&
        value > 1000
    ) {
        entryError.value = trans("sales.entry_addition_percent_range");
        return false;
    }
    const duplicate = form.lines.some(
        (row) => row.product_id === line.product_id && row.variant_id === line.variant_id,
    );
    if (duplicate) {
        entryError.value = trans("sales.entry_duplicate");
        return false;
    }
    const committed: LineInput = { ...line };
    if (editingIndex.value !== null) {
        form.lines.splice(editingIndex.value, 0, committed);
    } else {
        form.lines.push(committed);
    }
    resetEntry();
    schedulePreview();
    if (refocus) {
        void nextTick(() => focusEntrySearch());
    }
    return true;
}

function editRow(index: number): void {
    const row = form.lines[index];
    if (row === undefined) {
        return;
    }
    // An uncommitted entry would be lost —
    // commit it first when it holds a product.
    if (entry.value.product_id !== 0 && editingIndex.value === null && !commitEntry(false)) {
        return;
    }
    if (editingIndex.value !== null) {
        // Put the row being edited back first.
        form.lines.splice(editingIndex.value, 0, { ...entry.value });
        if (editingIndex.value <= index) {
            index += 1;
        }
    }
    const [removed] = form.lines.splice(index, 1);
    if (removed === undefined) {
        return;
    }
    entry.value = { ...removed };
    editingIndex.value = index;
    entryError.value = null;
    void fetchRolls(entry.value);
    void fetchLastPrice(entry.value);
    schedulePreview();
    void nextTick(() => focusEntrySearch());
}

function cancelEdit(): void {
    if (editingIndex.value !== null) {
        form.lines.splice(editingIndex.value, 0, { ...entry.value });
    }
    resetEntry();
    schedulePreview();
    void nextTick(() => focusEntrySearch());
}

function deleteRow(index: number): void {
    if (!window.confirm(trans("sales.delete_line_confirm"))) {
        return;
    }
    form.lines.splice(index, 1);
    schedulePreview();
}

function focusEntrySearch(): void {
    searchInputs[entry.value._uid]?.focus();
}

// Signed adjustment display: discount shows
// as -X, addition as +X (stored/preview
// amounts are signed, negative = addition).
function signedMoney(value: string | null | undefined): string {
    if (value === null || value === undefined || value === "") {
        return "—";
    }
    const amount = Number(value);
    if (amount === 0) {
        return money("0");
    }
    return `${amount < 0 ? "+" : "-"} ${money(String(Math.abs(amount)))}`;
}

const piecesCount = computed(() =>
    form.lines.reduce((sum, line) => sum + Number(line.unit_quantity || 0), 0),
);

// Entry line total (display only, pre-tax):
// qty x price with the signed adjustment.
const entryLineTotal = computed(() => {
    const line = entry.value;
    const price = line.price_edited
        ? Number(line.unit_price_override || 0)
        : Number(line.lookup_price || 0);
    const gross = Number(line.unit_quantity || 0) * price;
    const value = Number(line.discount_value || 0);
    const adjustment =
        line.discount_type === "percent" ? (gross * value) / 100 : Math.min(value, gross);
    return line.adjustment_direction === "addition" ? gross + adjustment : gross - adjustment;
});

// The price cell shows a real value: the typed
// override when edited by hand, otherwise the
// preview's unit price (falling back to the
// lookup price before the preview lands).
function priceDisplay(line: LineInput): string {
    if (line.price_edited) {
        return line.unit_price_override;
    }
    return line.lookup_price !== "" ? trimDecimal(line.lookup_price) : "";
}

function onPriceInput(line: LineInput, event: Event): void {
    const value = (event.target as HTMLInputElement).value;
    if (value.trim() === "") {
        // Clearing the cell drops the override
        // and the list price takes over again.
        clearPriceOverride(line);
    } else {
        line.unit_price_override = value;
        line.price_edited = true;
        line.use_last_price = false;
    }
}

function quantityOverAvailable(line: LineInput): boolean {
    // Availability is in base units, so only
    // compare when the line unit is the base unit.
    return (
        line.available_qty !== null &&
        line.unit_id === baseUnitOf(line.product_id)?.unit_id &&
        Number(line.unit_quantity || 0) > Number(line.available_qty)
    );
}

// Cable rolls: cuttable rolls for the line's
// product in the chosen warehouse. Keyed by
// line uid so insert/remove never shifts them.
const rolls = reactive<Record<number, Roll[]>>({});

async function fetchRolls(line: LineInput): Promise<void> {
    if (line.product_id === 0) {
        rolls[line._uid] = [];
        return;
    }
    const params = new URLSearchParams({ product_id: String(line.product_id) });
    if (form.warehouse_id !== null) {
        params.set("warehouse_id", String(form.warehouse_id));
    }
    try {
        const response = await fetch(
            `/businesses/${props.business.id}/sales/cable-rolls?${params.toString()}`,
            { headers: { Accept: "application/json" } },
        );
        rolls[line._uid] = response.ok ? ((await response.json()) as { rolls: Roll[] }).rolls : [];
    } catch {
        rolls[line._uid] = [];
    }
}

function rollsFor(line: LineInput): Roll[] {
    return rolls[line._uid] ?? [];
}

// Last sale price per customer (F8.4). The
// walk-in customer has no history.
const lastPrices = reactive<Record<number, LastPriceHistory | null>>({});

function walkInId(): number | null {
    return props.customers.find((customer) => customer.is_walk_in)?.id ?? null;
}

async function fetchLastPrice(line: LineInput): Promise<void> {
    if (line.product_id === 0 || line.unit_id === null || form.customer_id === walkInId()) {
        lastPrices[line._uid] = null;
        return;
    }
    const params = new URLSearchParams({
        customer_id: String(form.customer_id),
        product_id: String(line.product_id),
        unit_id: String(line.unit_id),
    });
    if (line.variant_id !== null) {
        params.set("variant_id", String(line.variant_id));
    }
    try {
        const response = await fetch(
            `/businesses/${props.business.id}/sales/last-price?${params.toString()}`,
            { headers: { Accept: "application/json" } },
        );
        lastPrices[line._uid] = response.ok ? ((await response.json()) as LastPriceHistory) : null;
    } catch {
        lastPrices[line._uid] = null;
    }
}

function applyLastPrice(line: LineInput): void {
    // Last price replaces any typed override.
    clearPriceOverride(line);
    line.use_last_price = true;
    schedulePreview();
}

function clearLastPrice(line: LineInput): void {
    line.use_last_price = false;
    schedulePreview();
}

// Product autocomplete: live search by name,
// SKU or barcode (debounced 250ms) with the
// selected warehouse's stock and the list
// price. Enter with an exact barcode match —
// or a single result — selects straight away,
// so barcode scanners keep working. Falls back
// to a client-side filter over the products
// prop if the endpoint is unreachable.
const lineSearch = reactive<Record<number, string>>({});
const lineResults = reactive<Record<number, LookupProduct[]>>({});
const lineSearchOpen = reactive<Record<number, boolean>>({});
const lineActive = reactive<Record<number, number>>({});

function onLineSearchKeydown(line: LineInput, event: KeyboardEvent): void {
    if (isComboboxNavKey(event.key)) {
        event.preventDefault();
        const results = lineResults[line._uid] ?? [];
        if (results.length > 0) {
            lineSearchOpen[line._uid] = true;
            lineActive[line._uid] = nextActiveIndex(
                lineActive[line._uid] ?? -1,
                results.length,
                event.key,
            );
        }
    } else if (event.key === "Escape") {
        lineSearchOpen[line._uid] = false;
    }
}
const lineSearchTimers: Record<number, ReturnType<typeof setTimeout>> = {};
const searchInputs = reactive<Record<number, HTMLInputElement | null>>({});

function setSearchInput(uid: number, el: unknown): void {
    searchInputs[uid] = el instanceof HTMLInputElement ? el : null;
}

function productName(productId: number): string {
    const product = props.products.find((row) => row.id === productId);
    return product ? localizedName(product, locale.value) : "";
}

function lineQuery(line: LineInput): string {
    return lineSearch[line._uid] ?? productName(line.product_id);
}

async function fetchProductSearch(line: LineInput): Promise<LookupProduct[]> {
    const query = (lineSearch[line._uid] ?? "").trim();
    if (query === "") {
        lineResults[line._uid] = [];
        return [];
    }
    try {
        const params = new URLSearchParams({ q: query });
        if (form.warehouse_id !== null) {
            params.set("warehouse_id", String(form.warehouse_id));
        }
        const response = await fetch(
            `/businesses/${props.business.id}/sales/invoices/product-lookup?${params.toString()}`,
            { headers: { Accept: "application/json" } },
        );
        if (!response.ok) {
            throw new Error("lookup failed");
        }
        const data = (await response.json()) as { products: LookupProduct[] };
        lineResults[line._uid] = data.products;
        lineSearchOpen[line._uid] = true;
        return data.products;
    } catch {
        const needle = query.toLowerCase();
        const fallback = props.products
            .filter(
                (product) =>
                    product.name_ar.toLowerCase().includes(needle) ||
                    product.sku.toLowerCase().includes(needle),
            )
            .slice(0, 15)
            .map((product): LookupProduct => ({
                id: product.id,
                sku: product.sku,
                name_ar: product.name_ar,
                name_en: null,
                barcode: null,
                unit_price: "",
                available_qty: null,
                unit_id: null,
                unit_name: null,
            }));
        lineResults[line._uid] = fallback;
        lineSearchOpen[line._uid] = true;
        return fallback;
    }
}

function scheduleProductSearch(line: LineInput): void {
    if (lineSearchTimers[line._uid] !== undefined) {
        clearTimeout(lineSearchTimers[line._uid]);
    }
    lineSearchTimers[line._uid] = setTimeout(() => void fetchProductSearch(line), 250);
}

function onLineSearchInput(line: LineInput, event: Event): void {
    const value = (event.target as HTMLInputElement).value;
    lineSearch[line._uid] = value;
    lineActive[line._uid] = -1;
    if (value.trim() === "") {
        lineResults[line._uid] = [];
        lineSearchOpen[line._uid] = false;
        return;
    }
    scheduleProductSearch(line);
}

function onLineSearchBlur(line: LineInput): void {
    window.setTimeout(() => {
        lineSearchOpen[line._uid] = false;
        // A typed query that was never picked is
        // not a product: show the chosen
        // product's name again.
        delete lineSearch[line._uid];
    }, 150);
}

function selectLineProduct(line: LineInput, product: LookupProduct): void {
    line.product_id = product.id;
    line.sku = product.sku;
    line.available_qty = product.available_qty;
    // Display only until the preview lands —
    // never sent as an override.
    line.lookup_price = product.unit_price ?? "";
    lineSearch[line._uid] = localizedName(product, locale.value);
    lineResults[line._uid] = [];
    lineSearchOpen[line._uid] = false;
    onProductChange(line);
    entryError.value = null;
    void nextTick(() => entryQtyInput.value?.select());
}

async function onLineSearchEnter(line: LineInput): Promise<void> {
    // An arrow-keyed option wins over the barcode/single-result path.
    const active = (lineResults[line._uid] ?? [])[lineActive[line._uid] ?? -1];
    if (lineSearchOpen[line._uid] && active !== undefined) {
        selectLineProduct(line, active);
        return;
    }
    const query = (lineSearch[line._uid] ?? "").trim();
    // Product already chosen and Enter pressed
    // again in the search box: drop it into
    // the table.
    if (line.product_id !== 0 && query === productName(line.product_id)) {
        commitEntry();
        return;
    }
    const results = await fetchProductSearch(line);
    const exact = results.find((product) => product.barcode !== null && product.barcode === query);
    const target = exact ?? (results.length === 1 ? results[0] : undefined);
    if (target === undefined) {
        return;
    }
    selectLineProduct(line, target);
    // One Enter is all the row asks for: when the query names one product,
    // the line goes straight into the table instead of stopping at the pick.
    if (line.unit_id !== null) {
        await nextTick();
        commitEntry();
    }
}

// Customer combobox: client-side filter over
// the customers prop by name, code or mobile.
// New customers from the quick-add modal are
// appended locally and selected at once.
const customerQuery = ref(
    props.customers.find((customer) => customer.id === form.customer_id)?.name ?? "",
);
const customerOpen = ref(false);
const customerActive = ref(-1);

function onCustomerKeydown(event: KeyboardEvent): void {
    if (isComboboxNavKey(event.key)) {
        event.preventDefault();
        customerOpen.value = true;
        customerActive.value = nextActiveIndex(
            customerActive.value,
            filteredCustomers.value.length,
            event.key,
        );
    } else if (event.key === "Enter" && customerOpen.value && customerActive.value >= 0) {
        event.preventDefault();
        const customer = filteredCustomers.value[customerActive.value];
        if (customer) {
            selectCustomer(customer);
        }
    } else if (event.key === "Escape") {
        customerOpen.value = false;
    }
}
const extraCustomers = ref<
    {
        id: number;
        name: string;
        code: string;
        is_walk_in: boolean;
        phone: string | null;
        credit_limit?: string | null;
        payment_terms_days?: number | null;
    }[]
>([]);
const allCustomers = computed(() => [...props.customers, ...extraCustomers.value]);

const filteredCustomers = computed(() => {
    const query = customerQuery.value.trim().toLowerCase();
    if (query === "") {
        return allCustomers.value;
    }
    return allCustomers.value.filter(
        (customer) =>
            customer.name.toLowerCase().includes(query) ||
            (customer.phone ?? "").toLowerCase().includes(query) ||
            customer.code.toLowerCase().includes(query),
    );
});

const selectedCustomer = computed(
    () => allCustomers.value.find((customer) => customer.id === form.customer_id) ?? null,
);

const isWalkIn = computed(() => selectedCustomer.value?.is_walk_in === true);

function selectCustomer(customer: { id: number; name: string }): void {
    form.customer_id = customer.id;
    customerQuery.value = customer.name;
    customerOpen.value = false;
    customerActive.value = -1;
}

function onCustomerBlur(): void {
    window.setTimeout(() => {
        customerOpen.value = false;
        customerQuery.value = selectedCustomer.value?.name ?? "";
    }, 150);
}

// A walk-in customer may pay in full (cash
// tab) or in several legs (partial tab), but
// never on credit: only the credit tab is
// disabled for them, and the form switches
// back to cash if it was selected.
watch(isWalkIn, (walkIn) => {
    if (walkIn && form.payment_type === "credit") {
        form.payment_type = "cash";
    }
});

// Due date (Batch E): shown for credit/partial, defaulted
// from the customer's payment terms (today + terms days)
// until the user edits it by hand; a stored date counts as
// edited. Cash invoices send no due date.
const dueDateEdited = ref(Boolean(props.invoice?.due_date));
const paymentTermsDays = computed(() => selectedCustomer.value?.payment_terms_days ?? null);

function defaultDueDate(): string {
    const days = paymentTermsDays.value;
    if (days === null || days === undefined) {
        return "";
    }
    const date = new Date();
    date.setDate(date.getDate() + Number(days));
    return date.toISOString().slice(0, 10);
}

watch(
    [() => form.payment_type, () => form.customer_id],
    () => {
        if (form.payment_type !== "cash" && !dueDateEdited.value) {
            form.due_date = defaultDueDate();
        }
    },
    { immediate: true },
);

// Quick-add customer modal: posts JSON to the
// customers store route and selects the
// created customer. The credit limit starts
// at the business default (sent by the
// controller as default_customer_credit_limit).
const customerModalOpen = ref(false);
const newCustomerForm = ref({
    name: "",
    phone: "",
    credit_limit: String(props.default_customer_credit_limit ?? "50000"),
});
const newCustomerError = ref<string | null>(null);
const creatingCustomer = ref(false);

async function createCustomer(): Promise<void> {
    if (newCustomerForm.value.name.trim() === "" || creatingCustomer.value) {
        return;
    }
    creatingCustomer.value = true;
    newCustomerError.value = null;
    try {
        const response = await fetch(`/businesses/${props.business.id}/parties/customers`, {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                Accept: "application/json",
                "X-XSRF-TOKEN": csrfToken(),
            },
            body: JSON.stringify({
                name: newCustomerForm.value.name.trim(),
                phone: newCustomerForm.value.phone.trim(),
                credit_limit: newCustomerForm.value.credit_limit,
            }),
        });
        if (!response.ok) {
            newCustomerError.value = await firstError(response);
            return;
        }
        const data = (await response.json()) as {
            id: number;
            name: string;
            phone: string | null;
            credit_limit: string;
        };
        extraCustomers.value.push({
            id: data.id,
            name: data.name,
            code: "",
            is_walk_in: false,
            phone: data.phone,
        });
        form.customer_id = data.id;
        customerQuery.value = data.name;
        customerModalOpen.value = false;
        newCustomerForm.value = {
            name: "",
            phone: "",
            credit_limit: String(props.default_customer_credit_limit ?? "50000"),
        };
    } catch {
        newCustomerError.value = trans("sales.scan_error");
    } finally {
        creatingCustomer.value = false;
    }
}

// Payment: cash pays the total in full (no
// credit check), credit pays nothing now,
// partial pays an amount strictly between 0
// and the total. The due date defaults from
// the customer's terms and stays editable.
const totalNumber = computed(() => Number(preview.value?.total ?? 0));
const splitsTotal = computed(() =>
    form.splits.reduce((sum, split) => sum + Number(split.amount || 0), 0),
);
const paidNumber = computed(() =>
    form.splits.length > 0
        ? splitsTotal.value
        : form.payment_type === "cash"
          ? totalNumber.value
          : form.payment_type === "partial"
            ? Number(form.paid_amount || 0)
            : 0,
);
const remainingBalance = computed(() => totalNumber.value - paidNumber.value);

// A walk-in pays in cash mode, where the whole total counts as paid
// until a split exists — which left the split block with a remaining
// of zero and no way to add its first leg. The split block therefore
// starts from the full total in cash mode and then follows the split
// sum exactly like every other payment type, so what the form shows is
// what the server will post.
const splitRemaining = computed(() =>
    form.splits.length > 0
        ? remainingBalance.value
        : form.payment_type === "cash"
          ? totalNumber.value
          : remainingBalance.value,
);

// A walk-in may pay with several methods but may never carry a
// balance: the legs must cover the invoice, and the server refuses a
// walk-in remainder too.
const walkInSplitsShort = computed(
    () => isWalkIn.value && form.splits.length > 0 && splitsTotal.value < totalNumber.value,
);
// On the partial tab a walk-in still owes
// nothing at the end: the legs must cover
// the whole invoice, so a typed paid amount
// below the total (or no legs at all) leaves
// a credit remainder the server refuses.
const walkInPartialShort = computed(
    () =>
        isWalkIn.value && form.payment_type === "partial" && splitsTotal.value < totalNumber.value,
);
const partialValid = computed(() => {
    if (form.payment_type !== "partial") {
        return true;
    }

    // Legs are the paid amount once any exist: covering the whole invoice
    // from several places is a valid partial-tab entry, not an invalid one.
    if (isWalkIn.value) {
        return form.splits.length > 0 && splitsTotal.value === totalNumber.value;
    }

    if (form.splits.length > 0) {
        return splitsTotal.value > 0 && splitsTotal.value <= totalNumber.value;
    }

    return Number(form.paid_amount || 0) > 0 && Number(form.paid_amount || 0) < totalNumber.value;
});

// The pricing preview (F8.1): display only,
// debounced 400ms after every change. A line
// without a product/unit cannot be priced, so
// the preview waits for one.
const preview = ref<Preview | null>(null);

// A brand-new invoice has nothing to price yet, so the preview stays
// null and every total used to render as a dash. On an empty invoice
// the honest number is zero; a dash is kept only for a real preview
// that has not come back yet.
function previewMoney(value: string | number | null | undefined): string {
    if (preview.value === null) {
        return form.lines.length === 0 ? money("0") : "—";
    }

    return money(value ?? null);
}
const previewError = ref<string | null>(null);
const previewErrorText = ref<string | null>(null);
let previewTimer: ReturnType<typeof setTimeout> | null = null;

function csrfToken(): string {
    const match = document.cookie.split("; ").find((part) => part.startsWith("XSRF-TOKEN="));
    return match !== undefined ? decodeURIComponent(match.slice("XSRF-TOKEN=".length)) : "";
}

async function fetchPreview(): Promise<void> {
    if (
        form.lines.length === 0 ||
        form.lines.some((line) => line.product_id === 0 || line.unit_id === null)
    ) {
        preview.value = null;
        previewError.value = null;
        previewErrorText.value = null;
        return;
    }
    try {
        const response = await fetch(`/businesses/${props.business.id}/sales/pricing/preview`, {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                Accept: "application/json",
                "X-XSRF-TOKEN": csrfToken(),
            },
            body: JSON.stringify({
                customer_id: form.customer_id,
                warehouse_id: form.warehouse_id,
                payment_type: form.payment_type,
                paid_amount: form.payment_type === "partial" ? form.paid_amount : null,
                lines: form.lines.map(linePayload),
                invoice_discount_type: form.invoice_discount_type,
                invoice_discount_value:
                    form.invoice_discount_value === "" ? "0" : form.invoice_discount_value,
                invoice_adjustment_direction: form.invoice_adjustment_direction,
                is_tax_inclusive: form.is_tax_inclusive,
                currency: form.currency,
                exchange_rate: form.exchange_rate === "" ? null : form.exchange_rate,
            }),
        });
        if (response.ok) {
            preview.value = (await response.json()) as Preview;
            previewError.value = null;
            previewErrorText.value = null;
        } else {
            preview.value = null;
            previewErrorText.value = await firstError(response);
        }
    } catch {
        preview.value = null;
        previewError.value = "sales.scan_error";
    }
}

// The server's first validation message (a
// price-floor or below-cost refusal) instead
// of the generic scan error.
async function firstError(response: Response): Promise<string> {
    try {
        const data = (await response.json()) as { errors?: Record<string, string[]> };
        const first = data.errors !== undefined ? Object.values(data.errors).flat()[0] : undefined;
        return first ?? trans("sales.scan_error");
    } catch {
        return trans("sales.scan_error");
    }
}

function schedulePreview(): void {
    if (previewTimer !== null) {
        clearTimeout(previewTimer);
    }
    previewTimer = setTimeout(() => void fetchPreview(), 400);
}

watch(
    [
        () => form.lines,
        () => form.customer_id,
        () => form.payment_type,
        () => form.paid_amount,
        () => form.invoice_discount_type,
        () => form.invoice_discount_value,
        () => form.invoice_adjustment_direction,
        () => form.is_tax_inclusive,
        () => form.currency,
        () => form.exchange_rate,
    ],
    () => schedulePreview(),
    { deep: true },
);

watch(
    () => form.warehouse_id,
    () => {
        [...form.lines, entry.value].forEach((line) => {
            // Availability was for the old warehouse.
            line.available_qty = null;
            if (line.product_id !== 0) {
                line.cable_roll_id = null;
                void fetchRolls(line);
            }
        });
        schedulePreview();
    },
);

// F14.6: changing the currency clears the
// explicit rate — the new currency takes the
// rate in force today unless the user types one.
watch(
    () => form.currency,
    (next, previous) => {
        if (next !== previous) {
            form.exchange_rate = "";
        }
    },
);

watch(
    () => form.customer_id,
    () => {
        [...form.lines, entry.value].forEach((line) => {
            line.use_last_price = false;
            void fetchLastPrice(line);
        });
    },
);

function onMethodUpdated(method: {
    payment_method_id: number | null;
    cash_account_id: number | null;
}): void {
    if (method.payment_method_id !== null) {
        form.payment_method_id = method.payment_method_id;
    }
    if (method.cash_account_id !== null) {
        form.cash_account_id = method.cash_account_id;
    }
}

function onSplitsUpdated(splits: typeof form.splits): void {
    form.splits = splits;
    if (splits.length === 0) {
        // Deleting every leg re-derives the state: back to cash in
        // full, not stuck on "partial" with a stale paid amount.
        form.paid_amount = "";
        form.payment_type = "cash";
        return;
    }
    form.paid_amount = String(splitsTotal.value);
    // A walk-in keeps the tab they chose (cash
    // or partial legs); short legs are shown as
    // a remainder to cover, never as credit.
    if (!isWalkIn.value) {
        form.payment_type = remainingBalance.value <= 0 ? "cash" : "partial";
    }
}

function lineBelowCost(index: number): boolean {
    return preview.value?.warnings.some((warning) => warning.line_index === index) ?? false;
}

// Price protection (F8.5): a preview violation
// needs a manager's login + reason before the
// invoice saves. An approval covers one save.
const approvalOpen = ref(false);
const approvalForm = ref({ approver_email: "", approver_password: "", reason: "" });
const pendingAction = ref<"draft" | "post">("draft");
const pendingPrint = ref(false);
const submitError = ref<string | null>(null);
const errorsSummary = ref<HTMLElement | null>(null);

function submitApproval(): void {
    form.approval = { ...approvalForm.value };
    approvalOpen.value = false;
    submit(pendingAction.value, pendingPrint.value);
}

function submit(action: "draft" | "post", printAfter = false): void {
    if (form.processing) {
        return;
    }
    // An item still sitting in the entry row
    // joins the table first — never silently
    // dropped from the saved invoice.
    if (entry.value.product_id !== 0 && !commitEntry(false)) {
        return;
    }
    if (action === "post" && walkInSplitsShort.value) {
        submitError.value = trans("sales.walkin_splits_must_cover");
        return;
    }
    if (walkInPartialShort.value) {
        submitError.value = trans("sales.walkin_partial_must_cover");
        return;
    }
    if (action === "post" && form.payment_type === "partial" && !partialValid.value) {
        submitError.value = trans("sales.partial_amount_invalid");
        return;
    }
    submitError.value = null;
    if (preview.value !== null && preview.value.violations.length > 0 && form.approval === null) {
        pendingAction.value = action;
        pendingPrint.value = printAfter;
        approvalOpen.value = true;
        return;
    }
    form.submit_action = action;
    // Post-and-print: pre-open the tab inside
    // the click (popup blockers), then point it
    // at the posted invoice's print page once
    // the submit lands on the show page.
    const printWindow = printAfter ? window.open("", "_blank") : null;
    const options = {
        preserveScroll: true,
        onSuccess: (successPage: { props: Record<string, unknown> }) => {
            if (printWindow !== null) {
                const invoice = successPage.props.invoice as { id?: number } | undefined;
                const invoiceId = invoice?.id ?? props.invoice?.id;
                if (invoiceId !== undefined) {
                    printWindow.location.href = `/businesses/${props.business.id}/sales/invoices/${invoiceId}/print`;
                } else {
                    printWindow.close();
                }
            }
        },
        onError: () => {
            printWindow?.close();
            // An approval covers one save: clear it
            // so a retry reopens the approval modal
            // instead of resending a refused login.
            form.approval = null;
            void nextTick(() =>
                errorsSummary.value?.scrollIntoView({ behavior: scrollBehavior(), block: "start" }),
            );
        },
    };
    if (props.invoice !== null) {
        form.put(`/businesses/${props.business.id}/sales/invoices/${props.invoice.id}`, options);
    } else {
        form.post(`/businesses/${props.business.id}/sales/invoices`, options);
    }
}

// Keyboard: F2 focuses the first empty line's
// search, Ctrl+S saves a draft, Ctrl+Enter posts.
function onKeydown(event: KeyboardEvent): void {
    if (approvalOpen.value || customerModalOpen.value) {
        return;
    }
    if (event.key === "F2") {
        event.preventDefault();
        focusEntrySearch();
    } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "s") {
        event.preventDefault();
        submit("draft");
    } else if ((event.ctrlKey || event.metaKey) && event.key === "Enter") {
        event.preventDefault();
        submit("post");
    }
}

onMounted(() => window.addEventListener("keydown", onKeydown));
onUnmounted(() => window.removeEventListener("keydown", onKeydown));

// Load rolls + last prices for pre-filled
// lines (draft edit) and price the form.
form.lines.forEach((line) => {
    if (line.product_id !== 0) {
        void fetchRolls(line);
        void fetchLastPrice(line);
    }
});
void fetchPreview();
</script>

<template>
    <AppLayout>
        <form
            class="bg-surface-alt mx-auto flex max-w-7xl flex-col gap-4 p-4 pb-44 md:pb-4"
            novalidate
            @submit.prevent="submit('draft')"
        >
            <!-- Sticky action bar: title, draft badge, grand total, actions. -->
            <div
                class="border-line bg-surface fixed inset-x-0 bottom-0 z-30 flex flex-wrap items-center gap-2 border-t px-3 py-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] shadow-[0_-6px_16px_rgba(15,23,42,0.12)] md:sticky md:inset-auto md:top-14 md:z-10 md:rounded-xl md:border md:px-4 md:py-3 md:pb-3 md:shadow-sm"
            >
                <h1 class="text-base font-bold md:text-xl">
                    {{
                        props.invoice !== null ? $t("sales.edit_invoice_title") : $t("sales.create")
                    }}
                </h1>
                <span
                    class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800"
                >
                    {{ $t("sales.draft") }}
                </span>
                <span
                    v-if="props.invoice?.document_number"
                    class="text-sm text-slate-500"
                    dir="ltr"
                >
                    {{ props.invoice.document_number }}
                </span>
                <span class="ms-auto text-sm font-bold md:text-base">
                    {{ $t("sales.grand_total") }}: {{ previewMoney(preview?.total) }}
                </span>
                <button
                    type="button"
                    class="flex-1 rounded-lg border border-slate-300 px-2 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50 md:flex-none md:px-4 md:py-2 md:text-sm"
                    :disabled="form.processing"
                    @click="submit('draft')"
                >
                    {{ $t("sales.save_as_draft") }}
                </button>
                <button
                    type="button"
                    class="flex-1 rounded-lg border border-slate-900 px-2 py-1.5 text-xs font-medium text-slate-900 hover:bg-slate-50 disabled:opacity-50 md:flex-none md:px-4 md:py-2 md:text-sm"
                    :disabled="form.processing"
                    @click="submit('post')"
                >
                    {{ $t("sales.save_and_post") }}
                </button>
                <button
                    type="button"
                    class="flex flex-1 items-center gap-1.5 rounded-lg bg-slate-900 px-2 py-1.5 text-xs font-medium text-white hover:bg-slate-800 disabled:opacity-50 md:flex-none md:px-4 md:py-2 md:text-sm"
                    :disabled="form.processing"
                    @click="submit('post', true)"
                >
                    <Printer class="h-4 w-4" />
                    {{ $t("sales.post_and_print") }}
                </button>
            </div>

            <!-- Error summary (field errors also render beside their fields). -->
            <div
                v-if="errorEntries.length > 0"
                ref="errorsSummary"
                data-form-errors
                class="rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800"
                role="alert"
            >
                <p class="font-semibold">{{ $t("sales.errors_summary") }}</p>
                <ul class="mt-1 list-inside list-disc">
                    <li v-for="[key, message] in errorEntries" :key="key">{{ message }}</li>
                </ul>
            </div>
            <p
                v-if="submitError"
                class="rounded-xl bg-red-50 px-4 py-2 text-sm text-red-700"
                role="alert"
            >
                {{ submitError }}
            </p>

            <!-- Header: customer first, then branch / warehouse / date / salesperson / price list. -->
            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="mb-3 text-base font-semibold">{{ $t("sales.invoice_data") }}</h2>
                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <div :class="labelClass">
                        <label for="sales-customer-search">{{ $t("sales.customer") }}</label>
                        <div class="flex items-start gap-2">
                            <div class="relative flex-1">
                                <Search
                                    class="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                                />
                                <input
                                    id="sales-customer-search"
                                    v-model="customerQuery"
                                    type="text"
                                    role="combobox"
                                    aria-autocomplete="list"
                                    aria-controls="sales-customer-listbox"
                                    :aria-expanded="customerOpen"
                                    :aria-activedescendant="
                                        customerActive >= 0 && filteredCustomers[customerActive]
                                            ? `sales-customer-option-${filteredCustomers[customerActive].id}`
                                            : undefined
                                    "
                                    :placeholder="$t('sales.customer_search_placeholder')"
                                    :class="[inputClass, 'ps-9']"
                                    @input="
                                        customerOpen = true;
                                        customerActive = -1;
                                    "
                                    @keydown="onCustomerKeydown"
                                    @focus="customerOpen = true"
                                    @blur="onCustomerBlur"
                                />
                                <ul
                                    v-if="customerOpen && filteredCustomers.length > 0"
                                    id="sales-customer-listbox"
                                    role="listbox"
                                    class="absolute z-30 mt-1 max-h-72 w-full overflow-auto rounded-lg border border-slate-300 bg-white shadow-lg"
                                >
                                    <li
                                        v-for="(customer, customerIndex) in filteredCustomers"
                                        :id="`sales-customer-option-${customer.id}`"
                                        :key="customer.id"
                                        role="option"
                                        :aria-selected="customerIndex === customerActive"
                                    >
                                        <button
                                            type="button"
                                            tabindex="-1"
                                            class="w-full px-3 py-2 text-start text-sm hover:bg-slate-50"
                                            :class="
                                                customerIndex === customerActive
                                                    ? 'bg-brand-soft'
                                                    : ''
                                            "
                                            @mousedown.prevent="selectCustomer(customer)"
                                        >
                                            {{ customer.name }}
                                            <span v-if="customer.is_walk_in" class="text-slate-500">
                                                ({{ $t("sales.walk_in_customer") }})
                                            </span>
                                            <span
                                                v-if="customer.code"
                                                class="text-slate-500"
                                                dir="ltr"
                                            >
                                                · {{ customer.code }}
                                            </span>
                                            <span
                                                v-if="customer.phone"
                                                class="text-slate-500"
                                                dir="ltr"
                                            >
                                                · {{ customer.phone }}
                                            </span>
                                        </button>
                                    </li>
                                </ul>
                            </div>
                            <button
                                type="button"
                                class="shrink-0 rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="customerModalOpen = true"
                            >
                                {{ $t("sales.new_customer") }}
                            </button>
                        </div>
                        <p
                            v-if="fieldError('customer_id')"
                            class="text-sm font-normal text-red-700"
                        >
                            {{ fieldError("customer_id") }}
                        </p>
                        <!-- Balance / credit / overdue strip under the customer. -->
                        <p
                            v-if="preview?.credit"
                            class="flex flex-wrap gap-x-3 text-sm font-normal text-slate-600"
                        >
                            <span>
                                {{ $t("sales.customer_balance") }}:
                                <strong>{{ money(preview.credit.outstanding) }}</strong>
                            </span>
                            <span>
                                {{ $t("sales.credit_position_limit") }}:
                                {{ money(preview.credit.limit) }}
                            </span>
                            <span
                                v-if="Number(preview.credit.overdue_outstanding) > 0"
                                class="font-medium text-red-700"
                            >
                                {{ $t("sales.credit_position_overdue") }}:
                                {{ money(preview.credit.overdue_outstanding) }}
                            </span>
                        </p>
                    </div>

                    <label :class="labelClass">
                        {{ $t("sales.branch") }}
                        <select v-model="form.branch_id" :class="inputClass">
                            <option :value="null">—</option>
                            <option
                                v-for="branch in props.branches"
                                :key="branch.id"
                                :value="branch.id"
                            >
                                {{ localizedName(branch, locale) }}
                            </option>
                        </select>
                        <span
                            v-if="fieldError('branch_id')"
                            class="text-sm font-normal text-red-700"
                        >
                            {{ fieldError("branch_id") }}
                        </span>
                    </label>

                    <label :class="labelClass">
                        {{ $t("sales.warehouse") }}
                        <select v-model="form.warehouse_id" :class="inputClass">
                            <option :value="null">—</option>
                            <option
                                v-for="warehouse in props.warehouses"
                                :key="warehouse.id"
                                :value="warehouse.id"
                            >
                                {{ warehouse.name }}
                            </option>
                        </select>
                        <span
                            v-if="fieldError('warehouse_id')"
                            class="text-sm font-normal text-red-700"
                        >
                            {{ fieldError("warehouse_id") }}
                        </span>
                    </label>

                    <div :class="labelClass">
                        <span>{{ $t("sales.invoice_date") }}</span>
                        <span class="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-600">
                            {{ invoiceDateText }}
                        </span>
                    </div>

                    <label :class="labelClass">
                        {{ $t("sales.salesperson") }}
                        <select v-model="form.salesperson_id" :class="inputClass">
                            <option :value="null">—</option>
                            <option
                                v-for="person in props.salespeople"
                                :key="person.id"
                                :value="person.id"
                            >
                                {{ person.name }}
                            </option>
                        </select>
                        <span
                            v-if="fieldError('salesperson_id')"
                            class="text-sm font-normal text-red-700"
                        >
                            {{ fieldError("salesperson_id") }}
                        </span>
                    </label>

                    <div :class="labelClass">
                        <span>{{ $t("sales.price_list") }}</span>
                        <span class="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-600">
                            {{ preview?.price_list.name ?? "—" }}
                        </span>
                    </div>
                </div>
            </section>

            <!-- Entry row + invoice items table: search/edit above, Enter drops the line below. No scroll containers anywhere here. -->
            <div class="flex flex-wrap items-center gap-3 px-1">
                <span class="text-xs text-slate-500">{{ $t("sales.entry_hint") }}</span>
                <span class="text-xs text-slate-500">{{ $t("sales.shortcuts_hint") }}</span>
                <span class="ms-auto text-xs text-slate-500">
                    {{
                        form.is_tax_inclusive
                            ? $t("sales.tax_inclusive_hint")
                            : $t("sales.tax_exclusive_hint")
                    }}
                </span>
            </div>
            <section class="card-surface px-4 py-4">
                <h2 class="mb-3 text-base font-bold">{{ $t("sales.add_item") }}</h2>
                <p v-if="fieldError('lines')" class="mb-2 text-sm text-red-700" role="alert">
                    {{ fieldError("lines") }}
                </p>
                <p
                    v-if="editingIndex !== null"
                    class="mb-2 flex flex-wrap items-center gap-2 rounded bg-amber-50 px-2 py-1 text-sm text-amber-800"
                >
                    {{ $t("sales.entry_editing") }}
                    <button
                        type="button"
                        class="rounded border border-amber-300 px-2 py-0.5 text-xs font-medium hover:bg-amber-100"
                        @click="cancelEdit"
                    >
                        {{ $t("sales.entry_cancel_edit") }}
                    </button>
                </p>

                <!-- Entry panel -->
                <div @keydown.enter.prevent="commitEntry()">
                    <div
                        class="grid grid-cols-2 items-start gap-3 md:grid-cols-[2fr_1fr_1fr_1fr_1fr]"
                    >
                        <div class="col-span-2 md:col-span-1">
                            <label :class="cellLabelClass" for="sales-item-search">
                                {{ $t("sales.item") }}
                            </label>
                            <div class="relative">
                                <Search
                                    class="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                                />
                                <input
                                    id="sales-item-search"
                                    :ref="(el) => setSearchInput(entry._uid, el)"
                                    :value="lineQuery(entry)"
                                    type="text"
                                    role="combobox"
                                    aria-autocomplete="list"
                                    aria-controls="sales-item-listbox"
                                    :aria-expanded="Boolean(lineSearchOpen[entry._uid])"
                                    :aria-activedescendant="
                                        (lineActive[entry._uid] ?? -1) >= 0 &&
                                        (lineResults[entry._uid] ?? [])[
                                            lineActive[entry._uid] ?? -1
                                        ]
                                            ? `sales-item-option-${(lineResults[entry._uid] ?? [])[lineActive[entry._uid] ?? -1].id}`
                                            : undefined
                                    "
                                    :placeholder="$t('sales.product_search_placeholder')"
                                    :class="[inputClass, 'ps-9']"
                                    @input="onLineSearchInput(entry, $event)"
                                    @keydown="onLineSearchKeydown(entry, $event)"
                                    @keydown.enter.stop.prevent="void onLineSearchEnter(entry)"
                                    @focus="
                                        () => {
                                            if ((lineResults[entry._uid] ?? []).length > 0) {
                                                lineSearchOpen[entry._uid] = true;
                                            }
                                        }
                                    "
                                    @blur="onLineSearchBlur(entry)"
                                />
                                <ul
                                    v-if="
                                        lineSearchOpen[entry._uid] &&
                                        (lineResults[entry._uid] ?? []).length > 0
                                    "
                                    id="sales-item-listbox"
                                    role="listbox"
                                    class="border-brand-200 absolute z-30 mt-1 max-h-72 w-full min-w-64 overflow-auto rounded-lg border bg-white shadow-lg"
                                >
                                    <li
                                        v-for="(product, productIndex) in lineResults[entry._uid]"
                                        :id="`sales-item-option-${product.id}`"
                                        :key="product.id"
                                        role="option"
                                        :aria-selected="
                                            productIndex === (lineActive[entry._uid] ?? -1)
                                        "
                                    >
                                        <button
                                            type="button"
                                            tabindex="-1"
                                            class="hover:bg-brand-soft w-full px-3 py-2 text-start text-sm"
                                            :class="
                                                productIndex === (lineActive[entry._uid] ?? -1)
                                                    ? 'bg-brand-soft'
                                                    : ''
                                            "
                                            @mousedown.prevent="selectLineProduct(entry, product)"
                                        >
                                            <span class="font-medium">{{
                                                localizedName(product, locale)
                                            }}</span>
                                            <span class="block text-xs text-slate-500">
                                                <span dir="ltr">{{ product.sku }}</span>
                                                <span v-if="product.barcode" dir="ltr">
                                                    · {{ product.barcode }}
                                                </span>
                                                <span v-if="product.unit_price !== ''">
                                                    · {{ money(product.unit_price) }}
                                                </span>
                                                <span v-if="product.available_qty !== null">
                                                    · {{ $t("sales.product_available") }}:
                                                    {{ qtyText(product.available_qty) }}
                                                </span>
                                            </span>
                                        </button>
                                    </li>
                                </ul>
                            </div>
                            <p v-if="entry.sku" class="mt-0.5 text-xs text-slate-500" dir="ltr">
                                {{ entry.sku }}
                            </p>
                        </div>

                        <div>
                            <span :class="cellLabelClass">{{ $t("sales.unit") }}</span>
                            <select
                                v-model="entry.unit_id"
                                :class="inputClass"
                                :aria-label="$t('sales.unit')"
                                @change="onLineOptionChange(entry)"
                            >
                                <option :value="null">—</option>
                                <option
                                    v-for="unit in unitsFor(entry.product_id)"
                                    :key="unit.unit_id"
                                    :value="unit.unit_id"
                                >
                                    {{ unit.unit_name }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <span :class="cellLabelClass">{{ $t("sales.quantity") }}</span>
                            <input
                                ref="entryQtyInput"
                                v-model="entry.unit_quantity"
                                type="text"
                                inputmode="decimal"
                                :class="inputClass"
                                :aria-label="$t('sales.quantity')"
                                @focus="($event.target as HTMLInputElement).select()"
                            />
                        </div>

                        <div>
                            <span :class="cellLabelClass">
                                {{ $t("sales.available_in_warehouse") }}
                            </span>
                            <span
                                class="block rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                :class="
                                    quantityOverAvailable(entry)
                                        ? 'font-semibold text-red-700'
                                        : 'text-slate-600'
                                "
                            >
                                {{ qtyText(entry.available_qty) }}
                            </span>
                            <p v-if="quantityOverAvailable(entry)" class="text-xs text-red-700">
                                {{ $t("sales.quantity_over_available") }}
                            </p>
                        </div>

                        <div>
                            <span :class="cellLabelClass">{{ $t("sales.unit_price") }}</span>
                            <input
                                v-if="props.canEditPrice === true"
                                :value="priceDisplay(entry)"
                                type="text"
                                inputmode="decimal"
                                :class="inputClass"
                                :aria-label="$t('sales.unit_price')"
                                @input="onPriceInput(entry, $event)"
                                @focus="($event.target as HTMLInputElement).select()"
                            />
                            <span
                                v-else
                                class="block rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium"
                            >
                                {{ money(entry.lookup_price) }}
                            </span>
                            <p class="mt-0.5 text-xs text-slate-500">
                                <template v-if="entry.price_edited">
                                    {{ $t("sales.manual_price") }}
                                </template>
                                <template v-else-if="entry.use_last_price">
                                    {{ $t("sales.last_price_applied") }}
                                </template>
                            </p>
                        </div>
                    </div>
                    <div
                        class="mt-3 grid grid-cols-2 items-start gap-3 md:grid-cols-[auto_1fr_1fr_1fr_auto]"
                    >
                        <div>
                            <span :class="cellLabelClass">
                                {{ $t("sales.discount_or_addition") }}
                            </span>
                            <div
                                class="flex flex-wrap overflow-hidden rounded-lg border border-slate-300"
                            >
                                <button
                                    type="button"
                                    class="px-3 py-2 text-sm"
                                    :class="
                                        entry.adjustment_direction === 'discount'
                                            ? 'bg-money-in-solid font-semibold text-white'
                                            : 'bg-white text-slate-600 hover:bg-slate-50'
                                    "
                                    @click="entry.adjustment_direction = 'discount'"
                                >
                                    {{ $t("sales.adjustment_discount") }}
                                </button>
                                <button
                                    type="button"
                                    class="px-3 py-2 text-sm"
                                    :class="
                                        entry.adjustment_direction === 'addition'
                                            ? 'bg-money-warn-solid font-semibold text-white'
                                            : 'bg-white text-slate-600 hover:bg-slate-50'
                                    "
                                    @click="entry.adjustment_direction = 'addition'"
                                >
                                    {{ $t("sales.adjustment_addition") }}
                                </button>
                            </div>
                        </div>
                        <div>
                            <span :class="cellLabelClass">{{ $t("sales.line_adjustment") }}</span>
                            <div class="flex">
                                <input
                                    v-model="entry.discount_value"
                                    type="text"
                                    inputmode="decimal"
                                    :class="[inputClass, 'rounded-e-none']"
                                    :aria-label="$t('sales.line_adjustment')"
                                    @focus="($event.target as HTMLInputElement).select()"
                                />
                                <div
                                    class="flex shrink-0 overflow-hidden rounded-e-lg border border-s-0 border-slate-300"
                                >
                                    <button
                                        type="button"
                                        class="px-2 text-sm"
                                        :class="
                                            entry.discount_type === 'percent'
                                                ? 'bg-ink font-semibold text-white'
                                                : 'bg-white text-slate-600 hover:bg-slate-50'
                                        "
                                        :aria-label="$t('sales.discount_type_percent')"
                                        @click="entry.discount_type = 'percent'"
                                    >
                                        {{ $t("sales.discount_percent_short") }}
                                    </button>
                                    <button
                                        type="button"
                                        class="px-2 text-sm"
                                        :class="
                                            entry.discount_type === 'amount'
                                                ? 'bg-ink font-semibold text-white'
                                                : 'bg-white text-slate-600 hover:bg-slate-50'
                                        "
                                        :aria-label="$t('sales.discount_type_amount')"
                                        @click="entry.discount_type = 'amount'"
                                    >
                                        {{ $t("sales.discount_amount_short") }}
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div>
                            <span :class="cellLabelClass">{{ $t("sales.tax") }} %</span>
                            <span
                                class="block rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-600"
                            >
                                —
                            </span>
                        </div>
                        <div>
                            <span :class="cellLabelClass">{{ $t("sales.line_total") }}</span>
                            <span
                                class="bg-brand-soft text-brand-ink block rounded-lg px-3 py-2 text-base font-bold"
                            >
                                {{ entry.product_id !== 0 ? money(String(entryLineTotal)) : "—" }}
                            </span>
                        </div>
                        <div class="col-span-2 md:col-span-1">
                            <span :class="cellLabelClass">&nbsp;</span>
                            <button
                                type="button"
                                class="bg-brand-700 hover:bg-brand-ink w-full rounded-lg px-4 py-2.5 text-sm font-semibold whitespace-nowrap text-white md:w-auto md:py-2"
                                @click="commitEntry()"
                            >
                                {{ $t("sales.add_to_invoice") }}
                            </button>
                        </div>
                    </div>

                    <p v-if="entryError" class="mt-2 text-sm text-red-700" role="alert">
                        {{ entryError }}
                    </p>

                    <!-- Entry sub-row: variant / cable roll / last price -->
                    <div
                        v-if="
                            variantsFor(entry.product_id).length > 0 ||
                            rollsFor(entry).length > 0 ||
                            entry.cable_roll_id !== null ||
                            lastPrices[entry._uid]
                        "
                        class="border-brand-200 mt-2 flex flex-wrap items-end gap-3 border-t pt-2"
                    >
                        <label
                            v-if="variantsFor(entry.product_id).length > 0"
                            class="flex flex-col gap-1 text-sm font-medium text-slate-700"
                        >
                            {{ $t("sales.variant") }}
                            <select
                                v-model="entry.variant_id"
                                :class="[inputClass, 'w-48']"
                                @change="onLineOptionChange(entry)"
                            >
                                <option :value="null">—</option>
                                <option
                                    v-for="variant in variantsFor(entry.product_id)"
                                    :key="variant.id"
                                    :value="variant.id"
                                >
                                    {{ variant.name }}
                                </option>
                            </select>
                        </label>

                        <label
                            v-if="rollsFor(entry).length > 0 || entry.cable_roll_id !== null"
                            class="flex flex-col gap-1 text-sm font-medium text-slate-700"
                        >
                            {{ $t("sales.cable_roll") }}
                            <select v-model="entry.cable_roll_id" :class="[inputClass, 'w-48']">
                                <option :value="null">—</option>
                                <option
                                    v-for="roll in rollsFor(entry)"
                                    :key="roll.id"
                                    :value="roll.id"
                                >
                                    {{ roll.roll_code }} ({{ qtyText(roll.remaining_length_m) }})
                                </option>
                            </select>
                        </label>

                        <p
                            v-if="lastPrices[entry._uid]"
                            class="flex flex-wrap items-center gap-2 text-sm text-slate-600"
                        >
                            <span v-if="lastPrices[entry._uid]!.last !== null">
                                {{ $t("sales.last_price") }}:
                                {{ money(lastPrices[entry._uid]!.last!.unit_price) }}
                                ({{ lastPrices[entry._uid]!.last!.date }}،
                                {{ $t("sales.quantity") }}:
                                {{ qtyText(lastPrices[entry._uid]!.last!.unit_quantity) }}) ·
                                {{ $t("sales.last_price_average") }}:
                                {{ money(lastPrices[entry._uid]!.average) }}
                            </span>
                            <span v-else>{{ $t("sales.last_price_none") }}</span>
                            <button
                                v-if="
                                    lastPrices[entry._uid]!.last !== null && !entry.use_last_price
                                "
                                type="button"
                                class="rounded-lg border border-slate-300 px-2 py-1 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="applyLastPrice(entry)"
                            >
                                {{ $t("sales.last_price_apply") }}
                            </button>
                            <span
                                v-if="entry.use_last_price"
                                class="bg-brand-soft text-brand-ink rounded px-2 py-1 font-medium"
                            >
                                {{ $t("sales.last_price_applied") }}
                            </span>
                            <button
                                v-if="entry.use_last_price"
                                type="button"
                                class="rounded-lg border border-slate-300 px-2 py-1 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="clearLastPrice(entry)"
                            >
                                {{ $t("sales.last_price_clear") }}
                            </button>
                        </p>
                    </div>
                </div>
            </section>

            <!-- Table card -->
            <section class="card-surface px-4 py-4">
                <h3 class="mb-2 text-sm font-bold">{{ $t("sales.invoice_items") }}</h3>
                <p
                    v-if="form.lines.length === 0"
                    class="border-line bg-surface-alt rounded-lg border border-dashed px-3 py-4 text-center text-sm text-slate-500"
                >
                    {{ $t("sales.invoice_items_empty") }}
                </p>
                <div v-if="form.lines.length > 0" class="hidden md:block">
                    <table
                        class="border-line no-mobile-scroll w-full table-fixed border-collapse border text-sm"
                    >
                        <thead>
                            <tr class="bg-brand-700 text-white">
                                <th class="w-[9%] px-2 py-2.5 text-start font-bold">
                                    {{ $t("sales.actions") }}
                                </th>
                                <th class="w-[4%] px-2 py-2.5 text-start font-bold">#</th>
                                <th class="w-[11%] px-2 py-2.5 text-start font-bold">
                                    {{ $t("sales.product_code") }}
                                </th>
                                <th class="w-[22%] px-2 py-2.5 text-start font-bold">
                                    {{ $t("sales.product_name") }}
                                </th>
                                <th class="w-[10%] px-2 py-2.5 text-start font-bold">
                                    {{ $t("sales.unit_price") }}
                                </th>
                                <th class="w-[8%] px-2 py-2.5 text-start font-bold">
                                    {{ $t("sales.quantity") }}
                                </th>
                                <th class="w-[10%] px-2 py-2.5 text-start font-bold">
                                    {{ $t("sales.line_total") }}
                                </th>
                                <th class="w-[9%] px-2 py-2.5 text-start font-bold">
                                    {{ $t("sales.warehouse") }}
                                </th>
                                <th class="w-[9%] px-2 py-2.5 text-start font-bold">
                                    {{ $t("sales.line_adjustment") }}
                                </th>
                                <th class="w-[8%] px-2 py-2.5 text-start font-bold">
                                    {{ $t("sales.tax") }}
                                </th>
                                <th class="w-[10%] px-2 py-2.5 text-start font-bold">
                                    {{ $t("sales.line_final") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(line, index) in form.lines"
                                :key="line._uid"
                                class="border-line border-b align-top"
                                :class="
                                    lineBelowCost(index)
                                        ? 'bg-red-50/60'
                                        : index % 2 === 1
                                          ? 'bg-surface-alt'
                                          : 'bg-white'
                                "
                            >
                                <td class="px-2 py-2">
                                    <div class="flex gap-1">
                                        <button
                                            type="button"
                                            class="border-line text-brand-700 hover:bg-brand-soft rounded border p-1.5"
                                            :title="$t('sales.edit_line')"
                                            :aria-label="$t('sales.edit_line')"
                                            @click="editRow(index)"
                                        >
                                            <Pencil class="h-4 w-4" />
                                        </button>
                                        <button
                                            type="button"
                                            class="text-money-out rounded border border-red-200 p-1.5 hover:bg-red-50"
                                            :title="$t('sales.delete_line')"
                                            :aria-label="$t('sales.delete_line')"
                                            @click="deleteRow(index)"
                                        >
                                            <Trash2 class="h-4 w-4" />
                                        </button>
                                    </div>
                                </td>
                                <td class="px-2 py-2 break-words text-slate-500">
                                    {{ index + 1 }}
                                </td>
                                <td class="px-2 py-2 break-words" dir="ltr">
                                    {{ line.sku || "—" }}
                                </td>
                                <td class="px-2 py-2 font-medium break-words">
                                    {{ productName(line.product_id) }}
                                    <span
                                        v-if="lineBelowCost(index)"
                                        class="block text-xs font-normal text-red-700"
                                    >
                                        {{ $t("sales.below_cost_line") }}
                                    </span>
                                    <span
                                        v-if="lineError(index, 'product_id')"
                                        class="block text-xs font-normal text-red-700"
                                    >
                                        {{ lineError(index, "product_id") }}
                                    </span>
                                </td>
                                <td class="px-2 py-2 break-words">
                                    {{
                                        money(
                                            preview?.lines[index]?.unit_price ?? line.lookup_price,
                                        )
                                    }}
                                </td>
                                <td class="px-2 py-2 break-words">
                                    {{ qtyText(line.unit_quantity) }}
                                </td>
                                <td class="px-2 py-2 break-words">
                                    {{ money(preview?.lines[index]?.gross) }}
                                </td>
                                <td class="px-2 py-2 break-words text-slate-600">
                                    {{
                                        props.warehouses.find((w) => w.id === form.warehouse_id)
                                            ?.name ?? "—"
                                    }}
                                </td>
                                <td
                                    class="px-2 py-2 break-words"
                                    :class="
                                        line.adjustment_direction === 'addition'
                                            ? 'text-money-warn font-medium'
                                            : 'text-money-in'
                                    "
                                >
                                    {{ signedMoney(preview?.lines[index]?.line_discount) }}
                                    <span class="block text-xs text-slate-500">
                                        {{
                                            line.adjustment_direction === "addition"
                                                ? $t("sales.adjustment_addition")
                                                : $t("sales.adjustment_discount")
                                        }}
                                        {{ trimDecimal(line.discount_value)
                                        }}{{ line.discount_type === "percent" ? "%" : "" }}
                                    </span>
                                </td>
                                <td class="px-2 py-2 break-words">
                                    {{ money(preview?.lines[index]?.tax) }}
                                </td>
                                <td class="text-brand-ink px-2 py-2 font-bold break-words">
                                    {{ money(preview?.lines[index]?.line_total) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Phones: the same committed lines, rebuilt as cards.
                     An 11-column table-fixed layout has ~35px per column
                     at 390px wide, which is what broke the line rows on
                     a phone. md+ keeps the table. -->
                <div v-if="form.lines.length > 0" class="space-y-2 md:hidden">
                    <article
                        v-for="(line, index) in form.lines"
                        :key="`m-${line._uid}`"
                        class="line-card"
                        :class="lineBelowCost(index) ? 'line-card--warning' : ''"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-ink text-sm font-semibold">
                                    {{ productName(line.product_id) }}
                                </p>
                                <p class="text-ink-soft mt-0.5 text-xs" dir="ltr">
                                    {{ line.sku || "—" }}
                                </p>
                            </div>
                            <span
                                class="bg-brand-soft text-brand-700 shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold"
                            >
                                #{{ index + 1 }}
                            </span>
                        </div>

                        <dl class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1.5 text-xs">
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-ink-soft">{{ $t("sales.quantity") }}</dt>
                                <dd class="font-semibold">
                                    {{ qtyText(line.unit_quantity) }}
                                </dd>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-ink-soft">{{ $t("sales.unit_price") }}</dt>
                                <dd class="font-semibold">
                                    {{
                                        money(
                                            preview?.lines[index]?.unit_price ?? line.lookup_price,
                                        )
                                    }}
                                </dd>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-ink-soft">{{ $t("sales.line_adjustment") }}</dt>
                                <dd
                                    class="font-semibold"
                                    :class="
                                        line.adjustment_direction === 'addition'
                                            ? 'text-money-warn'
                                            : 'text-money-in'
                                    "
                                >
                                    {{ signedMoney(preview?.lines[index]?.line_discount) }}
                                </dd>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-ink-soft">{{ $t("sales.tax") }}</dt>
                                <dd class="font-semibold">
                                    {{ money(preview?.lines[index]?.tax) }}
                                </dd>
                            </div>
                        </dl>

                        <div
                            class="border-line mt-2 flex items-center justify-between gap-2 border-t pt-2"
                        >
                            <p class="text-ink-soft text-xs">
                                {{ $t("sales.line_final") }}
                                <span class="text-brand-ink ms-1 text-base font-bold">
                                    {{ money(preview?.lines[index]?.line_total) }}
                                </span>
                            </p>
                            <div class="flex gap-1.5">
                                <button
                                    type="button"
                                    class="border-line text-brand-700 hover:bg-brand-soft rounded-lg border p-2"
                                    :aria-label="$t('sales.edit_line')"
                                    @click="editRow(index)"
                                >
                                    <Pencil class="h-4 w-4" />
                                </button>
                                <button
                                    type="button"
                                    class="text-money-out rounded-lg border border-red-200 p-2 hover:bg-red-50"
                                    :aria-label="$t('sales.delete_line')"
                                    @click="deleteRow(index)"
                                >
                                    <Trash2 class="h-4 w-4" />
                                </button>
                            </div>
                        </div>

                        <p
                            v-if="lineBelowCost(index)"
                            class="text-money-out mt-1 text-xs font-medium"
                        >
                            {{ $t("sales.below_cost_line") }}
                        </p>
                        <p
                            v-if="lineError(index, 'product_id')"
                            class="text-money-out mt-1 text-xs font-medium"
                        >
                            {{ lineError(index, "product_id") }}
                        </p>
                    </article>
                </div>
            </section>

            <!-- Totals card -->
            <section class="card-surface px-4 py-4">
                <dl class="flex flex-col gap-2 text-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <dt class="text-slate-600">
                            {{ $t("sales.invoice_discount_before_tax") }}
                        </dt>
                        <dd class="flex items-center gap-2">
                            <span class="text-slate-600">
                                {{
                                    preview !== null
                                        ? signedMoney(preview.invoice_discount_total)
                                        : "0.00"
                                }}
                            </span>
                            <span
                                class="flex shrink-0 overflow-hidden rounded-lg border border-slate-300"
                            >
                                <button
                                    type="button"
                                    class="px-2 text-sm"
                                    :class="
                                        form.invoice_adjustment_direction === 'discount'
                                            ? 'bg-money-in-solid font-semibold text-white'
                                            : 'bg-white text-slate-600 hover:bg-slate-50'
                                    "
                                    @click="form.invoice_adjustment_direction = 'discount'"
                                >
                                    {{ $t("sales.adjustment_discount") }}
                                </button>
                                <button
                                    type="button"
                                    class="px-2 text-sm"
                                    :class="
                                        form.invoice_adjustment_direction === 'addition'
                                            ? 'bg-money-warn-solid font-semibold text-white'
                                            : 'bg-white text-slate-600 hover:bg-slate-50'
                                    "
                                    @click="form.invoice_adjustment_direction = 'addition'"
                                >
                                    {{ $t("sales.adjustment_addition") }}
                                </button>
                            </span>
                            <span class="flex">
                                <input
                                    v-model="form.invoice_discount_value"
                                    type="text"
                                    inputmode="decimal"
                                    :class="[inputClass, 'w-24 rounded-e-none py-1.5']"
                                    :aria-label="$t('sales.invoice_discount')"
                                />
                                <span
                                    class="flex shrink-0 overflow-hidden rounded-e-lg border border-s-0 border-slate-300"
                                >
                                    <button
                                        type="button"
                                        class="px-2 text-sm"
                                        :class="
                                            form.invoice_discount_type === 'percent'
                                                ? 'bg-ink font-semibold text-white'
                                                : 'bg-white text-slate-600 hover:bg-slate-50'
                                        "
                                        :aria-label="$t('sales.discount_type_percent')"
                                        @click="form.invoice_discount_type = 'percent'"
                                    >
                                        {{ $t("sales.discount_percent_short") }}
                                    </button>
                                    <button
                                        type="button"
                                        class="px-2 text-sm"
                                        :class="
                                            form.invoice_discount_type === 'amount'
                                                ? 'bg-ink font-semibold text-white'
                                                : 'bg-white text-slate-600 hover:bg-slate-50'
                                        "
                                        :aria-label="$t('sales.discount_type_amount')"
                                        @click="form.invoice_discount_type = 'amount'"
                                    >
                                        {{ $t("sales.discount_amount_short") }}
                                    </button>
                                </span>
                            </span>
                        </dd>
                    </div>
                    <p
                        v-if="
                            fieldError('invoice_discount_value') ||
                            fieldError('invoice_discount_type')
                        "
                        class="text-sm text-red-700"
                    >
                        {{
                            fieldError("invoice_discount_value") ??
                            fieldError("invoice_discount_type")
                        }}
                    </p>
                </dl>
                <div class="mt-3 flex flex-wrap gap-4 text-sm">
                    <span>
                        {{ $t("sales.paid") }}:
                        <strong>{{ previewMoney(paidNumber) }}</strong>
                    </span>
                    <span>
                        {{ $t("sales.pieces_count") }}:
                        <strong>{{ qtyText(String(piecesCount)) }}</strong>
                    </span>
                </div>
                <div class="mt-3 flex flex-col gap-2">
                    <div
                        class="flex items-center justify-between rounded-lg bg-amber-500 px-4 py-2.5 font-bold text-white"
                    >
                        <span>{{ $t("sales.invoice_gross_total") }}</span>
                        <strong class="text-lg">{{ previewMoney(preview?.gross_total) }}</strong>
                    </div>
                    <div
                        class="bg-brand-700 flex items-center justify-between rounded-lg px-4 py-2.5 font-bold text-white"
                    >
                        <span>{{ $t("sales.invoice_net_total") }}</span>
                        <strong class="text-lg">{{ previewMoney(preview?.total) }}</strong>
                    </div>
                    <div
                        class="flex items-center justify-between rounded-lg px-4 py-2.5 font-bold text-white"
                        :class="
                            remainingBalance > 0.005 ? 'bg-money-out-solid' : 'bg-money-in-solid'
                        "
                    >
                        <span>{{ $t("sales.balance_due") }}</span>
                        <strong class="text-lg">
                            {{ previewMoney(remainingBalance) }}
                        </strong>
                    </div>
                </div>
                <!-- Line-discount / VAT / net figures live once, in the
                     totals stack below — not repeated here. -->
                <p v-if="previewErrorText" class="mt-2 text-sm text-red-700" role="alert">
                    {{ previewErrorText }}
                </p>
                <p v-else-if="previewError" class="mt-2 text-sm text-red-700" role="alert">
                    {{ $t(previewError) }}
                </p>
                <p
                    v-if="preview !== null && preview.violations.length > 0"
                    class="mt-2 rounded bg-red-100 px-2 py-1 text-sm text-red-800"
                >
                    {{ $t("sales.price_approval_required") }}
                </p>
            </section>

            <!-- Totals + payment side by side (totals at the visual end in RTL). -->
            <div class="grid min-w-0 gap-4 lg:grid-cols-2">
                <!-- Payment panel -->
                <section class="min-w-0 rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <h2 class="mb-3 text-base font-semibold">{{ $t("sales.payment_type") }}</h2>
                    <div
                        class="flex flex-wrap overflow-hidden rounded-lg border border-slate-300"
                        role="group"
                    >
                        <button
                            type="button"
                            class="min-w-0 flex-1 px-3 py-2 text-sm font-medium"
                            :class="
                                form.payment_type === 'cash'
                                    ? 'bg-slate-900 text-white'
                                    : 'bg-white text-slate-700 hover:bg-slate-50'
                            "
                            @click="form.payment_type = 'cash'"
                        >
                            {{ $t("sales.payment_cash") }}
                        </button>
                        <button
                            type="button"
                            class="min-w-0 flex-1 px-3 py-2 text-sm font-medium disabled:cursor-not-allowed disabled:opacity-40"
                            :class="
                                form.payment_type === 'partial'
                                    ? 'bg-slate-900 text-white'
                                    : 'bg-white text-slate-700 hover:bg-slate-50'
                            "
                            @click="form.payment_type = 'partial'"
                        >
                            {{ $t("sales.payment_partial") }}
                        </button>
                        <button
                            type="button"
                            class="min-w-0 flex-1 px-3 py-2 text-sm font-medium disabled:cursor-not-allowed disabled:opacity-40"
                            :class="
                                form.payment_type === 'credit'
                                    ? 'bg-slate-900 text-white'
                                    : 'bg-white text-slate-700 hover:bg-slate-50'
                            "
                            :disabled="isWalkIn"
                            @click="form.payment_type = 'credit'"
                        >
                            {{ $t("sales.payment_credit") }}
                        </button>
                    </div>
                    <p v-if="fieldError('payment_type')" class="mt-1 text-sm text-red-700">
                        {{ fieldError("payment_type") }}
                    </p>
                    <p v-if="isWalkIn" class="mt-2 text-sm text-amber-700">
                        {{ $t("sales.payment_walkin_credit_forbidden") }}
                    </p>
                    <p v-if="walkInPartialShort" class="mt-2 text-sm text-red-700">
                        {{ $t("sales.walkin_partial_must_cover") }}
                    </p>
                    <p v-else-if="walkInSplitsShort" class="mt-2 text-sm text-red-700">
                        {{ $t("sales.walkin_splits_must_cover") }}
                    </p>
                    <p v-else-if="form.payment_type === 'cash'" class="mt-2 text-sm text-slate-600">
                        {{ $t("sales.payment_cash_note") }}
                    </p>

                    <div class="mt-3 grid min-w-0 gap-3 sm:grid-cols-2">
                        <label v-if="form.payment_type === 'partial'" :class="labelClass">
                            {{ $t("sales.paid_amount") }}
                            <input
                                v-model="form.paid_amount"
                                type="text"
                                inputmode="decimal"
                                :class="inputClass"
                            />
                            <span
                                v-if="fieldError('paid_amount')"
                                class="text-sm font-normal text-red-700"
                            >
                                {{ fieldError("paid_amount") }}
                            </span>
                        </label>
                        <label v-if="form.payment_type !== 'cash' && !isWalkIn" :class="labelClass">
                            {{ $t("sales.due_date") }}
                            <input
                                v-model="form.due_date"
                                type="date"
                                :class="inputClass"
                                @input="dueDateEdited = true"
                            />
                            <span
                                v-if="paymentTermsDays !== null && paymentTermsDays !== undefined"
                                class="text-sm font-normal text-slate-600"
                            >
                                {{ $t("sales.payment_terms") }}: {{ paymentTermsDays }}
                                {{ $t("sales.payment_terms_days") }}
                            </span>
                            <span
                                v-if="fieldError('due_date')"
                                class="text-sm font-normal text-red-700"
                            >
                                {{ $date(fieldError("due_date")) }}
                            </span>
                        </label>
                        <PaymentSplitEntry
                            v-if="form.payment_type === 'cash' || form.payment_type === 'partial'"
                            class="sm:col-span-2"
                            :splits="form.splits"
                            :remaining="splitRemaining"
                            :payment-methods="props.paymentMethods ?? []"
                            :cash-accounts="props.cashAccounts ?? []"
                            :error="fieldError('splits') ?? null"
                            @update:splits="onSplitsUpdated"
                            @update:method="onMethodUpdated"
                        />
                    </div>

                    <p
                        v-if="form.payment_type === 'partial' && !partialValid && preview !== null"
                        class="mt-2 text-sm text-red-700"
                    >
                        {{ $t("sales.partial_amount_invalid") }}
                    </p>
                    <p
                        v-if="preview?.credit?.would_exceed_limit"
                        class="mt-3 rounded bg-yellow-100 px-3 py-2 text-sm text-yellow-800"
                        role="alert"
                    >
                        {{
                            $t("sales.credit_limit_warning", {
                                outstanding: money(preview.credit.outstanding),
                                limit: money(preview.credit.limit),
                            })
                        }}
                    </p>
                    <p
                        v-if="preview?.credit?.needs_approval"
                        class="mt-2 rounded bg-red-100 px-3 py-2 text-sm text-red-800"
                        role="alert"
                    >
                        {{ $t("sales.credit_needs_approval") }}
                    </p>
                </section>

                <!-- Totals stack -->
                <section class="min-w-0 rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <dl class="flex flex-col gap-1.5 text-sm">
                        <div class="flex flex-wrap items-center justify-between gap-x-2">
                            <dt class="text-slate-600">{{ $t("sales.gross_before_discount") }}</dt>
                            <dd>{{ previewMoney(preview?.gross_total) }}</dd>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-x-2">
                            <dt class="text-slate-600">{{ $t("sales.line_discounts_total") }}</dt>
                            <dd>
                                {{
                                    preview !== null
                                        ? signedMoney(preview.line_discount_total)
                                        : "0.00"
                                }}
                            </dd>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-x-2">
                            <dt class="text-slate-600">{{ $t("sales.net_before_tax") }}</dt>
                            <dd>{{ previewMoney(preview?.net_total) }}</dd>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-x-2">
                            <dt class="text-slate-600">{{ $t("sales.vat") }}</dt>
                            <dd>{{ previewMoney(preview?.tax_total) }}</dd>
                        </div>
                        <div
                            class="flex items-center justify-between border-t border-slate-200 pt-2 text-base font-bold"
                        >
                            <dt>{{ $t("sales.grand_total") }}</dt>
                            <dd>{{ previewMoney(preview?.total) }}</dd>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-x-2">
                            <dt class="text-slate-600">{{ $t("sales.paid") }}</dt>
                            <dd>{{ previewMoney(paidNumber) }}</dd>
                        </div>
                        <div
                            class="flex items-center justify-between font-semibold"
                            :class="remainingBalance > 0 ? 'text-red-700' : 'text-emerald-700'"
                        >
                            <dt>{{ $t("sales.balance_due") }}</dt>
                            <dd>{{ previewMoney(remainingBalance) }}</dd>
                        </div>
                    </dl>
                </section>
            </div>

            <!-- Notes + collapsed additional data -->
            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <label :class="labelClass">
                    {{ $t("sales.notes") }}
                    <textarea v-model="form.notes" rows="2" :class="inputClass" />
                    <span v-if="fieldError('notes')" class="text-sm font-normal text-red-700">
                        {{ fieldError("notes") }}
                    </span>
                </label>

                <details class="mt-4">
                    <summary class="cursor-pointer text-sm font-semibold text-slate-700">
                        {{ $t("sales.additional_data") }}
                    </summary>
                    <div class="mt-3 grid gap-4 md:grid-cols-3">
                        <label :class="labelClass">
                            {{ $t("sales.currency") }}
                            <select v-model="form.currency" :class="inputClass">
                                <option v-for="code in props.currencies" :key="code" :value="code">
                                    {{ code }}
                                </option>
                            </select>
                            <span
                                v-if="fieldError('currency')"
                                class="text-sm font-normal text-red-700"
                            >
                                {{ fieldError("currency") }}
                            </span>
                        </label>
                        <label :class="labelClass">
                            {{ $t("sales.exchange_rate") }}
                            <input
                                v-model="form.exchange_rate"
                                type="text"
                                inputmode="decimal"
                                :placeholder="$t('sales.exchange_rate_today')"
                                :class="inputClass"
                            />
                            <span
                                v-if="fieldError('exchange_rate')"
                                class="text-sm font-normal text-red-700"
                            >
                                {{ fieldError("exchange_rate") }}
                            </span>
                        </label>
                        <label
                            class="flex items-center gap-2 self-end pb-2 text-sm font-medium text-slate-700"
                        >
                            <input v-model="form.is_tax_inclusive" type="checkbox" />
                            {{ $t("sales.tax_inclusive") }}
                        </label>
                    </div>
                </details>
            </section>

            <!-- Manager approval modal (price violations). -->
            <div
                v-if="approvalOpen"
                class="fixed inset-0 z-40 flex items-center justify-center bg-black/40 p-4"
            >
                <div class="flex w-full max-w-md flex-col gap-4 rounded-xl bg-white p-6">
                    <h2 class="text-base font-semibold">{{ $t("sales.price_approval_title") }}</h2>
                    <p class="text-sm text-slate-600">{{ $t("sales.price_approval_required") }}</p>
                    <p v-if="fieldError('approval')" class="text-sm text-red-700">
                        {{ fieldError("approval") }}
                    </p>
                    <label :class="labelClass">
                        {{ $t("sales.price_approval_approver") }}
                        <input
                            v-model="approvalForm.approver_email"
                            type="email"
                            required
                            :class="inputClass"
                        />
                    </label>
                    <label :class="labelClass">
                        {{ $t("sales.price_approval_password") }}
                        <input
                            v-model="approvalForm.approver_password"
                            type="password"
                            required
                            autocomplete="off"
                            :class="inputClass"
                        />
                    </label>
                    <label :class="labelClass">
                        {{ $t("sales.price_approval_reason") }}
                        <input
                            v-model="approvalForm.reason"
                            type="text"
                            required
                            :class="inputClass"
                        />
                    </label>
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                            :disabled="form.processing"
                            @click="submitApproval"
                        >
                            {{ $t("sales.price_approval_apply") }}
                        </button>
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="approvalOpen = false"
                        >
                            {{ $t("app.actions.cancel") }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- Quick-add customer modal. -->
            <div
                v-if="customerModalOpen"
                class="fixed inset-0 z-40 flex items-center justify-center bg-black/40 p-4"
            >
                <div class="flex w-full max-w-md flex-col gap-4 rounded-xl bg-white p-6">
                    <h2 class="text-base font-semibold">{{ $t("sales.new_customer_title") }}</h2>
                    <label :class="labelClass">
                        {{ $t("sales.customer") }}
                        <input
                            v-model="newCustomerForm.name"
                            type="text"
                            required
                            :class="inputClass"
                        />
                    </label>
                    <label :class="labelClass">
                        {{ $t("sales.customer_phone") }}
                        <input
                            v-model="newCustomerForm.phone"
                            type="text"
                            inputmode="tel"
                            :class="inputClass"
                        />
                    </label>
                    <label :class="labelClass">
                        {{ $t("parties.customer_credit_limit") }}
                        <input
                            v-model="newCustomerForm.credit_limit"
                            type="text"
                            inputmode="decimal"
                            :class="inputClass"
                        />
                    </label>
                    <p v-if="newCustomerError" class="text-sm text-red-700">
                        {{ newCustomerError }}
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                            :disabled="creatingCustomer"
                            @click="createCustomer"
                        >
                            {{ $t("app.save") }}
                        </button>
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="customerModalOpen = false"
                        >
                            {{ $t("app.actions.cancel") }}
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </AppLayout>
</template>
