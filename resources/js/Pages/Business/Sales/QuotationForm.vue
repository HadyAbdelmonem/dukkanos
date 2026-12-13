<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, reactive, ref, watch } from "vue";
import { useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import { Pencil, Search, Trash2 } from "lucide-vue-next";
import AppLayout from "../../../Layouts/AppLayout.vue";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";
import SalesStatusBadge from "../../../Components/Sales/SalesStatusBadge.vue";
import SalesTotalsBlock from "../../../Components/Sales/SalesTotalsBlock.vue";
import type { LookupProduct } from "../../../Components/Sales/salesTypes";
import { money, quantity as qtyText } from "../../../Components/Sales/salesFormat";
import { isComboboxNavKey, nextActiveIndex } from "../../../utils/combobox";
import { localizedName } from "../../../utils/localizedName";

// Quotation form, rebuilt to the sales-invoice standard: sticky
// action bar, customer first (searchable, with the balance/credit
// strip), an entry panel above the items table (live product
// search, Enter drops the line into the table, edit loads a row
// back up), a real auto-filled unit price that a user with
// `sales.edit_price` may type over (the negotiated price), line
// + quotation discount OR addition as % or fixed amount,
// explained totals and Arabic inline errors. What a quotation
// is NOT: no payment panel, no
// warehouse, no stock deduction or reservation — the notice
// under the bar says so. All amounts are recomputed on the
// server; the pricing preview is display only, and an override
// is sent only when the price was typed by hand.
type DiscountType = "percent" | "amount";
type AdjustmentDirection = "discount" | "addition";

type LineInput = {
    _uid: number;
    price_edited: boolean;
    sku: string;
    product_name: string;
    available_qty: string | null;
    lookup_price: string;
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    discount_type: DiscountType;
    adjustment_direction: AdjustmentDirection;
    discount_value: string;
    unit_price_override: string;
    is_tax_inclusive: boolean | null;
};

type StoredLine = {
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    unit_price: string;
    unit_price_override: string | null;
    discount_percent: string;
    discount_type: string | null;
    adjustment_direction?: string | null;
    discount_amount: string;
    is_tax_inclusive: boolean;
    product: { id: number; name_ar: string; sku: string } | null;
    variant: { id: number; name: string } | null;
    unit: { id: number; name_ar: string } | null;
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
    line_total: string;
    tax: string;
    rate: string;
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
    credit: {
        outstanding: string;
        limit: string;
        overdue_outstanding: string;
    } | null;
};

const props = defineProps<{
    business: { id: number; name: string };
    // The business-level VAT default (business_settings.tax_inclusive).
    // A new document follows it; an existing one keeps its own flag.
    defaultTaxInclusive?: boolean;
    quotation: {
        id: number;
        document_number: string;
        status: string;
        customer_id: number;
        branch_id: number | null;
        salesperson_id: number | null;
        valid_until: string | null;
        discount_amount: string;
        invoice_discount_type: string | null;
        invoice_discount_value: string | null;
        invoice_adjustment_direction?: string | null;
        is_tax_inclusive: boolean;
        notes: string | null;
        payment_terms?: string | null;
        delivery_terms?: string | null;
        lines: StoredLine[];
    } | null;
    customers: {
        id: number;
        name: string;
        code: string;
        phone: string | null;
        is_walk_in: boolean;
    }[];
    branches: { id: number; name_ar: string; name_en?: string | null }[];
    salespeople: { id: number; name: string }[];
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
}>();

let nextUid = 1;

function trimDecimal(value: string | null | undefined): string {
    if (value === null || value === undefined || value === "") {
        return "0";
    }
    if (!value.includes(".")) {
        return value;
    }
    return value.replace(/0+$/, "").replace(/\.$/, "");
}

function storedLineToInput(line: StoredLine): LineInput {
    const discountType: DiscountType = line.discount_type === "amount" ? "amount" : "percent";
    const override = line.unit_price_override ?? "";
    return {
        _uid: nextUid++,
        price_edited: override !== "",
        sku: line.product?.sku ?? "",
        product_name: line.product?.name_ar ?? "",
        available_qty: null,
        lookup_price: line.unit_price ?? "",
        product_id: line.product_id,
        variant_id: line.variant_id,
        unit_id: line.unit_id,
        unit_quantity: trimDecimal(line.unit_quantity),
        discount_type: discountType,
        adjustment_direction: line.adjustment_direction === "addition" ? "addition" : "discount",
        // Stored amounts are signed (negative = addition); the
        // entered value is the unsigned magnitude.
        discount_value: trimDecimal(
            discountType === "amount"
                ? String(Math.abs(Number(line.discount_amount)))
                : line.discount_percent,
        ),
        unit_price_override: override === "" ? "" : trimDecimal(override),
        is_tax_inclusive: line.is_tax_inclusive,
    };
}

function blankLine(): LineInput {
    return {
        _uid: nextUid++,
        price_edited: false,
        sku: "",
        product_name: "",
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
    };
}

// A quotation is for a named customer — default to the first
// non-walk-in customer, not عميل الكاش.
const defaultCustomerId =
    props.quotation?.customer_id ??
    props.customers.find((customer) => !customer.is_walk_in)?.id ??
    props.customers[0]?.id ??
    0;

// صالح حتى is required by the server, so the field arrives filled: a
// quotation nobody can save because a date was missing is a dead screen.
// 30 days is the shop's usual offer window and the owner can change it.
function defaultValidUntil(): string {
    const date = new Date();
    date.setDate(date.getDate() + 30);
    const month = String(date.getMonth() + 1).padStart(2, "0");
    const day = String(date.getDate()).padStart(2, "0");
    return `${date.getFullYear()}-${month}-${day}`;
}

const form = useForm({
    customer_id: defaultCustomerId,
    branch_id: props.quotation?.branch_id ?? null,
    salesperson_id: props.quotation?.salesperson_id ?? null,
    valid_until: props.quotation?.valid_until ?? defaultValidUntil(),
    invoice_discount_type: (props.quotation?.invoice_discount_type === "percent"
        ? "percent"
        : "amount") as DiscountType,
    invoice_discount_value: trimDecimal(
        props.quotation?.invoice_discount_value ??
            String(Math.abs(Number(props.quotation?.discount_amount ?? "0"))),
    ),
    invoice_adjustment_direction: (props.quotation?.invoice_adjustment_direction === "addition"
        ? "addition"
        : "discount") as AdjustmentDirection,
    is_tax_inclusive: props.quotation?.is_tax_inclusive ?? props.defaultTaxInclusive ?? false,
    notes: props.quotation?.notes ?? "",
    payment_terms: props.quotation?.payment_terms ?? "",
    delivery_terms: props.quotation?.delivery_terms ?? "",
    approval: null as { approver_email: string; approver_password: string; reason: string } | null,
    // Committed table rows only; the entry panel above the
    // table is separate state and joins these on Enter.
    lines: (props.quotation !== null
        ? props.quotation.lines.map(storedLineToInput)
        : []) as LineInput[],
});

// One line in backend shape: discount percent XOR amount, the
// override only when typed by hand, no UI-only field leaks.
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
    };
}

