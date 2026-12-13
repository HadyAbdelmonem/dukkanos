<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, reactive, ref, watch } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import type { Page } from "@inertiajs/core";
import { trans } from "laravel-vue-i18n";
import { Pencil, Search, Trash2 } from "lucide-vue-next";
import AppLayout from "../../../Layouts/AppLayout.vue";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";
import PaymentSplitEntry from "../../../Components/PaymentSplitEntry.vue";
import { money, quantity as qtyText } from "../../../Components/Sales/salesFormat";
import { isComboboxNavKey, nextActiveIndex } from "../../../utils/combobox";
import { localizedName } from "../../../utils/localizedName";

// Purchase invoice form (Batch B): the sales
// entry-table pattern + demo colors approved by
// Hady — an entry panel above (live product search
// by name/SKU/barcode, unit/qty/سعر الشراء auto-filled
// from the last purchase cost, خصم/زيادة adjustment),
// Enter commits the line into the table below, edit
// loads a row back up, delete confirms, and the
// totals card carries خصم/زيادة الفاتورة, عدد القطع
// and the إجمالي/صافي bars. Supplier combobox + quick-add, available
// qty, variant picker, supplier invoice number/date/
// due date and the server pricing preview are kept.
// Split payments to the supplier can be entered
// here and settle on post; otherwise payment is
// registered separately on the posted invoice.
type DiscountType = "percent" | "amount";
type AdjustmentDirection = "discount" | "addition";

type LineInput = {
    _uid: number;
    product_name: string;
    sku: string;
    available_qty: string | null;
    last_cost: string | null;
    original_cost: string | null;
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    unit_cost: string;
    discount_type: DiscountType;
    adjustment_direction: AdjustmentDirection;
    discount_value: string;
};

type StoredLine = {
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    unit_cost: string;
    discount_amount: string;
    discount_type: string | null;
    discount_percent: string;
    adjustment_direction?: string | null;
};

type LookupProduct = {
    id: number;
    sku: string;
    name_ar: string;
    name_en: string | null;
    barcode: string | null;
    unit_id: number | null;
    unit_name: string | null;
    available_qty: string | null;
    last_cost: string | null;
    average_cost: string | null;
};

type Preview = {
    lines: {
        tax_amount: string;
        tax_class: string;
        line_total: string;
        discount_amount: string;
        adjustment_direction?: string;
    }[];
    gross: string;
    line_discounts: string;
    invoice_discount: string;
    freight: string;
    tax_total: string;
    inventory_value: string;
    total: string;
    supplier_outstanding: string | null;
};

type Supplier = {
    id: number;
    name: string;
    code: string | null;
    phone: string | null;
    payment_terms_days: number | null;
};

const props = defineProps<{
    business: { id: number; name: string };
    // The business-level VAT default (business_settings.tax_inclusive).
    // A new document follows it; an existing one keeps its own flag.
    defaultTaxInclusive?: boolean;
    invoice: {
        id: number;
        document_number: string;
        status: string;
        supplier_id: number;
        warehouse_id: number | null;
        branch_id: number | null;
        currency: string;
        exchange_rate: string;
        freight_amount: string;
        freight_allocation: string;
        discount_amount: string;
        discount_type: string | null;
        discount_value: string | null;
        invoice_adjustment_direction?: string | null;
        supplier_invoice_number: string | null;
        supplier_invoice_date: string | null;
        due_date: string | null;
        is_tax_inclusive: boolean;
        notes: string | null;
        payment_splits?:
            | {
                  payment_method_id: number;
                  cash_account_id: number;
                  amount: string;
                  external_reference?: string | null;
              }[]
            | null;
        lines: StoredLine[];
    } | null;
    currencies: { code: string; name_ar: string; name_en: string; symbol: string }[];
    baseCurrency: string;
    suppliers: Supplier[];
    warehouses: { id: number; name: string }[];
    branches: { id: number; name_ar: string; name_en?: string | null }[];
    products: { id: number; name_ar: string; name_en?: string | null; sku: string }[];
    productUnits: {
        product_id: number;
        unit_id: number;
        unit_name: string;
        unit_role: string;
        conversion_factor: string;
    }[];
    productVariants: { id: number; product_id: number; name: string; sku: string | null }[];
    cashAccounts?: { id: number; name_ar: string; name_en?: string | null; type?: string }[];
    paymentMethods?: { id: number; name: string; code?: string; requires_reference?: boolean }[];
}>();

let uid = 0;

function trimDecimal(value: string | null | undefined): string {
    if (value === null || value === undefined || value === "") {
        return "0";
    }
    if (!value.includes(".")) {
        return value;
    }
    return value.replace(/0+$/, "").replace(/\.$/, "") || "0";
}

function blankLine(): LineInput {
    uid += 1;
    return {
        _uid: uid,
        product_name: "",
        sku: "",
        available_qty: null,
        last_cost: null,
        original_cost: null,
        product_id: 0,
        variant_id: null,
        unit_id: null,
        unit_quantity: "1",
        unit_cost: "",
        discount_type: "amount",
        adjustment_direction: "discount",
        discount_value: "0",
    };
}

function storedLine(line: StoredLine): LineInput {
    uid += 1;
    const product = props.products.find((row) => row.id === line.product_id);
    const type: DiscountType = line.discount_type === "percent" ? "percent" : "amount";
    return {
        _uid: uid,
        product_name: product?.name_ar ?? "",
        sku: product?.sku ?? "",
        available_qty: null,
        last_cost: null,
        original_cost: line.unit_cost,
        product_id: line.product_id,
        variant_id: line.variant_id,
        unit_id: line.unit_id,
        unit_quantity: trimDecimal(line.unit_quantity),
        unit_cost: trimDecimal(line.unit_cost),
        discount_type: type,
        adjustment_direction: line.adjustment_direction === "addition" ? "addition" : "discount",
        // Stored amounts are signed (negative =
        // addition); the entered value is unsigned.
        discount_value: trimDecimal(
            type === "percent"
                ? line.discount_percent
                : String(Math.abs(Number(line.discount_amount))),
        ),
    };
}

const suppliers = ref<Supplier[]>([...props.suppliers]);

const form = useForm({
    supplier_id: props.invoice?.supplier_id ?? props.suppliers[0]?.id ?? 0,
    warehouse_id: props.invoice?.warehouse_id ?? props.warehouses[0]?.id ?? null,
    branch_id: props.invoice?.branch_id ?? null,
    currency: props.invoice?.currency ?? props.baseCurrency,
    exchange_rate: props.invoice?.exchange_rate ?? "",
    freight_amount: props.invoice?.freight_amount ?? "0",
    freight_allocation: props.invoice?.freight_allocation ?? "by_value",
    discount_type: (props.invoice?.discount_type === "percent"
        ? "percent"
        : "amount") as DiscountType,
    discount_value: trimDecimal(
        props.invoice?.discount_value ??
            String(Math.abs(Number(props.invoice?.discount_amount ?? "0"))),
    ),
    invoice_adjustment_direction: (props.invoice?.invoice_adjustment_direction === "addition"
        ? "addition"
        : "discount") as AdjustmentDirection,
    supplier_invoice_number: props.invoice?.supplier_invoice_number ?? "",
    supplier_invoice_date: props.invoice?.supplier_invoice_date ?? "",
    due_date: props.invoice?.due_date ?? "",
    is_tax_inclusive: props.invoice?.is_tax_inclusive ?? props.defaultTaxInclusive ?? false,
    notes: props.invoice?.notes ?? "",
    // Committed table rows only; the entry row
    // above the table is separate state.
    splits: (props.invoice?.payment_splits ?? []).map((split) => ({
        payment_method_id: split.payment_method_id,
        cash_account_id: split.cash_account_id,
        amount: trimDecimal(split.amount),
        external_reference: split.external_reference ?? "",
    })),
    lines: (props.invoice !== null ? props.invoice.lines.map(storedLine) : []) as LineInput[],
});