form.transform((data) => ({
    customer_id: data.customer_id,
    branch_id: data.branch_id,
    salesperson_id: data.salesperson_id,
    valid_until: data.valid_until,
    invoice_discount_type: data.invoice_discount_type,
    invoice_discount_value: data.invoice_discount_value === "" ? "0" : data.invoice_discount_value,
    invoice_adjustment_direction: data.invoice_adjustment_direction,
    is_tax_inclusive: data.is_tax_inclusive,
    notes: data.notes,
    payment_terms: data.payment_terms === "" ? null : data.payment_terms,
    delivery_terms: data.delivery_terms === "" ? null : data.delivery_terms,
    approval: data.approval,
    lines: data.lines.map(linePayload),
}));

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

// --- Lines: entry panel above, committed table below -----------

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
    // A typed price belonged to the previous product.
    clearPriceOverride(line);
}

function onLineOptionChange(line: LineInput): void {
    // A different variant/unit has its own list price; the
    // typed negotiated price is stale.
    clearPriceOverride(line);
}

// Entry row state: search + edit price/qty/adjustment here,
// Enter drops the line into the table below (form.lines).
// Editing a table row loads it back up here (removed from
// the table, reinserted at its index on Enter).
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
    // An uncommitted entry would be lost — commit it first
    // when it holds a product.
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
    if (!window.confirm(trans("sales.delete_line_confirm_quotation"))) {
        return;
    }
    form.lines.splice(index, 1);
    schedulePreview();
}