function linePayload(line: LineInput) {
    return {
        product_id: line.product_id,
        variant_id: line.variant_id,
        unit_id: line.unit_id,
        unit_quantity: line.unit_quantity === "" ? "0" : line.unit_quantity,
        unit_cost: line.unit_cost === "" ? "0" : line.unit_cost,
        discount_type: line.discount_type,
        adjustment_direction: line.adjustment_direction,
        discount_percent: line.discount_type === "percent" ? line.discount_value || "0" : "0",
        discount_amount: line.discount_type === "amount" ? line.discount_value || "0" : "0",
    };
}

form.transform((data) => ({
    supplier_id: data.supplier_id,
    warehouse_id: data.warehouse_id,
    branch_id: data.branch_id,
    currency: data.currency,
    exchange_rate: data.exchange_rate === "" ? null : data.exchange_rate,
    freight_amount: data.freight_amount === "" ? "0" : data.freight_amount,
    freight_allocation: data.freight_allocation,
    discount_type: data.discount_type,
    discount_value: data.discount_value === "" ? "0" : data.discount_value,
    invoice_adjustment_direction: data.invoice_adjustment_direction,
    supplier_invoice_number:
        data.supplier_invoice_number === "" ? null : data.supplier_invoice_number,
    supplier_invoice_date: data.supplier_invoice_date === "" ? null : data.supplier_invoice_date,
    due_date: data.due_date === "" ? null : data.due_date,
    is_tax_inclusive: data.is_tax_inclusive,
    notes: data.notes,
    splits: data.splits,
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

// Signed adjustment display: discount shows
// as -X, addition as +X (stored/preview
// amounts are signed, negative = addition).
function signedMoney(value: string | null | undefined): string {
    if (value === null || value === undefined || value === "") {
        return "—";
    }
    const amount = Number(value);
    if (amount === 0) {
        return money("0", form.currency);
    }
    return `${amount < 0 ? "+" : "-"} ${money(String(Math.abs(amount)), form.currency)}`;
}

// --- Supplier combobox -------------------------------------------
const supplierQuery = ref("");
const supplierOpen = ref(false);
const supplierActive = ref(-1);

function onSupplierKeydown(event: KeyboardEvent): void {
    if (isComboboxNavKey(event.key)) {
        event.preventDefault();
        supplierOpen.value = true;
        supplierActive.value = nextActiveIndex(
            supplierActive.value,
            filteredSuppliers.value.length,
            event.key,
        );
    } else if (event.key === "Enter" && supplierOpen.value && supplierActive.value >= 0) {
        event.preventDefault();
        const supplier = filteredSuppliers.value[supplierActive.value];
        if (supplier) {
            pickSupplier(supplier);
        }
    } else if (event.key === "Escape") {
        supplierOpen.value = false;
    }
}

const selectedSupplier = computed(
    () => suppliers.value.find((row) => row.id === form.supplier_id) ?? null,
);

const filteredSuppliers = computed(() => {
    const q = supplierQuery.value.trim().toLowerCase();
    if (q === "") {
        return suppliers.value;
    }
    return suppliers.value.filter(
        (row) =>
            row.name.toLowerCase().includes(q) ||
            (row.code ?? "").toLowerCase().includes(q) ||
            (row.phone ?? "").includes(q),
    );
});

function pickSupplier(supplier: Supplier): void {
    form.supplier_id = supplier.id;
    supplierQuery.value = "";
    supplierOpen.value = false;
    supplierActive.value = -1;
}

// Quick-add supplier (existing store endpoint, JSON answer).
const quickAddOpen = ref(false);
const quickAdd = reactive({ name: "", phone: "", payment_terms_days: "" });
const quickAddError = ref("");

function csrfToken(): string {
    const match = document.cookie.split("; ").find((part) => part.startsWith("XSRF-TOKEN="));
    return match !== undefined ? decodeURIComponent(match.slice("XSRF-TOKEN=".length)) : "";
}

async function submitQuickAdd(): Promise<void> {
    quickAddError.value = "";
    try {
        const response = await fetch(`/businesses/${props.business.id}/parties/suppliers`, {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                Accept: "application/json",
                "X-XSRF-TOKEN": csrfToken(),
            },
            body: JSON.stringify({
                name: quickAdd.name,
                phone: quickAdd.phone === "" ? null : quickAdd.phone,
                payment_terms_days:
                    quickAdd.payment_terms_days === "" ? null : Number(quickAdd.payment_terms_days),
            }),
        });
        const body = (await response.json()) as {
            supplier?: Supplier;
            errors?: Record<string, string[]>;
        };
        if (response.ok && body.supplier !== undefined) {
            suppliers.value.push(body.supplier);
            pickSupplier(body.supplier);
            quickAddOpen.value = false;
            quickAdd.name = "";
            quickAdd.phone = "";
            quickAdd.payment_terms_days = "";
        } else {
            quickAddError.value =
                Object.values(body.errors ?? {})[0]?.[0] ??
                trans("sales_pages.product_search_error");
        }
    } catch {
        quickAddError.value = trans("sales_pages.product_search_error");
    }
}

// --- Entry row + committed table ---------------------------------
// Search/edit above, Enter drops the line into
// the table below (form.lines). Editing a table
// row loads it back up here (removed from the
// table, reinserted at its index on Enter —
// never duplicated); cancel restores it.
const entry = ref<LineInput>(blankLine());
const editingIndex = ref<number | null>(null);
const entryError = ref<string | null>(null);
const entrySearchInput = ref<HTMLInputElement | null>(null);
const entryQtyInput = ref<HTMLInputElement | null>(null);

function unitsFor(productId: number) {
    return props.productUnits.filter((unit) => unit.product_id === productId);
}

function variantsFor(productId: number) {
    return props.productVariants.filter((variant) => variant.product_id === productId);
}

function productName(productId: number): string {
    const product = props.products.find((row) => row.id === productId);
    return product ? localizedName(product) : "";
}

function resetEntry(): void {
    entry.value = blankLine();
    editingIndex.value = null;
    entryError.value = null;
    searchQuery.value = "";
    searchResults.value = [];
    searchOpen.value = false;
    intelligence.value = null;
}

function commitEntry(refocus = true): boolean {
    const line = entry.value;
    if (line.product_id === 0) {
        entryError.value = trans("purchasing.entry_product_required");
        return false;
    }
    if (!(Number(line.unit_quantity) > 0)) {
        entryError.value = trans("purchasing.entry_quantity_positive");
        return false;
    }
    const cost = Number(line.unit_cost || 0);
    const value = Number(line.discount_value || 0);
    if (Number.isNaN(cost) || cost < 0 || Number.isNaN(value) || value < 0) {
        entryError.value = trans("purchasing.entry_value_negative");
        return false;
    }
    if (
        line.discount_type === "percent" &&
        line.adjustment_direction === "discount" &&
        value > 100
    ) {
        entryError.value = trans("purchasing.entry_discount_percent_range");
        return false;
    }
    if (
        line.discount_type === "percent" &&
        line.adjustment_direction === "addition" &&
        value > 1000
    ) {
        entryError.value = trans("purchasing.entry_addition_percent_range");
        return false;
    }
    if (
        line.discount_type === "amount" &&
        line.adjustment_direction === "discount" &&
        value > Number(line.unit_quantity || 0) * cost
    ) {
        entryError.value = trans("purchasing.discount_exceeds_line");
        return false;
    }
    const duplicate = form.lines.some(
        (row) => row.product_id === line.product_id && row.variant_id === line.variant_id,
    );
    if (duplicate) {
        entryError.value = trans("purchasing.entry_duplicate");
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
        void nextTick(() => entrySearchInput.value?.focus());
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
    searchQuery.value = removed.product_name || productName(removed.product_id);
    searchResults.value = [];
    searchOpen.value = false;
    void fetchIntelligence();
    schedulePreview();
    void nextTick(() => entrySearchInput.value?.focus());
}

function cancelEdit(): void {
    if (editingIndex.value !== null) {
        form.lines.splice(editingIndex.value, 0, { ...entry.value });
    }
    resetEntry();
    schedulePreview();
    void nextTick(() => entrySearchInput.value?.focus());
}

function deleteRow(index: number): void {
    if (!window.confirm(trans("purchasing.delete_line_confirm"))) {
        return;
    }
    form.lines.splice(index, 1);
    if (editingIndex.value !== null && index < editingIndex.value) {
        editingIndex.value -= 1;
    }
    schedulePreview();
}

const piecesCount = computed(() =>
    form.lines.reduce((sum, line) => sum + Number(line.unit_quantity || 0), 0),
);

// Signed line adjustment money (display only):
// positive = discount, negative = addition.
function signedLineAdjustment(line: LineInput): number {
    const gross = Number(line.unit_quantity || 0) * Number(line.unit_cost || 0);
    const value = Number(line.discount_value || 0);
    const adjustment = line.discount_type === "percent" ? (gross * value) / 100 : value;
    return line.adjustment_direction === "addition" ? -adjustment : adjustment;
}

function lineClientTotal(line: LineInput): number {
    const gross = Number(line.unit_quantity || 0) * Number(line.unit_cost || 0);
    return gross - signedLineAdjustment(line);
}

const entryLineTotal = computed(() => lineClientTotal(entry.value));

// --- Product search (entry row) ----------------------------------
const searchQuery = ref("");
const searchResults = ref<LookupProduct[]>([]);
const searchOpen = ref(false);
const searchActive = ref(-1);

function onSearchKeydown(event: KeyboardEvent): void {
    if (isComboboxNavKey(event.key)) {
        event.preventDefault();
        if (searchResults.value.length > 0) {
            searchOpen.value = true;
            searchActive.value = nextActiveIndex(
                searchActive.value,
                searchResults.value.length,
                event.key,
            );
        }
    } else if (event.key === "Escape") {
        searchOpen.value = false;
    }
}
let searchTimer: ReturnType<typeof setTimeout> | undefined;

async function runSearch(): Promise<LookupProduct[]> {
    const query = searchQuery.value.trim();
    if (query === "") {
        searchResults.value = [];
        return [];
    }
    const params = new URLSearchParams({ q: query });
    if (form.warehouse_id !== null) {
        params.set("warehouse_id", String(form.warehouse_id));
    }
    if (form.supplier_id !== 0) {
        params.set("supplier_id", String(form.supplier_id));
    }
    try {
        const response = await fetch(
            `/businesses/${props.business.id}/purchasing/invoices/product-lookup?${params.toString()}`,
            { headers: { Accept: "application/json" } },
        );
        searchResults.value = response.ok
            ? ((await response.json()) as { products: LookupProduct[] }).products
            : [];
    } catch {
        searchResults.value = [];
    }
    searchOpen.value = searchResults.value.length > 0;
    return searchResults.value;
}

function onSearchInput(): void {
    searchActive.value = -1;
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => void runSearch(), 250);
}

function onSearchBlur(): void {
    window.setTimeout(() => {
        searchOpen.value = false;
        // A typed query that was never picked is
        // not a product: show the chosen name again.
        searchQuery.value = entry.value.product_name;
    }, 150);
}

function pickProduct(product: LookupProduct): void {
    const line = entry.value;
    line.product_id = product.id;
    line.product_name = localizedName(product);
    line.sku = product.sku;
    line.variant_id = null;
    line.unit_id = product.unit_id;
    line.available_qty = product.available_qty;
    line.last_cost = product.last_cost;
    // Auto-fill سعر الشراء from the last purchase
    // cost (per base unit, and the picked unit is
    // the base unit); it stays editable.
    if (product.last_cost !== null) {
        line.unit_cost = trimDecimal(product.last_cost);
    } else if (product.average_cost !== null) {
        line.unit_cost = trimDecimal(product.average_cost);
    }
    line.original_cost = line.unit_cost === "" ? null : line.unit_cost;
    searchQuery.value = localizedName(product);
    searchResults.value = [];
    searchOpen.value = false;
    entryError.value = null;
    void fetchIntelligence();
    void nextTick(() => entryQtyInput.value?.select());
}

async function onSearchEnter(): Promise<void> {
    const active = searchResults.value[searchActive.value];
    if (searchOpen.value && active !== undefined) {
        pickProduct(active);
        return;
    }
    const query = searchQuery.value.trim();
    // Product already chosen and Enter pressed
    // again in the search box: drop it into
    // the table.
    if (entry.value.product_id !== 0 && query === entry.value.product_name) {
        commitEntry();
        return;
    }
    const results = await runSearch();
    const exact = results.find(
        (row) => row.barcode === query || row.sku.toLowerCase() === query.toLowerCase(),
    );
    if (exact !== undefined) {
        pickProduct(exact);
    } else if (results.length === 1 && results[0] !== undefined) {
        pickProduct(results[0]);
    }
}

// --- Price intelligence hint (existing endpoint) -----------------
type Intelligence = {
    summary: {
        last_from_supplier: { cost: string; date: string } | null;
        last_from_any: { cost: string; date: string } | null;
        lowest_12m: string | null;
        average_cost: string | null;
    };
    change_percent: string | null;
    flagged: boolean;
};

const intelligence = ref<Intelligence | null>(null);

async function fetchIntelligence(): Promise<void> {
    const line = entry.value;
    if (line.product_id === 0 || form.supplier_id === 0) {
        intelligence.value = null;
        return;
    }
    const params = new URLSearchParams({
        product_id: String(line.product_id),
        supplier_id: String(form.supplier_id),
        cost: line.unit_cost || "0",
    });
    if (line.variant_id !== null) {
        params.set("variant_id", String(line.variant_id));
    }
    try {
        const response = await fetch(
            `/businesses/${props.business.id}/purchasing/price-intelligence?${params.toString()}`,
        );
        intelligence.value = response.ok ? ((await response.json()) as Intelligence) : null;
    } catch {
        // Advisory only; never blocks the form.
        intelligence.value = null;
    }
}

// --- Server preview totals ---------------------------------------
const preview = ref<Preview | null>(null);
const previewError = ref<string | null>(null);
let previewTimer: ReturnType<typeof setTimeout> | undefined;

async function firstError(response: Response): Promise<string> {
    try {
        const data = (await response.json()) as { errors?: Record<string, string[]> };
        const first = data.errors !== undefined ? Object.values(data.errors).flat()[0] : undefined;
        return first ?? trans("sales_pages.product_search_error");
    } catch {
        return trans("sales_pages.product_search_error");
    }
}

async function fetchPreview(): Promise<void> {
    if (
        form.supplier_id === 0 ||
        form.lines.length === 0 ||
        form.lines.some((line) => line.product_id === 0 || Number(line.unit_quantity || 0) <= 0)
    ) {
        preview.value = null;
        previewError.value = null;
        return;
    }
    try {
        const response = await fetch(
            `/businesses/${props.business.id}/purchasing/invoices/pricing-preview`,
            {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-XSRF-TOKEN": csrfToken(),
                },
                body: JSON.stringify({
                    supplier_id: form.supplier_id,
                    warehouse_id: form.warehouse_id,
                    branch_id: form.branch_id,
                    currency: form.currency,
                    freight_amount: form.freight_amount === "" ? "0" : form.freight_amount,
                    freight_allocation: form.freight_allocation,
                    discount_type: form.discount_type,
                    discount_value: form.discount_value === "" ? "0" : form.discount_value,
                    invoice_adjustment_direction: form.invoice_adjustment_direction,
                    is_tax_inclusive: form.is_tax_inclusive,
                    lines: form.lines.map(linePayload),
                }),
            },
        );
        if (response.ok) {
            preview.value = (await response.json()) as Preview;
            previewError.value = null;
        } else {
            preview.value = null;
            previewError.value = await firstError(response);
        }
    } catch {
        preview.value = null;
        previewError.value = null;
    }
}

function schedulePreview(): void {
    clearTimeout(previewTimer);
    previewTimer = setTimeout(() => void fetchPreview(), 400);
}

watch(
    () => [
        form.supplier_id,
        form.warehouse_id,
        form.freight_amount,
        form.freight_allocation,
        form.discount_type,
        form.discount_value,
        form.invoice_adjustment_direction,
        form.is_tax_inclusive,
        JSON.stringify(form.lines.map(linePayload)),
    ],
    () => schedulePreview(),
    { immediate: true },
);

const clientGross = computed(() =>
    form.lines.reduce(
        (sum, line) => sum + Number(line.unit_quantity || 0) * Number(line.unit_cost || 0),
        0,
    ),
);

const clientLineAdjustments = computed(() =>
    form.lines.reduce((sum, line) => sum + signedLineAdjustment(line), 0),
);

const clientTotal = computed(() => {
    const net = clientGross.value - clientLineAdjustments.value;
    const value = Number(form.discount_value || 0);
    const invoiceAdjustment = form.discount_type === "percent" ? (net * value) / 100 : value;
    const signed =
        form.invoice_adjustment_direction === "addition" ? -invoiceAdjustment : invoiceAdjustment;
    return net - signed + Number(form.freight_amount || 0);
});

const grandTotal = computed(() =>
    preview.value !== null ? Number(preview.value.total) : clientTotal.value,
);
const splitsTotal = computed(() =>
    form.splits.reduce((sum, split) => sum + Number(split.amount || 0), 0),
);
const splitsRemaining = computed(() => grandTotal.value - splitsTotal.value);

// --- Submit --------------------------------------------------------
function submit(postAfter = false): void {
    // An item still sitting in the entry row
    // joins the table first — never silently
    // dropped from the saved invoice.
    if (entry.value.product_id !== 0 && !commitEntry(false)) {
        return;
    }
    const options = {
        onSuccess: (page: Page) => {
            const saved = page.props.invoice as { id: number } | undefined;
            if (postAfter && saved !== undefined) {
                router.post(
                    `/businesses/${props.business.id}/purchasing/invoices/${saved.id}/post`,
                    { idempotency_key: crypto.randomUUID() },
                );
            }
        },
    };
    if (props.invoice !== null) {
        form.put(
            `/businesses/${props.business.id}/purchasing/invoices/${props.invoice.id}`,
            options,
        );
    } else {
        form.post(`/businesses/${props.business.id}/purchasing/invoices`, options);
    }
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === "F2") {
        event.preventDefault();
        entrySearchInput.value?.focus();
    } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "s") {
        event.preventDefault();
        submit(false);
    } else if ((event.ctrlKey || event.metaKey) && event.key === "Enter") {
        event.preventDefault();
        submit(true);
    }
}