function focusEntrySearch(): void {
    searchInputs[entry.value._uid]?.focus();
}

// Signed adjustment display: discount shows as -X, addition
// as +X (stored/preview amounts are signed).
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

// Entry line total (display only, pre-tax): qty x price with
// the signed adjustment. A discount amount is capped at the
// gross; an addition amount is not.
const entryLineTotal = computed(() => {
    const line = entry.value;
    const price = line.price_edited
        ? Number(line.unit_price_override || 0)
        : Number(line.lookup_price || 0);
    const gross = Number(line.unit_quantity || 0) * price;
    const value = Number(line.discount_value || 0);
    const adjustment =
        line.discount_type === "percent"
            ? (gross * value) / 100
            : line.adjustment_direction === "addition"
              ? value
              : Math.min(value, gross);
    return line.adjustment_direction === "addition" ? gross + adjustment : gross - adjustment;
});

// The price cell shows a real value: the typed override when
// edited, otherwise the lookup/stored price.
function priceDisplay(line: LineInput): string {
    if (line.price_edited) {
        return line.unit_price_override;
    }
    return line.lookup_price !== "" ? trimDecimal(line.lookup_price) : "";
}

function onPriceInput(line: LineInput, event: Event): void {
    const value = (event.target as HTMLInputElement).value;
    if (value.trim() === "") {
        clearPriceOverride(line);
    } else {
        line.unit_price_override = value;
        line.price_edited = true;
    }
}

function quantityOverAvailable(line: LineInput): boolean {
    return (
        line.available_qty !== null &&
        line.unit_id === baseUnitOf(line.product_id)?.unit_id &&
        Number(line.unit_quantity || 0) > Number(line.available_qty)
    );
}

// --- Live product search (product-lookup endpoint) -------------------
// Name / SKU / barcode; Enter with an exact barcode match —
// or a single result — selects, Enter again commits. The
// available quantity is informational only: a quotation
// holds and deducts no stock.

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
    return product ? localizedName(product) : "";
}

function lineQuery(line: LineInput): string {
    return lineSearch[line._uid] ?? line.product_name;
}

async function fetchProductSearch(line: LineInput): Promise<LookupProduct[]> {
    const query = (lineSearch[line._uid] ?? "").trim();
    if (query === "") {
        lineResults[line._uid] = [];
        lineSearchOpen[line._uid] = false;
        return [];
    }
    try {
        const response = await fetch(
            `/businesses/${props.business.id}/sales/invoices/product-lookup?q=${encodeURIComponent(query)}`,
            { headers: { Accept: "application/json" } },
        );
        const results = response.ok
            ? ((await response.json()) as { products: LookupProduct[] }).products
            : [];
        lineResults[line._uid] = results;
        lineSearchOpen[line._uid] = results.length > 0;
        return results;
    } catch {
        lineResults[line._uid] = [];
        lineSearchOpen[line._uid] = false;
        return [];
    }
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
    if (lineSearchTimers[line._uid] !== undefined) {
        clearTimeout(lineSearchTimers[line._uid]);
    }
    lineSearchTimers[line._uid] = setTimeout(() => void fetchProductSearch(line), 250);
}

function onLineSearchBlur(line: LineInput): void {
    window.setTimeout(() => {
        lineSearchOpen[line._uid] = false;
        delete lineSearch[line._uid];
    }, 150);
}

function selectLineProduct(line: LineInput, product: LookupProduct): void {
    line.product_id = product.id;
    line.product_name = localizedName(product);
    line.sku = product.sku;
    line.available_qty = product.available_qty;
    line.lookup_price = product.unit_price ?? "";
    lineSearch[line._uid] = localizedName(product);
    lineResults[line._uid] = [];
    lineSearchOpen[line._uid] = false;
    onProductChange(line);
    if (
        product.unit_id !== null &&
        unitsFor(product.id).some((unit) => unit.unit_id === product.unit_id)
    ) {
        line.unit_id = product.unit_id;
    }
    entryError.value = null;
    void nextTick(() => entryQtyInput.value?.select());
}

async function onLineSearchEnter(line: LineInput): Promise<void> {
    const active = (lineResults[line._uid] ?? [])[lineActive[line._uid] ?? -1];
    if (lineSearchOpen[line._uid] && active !== undefined) {
        selectLineProduct(line, active);
        return;
    }
    const query = (lineSearch[line._uid] ?? "").trim();
    // Product already chosen and Enter pressed again in the
    // search box: drop it into the table.
    if (line.product_id !== 0 && query === line.product_name) {
        commitEntry();
        return;
    }
    const results = await fetchProductSearch(line);
    const exact = results.find((product) => product.barcode !== null && product.barcode === query);
    if (exact !== undefined) {
        selectLineProduct(line, exact);
        return;
    }
    if (results.length === 1 && results[0] !== undefined) {
        selectLineProduct(line, results[0]);
    }
}

// --- Customer combobox ------------------------------------------------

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

const filteredCustomers = computed(() => {
    const query = customerQuery.value.trim().toLowerCase();
    if (query === "") {
        return props.customers;
    }
    return props.customers.filter(
        (customer) =>
            customer.name.toLowerCase().includes(query) ||
            (customer.phone ?? "").toLowerCase().includes(query) ||
            customer.code.toLowerCase().includes(query),
    );
});

const selectedCustomer = computed(
    () => props.customers.find((customer) => customer.id === form.customer_id) ?? null,
);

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

// --- Pricing preview (display only) -----------------------------------

const preview = ref<Preview | null>(null);

// An empty quotation has nothing to price, so the preview stays null
// and every total used to read as a dash; zero is the honest number.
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
                lines: form.lines.map(linePayload),
                invoice_discount_type: form.invoice_discount_type,
                invoice_discount_value:
                    form.invoice_discount_value === "" ? "0" : form.invoice_discount_value,
                invoice_adjustment_direction: form.invoice_adjustment_direction,
                is_tax_inclusive: form.is_tax_inclusive,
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
        () => form.invoice_discount_type,
        () => form.invoice_discount_value,
        () => form.invoice_adjustment_direction,
        () => form.is_tax_inclusive,
    ],
    () => schedulePreview(),
    { deep: true },
);

// --- Approval + submit --------------------------------------------------

// A preview violation (floor / discount limit) needs a manager's
// login + reason before the quotation saves. One save only.
const approvalOpen = ref(false);
const approvalForm = ref({ approver_email: "", approver_password: "", reason: "" });

function submitApproval(): void {
    form.approval = { ...approvalForm.value };
    approvalOpen.value = false;
    void submit();
}

async function submit(): Promise<void> {
    // An item still sitting in the entry panel (or loaded
    // there for editing) joins the table first — never lost.
    if (entry.value.product_id !== 0) {
        if (!commitEntry(false)) {
            return;
        }
        await fetchPreview();
    }
    if (preview.value !== null && preview.value.violations.length > 0 && form.approval === null) {
        approvalOpen.value = true;
        return;
    }
    const options = {
        onError: () => {
            form.approval = null;
        },
    };
    if (props.quotation !== null) {
        form.put(
            `/businesses/${props.business.id}/sales/quotations/${props.quotation.id}`,
            options,
        );
    } else {
        form.post(`/businesses/${props.business.id}/sales/quotations`, options);
    }
}

// Keyboard: F2 focuses the entry search, Ctrl+S saves.
function onKeydown(event: KeyboardEvent): void {
    if (approvalOpen.value) {
        return;
    }
    if (event.key === "F2") {
        event.preventDefault();
        focusEntrySearch();
    } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "s") {
        event.preventDefault();
        void submit();
    }
}

onMounted(() => window.addEventListener("keydown", onKeydown));
onUnmounted(() => window.removeEventListener("keydown", onKeydown));

void fetchPreview();
</script>