onMounted(() => window.addEventListener("keydown", onKeydown));
onUnmounted(() => window.removeEventListener("keydown", onKeydown));
</script>

<template>
    <AppLayout>
        <div class="bg-surface-alt mx-auto flex w-full max-w-7xl flex-col gap-4 p-4 pb-44 md:pb-4">
            <!-- Sticky bar -->
            <div
                class="border-line bg-surface fixed inset-x-0 bottom-0 z-30 flex flex-wrap items-center gap-2 border-t px-3 py-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] shadow-[0_-6px_16px_rgba(15,23,42,0.12)] md:sticky md:inset-auto md:top-14 md:z-10 md:rounded-xl md:border md:px-4 md:py-3 md:pb-3 md:shadow-sm"
            >
                <h1 class="text-base font-bold md:text-xl">
                    {{ props.invoice !== null ? $t("purchasing.edit") : $t("purchasing.create") }}
                </h1>
                <span
                    v-if="props.invoice !== null"
                    class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600"
                >
                    {{ props.invoice.document_number }} · {{ $t("purchasing.draft") }}
                </span>
                <span class="ms-auto text-sm font-bold md:text-lg">
                    {{ $t("purchasing.total_amount") }}:
                    {{ money(grandTotal.toFixed(2), form.currency) }}
                </span>
                <button
                    type="button"
                    class="flex-1 rounded-lg border border-slate-300 px-2 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50 md:flex-none md:px-4 md:py-2 md:text-sm"
                    :disabled="form.processing"
                    @click="submit(false)"
                >
                    {{ $t("sales.save_as_draft") }}
                </button>
                <button
                    type="button"
                    class="flex-1 rounded-lg bg-slate-900 px-2 py-1.5 text-xs font-medium text-white hover:bg-slate-800 disabled:opacity-50 md:flex-none md:px-4 md:py-2 md:text-sm"
                    :disabled="form.processing"
                    @click="submit(true)"
                >
                    {{ $t("sales.save_and_post") }}
                </button>
            </div>

            <SalesFormErrors :errors="form.errors" />
            <p v-if="fieldError('lines')" class="text-sm font-medium text-red-700">
                {{ fieldError("lines") }}
            </p>

            <form class="flex flex-col gap-4" @submit.prevent="submit(false)">
                <!-- Supplier first -->
                <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <div class="relative max-w-xl">
                        <label :class="labelClass" for="purchasing-supplier-search">
                            {{ $t("purchasing.supplier") }}
                            <span class="relative">
                                <Search
                                    class="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                                />
                                <input
                                    id="purchasing-supplier-search"
                                    v-model="supplierQuery"
                                    type="text"
                                    role="combobox"
                                    aria-autocomplete="list"
                                    aria-controls="purchasing-supplier-listbox"
                                    :aria-expanded="supplierOpen"
                                    :aria-activedescendant="
                                        supplierActive >= 0 && filteredSuppliers[supplierActive]
                                            ? `purchasing-supplier-option-${filteredSuppliers[supplierActive].id}`
                                            : undefined
                                    "
                                    :placeholder="
                                        selectedSupplier?.name ??
                                        $t('purchasing.supplier_search_placeholder')
                                    "
                                    :class="[inputClass, 'ps-9']"
                                    @input="
                                        supplierOpen = true;
                                        supplierActive = -1;
                                    "
                                    @keydown="onSupplierKeydown"
                                    @focus="supplierOpen = true"
                                    @blur="supplierOpen = false"
                                />
                            </span>
                        </label>
                        <ul
                            v-if="supplierOpen && filteredSuppliers.length > 0"
                            id="purchasing-supplier-listbox"
                            role="listbox"
                            class="border-brand-200 absolute z-30 mt-1 max-h-72 w-full overflow-auto rounded-lg border bg-white shadow-lg"
                        >
                            <li
                                v-for="(supplier, supplierIndex) in filteredSuppliers"
                                :id="`purchasing-supplier-option-${supplier.id}`"
                                :key="supplier.id"
                                role="option"
                                :aria-selected="supplierIndex === supplierActive"
                            >
                                <button
                                    type="button"
                                    tabindex="-1"
                                    class="hover:bg-brand-soft flex w-full items-center justify-between px-3 py-2 text-start text-sm"
                                    :class="supplierIndex === supplierActive ? 'bg-brand-soft' : ''"
                                    @mousedown.prevent="pickSupplier(supplier)"
                                >
                                    <span class="font-medium">{{ supplier.name }}</span>
                                    <span class="text-xs text-slate-500">
                                        {{ supplier.code ?? "" }}
                                        {{ supplier.phone ?? "" }}
                                    </span>
                                </button>
                            </li>
                        </ul>
                        <p v-if="fieldError('supplier_id')" class="mt-1 text-xs text-red-700">
                            {{ fieldError("supplier_id") }}
                        </p>
                        <button
                            type="button"
                            class="text-brand-700 mt-2 text-sm font-medium hover:underline"
                            @click="quickAddOpen = true"
                        >
                            {{ $t("purchasing.new_supplier") }}
                        </button>
                    </div>
                    <div
                        v-if="selectedSupplier !== null"
                        class="bg-surface-alt mt-3 flex flex-wrap gap-x-6 gap-y-1 rounded-lg px-3 py-2 text-sm text-slate-700"
                    >
                        <span v-if="selectedSupplier.code">
                            {{ selectedSupplier.code }}
                        </span>
                        <span v-if="selectedSupplier.phone">
                            {{ $t("purchasing.supplier_phone") }}: {{ selectedSupplier.phone }}
                        </span>
                        <span v-if="selectedSupplier.payment_terms_days !== null">
                            {{ $t("purchasing.payment_terms_days") }}:
                            {{ selectedSupplier.payment_terms_days }}
                        </span>
                        <span v-if="preview?.supplier_outstanding != null">
                            {{ $t("purchasing.supplier_outstanding") }}:
                            {{ money(preview.supplier_outstanding, form.currency) }}
                        </span>
                    </div>
                </section>

                <!-- Header -->
                <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <h2 class="mb-3 text-base font-bold">{{ $t("purchasing.invoice_data") }}</h2>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <label :class="labelClass">
                            {{ $t("purchasing.warehouse") }}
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
                            <span v-if="fieldError('warehouse_id')" class="text-xs text-red-700">
                                {{ fieldError("warehouse_id") }}
                            </span>
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.branch") }}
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
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.supplier_invoice_number") }}
                            <input
                                v-model="form.supplier_invoice_number"
                                type="text"
                                :class="inputClass"
                            />
                            <span
                                v-if="fieldError('supplier_invoice_number')"
                                class="text-xs text-red-700"
                            >
                                {{ fieldError("supplier_invoice_number") }}
                            </span>
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.supplier_invoice_date") }}
                            <input
                                v-model="form.supplier_invoice_date"
                                type="date"
                                :class="inputClass"
                            />
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.due_date") }}
                            <input v-model="form.due_date" type="date" :class="inputClass" />
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.currency") }}
                            <select v-model="form.currency" :class="inputClass">
                                <option
                                    v-for="currency in props.currencies"
                                    :key="currency.code"
                                    :value="currency.code"
                                >
                                    {{ currency.code }} — {{ localizedName(currency) }}
                                </option>
                            </select>
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.exchange_rate") }}
                            <input
                                v-model="form.exchange_rate"
                                type="text"
                                inputmode="decimal"
                                :placeholder="$t('purchasing.exchange_rate_hint')"
                                :class="inputClass"
                            />
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.freight_amount") }}
                            <input
                                v-model="form.freight_amount"
                                type="text"
                                inputmode="decimal"
                                :class="inputClass"
                            />
                            <span v-if="fieldError('freight_amount')" class="text-xs text-red-700">
                                {{ fieldError("freight_amount") }}
                            </span>
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.freight_allocation") }}
                            <select v-model="form.freight_allocation" :class="inputClass">
                                <option value="by_value">{{ $t("purchasing.by_value") }}</option>
                                <option value="by_quantity">
                                    {{ $t("purchasing.by_quantity") }}
                                </option>
                            </select>
                        </label>
                        <label
                            class="flex items-center gap-2 pt-6 text-sm font-medium text-slate-700"
                        >
                            <input v-model="form.is_tax_inclusive" type="checkbox" />
                            {{ $t("purchasing.is_tax_inclusive") }}
                        </label>
                    </div>
                </section>

                <!-- Entry row + invoice items table: search/edit above, Enter drops the line below. No scroll containers anywhere here. -->
                <div class="flex flex-wrap items-center gap-3 px-1">
                    <span class="text-xs text-slate-500">{{ $t("purchasing.entry_hint") }}</span>
                    <span class="text-xs text-slate-500">
                        {{ $t("purchasing.shortcuts_hint") }}
                    </span>
                </div>
                <section class="card-surface px-4 py-4">
                    <h2 class="mb-3 text-base font-bold">{{ $t("purchasing.add_item") }}</h2>
                    <p
                        v-if="editingIndex !== null"
                        class="mb-2 flex flex-wrap items-center gap-2 rounded bg-amber-50 px-2 py-1 text-sm text-amber-800"
                    >
                        {{ $t("purchasing.entry_editing") }}
                        <button
                            type="button"
                            class="rounded border border-amber-300 px-2 py-0.5 text-xs font-medium hover:bg-amber-100"
                            @click="cancelEdit"
                        >
                            {{ $t("purchasing.entry_cancel_edit") }}
                        </button>
                    </p>

                    <div @keydown.enter.prevent="commitEntry()">
                        <div
                            class="grid grid-cols-2 items-start gap-3 md:grid-cols-[2fr_1fr_1fr_1fr_1fr]"
                        >
                            <div class="col-span-2 md:col-span-1">
                                <label :class="cellLabelClass" for="purchasing-item-search">
                                    {{ $t("purchasing.item") }}
                                </label>
                                <div class="relative">
                                    <Search
                                        class="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                                    />
                                    <input
                                        id="purchasing-item-search"
                                        ref="entrySearchInput"
                                        v-model="searchQuery"
                                        type="text"
                                        role="combobox"
                                        aria-autocomplete="list"
                                        aria-controls="purchasing-item-listbox"
                                        :aria-expanded="searchOpen"
                                        :aria-activedescendant="
                                            searchActive >= 0 && searchResults[searchActive]
                                                ? `purchasing-item-option-${searchResults[searchActive].id}`
                                                : undefined
                                        "
                                        :placeholder="$t('sales.product_search_placeholder')"
                                        :class="[inputClass, 'ps-9']"
                                        @input="onSearchInput"
                                        @keydown="onSearchKeydown"
                                        @keydown.enter.stop.prevent="void onSearchEnter()"
                                        @focus="
                                            () => {
                                                if (searchResults.length > 0) {
                                                    searchOpen = true;
                                                }
                                            }
                                        "
                                        @blur="onSearchBlur"
                                    />
                                    <ul
                                        v-if="searchOpen && searchResults.length > 0"
                                        id="purchasing-item-listbox"
                                        role="listbox"
                                        class="border-brand-200 absolute z-30 mt-1 max-h-72 w-full min-w-64 overflow-auto rounded-lg border bg-white shadow-lg"
                                    >
                                        <li
                                            v-for="(product, productIndex) in searchResults"
                                            :id="`purchasing-item-option-${product.id}`"
                                            :key="product.id"
                                            role="option"
                                            :aria-selected="productIndex === searchActive"
                                        >
                                            <button
                                                type="button"
                                                tabindex="-1"
                                                class="hover:bg-brand-soft w-full px-3 py-2 text-start text-sm"
                                                :class="
                                                    productIndex === searchActive
                                                        ? 'bg-brand-soft'
                                                        : ''
                                                "
                                                @mousedown.prevent="pickProduct(product)"
                                            >
                                                <span class="font-medium">
                                                    {{ localizedName(product) }}
                                                </span>
                                                <span class="block text-xs text-slate-500">
                                                    <span dir="ltr">{{ product.sku }}</span>
                                                    <span v-if="product.barcode" dir="ltr">
                                                        · {{ product.barcode }}
                                                    </span>
                                                    <span v-if="product.last_cost !== null">
                                                        · {{ $t("purchasing.last_cost") }}:
                                                        {{
                                                            money(product.last_cost, form.currency)
                                                        }}
                                                    </span>
                                                    <span v-if="product.available_qty !== null">
                                                        · {{ $t("purchasing.available") }}:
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
                                <span :class="cellLabelClass">{{ $t("purchasing.unit") }}</span>
                                <select
                                    v-model="entry.unit_id"
                                    :class="inputClass"
                                    :aria-label="$t('purchasing.unit')"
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
                                <span :class="cellLabelClass">
                                    {{ $t("purchasing.quantity") }}
                                </span>
                                <input
                                    ref="entryQtyInput"
                                    v-model="entry.unit_quantity"
                                    type="text"
                                    inputmode="decimal"
                                    :class="inputClass"
                                    :aria-label="$t('purchasing.quantity')"
                                    @focus="($event.target as HTMLInputElement).select()"
                                />
                            </div>

                            <div>
                                <span :class="cellLabelClass">
                                    {{ $t("purchasing.available_in_warehouse") }}
                                </span>
                                <span
                                    class="block rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-600"
                                >
                                    {{ qtyText(entry.available_qty) }}
                                </span>
                            </div>

                            <div>
                                <span :class="cellLabelClass">
                                    {{ $t("purchasing.unit_cost") }}
                                </span>
                                <input
                                    v-model="entry.unit_cost"
                                    type="text"
                                    inputmode="decimal"
                                    :class="inputClass"
                                    :aria-label="$t('purchasing.unit_cost')"
                                    @change="fetchIntelligence"
                                    @focus="($event.target as HTMLInputElement).select()"
                                />
                                <p
                                    v-if="entry.last_cost !== null"
                                    class="mt-0.5 text-xs text-slate-500"
                                >
                                    {{ $t("purchasing.last_cost") }}:
                                    {{ money(entry.last_cost, form.currency) }}
                                </p>
                            </div>
                        </div>

                        <div
                            class="mt-3 grid grid-cols-2 items-start gap-3 md:grid-cols-[auto_1fr_1fr_1fr_auto]"
                        >
                            <div>
                                <span :class="cellLabelClass">
                                    {{ $t("purchasing.discount_or_addition") }}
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
                                        {{ $t("purchasing.adjustment_discount") }}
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
                                        {{ $t("purchasing.adjustment_addition") }}
                                    </button>
                                </div>
                            </div>
                            <div>
                                <span :class="cellLabelClass">
                                    {{ $t("purchasing.line_adjustment") }}
                                </span>
                                <div class="flex">
                                    <input
                                        v-model="entry.discount_value"
                                        type="text"
                                        inputmode="decimal"
                                        :class="[inputClass, 'rounded-e-none']"
                                        :aria-label="$t('purchasing.line_adjustment')"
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
                                <span :class="cellLabelClass">
                                    {{ $t("purchasing.tax_amount") }} %
                                </span>
                                <span
                                    class="block rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-600"
                                >
                                    —
                                </span>
                            </div>
                            <div>
                                <span :class="cellLabelClass">
                                    {{ $t("purchasing.line_total") }}
                                </span>
                                <span
                                    class="bg-brand-soft text-brand-ink block rounded-lg px-3 py-2 text-base font-bold"
                                >
                                    {{
                                        entry.product_id !== 0
                                            ? money(String(entryLineTotal), form.currency)
                                            : "—"
                                    }}
                                </span>
                            </div>
                            <div>
                                <span :class="cellLabelClass">&nbsp;</span>
                                <button
                                    type="button"
                                    class="bg-brand-700 hover:bg-brand-ink w-full rounded-lg px-4 py-2.5 text-sm font-semibold whitespace-nowrap text-white md:w-auto md:py-2"
                                    @click="commitEntry()"
                                >
                                    {{ $t("purchasing.add_to_invoice") }}
                                </button>
                            </div>
                        </div>

                        <p v-if="entryError" class="mt-2 text-sm text-red-700" role="alert">
                            {{ entryError }}
                        </p>

                        <!-- Entry sub-row: variant / price intelligence -->
                        <div
                            v-if="variantsFor(entry.product_id).length > 0 || intelligence !== null"
                            class="border-brand-200 mt-2 flex flex-wrap items-end gap-3 border-t pt-2"
                        >
                            <label
                                v-if="variantsFor(entry.product_id).length > 0"
                                class="flex flex-col gap-1 text-sm font-medium text-slate-700"
                            >
                                {{ $t("purchasing.variant") }}
                                <select
                                    v-model="entry.variant_id"
                                    :class="[inputClass, 'w-48']"
                                    @change="fetchIntelligence"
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

                            <p
                                v-if="intelligence !== null"
                                class="text-xs"
                                :class="intelligence.flagged ? 'text-red-700' : 'text-slate-600'"
                            >
                                {{ $t("purchasing.last_from_supplier") }}:
                                {{ intelligence.summary.last_from_supplier?.cost ?? "—" }}
                                · {{ $t("purchasing.last_from_any") }}:
                                {{ intelligence.summary.last_from_any?.cost ?? "—" }}
                                · {{ $t("purchasing.lowest_12m") }}:
                                {{ intelligence.summary.lowest_12m ?? "—" }}
                                · {{ $t("purchasing.average_cost") }}:
                                {{ intelligence.summary.average_cost ?? "—" }}
                                <span v-if="intelligence.change_percent !== null">
                                    · {{ $t("purchasing.price_change") }}:
                                    {{ intelligence.change_percent }}%
                                    <span v-if="intelligence.flagged">
                                        ({{ $t("purchasing.price_flagged") }})
                                    </span>
                                </span>
                            </p>
                        </div>
                    </div>
                </section>

                <!-- Table card -->
                <section class="card-surface px-4 py-4">
                    <h3 class="mb-2 text-sm font-bold">{{ $t("purchasing.invoice_items") }}</h3>
                    <p
                        v-if="form.lines.length === 0"
                        class="border-line bg-surface-alt rounded-lg border border-dashed px-3 py-4 text-center text-sm text-slate-500"
                    >
                        {{ $t("purchasing.invoice_items_empty") }}
                    </p>

                    <div v-if="form.lines.length > 0" class="hidden md:block">
                        <table
                            class="border-line no-mobile-scroll w-full table-fixed border-collapse border text-sm"
                        >
                            <thead>
                                <tr class="bg-brand-700 text-white">
                                    <th class="w-[9%] px-2 py-2.5 text-start font-bold">
                                        {{ $t("purchasing.actions") }}
                                    </th>
                                    <th class="w-[4%] px-2 py-2.5 text-start font-bold">#</th>
                                    <th class="w-[11%] px-2 py-2.5 text-start font-bold">
                                        {{ $t("purchasing.product_code") }}
                                    </th>
                                    <th class="w-[22%] px-2 py-2.5 text-start font-bold">
                                        {{ $t("purchasing.product_name") }}
                                    </th>
                                    <th class="w-[10%] px-2 py-2.5 text-start font-bold">
                                        {{ $t("purchasing.unit_cost") }}
                                    </th>
                                    <th class="w-[8%] px-2 py-2.5 text-start font-bold">
                                        {{ $t("purchasing.quantity") }}
                                    </th>
                                    <th class="w-[10%] px-2 py-2.5 text-start font-bold">
                                        {{ $t("purchasing.line_total") }}
                                    </th>
                                    <th class="w-[9%] px-2 py-2.5 text-start font-bold">
                                        {{ $t("purchasing.warehouse") }}
                                    </th>
                                    <th class="w-[9%] px-2 py-2.5 text-start font-bold">
                                        {{ $t("purchasing.line_adjustment") }}
                                    </th>
                                    <th class="w-[8%] px-2 py-2.5 text-start font-bold">
                                        {{ $t("purchasing.tax_amount") }}
                                    </th>
                                    <th class="w-[10%] px-2 py-2.5 text-start font-bold">
                                        {{ $t("purchasing.line_final") }}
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
                                                :title="$t('purchasing.edit_line')"
                                                :aria-label="$t('purchasing.edit_line')"
                                                @click="editRow(index)"
                                            >
                                                <Pencil class="h-4 w-4" />
                                            </button>
                                            <button
                                                type="button"
                                                class="text-money-out rounded border border-red-200 p-1.5 hover:bg-red-50"
                                                :title="$t('purchasing.delete_line')"
                                                :aria-label="$t('purchasing.delete_line')"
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
                                            v-if="lineError(index, 'product_id')"
                                            class="block text-xs font-normal text-red-700"
                                        >
                                            {{ lineError(index, "product_id") }}
                                        </span>
                                    </td>
                                    <td class="px-2 py-2 break-words">
                                        {{ money(line.unit_cost, form.currency) }}
                                    </td>
                                    <td class="px-2 py-2 break-words">
                                        {{ qtyText(line.unit_quantity) }}
                                    </td>
                                    <td class="px-2 py-2 break-words">
                                        {{
                                            money(
                                                String(
                                                    Number(line.unit_cost || 0) *
                                                        Number(line.unit_quantity || 0),
                                                ),
                                                form.currency,
                                            )
                                        }}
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
                                        {{
                                            signedMoney(
                                                preview?.lines[index]?.discount_amount ??
                                                    String(signedLineAdjustment(line)),
                                            )
                                        }}
                                        <span class="block text-xs text-slate-500">
                                            {{
                                                line.adjustment_direction === "addition"
                                                    ? $t("purchasing.adjustment_addition")
                                                    : $t("purchasing.adjustment_discount")
                                            }}
                                            {{ trimDecimal(line.discount_value)
                                            }}{{ line.discount_type === "percent" ? "%" : "" }}
                                        </span>
                                    </td>
                                    <td class="px-2 py-2 break-words">
                                        {{
                                            money(preview?.lines[index]?.tax_amount, form.currency)
                                        }}
                                    </td>
                                    <td class="text-brand-ink px-2 py-2 font-bold break-words">
                                        {{
                                            money(
                                                preview?.lines[index]?.line_total ??
                                                    String(lineClientTotal(line)),
                                                form.currency,
                                            )
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <!-- Phones: the same committed lines as cards. -->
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
                                    <dt class="text-ink-soft">{{ $t("purchasing.quantity") }}</dt>
                                    <dd class="font-semibold">{{ qtyText(line.unit_quantity) }}</dd>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <dt class="text-ink-soft">{{ $t("purchasing.unit_cost") }}</dt>
                                    <dd class="font-semibold">
                                        {{ money(line.unit_cost, form.currency) }}
                                    </dd>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <dt class="text-ink-soft">{{ $t("purchasing.tax_amount") }}</dt>
                                    <dd class="font-semibold">
                                        {{
                                            money(preview?.lines[index]?.tax_amount, form.currency)
                                        }}
                                    </dd>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <dt class="text-ink-soft">{{ $t("purchasing.line_total") }}</dt>
                                    <dd class="font-semibold">
                                        {{
                                            money(preview?.lines[index]?.line_total, form.currency)
                                        }}
                                    </dd>
                                </div>
                            </dl>
                            <div
                                class="border-line mt-2 flex items-center justify-between gap-2 border-t pt-2"
                            >
                                <p class="text-ink-soft text-xs">
                                    {{ $t("purchasing.line_final") }}
                                    <span class="text-brand-ink ms-1 text-base font-bold">
                                        {{
                                            money(preview?.lines[index]?.line_total, form.currency)
                                        }}
                                    </span>
                                </p>
                                <div class="flex gap-1.5">
                                    <button
                                        type="button"
                                        class="border-line text-brand-700 hover:bg-brand-soft rounded-lg border p-2"
                                        :aria-label="$t('purchasing.edit_line')"
                                        @click="editRow(index)"
                                    >
                                        <Pencil class="h-4 w-4" />
                                    </button>
                                    <button
                                        type="button"
                                        class="text-money-out rounded-lg border border-red-200 p-2 hover:bg-red-50"
                                        :aria-label="$t('purchasing.delete_line')"
                                        @click="deleteRow(index)"
                                    >
                                        <Trash2 class="h-4 w-4" />
                                    </button>
                                </div>
                            </div>
                        </article>
                    </div>
                </section>

                <!-- Totals card -->
                <section class="card-surface px-4 py-4">
                    <dl class="flex flex-col gap-2 text-sm">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <dt class="text-slate-600">
                                {{ $t("purchasing.invoice_adjustment") }}
                            </dt>
                            <dd class="flex items-center gap-2">
                                <span class="text-slate-600">
                                    {{
                                        preview !== null
                                            ? signedMoney(preview.invoice_discount)
                                            : "—"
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
                                        {{ $t("purchasing.adjustment_discount") }}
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
                                        {{ $t("purchasing.adjustment_addition") }}
                                    </button>
                                </span>
                                <span class="flex">
                                    <input
                                        v-model="form.discount_value"
                                        type="text"
                                        inputmode="decimal"
                                        :class="[inputClass, 'w-24 rounded-e-none py-1.5']"
                                        :aria-label="$t('purchasing.invoice_adjustment')"
                                    />
                                    <span
                                        class="flex shrink-0 overflow-hidden rounded-e-lg border border-s-0 border-slate-300"
                                    >
                                        <button
                                            type="button"
                                            class="px-2 text-sm"
                                            :class="
                                                form.discount_type === 'percent'
                                                    ? 'bg-ink font-semibold text-white'
                                                    : 'bg-white text-slate-600 hover:bg-slate-50'
                                            "
                                            :aria-label="$t('sales.discount_type_percent')"
                                            @click="form.discount_type = 'percent'"
                                        >
                                            {{ $t("sales.discount_percent_short") }}
                                        </button>
                                        <button
                                            type="button"
                                            class="px-2 text-sm"
                                            :class="
                                                form.discount_type === 'amount'
                                                    ? 'bg-ink font-semibold text-white'
                                                    : 'bg-white text-slate-600 hover:bg-slate-50'
                                            "
                                            :aria-label="$t('sales.discount_type_amount')"
                                            @click="form.discount_type = 'amount'"
                                        >
                                            {{ $t("sales.discount_amount_short") }}
                                        </button>
                                    </span>
                                </span>
                            </dd>
                        </div>
                        <p v-if="fieldError('discount_value')" class="text-xs text-red-700">
                            {{ fieldError("discount_value") }}
                        </p>
                    </dl>
                    <div class="mt-3 flex flex-wrap gap-4 text-sm">
                        <span>
                            {{ $t("purchasing.pieces_count") }}:
                            <strong>{{ qtyText(String(piecesCount)) }}</strong>
                        </span>
                    </div>
                    <div class="mt-3 flex flex-col gap-2">
                        <div
                            class="flex items-center justify-between rounded-lg bg-amber-500 px-4 py-2.5 font-bold text-white"
                        >
                            <span>{{ $t("purchasing.invoice_gross_total") }}</span>
                            <strong class="text-lg">
                                {{ money(preview?.gross ?? String(clientGross), form.currency) }}
                            </strong>
                        </div>
                        <div
                            class="bg-brand-700 flex items-center justify-between rounded-lg px-4 py-2.5 font-bold text-white"
                        >
                            <span>{{ $t("purchasing.invoice_net_total") }}</span>
                            <strong class="text-lg">
                                {{ money(grandTotal.toFixed(2), form.currency) }}
                            </strong>
                        </div>
                    </div>
                    <p class="mt-2 text-xs text-slate-500">
                        {{ $t("purchasing.items_adjustment_total") }}:
                        {{ signedMoney(preview?.line_discounts ?? String(clientLineAdjustments)) }}
                        · {{ $t("purchasing.tax_total") }}:
                        {{ money(preview?.tax_total, form.currency) }} ·
                        {{ $t("purchasing.freight_amount") }}:
                        {{ money(form.freight_amount || "0", form.currency) }}
                    </p>
                    <p v-if="previewError" class="mt-2 text-sm text-red-700" role="alert">
                        {{ previewError }}
                    </p>
                </section>

                <!-- Split payment to supplier -->
                <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <h2 class="mb-3 text-base font-bold">{{ $t("sales.payment_splits") }}</h2>
                    <PaymentSplitEntry
                        :splits="form.splits"
                        :remaining="splitsRemaining"
                        :payment-methods="props.paymentMethods ?? []"
                        :cash-accounts="props.cashAccounts ?? []"
                        :error="fieldError('splits') ?? null"
                        @update:splits="form.splits = $event"
                    />
                </section>

                <!-- Totals + notes -->
                <section
                    class="grid grid-cols-1 gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4 lg:grid-cols-2"
                >
                    <div>
                        <h2 class="mb-3 text-base font-bold">
                            {{ $t("purchasing.additional_data") }}
                        </h2>
                        <label :class="labelClass">
                            {{ $t("purchasing.notes") }}
                            <textarea v-model="form.notes" rows="3" :class="inputClass" />
                        </label>
                    </div>
                    <dl class="flex flex-col gap-2 text-sm">
                        <div class="flex flex-wrap items-center justify-between gap-x-2">
                            <dt>{{ $t("purchasing.gross_before_discount") }}</dt>
                            <dd>
                                {{ preview !== null ? money(preview.gross, form.currency) : "—" }}
                            </dd>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-x-2">
                            <dt>{{ $t("purchasing.line_discounts_total") }}</dt>
                            <dd>
                                {{ preview !== null ? signedMoney(preview.line_discounts) : "—" }}
                            </dd>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-x-2">
                            <dt>{{ $t("purchasing.freight_amount") }}</dt>
                            <dd>{{ money(form.freight_amount || "0", form.currency) }}</dd>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-x-2">
                            <dt>{{ $t("purchasing.tax_total") }}</dt>
                            <dd>
                                {{
                                    preview !== null ? money(preview.tax_total, form.currency) : "—"
                                }}
                            </dd>
                        </div>
                        <div
                            class="flex items-center justify-between border-t border-slate-200 pt-2 text-base font-bold"
                        >
                            <dt>{{ $t("purchasing.total_amount") }}</dt>
                            <dd>{{ money(grandTotal.toFixed(2), form.currency) }}</dd>
                        </div>
                    </dl>
                </section>
            </form>

            <!-- Quick-add supplier modal -->
            <div
                v-if="quickAddOpen"
                class="fixed inset-0 z-40 flex items-center justify-center bg-slate-900/50 px-4"
            >
                <div class="w-full max-w-md rounded-xl bg-white px-4 py-4 shadow-xl">
                    <h2 class="mb-3 text-lg font-bold">
                        {{ $t("purchasing.new_supplier_title") }}
                    </h2>
                    <div class="flex flex-col gap-3">
                        <label :class="labelClass">
                            {{ $t("purchasing.supplier") }}
                            <input v-model="quickAdd.name" type="text" :class="inputClass" />
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.supplier_phone") }}
                            <input v-model="quickAdd.phone" type="text" :class="inputClass" />
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.payment_terms_days") }}
                            <input
                                v-model="quickAdd.payment_terms_days"
                                type="text"
                                inputmode="numeric"
                                :class="inputClass"
                            />
                        </label>
                        <p v-if="quickAddError !== ''" class="text-sm text-red-700">
                            {{ quickAddError }}
                        </p>
                        <div class="flex gap-2">
                            <button
                                type="button"
                                class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                                @click="submitQuickAdd"
                            >
                                {{ $t("app.save") }}
                            </button>
                            <button
                                type="button"
                                class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="quickAddOpen = false"
                            >
                                {{ $t("app.actions.cancel") }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