<template>
    <AppLayout>
        <form
            class="bg-surface-alt mx-auto flex max-w-7xl flex-col gap-4 p-4 pb-44 md:pb-4"
            novalidate
            @submit.prevent="void submit()"
        >
            <!-- Sticky action bar: title, status, grand total, save. -->
            <div
                class="border-line bg-surface fixed inset-x-0 bottom-0 z-30 flex flex-wrap items-center gap-2 border-t px-3 py-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] shadow-[0_-6px_16px_rgba(15,23,42,0.12)] md:sticky md:inset-auto md:top-14 md:z-10 md:rounded-xl md:border md:px-4 md:py-3 md:pb-3 md:shadow-sm"
            >
                <h1 class="text-base font-bold md:text-xl">
                    {{
                        props.quotation !== null
                            ? $t("sales_pages.edit_quotation")
                            : $t("sales_pages.create_quotation")
                    }}
                </h1>
                <SalesStatusBadge
                    :status="props.quotation?.status ?? 'draft'"
                    :label="$t(`sales.${props.quotation?.status ?? 'draft'}`)"
                />
                <span
                    v-if="props.quotation?.document_number"
                    class="text-sm text-slate-500"
                    dir="ltr"
                >
                    {{ props.quotation.document_number }}
                </span>
                <span class="ms-auto text-sm font-bold md:text-base">
                    {{ $t("sales.grand_total") }}: {{ previewMoney(preview?.total) }}
                </span>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="bg-brand-700 hover:bg-brand-ink rounded-lg px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
                >
                    {{ $t("sales_pages.save_quotation") }}
                </button>
            </div>

            <p
                class="border-brand-200 bg-brand-soft text-brand-ink rounded-xl border px-4 py-2 text-sm"
            >
                {{ $t("sales_pages.quotation_no_stock_note") }}
            </p>

            <SalesFormErrors :errors="form.errors" />

            <!-- Header: customer first, then branch / salesperson / validity / price list. -->
            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="mb-3 text-base font-semibold">{{ $t("sales.invoice_data") }}</h2>
                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <div :class="labelClass">
                        <label for="quotation-customer-search">{{ $t("sales.customer") }}</label>
                        <div class="relative">
                            <Search
                                class="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                            />
                            <input
                                id="quotation-customer-search"
                                v-model="customerQuery"
                                type="text"
                                role="combobox"
                                aria-autocomplete="list"
                                aria-controls="quotation-customer-listbox"
                                :aria-expanded="customerOpen"
                                :aria-activedescendant="
                                    customerActive >= 0 && filteredCustomers[customerActive]
                                        ? `quotation-customer-option-${filteredCustomers[customerActive].id}`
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
                                id="quotation-customer-listbox"
                                role="listbox"
                                class="border-brand-200 absolute z-20 mt-1 max-h-72 w-full overflow-auto rounded-lg border bg-white shadow-lg"
                            >
                                <li
                                    v-for="(customer, customerIndex) in filteredCustomers"
                                    :id="`quotation-customer-option-${customer.id}`"
                                    :key="customer.id"
                                    role="option"
                                    :aria-selected="customerIndex === customerActive"
                                >
                                    <button
                                        type="button"
                                        tabindex="-1"
                                        class="hover:bg-brand-soft w-full px-3 py-2 text-start text-sm"
                                        :class="
                                            customerIndex === customerActive ? 'bg-brand-soft' : ''
                                        "
                                        @mousedown.prevent="selectCustomer(customer)"
                                    >
                                        {{ customer.name }}
                                        <span v-if="customer.is_walk_in" class="text-slate-500">
                                            ({{ $t("sales.walk_in_customer") }})
                                        </span>
                                        <span v-if="customer.code" class="text-slate-500" dir="ltr">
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
                                {{ localizedName(branch) }}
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

                    <label :class="labelClass">
                        {{ $t("sales.quotation_valid_until") }}
                        <input
                            v-model="form.valid_until"
                            type="date"
                            required
                            :class="inputClass"
                        />
                        <span
                            v-if="fieldError('valid_until')"
                            class="text-sm font-normal text-red-700"
                        >
                            {{ fieldError("valid_until") }}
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

            <!-- Entry row + quotation items table: search/edit above, Enter drops the line below. No scroll containers anywhere here. -->
            <div class="flex flex-wrap items-center gap-3 px-1">
                <span class="text-xs text-slate-500">{{ $t("sales.entry_hint") }}</span>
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
                            <label :class="cellLabelClass" for="quotation-item-search">
                                {{ $t("sales.item") }}
                            </label>
                            <div class="relative">
                                <Search
                                    class="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                                />
                                <input
                                    id="quotation-item-search"
                                    :ref="(el) => setSearchInput(entry._uid, el)"
                                    :value="lineQuery(entry)"
                                    type="text"
                                    role="combobox"
                                    aria-autocomplete="list"
                                    aria-controls="quotation-item-listbox"
                                    :aria-expanded="Boolean(lineSearchOpen[entry._uid])"
                                    :aria-activedescendant="
                                        (lineActive[entry._uid] ?? -1) >= 0 &&
                                        (lineResults[entry._uid] ?? [])[
                                            lineActive[entry._uid] ?? -1
                                        ]
                                            ? `quotation-item-option-${(lineResults[entry._uid] ?? [])[lineActive[entry._uid] ?? -1].id}`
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
                                    id="quotation-item-listbox"
                                    role="listbox"
                                    class="border-brand-200 absolute z-30 mt-1 max-h-72 w-full min-w-64 overflow-auto rounded-lg border bg-white shadow-lg"
                                >
                                    <li
                                        v-for="(product, productIndex) in lineResults[entry._uid]"
                                        :id="`quotation-item-option-${product.id}`"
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
                                                localizedName(product)
                                            }}</span>
                                            <span class="block text-xs text-slate-500">
                                                <span dir="ltr">{{ product.sku }}</span>
                                                <span v-if="product.barcode" dir="ltr">
                                                    · {{ product.barcode }}
                                                </span>
                                                <span v-if="product.unit_price">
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
                            <p v-if="entry.price_edited" class="mt-0.5 text-xs text-slate-500">
                                {{ $t("sales.manual_price") }}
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
                        <div>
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

                    <!-- Entry sub-row: variant -->
                    <div
                        v-if="variantsFor(entry.product_id).length > 0"
                        class="border-brand-200 mt-2 flex flex-wrap items-end gap-3 border-t pt-2"
                    >
                        <label class="flex flex-col gap-1 text-sm font-medium text-slate-700">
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
                    </div>
                </div>
            </section>

            <!-- Table card -->
            <section class="card-surface px-4 py-4">
                <h3 class="mb-2 text-sm font-bold">{{ $t("sales.quotation_items") }}</h3>
                <p
                    v-if="form.lines.length === 0"
                    class="border-line bg-surface-alt rounded-lg border border-dashed px-3 py-4 text-center text-sm text-slate-500"
                >
                    {{ $t("sales.quotation_items_empty") }}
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
                                    {{ $t("sales.product_available") }}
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
                                :class="index % 2 === 1 ? 'bg-surface-alt' : 'bg-white'"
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
                                    {{ line.product_name || productName(line.product_id) }}
                                    <span
                                        v-if="line.variant_id !== null"
                                        class="block text-xs font-normal text-slate-500"
                                    >
                                        {{
                                            variantsFor(line.product_id).find(
                                                (variant) => variant.id === line.variant_id,
                                            )?.name
                                        }}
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
                                    {{ qtyText(line.available_qty) }}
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
                <!-- Phones: the same committed lines as cards (the 11-column
                     table-fixed layout cannot fit 390px). -->
                <div v-if="form.lines.length > 0" class="space-y-2 md:hidden">
                    <article
                        v-for="(line, index) in form.lines"
                        :key="`m-${line._uid}`"
                        class="line-card"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-ink text-sm font-semibold">
                                    {{ line.product_name || productName(line.product_id) }}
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
                                <dd class="font-semibold">{{ qtyText(line.unit_quantity) }}</dd>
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
                            v-if="lineError(index, 'product_id')"
                            class="text-money-out mt-1 text-xs font-medium"
                        >
                            {{ lineError(index, "product_id") }}
                        </p>
                    </article>
                </div>
            </section>

            <!-- Totals card: no paid/balance — a quotation collects no payment. -->
            <section class="card-surface px-4 py-4">
                <dl class="flex flex-col gap-2 text-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <dt class="text-slate-600">
                            {{ $t("sales.quotation_adjustment") }}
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
                                    :aria-label="$t('sales.quotation_adjustment')"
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
                        {{ $t("sales.pieces_count") }}:
                        <strong>{{ qtyText(String(piecesCount)) }}</strong>
                    </span>
                </div>
                <div class="mt-3 flex flex-col gap-2">
                    <div
                        class="flex items-center justify-between rounded-lg bg-amber-500 px-4 py-2.5 font-bold text-white"
                    >
                        <span>{{ $t("sales.quotation_gross_total") }}</span>
                        <strong class="text-lg">{{ previewMoney(preview?.gross_total) }}</strong>
                    </div>
                    <div
                        class="bg-brand-700 flex items-center justify-between rounded-lg px-4 py-2.5 font-bold text-white"
                    >
                        <span>{{ $t("sales.quotation_net_total") }}</span>
                        <strong class="text-lg">{{ previewMoney(preview?.total) }}</strong>
                    </div>
                </div>
                <p class="mt-2 text-xs text-slate-500">
                    {{ $t("sales.items_adjustment_total") }}:
                    {{ preview !== null ? signedMoney(preview.line_discount_total) : "0.00" }} ·
                    {{ $t("sales.vat") }}: {{ previewMoney(preview?.tax_total) }} ·
                    {{ $t("sales.net_before_tax") }}:
                    {{ previewMoney(preview?.net_total) }}
                </p>
                <p v-if="previewErrorText" class="mt-2 text-sm text-red-700" role="alert">
                    {{ previewErrorText }}
                </p>
                <p v-else-if="previewError" class="mt-2 text-sm text-red-700" role="alert">
                    {{ $t(previewError) }}
                </p>
                <p
                    v-for="warning in preview?.warnings ?? []"
                    :key="`warn-${warning.line_index}`"
                    class="mt-2 rounded bg-yellow-100 px-2 py-1 text-sm text-yellow-800"
                >
                    {{ $t("sales.below_cost_warning") }} — {{ warning.product_name }}
                </p>
                <p
                    v-if="preview !== null && preview.violations.length > 0"
                    class="mt-2 rounded bg-red-100 px-2 py-1 text-sm text-red-800"
                >
                    {{ $t("sales.price_approval_required") }}
                </p>
            </section>

            <!-- Terms + notes beside the explained totals (adjustment lives in the totals card). -->
            <div class="grid min-w-0 gap-4 lg:grid-cols-2">
                <section
                    class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                >
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input v-model="form.is_tax_inclusive" type="checkbox" />
                        {{ $t("sales.tax_inclusive") }}
                    </label>

                    <label :class="labelClass">
                        {{ $t("sales.payment_terms") }}
                        <textarea v-model="form.payment_terms" :class="inputClass" rows="2" />
                        <span
                            v-if="fieldError('payment_terms')"
                            class="text-sm font-normal text-red-700"
                        >
                            {{ fieldError("payment_terms") }}
                        </span>
                    </label>
                    <label :class="labelClass">
                        {{ $t("sales.delivery_terms") }}
                        <textarea v-model="form.delivery_terms" :class="inputClass" rows="2" />
                        <span
                            v-if="fieldError('delivery_terms')"
                            class="text-sm font-normal text-red-700"
                        >
                            {{ fieldError("delivery_terms") }}
                        </span>
                    </label>
                    <label :class="labelClass">
                        {{ $t("sales.notes") }}
                        <textarea v-model="form.notes" :class="inputClass" rows="3" />
                        <span v-if="fieldError('notes')" class="text-sm font-normal text-red-700">
                            {{ fieldError("notes") }}
                        </span>
                    </label>
                </section>

                <SalesTotalsBlock
                    v-if="preview"
                    :rows="[
                        { label: $t('sales_pages.before_discount'), value: preview.gross_total },
                        {
                            label: $t('sales.items_adjustment_total'),
                            value: -Number(preview.line_discount_total),
                            tone: Number(preview.line_discount_total) < 0 ? 'success' : 'default',
                        },
                        {
                            label: $t('sales.quotation_adjustment'),
                            value: -Number(preview.invoice_discount_total),
                            tone:
                                Number(preview.invoice_discount_total) < 0 ? 'success' : 'default',
                        },
                        { label: $t('sales_pages.net'), value: preview.net_total },
                        { label: $t('sales.tax'), value: preview.tax_total },
                        { label: $t('sales.total'), value: preview.total, strong: true },
                    ]"
                    :note="
                        form.is_tax_inclusive
                            ? $t('sales.tax_inclusive')
                            : $t('sales_pages.tax_exclusive_note')
                    "
                />
                <div
                    v-else
                    class="rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm text-slate-500"
                >
                    {{ $t("sales.grand_total") }}: —
                </div>
            </div>

            <!-- Manager approval modal (floor / discount-limit violation). -->
            <div
                v-if="approvalOpen"
                class="fixed inset-0 z-40 flex items-center justify-center bg-black/40 p-4"
            >
                <div class="flex w-full max-w-md flex-col gap-4 rounded-xl bg-white p-6">
                    <h2 class="text-base font-semibold">{{ $t("sales.price_approval_title") }}</h2>
                    <p class="text-sm text-slate-600">{{ $t("sales.price_approval_required") }}</p>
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
                            class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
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
        </form>
    </AppLayout>
</template>
