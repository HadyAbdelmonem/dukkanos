<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from "vue";
import { router, useForm, usePage } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import { Search } from "lucide-vue-next";
import AppLayout from "../../../Layouts/AppLayout.vue";
import SalesPageHeader from "../../../Components/Sales/SalesPageHeader.vue";
import SalesTotalsBlock from "../../../Components/Sales/SalesTotalsBlock.vue";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";
import SalesEntitySearch from "../../../Components/Sales/SalesEntitySearch.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import { dateOnly, money, quantity } from "../../../Components/Sales/salesFormat";
import {
    accountTypeForMethodCode,
    isValidSplitAmount,
    matchingCashAccount,
} from "../../../utils/paymentAccounts";
import { localizedName } from "../../../utils/localizedName";

// POS screen (F8.2): scan/search, cart,
// held carts, customer, checkout. The cart
// is edited locally; the preview comes from
// the F8.1 endpoint (display only — the
// server recomputes at posting). Saving
// writes the draft (a held cart); checkout
// needs a saved, clean draft.
type LookupUnit = {
    unit_id: number;
    name_ar: string | null;
    conversion_factor: string;
    unit_role: string;
};

type LookupProduct = {
    id: number;
    name_ar: string;
    name_en: string | null;
    sku: string;
    barcode: string | null;
    status: string;
    on_hand: string | null;
    unit_price?: string;
    available_qty?: string | null;
    units: LookupUnit[];
    variants: { id: number; name: string }[];
};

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

type CartLine = {
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    discount_type: "percent" | "amount";
    discount_value: string;
    unit_price_override: string;
    price_edited: boolean;
    is_tax_inclusive: boolean | null;
    cable_roll_id: number | null;
    use_last_price: boolean;
    product_name: string;
    unit_name: string | null;
    variant_name: string | null;
    units: LookupUnit[];
    variants: { id: number; name: string }[];
    on_hand: string | null;
    last_price: LastPriceHistory | null;
    last_price_key: string;
};

type StoredLine = {
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    discount_percent: string;
    discount_amount?: string | null;
    discount_type?: string | null;
    unit_price_override?: string | null;
    is_tax_inclusive: boolean;
    cable_roll_id: number | null;
    use_last_price: boolean;
    product: { id: number; name_ar: string; sku: string } | null;
    variant: { id: number; name: string } | null;
    unit: { id: number; name_ar: string } | null;
};

type Draft = {
    id: number;
    document_number: string;
    status: string;
    customer_id: number;
    warehouse_id: number | null;
    branch_id: number | null;
    salesperson_id?: number | null;
    discount_amount: string;
    invoice_discount_type?: string | null;
    invoice_discount_value?: string | null;
    is_tax_inclusive: boolean;
    subtotal_amount: string;
    tax_amount: string;
    total_amount: string;
    currency: string;
    notes: string | null;
    customer: { id: number; name: string; code: string; is_walk_in: boolean } | null;
    lines: StoredLine[];
};

type PreviewLine = {
    product_id: number;
    variant_id: number | null;
    unit_id: number;
    unit_quantity: string;
    unit_price: string;
    line_total: string;
    tax: string;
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
    would_exceed_limit: boolean;
    has_overdue: boolean;
    needs_approval: boolean;
};

type Preview = {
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

type SplitInput = {
    payment_method_id: number;
    cash_account_id: number;
    amount: string;
    external_reference: string;
};

// A counter sale is cash unless the cashier picks another method:
// the first method used to win, which put a bank transfer with a
// required reference in front of every walk-in.
function defaultPaymentMethodId(): number {
    const cash = props.paymentMethods.find((method) => method.code === "cash");

    return cash?.id ?? props.paymentMethods[0]?.id ?? 0;
}

const props = defineProps<{
    business: { id: number; name: string };
    // The business-level VAT default (business_settings.tax_inclusive).
    // A new document follows it; an existing one keeps its own flag.
    defaultTaxInclusive?: boolean;
    customers: {
        id: number;
        name: string;
        code: string;
        phone?: string | null;
        is_walk_in: boolean;
    }[];
    salespeople?: { id: number; name: string }[];
    canEditPrice?: boolean;
    walkInCustomer: { id: number; name: string; code: string; is_walk_in: boolean };
    warehouses: { id: number; name: string }[];
    branches: { id: number; name_ar: string; name_en?: string | null }[];
    defaultBranchId?: number | null;
    cashAccounts: {
        id: number;
        name_ar: string;
        name_en: string;
        type: string;
        branch_id: number | null;
    }[];
    paymentMethods: {
        id: number;
        code: string;
        name_ar: string;
        name_en: string | null;
        requires_reference: boolean;
        split_eligible: boolean;
        is_manual_entry: boolean;
    }[];
    heldCarts: Draft[];
    activeCart: Draft | null;
    canManage: boolean;
}>();

function storedToCart(line: StoredLine): CartLine {
    return {
        product_id: line.product_id,
        variant_id: line.variant_id,
        unit_id: line.unit_id,
        unit_quantity: line.unit_quantity,
        discount_type: line.discount_type === "amount" ? "amount" : "percent",
        discount_value:
            line.discount_type === "amount" ? (line.discount_amount ?? "0") : line.discount_percent,
        unit_price_override: line.unit_price_override ?? "",
        price_edited: Boolean(line.unit_price_override),
        is_tax_inclusive: line.is_tax_inclusive,
        cable_roll_id: line.cable_roll_id,
        use_last_price: line.use_last_price ?? false,
        product_name: line.product?.name_ar ?? "",
        unit_name: line.unit?.name_ar ?? null,
        variant_name: line.variant?.name ?? null,
        // A held cart only knows its chosen unit/variant; the full
        // option lists arrive with a fresh lookup add.
        units:
            line.unit_id !== null
                ? [
                      {
                          unit_id: line.unit_id,
                          name_ar: line.unit?.name_ar ?? null,
                          conversion_factor: "1",
                          unit_role: "base",
                      },
                  ]
                : [],
        variants:
            line.variant_id !== null
                ? [{ id: line.variant_id, name: line.variant?.name ?? "" }]
                : [],
        on_hand: null,
        last_price: null,
        last_price_key: "",
    };
}

const cart = ref<CartLine[]>(
    props.activeCart !== null ? props.activeCart.lines.map(storedToCart) : [],
);
const customerId = ref<number>(props.activeCart?.customer_id ?? props.walkInCustomer.id);
const warehouseId = ref<number | null>(
    props.activeCart?.warehouse_id ?? props.warehouses[0]?.id ?? null,
);
const branchId = ref<number | null>(
    props.activeCart?.branch_id ?? props.defaultBranchId ?? props.branches[0]?.id ?? null,
);
const invoiceDiscountType = ref<"percent" | "amount">(
    props.activeCart?.invoice_discount_type === "percent" ? "percent" : "amount",
);
const invoiceDiscountAmount = ref<string>(
    props.activeCart?.invoice_discount_value ?? props.activeCart?.discount_amount ?? "0",
);
// The cashier is the seller unless another one is picked: an empty
// seller meant every POS invoice lost its salesperson.
function defaultSalespersonId(): number | null {
    const user = (usePage().props as { auth?: { user?: { id: number } } }).auth?.user;

    return user && (props.salespeople ?? []).some((person) => person.id === user.id)
        ? user.id
        : null;
}

const salespersonId = ref<number | null>(
    props.activeCart?.salesperson_id ?? defaultSalespersonId(),
);
const isTaxInclusive = ref<boolean>(
    props.activeCart?.is_tax_inclusive ?? props.defaultTaxInclusive ?? false,
);
const notes = ref<string>(props.activeCart?.notes ?? "");
const savedDraftId = ref<number | null>(props.activeCart?.id ?? null);
const savedSnapshot = ref<string>(snapshot());
const savedTotal = ref<string | null>(props.activeCart?.total_amount ?? null);
const saving = ref(false);
const saveError = ref<string | null>(null);

function snapshot(): string {
    return JSON.stringify({
        lines: cart.value.map((line) => ({
            product_id: line.product_id,
            variant_id: line.variant_id,
            unit_id: line.unit_id,
            unit_quantity: line.unit_quantity,
            discount_type: line.discount_type,
            discount_value: line.discount_value,
            unit_price_override: line.price_edited ? line.unit_price_override : "",
            is_tax_inclusive: line.is_tax_inclusive,
            cable_roll_id: line.cable_roll_id,
            use_last_price: line.use_last_price,
        })),
        customer_id: customerId.value,
        warehouse_id: warehouseId.value,
        branch_id: branchId.value,
        salesperson_id: salespersonId.value,
        invoice_discount_type: invoiceDiscountType.value,
        invoice_discount_amount: invoiceDiscountAmount.value,
        is_tax_inclusive: isTaxInclusive.value,
        notes: notes.value,
    });
}

const dirty = computed(() => snapshot() !== savedSnapshot.value);

// Why الدفع is not available, in the owner's words. A disabled button
// that explains nothing reads as broken.
const checkoutBlockReason = computed<string | null>(() => {
    if (!props.canManage) {
        return trans("sales.checkout_no_permission");
    }
    if (cart.value.length === 0) {
        return trans("sales.checkout_empty_cart");
    }
    if (branchId.value === null) {
        return trans("sales.checkout_no_branch");
    }
    if (warehouseId.value === null) {
        return trans("sales.checkout_no_warehouse");
    }
    if (zeroTotal.value) {
        return trans("sales.checkout_zero_total");
    }

    return null;
});

// The pricing preview (F8.1): display
// only, debounced after every cart change.
const preview = ref<Preview | null>(null);
const zeroTotal = computed(() => {
    const total = savedTotal.value;
    return total !== undefined && total !== null && total !== "" && Number(total) === 0;
});
const previewError = ref<string | null>(null);
let previewTimer: ReturnType<typeof setTimeout> | null = null;
let previewSequence = 0;

function csrfToken(): string {
    const match = document.cookie.split("; ").find((part) => part.startsWith("XSRF-TOKEN="));
    return match !== undefined ? decodeURIComponent(match.slice("XSRF-TOKEN=".length)) : "";
}

function linePayload(line: CartLine): Record<string, unknown> {
    return {
        product_id: line.product_id,
        variant_id: line.variant_id,
        unit_id: line.unit_id,
        unit_quantity: line.unit_quantity,
        discount_type: line.discount_type,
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

async function fetchPreview(): Promise<void> {
    const sequence = ++previewSequence;
    if (cart.value.length === 0) {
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
                customer_id: customerId.value,
                warehouse_id: warehouseId.value,
                lines: cart.value.map(linePayload),
                invoice_discount_type: invoiceDiscountType.value,
                invoice_discount_value:
                    invoiceDiscountAmount.value === "" ? "0" : invoiceDiscountAmount.value,
                is_tax_inclusive: isTaxInclusive.value,
            }),
        });
        const next = response.ok ? ((await response.json()) as Preview) : null;
        const error = response.ok ? null : await firstError(response);
        if (sequence === previewSequence) {
            preview.value = next;
            previewError.value = error;
        }
    } catch {
        if (sequence === previewSequence) {
            preview.value = null;
            previewError.value = trans("sales.scan_error");
        }
    }
}

// The server's first validation message
// (a price-floor or below-cost refusal)
// instead of the generic scan error.
async function firstError(response: Response): Promise<string> {
    try {
        const data = (await response.json()) as { errors?: Record<string, string[]> };
        const first = data.errors !== undefined ? Object.values(data.errors).flat()[0] : undefined;
        return first ?? trans("sales.scan_error");
    } catch {
        return trans("sales.scan_error");
    }
}

// Price protection (F8.5): a preview
// violation needs a manager's login +
// reason before the draft saves. An
// approval covers one save only.
const approvalOpen = ref(false);
const approval = ref<{ approver_email: string; approver_password: string; reason: string } | null>(
    null,
);
const approvalForm = ref({ approver_email: "", approver_password: "", reason: "" });

function submitApproval(): void {
    approval.value = { ...approvalForm.value };
    approvalOpen.value = false;
    void saveCart();
}

function schedulePreview(): void {
    previewSequence++;
    preview.value = null;
    previewError.value = null;
    if (previewTimer !== null) {
        clearTimeout(previewTimer);
    }
    previewTimer = setTimeout(() => void fetchPreview(), 400);
}

watch(
    [cart, customerId, warehouseId, invoiceDiscountAmount, invoiceDiscountType, isTaxInclusive],
    () => schedulePreview(),
    {
        deep: true,
    },
);

// Last sale price per customer (F8.4):
// fetched per line when its product/unit
// or the customer changes, debounced like
// the preview. The walk-in customer has
// no history (a shared anonymous record),
// so no request is made for it. An applied
// price is cleared as soon as the line's
// item or the customer changes — it belongs
// to the old one.
let lastPriceTimer: ReturnType<typeof setTimeout> | null = null;

function lastPriceKey(line: CartLine): string {
    return `${customerId.value}:${line.product_id}:${line.variant_id ?? ""}:${line.unit_id ?? ""}`;
}

async function fetchLastPrice(index: number): Promise<void> {
    const line = cart.value[index];
    if (line === undefined || line.unit_id === null) {
        return;
    }
    const key = lastPriceKey(line);
    line.last_price_key = key;
    const params = new URLSearchParams({
        customer_id: String(customerId.value),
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
        if (response.ok && line.last_price_key === key) {
            line.last_price = (await response.json()) as LastPriceHistory;
        } else {
            line.last_price = null;
            line.last_price_key = "";
        }
    } catch {
        line.last_price = null;
        line.last_price_key = "";
    }
}

function scheduleLastPrices(): void {
    if (lastPriceTimer !== null) {
        clearTimeout(lastPriceTimer);
    }
    lastPriceTimer = setTimeout(() => {
        cart.value.forEach((line, index) => {
            if (customerId.value === props.walkInCustomer.id) {
                line.last_price = null;
                line.last_price_key = "";
                line.use_last_price = false;
                return;
            }
            if (line.unit_id === null) {
                return;
            }
            if (lastPriceKey(line) !== line.last_price_key) {
                line.use_last_price = false;
                void fetchLastPrice(index);
            }
        });
    }, 400);
}

watch([cart, customerId], () => scheduleLastPrices(), { deep: true });

function applyLastPrice(index: number): void {
    const line = cart.value[index];
    if (line === undefined) {
        return;
    }
    line.use_last_price = true;
    schedulePreview();
}

function clearLastPrice(index: number): void {
    const line = cart.value[index];
    if (line === undefined) {
        return;
    }
    line.use_last_price = false;
    schedulePreview();
}

// Product lookup: barcode / SKU / Arabic
// text (F3.4). Typing searches live
// (debounced 250ms) and only shows the
// matches; Enter fast-adds — one exact
// result is added straight away, no result
// falls back to the scale-barcode parse
// (F3.10); both failing adds nothing and
// shows an error.
const searchQuery = ref("");
const searchResults = ref<LookupProduct[]>([]);
const searchError = ref<string | null>(null);
const searching = ref(false);
const searchInput = ref<HTMLInputElement | null>(null);
let searchTimer: ReturnType<typeof setTimeout> | null = null;

function onSearchInput(): void {
    if (searchTimer !== null) {
        clearTimeout(searchTimer);
    }
    searchTimer = setTimeout(() => void runLookup(true), 250);
}

function baseUnitOf(product: LookupProduct): LookupUnit | undefined {
    return product.units.find((unit) => unit.unit_role === "base") ?? product.units[0];
}

function addProduct(product: LookupProduct, unit: LookupUnit | undefined, quantity: string): void {
    const existing = cart.value.find(
        (line) =>
            line.product_id === product.id &&
            line.variant_id === null &&
            line.unit_id === (unit?.unit_id ?? null),
    );
    if (existing !== undefined) {
        existing.unit_quantity = (Number(existing.unit_quantity) + Number(quantity)).toFixed(3);
        return;
    }
    cart.value.push({
        product_id: product.id,
        variant_id: null,
        unit_id: unit?.unit_id ?? null,
        unit_quantity: quantity,
        discount_type: "percent",
        discount_value: "0",
        unit_price_override: "",
        price_edited: false,
        is_tax_inclusive: null,
        cable_roll_id: null,
        use_last_price: false,
        product_name: localizedName(product),
        unit_name: unit?.name_ar ?? null,
        variant_name: null,
        units: product.units,
        variants: product.variants,
        on_hand: product.on_hand,
        last_price: null,
        last_price_key: "",
    });
}

async function runLookup(live = false): Promise<void> {
    const query = searchQuery.value.trim();
    if (query === "") {
        searchResults.value = [];
        return;
    }
    searching.value = true;
    searchError.value = null;
    try {
        const params = new URLSearchParams({ q: query });
        if (warehouseId.value !== null) {
            params.set("warehouse_id", String(warehouseId.value));
        }
        const response = await fetch(
            `/businesses/${props.business.id}/sales/pos/lookup?${params.toString()}`,
            { headers: { Accept: "application/json" } },
        );
        if (!response.ok) {
            throw new Error("lookup failed");
        }
        const data = (await response.json()) as { products: LookupProduct[] };
        searchResults.value = data.products;
        // Live typing only shows matches;
        // Enter fast-adds a single (or exact
        // barcode) match and falls back to
        // the scale barcode when nothing
        // matches.
        if (live) {
            return;
        }
        const exact = data.products.find(
            (product) => product.barcode !== null && product.barcode === query,
        );
        if (exact !== undefined) {
            addProduct(exact, baseUnitOf(exact), "1");
            searchResults.value = [];
            searchQuery.value = "";
        } else if (data.products.length === 1) {
            addProduct(data.products[0], baseUnitOf(data.products[0]), "1");
            searchResults.value = [];
            searchQuery.value = "";
        } else if (data.products.length === 0) {
            await tryScaleBarcode(query);
        }
    } catch {
        searchError.value = trans("sales.scan_error");
    } finally {
        searching.value = false;
    }
}

async function tryScaleBarcode(code: string): Promise<void> {
    try {
        const params = new URLSearchParams({ barcode: code });
        const response = await fetch(
            `/businesses/${props.business.id}/sales/pos/scale-barcode?${params.toString()}`,
            { headers: { Accept: "application/json" } },
        );
        if (!response.ok) {
            searchError.value = trans("sales.scan_error");
            return;
        }
        const data = (await response.json()) as {
            product_id: number;
            product_name: string;
            quantity: string | null;
            unit_id: number | null;
            unit_name: string | null;
        };
        // The parse carries the base unit, so
        // the weighed line is added directly.
        const existing = cart.value.find(
            (line) =>
                line.product_id === data.product_id &&
                line.variant_id === null &&
                line.unit_id === data.unit_id,
        );
        const quantity = data.quantity ?? "1";
        if (existing !== undefined) {
            existing.unit_quantity = (Number(existing.unit_quantity) + Number(quantity)).toFixed(3);
        } else {
            cart.value.push({
                product_id: data.product_id,
                variant_id: null,
                unit_id: data.unit_id,
                unit_quantity: quantity,
                discount_type: "percent",
                discount_value: "0",
                unit_price_override: "",
                price_edited: false,
                is_tax_inclusive: null,
                cable_roll_id: null,
                product_name: data.product_name,
                unit_name: data.unit_name,
                variant_name: null,
                units:
                    data.unit_id !== null
                        ? [
                              {
                                  unit_id: data.unit_id,
                                  name_ar: data.unit_name,
                                  conversion_factor: "1",
                                  unit_role: "base",
                              },
                          ]
                        : [],
                variants: [],
                on_hand: null,
                use_last_price: false,
                last_price: null,
                last_price_key: "",
            });
        }
        searchResults.value = [];
        searchQuery.value = "";
    } catch {
        searchError.value = trans("sales.scan_error");
    }
}

function pickResult(product: LookupProduct): void {
    addProduct(product, baseUnitOf(product), "1");
    searchResults.value = [];
    searchQuery.value = "";
    searchInput.value?.focus();
}

function removeLine(index: number): void {
    cart.value.splice(index, 1);
}

function onCartUnitChange(index: number): void {
    const line = cart.value[index];
    if (line !== undefined) {
        line.unit_name = line.units.find((unit) => unit.unit_id === line.unit_id)?.name_ar ?? null;
    }
}

function onCartVariantChange(index: number): void {
    const line = cart.value[index];
    if (line !== undefined) {
        line.variant_name =
            line.variants.find((variant) => variant.id === line.variant_id)?.name ?? null;
    }
}

// Saving the cart: the draft is written
// with a plain fetch (JSON, no navigation)
// so the cashier keeps focus and the scan
// flow is never interrupted.
async function saveCart(): Promise<boolean> {
    if (cart.value.length === 0 || saving.value) {
        return false;
    }
    if (preview.value !== null && preview.value.violations.length > 0 && approval.value === null) {
        approvalOpen.value = true;
        return false;
    }
    saving.value = true;
    saveError.value = null;
    const submittedSnapshot = snapshot();
    const payload = {
        customer_id: customerId.value,
        warehouse_id: warehouseId.value,
        branch_id: branchId.value,
        salesperson_id: salespersonId.value,
        invoice_discount_type: invoiceDiscountType.value,
        invoice_discount_value:
            invoiceDiscountAmount.value === "" ? "0" : invoiceDiscountAmount.value,
        is_tax_inclusive: isTaxInclusive.value,
        notes: notes.value,
        approval: approval.value,
        lines: cart.value.map(linePayload),
    };
    try {
        const url =
            savedDraftId.value !== null
                ? `/businesses/${props.business.id}/sales/invoices/${savedDraftId.value}`
                : `/businesses/${props.business.id}/sales/invoices`;
        const response = await fetch(url, {
            method: savedDraftId.value !== null ? "PUT" : "POST",
            headers: {
                "Content-Type": "application/json",
                Accept: "application/json",
                "X-XSRF-TOKEN": csrfToken(),
            },
            body: JSON.stringify(payload),
        });
        if (!response.ok) {
            saveError.value = await firstError(response);
            return false;
        }
        const data = (await response.json()) as { invoice: { id: number; total_amount: string } };
        approval.value = null;
        approvalForm.value = { approver_email: "", approver_password: "", reason: "" };
        savedDraftId.value = data.invoice.id;
        savedTotal.value = data.invoice.total_amount;
        savedSnapshot.value = submittedSnapshot;
        router.reload({ only: ["heldCarts"] });
        return true;
    } catch {
        saveError.value = trans("sales.scan_error");
        return false;
    } finally {
        saving.value = false;
    }
}

const discardCartOpen = ref(false);

function requestNewCart(): void {
    if (dirty.value && cart.value.length > 0) {
        discardCartOpen.value = true;
        return;
    }
    newCart();
}

function newCart(): void {
    cart.value = [];
    customerId.value = props.walkInCustomer.id;
    invoiceDiscountAmount.value = "0";
    invoiceDiscountType.value = "amount";
    salespersonId.value = defaultSalespersonId();
    isTaxInclusive.value = false;
    notes.value = "";
    savedDraftId.value = null;
    savedTotal.value = null;
    checkoutDraftId.value = null;
    checkoutState.value = "idle";
    savedSnapshot.value = snapshot();
    preview.value = null;
    searchQuery.value = "";
    searchResults.value = [];
    searchInput.value?.focus();
}

function openHeldCart(draft: Draft): void {
    router.get(`/businesses/${props.business.id}/sales/pos`, { cart: draft.id });
}

// Checkout: split payments, cash tendered,
// change due, receipt preview. Every split
// names its destination account (E8.4) —
// the form has no default account.
const checkoutOpen = ref(false);
const checkoutForm = useForm({
    idempotency_key: crypto.randomUUID(),
    splits: [] as SplitInput[],
    cash_tendered: "",
    notes: "",
    approval: null as {
        approver_email: string;
        approver_password: string;
        reason: string;
    } | null,
});

// The credit approval is its own
// payload (the draft save never needs
// it — the credit is created at the
// checkout, so the approval rides on
// the checkout form).
const checkoutApprovalForm = ref({
    approver_email: "",
    approver_password: "",
    reason: "",
});

// F8.6: the approval fields show when
// the preview says the credit needs one,
// or when the checkout just failed for
// want of one (the numbers moved since
// the preview).
const creditNeedsApproval = computed(
    () =>
        preview.value?.credit?.needs_approval === true ||
        checkoutForm.errors.approval !== undefined,
);

const splitTotal = computed(() =>
    checkoutForm.splits.reduce((sum, split) => sum + Number(split.amount || 0), 0),
);

const cashSplitTotal = computed(() =>
    checkoutForm.splits.reduce((sum, split) => {
        const account = props.cashAccounts.find((item) => item.id === split.cash_account_id);
        return account !== undefined && account.type === "cashbox"
            ? sum + Number(split.amount || 0)
            : sum;
    }, 0),
);

const changeDue = computed(() => {
    if (checkoutForm.cash_tendered === "") {
        return 0;
    }
    return Math.max(0, Number(checkoutForm.cash_tendered) - cashSplitTotal.value);
});

const remaining = computed(() => {
    const total = Number(savedTotal.value ?? 0);
    return total - splitTotal.value;
});

// Checkout state (F12.6, E12.5): idle → submitting → (the visit
// redirects on success) or failed. The sale is never claimed posted
// until the server answers: `confirmed` is not a state we show, the
// redirect to the invoice page IS the confirmation.
const checkoutState = ref<"idle" | "submitting" | "failed">("idle");

// The idempotency key is stable per draft (F12.6): it is minted when
// the checkout opens for a draft and kept across retries, so a retry
// after a lost response re-sends the SAME key and the server returns
// the posted sale instead of a post_conflict. It is minted again only
// for a new draft (see openCheckout) or a new cart (see newCart).
const checkoutDraftId = ref<number | null>(null);

// The account a method's money belongs in (shared with
// PaymentSplitEntry): never simply the first account in the list.
function accountForMethod(methodId: number): number {
    const method = props.paymentMethods.find((item) => item.id === methodId);
    return matchingCashAccount(props.cashAccounts, method?.code)?.id ?? 0;
}

function splitAccountMismatch(split: SplitInput): boolean {
    const method = props.paymentMethods.find((item) => item.id === split.payment_method_id);
    return (
        accountTypeForMethodCode(method?.code) !== undefined &&
        matchingCashAccount(props.cashAccounts, method?.code) === null &&
        split.cash_account_id === 0
    );
}

function onSplitMethodChange(split: SplitInput): void {
    split.cash_account_id = accountForMethod(split.payment_method_id);
}

const checkoutError = ref<string | null>(null);

async function openCheckout(): Promise<void> {
    if (checkoutBlockReason.value !== null) {
        return;
    }

    // A pay click saves the cart first (18 Dec 2026): the button used to
    // stay disabled until the cashier pressed "hold cart", which read as
    // a broken button. Any failure leaves the reason on screen.
    if (savedDraftId.value === null || dirty.value) {
        const saved = await saveCart();

        if (!saved) {
            return;
        }
    }
    if (checkoutDraftId.value !== savedDraftId.value) {
        checkoutDraftId.value = savedDraftId.value;
        checkoutForm.idempotency_key = crypto.randomUUID();
    }
    checkoutState.value = "idle";
    checkoutError.value = null;
    checkoutForm.splits = [
        {
            payment_method_id: defaultPaymentMethodId(),
            cash_account_id: accountForMethod(defaultPaymentMethodId()),
            amount: savedTotal.value ?? "0",
            external_reference: "",
        },
    ];
    checkoutForm.cash_tendered = "";
    checkoutForm.notes = notes.value;
    checkoutForm.approval = null;
    checkoutOpen.value = true;
}

function addSplit(): void {
    const methodId = defaultPaymentMethodId();
    checkoutForm.splits.push({
        payment_method_id: methodId,
        cash_account_id: accountForMethod(methodId),
        amount: "",
        external_reference: "",
    });
}

function removeSplit(index: number): void {
    if (checkoutForm.splits.length > 1) {
        checkoutForm.splits.splice(index, 1);
    }
}

function confirmCheckout(): void {
    if (savedDraftId.value === null || checkoutState.value === "submitting") {
        return;
    }
    // Same guards as PaymentSplitEntry: a required reference, a
    // chosen account, and finite amounts that never exceed the total.
    const total = Number(savedTotal.value ?? 0);
    for (const split of checkoutForm.splits) {
        if (split.cash_account_id === 0) {
            checkoutError.value = trans("sales.split_account_mismatch");
            return;
        }
        if (
            methodRequiresReference(split.payment_method_id) &&
            split.external_reference.trim() === ""
        ) {
            checkoutError.value = trans("payments.reference_required");
            return;
        }
        if (!isValidSplitAmount(Number(split.amount), total)) {
            checkoutError.value = trans("sales.split_amount_invalid");
            return;
        }
    }
    if (splitTotal.value > total + 0.005) {
        checkoutError.value = trans("sales.splits_over_total");
        return;
    }
    checkoutError.value = null;
    checkoutForm.approval = creditNeedsApproval.value ? { ...checkoutApprovalForm.value } : null;
    // The key is NOT regenerated here: a retry after a lost response
    // must carry the same key (see checkoutDraftId above).
    checkoutState.value = "submitting";
    checkoutForm.post(
        `/businesses/${props.business.id}/sales/invoices/${savedDraftId.value}/checkout`,
        {
            onSuccess: () => {
                // The server confirmed the sale and the visit redirects
                // to the invoice page; nothing is claimed before this.
                checkoutState.value = "idle";
            },
            onError: () => {
                // Validation errors land in checkoutForm.errors and are
                // shown by the dialog; the sale is not posted.
                checkoutState.value = "idle";
            },
            onNetworkError: () => {
                // No answer from the server: the sale may or may not
                // have posted. The cart and the key are kept, and the
                // retry button below re-sends the SAME key, so a replay
                // returns the posted sale instead of double-posting.
                checkoutState.value = "failed";
            },
        },
    );
}

function methodRequiresReference(id: number): boolean {
    return props.paymentMethods.find((item) => item.id === id)?.requires_reference === true;
}

function methodName(id: number): string {
    const method = props.paymentMethods.find((item) => item.id === id);
    return method ? localizedName(method) : "";
}

function accountName(id: number): string {
    const account = props.cashAccounts.find((item) => item.id === id);
    return account ? `${localizedName(account)} (#${account.id})` : "";
}

// Keyboard-first (documented on the page):
// F2 focuses the scan box, F9 opens
// checkout, F4 saves the cart, F6 starts
// a new cart, Esc closes the dialog.
function onKeydown(event: KeyboardEvent): void {
    if (event.key === "F2") {
        event.preventDefault();
        searchInput.value?.focus();
    } else if (event.key === "F9") {
        event.preventDefault();
        openCheckout();
    } else if (event.key === "F4") {
        event.preventDefault();
        void saveCart();
    } else if (event.key === "F6") {
        event.preventDefault();
        requestNewCart();
    } else if (event.key === "Escape" && checkoutOpen.value) {
        checkoutOpen.value = false;
    } else if (event.key === "Escape" && approvalOpen.value) {
        approvalOpen.value = false;
    }
}

onMounted(() => {
    window.addEventListener("keydown", onKeydown);
    void fetchPreview();
});

onUnmounted(() => {
    window.removeEventListener("keydown", onKeydown);
    if (previewTimer !== null) {
        clearTimeout(previewTimer);
    }
    if (searchTimer !== null) {
        clearTimeout(searchTimer);
    }
});
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-6xl flex-col gap-6">
            <SalesPageHeader :title="$t('sales.pos')">
                <template #badge>
                    <span
                        v-if="dirty"
                        class="rounded border border-amber-300 bg-amber-50 px-2 py-1 text-sm"
                    >
                        {{ $t("sales.unsaved_changes") }}
                    </span>
                </template>
            </SalesPageHeader>

            <div class="flex flex-wrap gap-2">
                <div class="flex min-w-56 flex-col gap-1 text-sm">
                    {{ $t("sales.customer") }}
                    <SalesEntitySearch
                        :model-value="customerId"
                        :placeholder="$t('sales.customer_search_placeholder')"
                        :options="
                            props.customers.map((customer) => ({
                                id: customer.id,
                                label: customer.name,
                                sublabel: customer.phone ?? customer.code,
                            }))
                        "
                        @update:model-value="customerId = $event ?? props.walkInCustomer.id"
                    />
                </div>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.salesperson") }}
                    <select
                        v-model="salespersonId"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option :value="null">—</option>
                        <option
                            v-for="person in props.salespeople ?? []"
                            :key="person.id"
                            :value="person.id"
                        >
                            {{ person.name }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.warehouse") }}
                    <select
                        v-model="warehouseId"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option :value="null">—</option>
                        <option
                            v-for="warehouse in props.warehouses"
                            :key="warehouse.id"
                            :value="warehouse.id"
                        >
                            {{ warehouse.name }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.branch") }}
                    <select
                        v-model="branchId"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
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
            </div>

            <div class="flex flex-col gap-2">
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("sales.search_placeholder") }}
                </label>
                <div class="relative">
                    <Search
                        class="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                    />
                    <input
                        ref="searchInput"
                        v-model="searchQuery"
                        type="text"
                        :placeholder="$t('sales.search_placeholder')"
                        class="w-full rounded-lg border border-slate-300 py-2 ps-9 pe-3 text-sm"
                        @input="onSearchInput"
                        @keyup.enter="runLookup(false)"
                    />
                </div>
                <p v-if="searchError" class="text-sm text-red-700">{{ searchError }}</p>
                <ul v-if="searchResults.length > 0" class="flex flex-col gap-1">
                    <li
                        v-for="product in searchResults"
                        :key="product.id"
                        class="flex items-center justify-between rounded-lg border border-slate-200 bg-slate-50 px-3 py-2"
                    >
                        <button type="button" class="text-start" @click="pickResult(product)">
                            {{ localizedName(product) }} ({{ product.sku }})
                            <span v-if="product.unit_price !== undefined">
                                · {{ $t("sales.unit_price") }}: {{ money(product.unit_price) }}
                            </span>
                            <span v-if="product.on_hand !== null">
                                · {{ $t("sales.on_hand") }}: {{ quantity(product.on_hand) }}
                            </span>
                            <span
                                v-else-if="
                                    product.available_qty !== undefined &&
                                    product.available_qty !== null
                                "
                            >
                                · {{ $t("sales.on_hand") }}:
                                {{ quantity(product.available_qty) }}
                            </span>
                        </button>
                    </li>
                </ul>
            </div>

            <EmptyState v-if="cart.length === 0" :title="$t('sales_pages.empty_cart')" />
            <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.product") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.unit") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.quantity") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.line_discount") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.unit_price") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.total") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-for="(line, index) in cart" :key="index">
                            <tr class="border-t border-slate-200">
                                <td class="px-4 py-2">
                                    {{ line.product_name }}
                                    <span v-if="line.on_hand !== null">
                                        ({{ $t("sales.on_hand") }}: {{ quantity(line.on_hand) }})
                                    </span>
                                    <label
                                        v-if="line.variants.length > 0"
                                        class="mt-1 flex flex-col gap-1 text-sm"
                                    >
                                        {{ $t("sales.variant") }}
                                        <select
                                            v-model="line.variant_id"
                                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                            @change="onCartVariantChange(index)"
                                        >
                                            <option :value="null">
                                                {{ $t("sales_pages.no_variant") }}
                                            </option>
                                            <option
                                                v-for="variant in line.variants"
                                                :key="variant.id"
                                                :value="variant.id"
                                            >
                                                {{ variant.name }}
                                            </option>
                                        </select>
                                    </label>
                                </td>
                                <td class="px-4 py-2">
                                    <label class="flex flex-col gap-1 text-sm">
                                        {{ $t("sales.unit") }}
                                        <select
                                            v-model="line.unit_id"
                                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                            @change="onCartUnitChange(index)"
                                        >
                                            <option
                                                v-for="unit in line.units"
                                                :key="unit.unit_id"
                                                :value="unit.unit_id"
                                            >
                                                {{ unit.name_ar ?? "—" }}
                                            </option>
                                        </select>
                                    </label>
                                </td>
                                <td class="px-4 py-2">
                                    <input
                                        v-model="line.unit_quantity"
                                        type="text"
                                        inputmode="decimal"
                                        :aria-label="$t('sales.quantity')"
                                        class="w-20 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    />
                                </td>
                                <td class="px-4 py-2">
                                    <span class="flex items-center gap-1">
                                        <select
                                            v-model="line.discount_type"
                                            :aria-label="$t('sales.line_discount')"
                                            class="rounded-lg border border-slate-300 px-2 py-2 text-sm"
                                        >
                                            <option value="percent">
                                                {{ $t("sales.discount_type_percent") }}
                                            </option>
                                            <option value="amount">
                                                {{ $t("sales.discount_type_amount") }}
                                            </option>
                                        </select>
                                        <input
                                            v-model="line.discount_value"
                                            type="text"
                                            inputmode="decimal"
                                            :aria-label="$t('sales.line_discount')"
                                            class="w-16 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                        />
                                    </span>
                                </td>
                                <td class="px-4 py-2">
                                    <input
                                        v-model="line.unit_price_override"
                                        type="text"
                                        inputmode="decimal"
                                        :disabled="!props.canEditPrice"
                                        :aria-label="$t('sales.unit_price')"
                                        :placeholder="
                                            preview?.lines[index]
                                                ? preview.lines[index].unit_price
                                                : ''
                                        "
                                        class="w-24 rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:opacity-50"
                                        @input="line.price_edited = line.unit_price_override !== ''"
                                    />
                                </td>
                                <td class="px-4 py-2">
                                    {{
                                        preview?.lines[index]
                                            ? money(preview.lines[index].line_total)
                                            : "—"
                                    }}
                                </td>
                                <td class="px-4 py-2">
                                    <button
                                        type="button"
                                        :aria-label="$t('sales_pages.remove_line')"
                                        :title="$t('sales_pages.remove_line')"
                                        @click="removeLine(index)"
                                    >
                                        ✕
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="line.last_price !== null" class="border-t border-slate-200">
                                <td colspan="7" class="px-4 py-2 text-sm">
                                    <span v-if="line.last_price.last !== null">
                                        {{ $t("sales.last_price") }}:
                                        {{ money(line.last_price.last.unit_price) }}
                                        ({{ dateOnly(line.last_price.last.date) }}،
                                        {{ $t("sales.quantity") }}:
                                        {{ quantity(line.last_price.last.unit_quantity) }}) ·
                                        {{ $t("sales.last_price_average") }}:
                                        {{ money(line.last_price.average) }}
                                        <span
                                            v-for="(point, pointIndex) in line.last_price
                                                .last_three"
                                            :key="pointIndex"
                                        >
                                            <span v-if="pointIndex > 0"> · </span
                                            >{{ money(point.unit_price) }} ({{
                                                dateOnly(point.date)
                                            }})
                                        </span>
                                    </span>
                                    <span v-else>{{ $t("sales.last_price_none") }}</span>
                                    <button
                                        v-if="line.last_price.last !== null && !line.use_last_price"
                                        type="button"
                                        class="ms-2 rounded-lg border border-slate-300 px-2 py-1 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                        @click="applyLastPrice(index)"
                                    >
                                        {{ $t("sales.last_price_apply") }}
                                    </button>
                                    <span
                                        v-if="line.use_last_price"
                                        class="ms-2 rounded bg-cyan-100 px-2 py-1 text-cyan-800"
                                    >
                                        {{ $t("sales.last_price_applied") }}
                                    </span>
                                    <button
                                        v-if="line.use_last_price"
                                        type="button"
                                        class="ms-2 rounded-lg border border-slate-300 px-2 py-1 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                        @click="clearLastPrice(index)"
                                    >
                                        {{ $t("sales.last_price_clear") }}
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div class="flex flex-wrap items-center gap-4">
                <label class="flex items-center gap-2">
                    {{ $t("sales.invoice_discount") }}
                    <select
                        v-model="invoiceDiscountType"
                        class="rounded-lg border border-slate-300 px-2 py-2 text-sm"
                    >
                        <option value="percent">{{ $t("sales.discount_type_percent") }}</option>
                        <option value="amount">{{ $t("sales.discount_type_amount") }}</option>
                    </select>
                    <input
                        v-model="invoiceDiscountAmount"
                        type="text"
                        inputmode="decimal"
                        class="w-28 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label
                    class="flex w-full basis-full flex-col gap-1 text-sm sm:w-auto sm:min-w-56 sm:flex-1 sm:basis-auto"
                >
                    {{ $t("sales.notes") }}
                    <input
                        v-model="notes"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex items-center gap-2">
                    <input v-model="isTaxInclusive" type="checkbox" />
                    {{ $t("sales.tax_inclusive_option") }}
                </label>
                <SalesTotalsBlock
                    v-if="preview"
                    class="w-full"
                    :rows="[
                        { label: $t('sales_pages.before_discount'), value: preview.gross_total },
                        {
                            label: $t('sales.discount'),
                            value: -(
                                Number(preview.line_discount_total) +
                                Number(preview.invoice_discount_total)
                            ),
                        },
                        { label: $t('sales_pages.net'), value: preview.net_total },
                        { label: $t('sales.tax'), value: preview.tax_total },
                        { label: $t('sales.total'), value: preview.total, strong: true },
                    ]"
                    :note="
                        isTaxInclusive
                            ? $t('sales.tax_inclusive')
                            : $t('sales_pages.tax_exclusive_note')
                    "
                />
                <p v-if="previewError" class="text-sm text-red-700">{{ previewError }}</p>
                <p
                    v-for="warning in preview?.warnings ?? []"
                    :key="`warn-${warning.line_index}`"
                    class="rounded bg-yellow-100 px-2 py-1 text-sm text-yellow-800"
                >
                    {{ $t("sales.below_cost_warning") }} — {{ warning.product_name }}
                </p>
                <p
                    v-if="preview !== null && preview.violations.length > 0"
                    class="rounded bg-red-100 px-2 py-1 text-sm text-red-800"
                >
                    {{ $t("sales.price_approval_required") }}
                </p>
                <p
                    v-if="preview?.credit !== null && preview?.credit !== undefined"
                    class="text-sm text-slate-600"
                >
                    {{ $t("sales.credit_position_outstanding") }}:
                    {{ money(preview.credit.outstanding) }} ·
                    {{ $t("sales.credit_position_limit") }}: {{ money(preview.credit.limit) }}
                    <span v-if="preview.credit.has_overdue" class="text-red-700">
                        · {{ $t("sales.credit_position_overdue") }}:
                        {{ money(preview.credit.overdue_outstanding) }}
                    </span>
                </p>
                <p
                    v-if="preview?.credit?.would_exceed_limit"
                    class="rounded bg-yellow-100 px-2 py-1 text-sm text-yellow-800"
                >
                    {{
                        $t("sales.credit_limit_warning", {
                            outstanding: preview.credit.outstanding,
                            limit: preview.credit.limit,
                        })
                    }}
                </p>
            </div>

            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    :disabled="!canManage || cart.length === 0 || saving"
                    @click="saveCart"
                >
                    {{ $t("sales.hold_cart") }}
                </button>
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="requestNewCart"
                >
                    {{ $t("sales.new_cart") }}
                </button>
                <button
                    type="button"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    :disabled="checkoutBlockReason !== null"
                    @click="openCheckout"
                >
                    {{ $t("sales.checkout") }}
                </button>
                <p v-if="checkoutBlockReason" class="self-center text-sm text-slate-600">
                    {{ checkoutBlockReason }}
                </p>
                <p v-if="saveError" class="self-center text-sm text-red-700">{{ saveError }}</p>
            </div>

            <div
                v-if="approvalOpen"
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
            >
                <div
                    class="flex w-full max-w-md flex-col gap-4 rounded-xl bg-white p-6"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="pos-approval-title"
                >
                    <h2 id="pos-approval-title" class="text-base font-semibold">
                        {{ $t("sales.price_approval_title") }}
                    </h2>
                    <p class="text-sm text-slate-600">{{ $t("sales.price_approval_required") }}</p>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.price_approval_approver") }}
                        <input
                            v-model="approvalForm.approver_email"
                            type="email"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.price_approval_password") }}
                        <input
                            v-model="approvalForm.approver_password"
                            type="password"
                            required
                            autocomplete="off"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.price_approval_reason") }}
                        <input
                            v-model="approvalForm.reason"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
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

            <div class="flex flex-col gap-2">
                <h2 class="text-base font-semibold">{{ $t("sales.held_carts") }}</h2>
                <p v-if="props.heldCarts.length === 0" class="text-sm text-slate-600">
                    {{ $t("sales_pages.held_carts_empty") }}
                </p>
                <ul class="flex flex-col gap-1">
                    <li
                        v-for="draft in props.heldCarts"
                        :key="draft.id"
                        class="flex items-center justify-between rounded-lg border border-slate-200 bg-slate-50 px-3 py-2"
                    >
                        <button type="button" @click="openHeldCart(draft)">
                            {{ draft.document_number }} · {{ draft.customer?.name }} ·
                            {{ money(draft.total_amount, draft.currency) }}
                        </button>
                        <span v-if="draft.id === savedDraftId" class="text-sm text-slate-600">
                            {{ $t("sales.draft") }}
                        </span>
                    </li>
                </ul>
            </div>

            <p class="text-sm text-slate-600">
                {{ $t("sales.shortcuts") }}: F2 {{ $t("sales.search_placeholder") }} · F9
                {{ $t("sales.checkout") }} · F4 {{ $t("sales.hold_cart") }} · F6
                {{ $t("sales.new_cart") }} · Esc {{ $t("app.actions.close") }}
            </p>
            <p class="text-sm text-slate-500">
                {{ $t("onboarding.pos_hint") }}
                <a href="/help/manual" class="font-medium text-cyan-700 hover:underline">
                    {{ $t("onboarding.help_link") }}
                </a>
            </p>

            <div
                v-if="checkoutOpen"
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
            >
                <div
                    class="flex max-h-full w-full max-w-2xl flex-col gap-4 overflow-auto rounded-xl bg-white p-6"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="pos-checkout-title"
                >
                    <div class="flex items-center justify-between">
                        <h2 id="pos-checkout-title" class="text-base font-semibold">
                            {{ $t("sales.checkout") }}
                        </h2>
                        <button
                            type="button"
                            class="grid h-11 w-11 place-items-center rounded-lg"
                            :aria-label="$t('app.actions.close')"
                            @click="checkoutOpen = false"
                        >
                            ✕
                        </button>
                    </div>

                    <p>
                        {{ $t("sales.total") }}:
                        {{ money(preview?.total ?? props.activeCart?.total_amount ?? "0") }}
                    </p>

                    <SalesFormErrors :errors="checkoutForm.errors" />

                    <p
                        v-if="preview?.credit?.would_exceed_limit"
                        class="rounded bg-yellow-100 px-2 py-1 text-sm text-yellow-800"
                    >
                        {{
                            $t("sales.credit_limit_warning", {
                                outstanding: money(preview.credit.outstanding),
                                limit: money(preview.credit.limit),
                            })
                        }}
                    </p>
                    <p
                        v-if="preview?.credit?.has_overdue"
                        class="rounded bg-red-100 px-2 py-1 text-sm text-red-800"
                    >
                        {{
                            $t("sales.credit_overdue_blocked", {
                                overdue: money(preview.credit.overdue_outstanding),
                            })
                        }}
                    </p>

                    <div
                        v-if="creditNeedsApproval"
                        class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
                    >
                        <h3 class="text-base font-semibold">
                            {{ $t("sales.price_approval_title") }}
                        </h3>
                        <p class="text-sm text-slate-600">
                            {{ $t("sales.credit_approval_required") }}
                        </p>
                        <label class="flex flex-col gap-1 text-sm">
                            {{ $t("sales.price_approval_approver") }}
                            <input
                                v-model="checkoutApprovalForm.approver_email"
                                type="email"
                                required
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </label>
                        <label class="flex flex-col gap-1 text-sm">
                            {{ $t("sales.price_approval_password") }}
                            <input
                                v-model="checkoutApprovalForm.approver_password"
                                type="password"
                                required
                                autocomplete="off"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </label>
                        <label class="flex flex-col gap-1 text-sm">
                            {{ $t("sales.price_approval_reason") }}
                            <input
                                v-model="checkoutApprovalForm.reason"
                                type="text"
                                required
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </label>
                        <p v-if="checkoutForm.errors.approval" class="text-sm text-red-700">
                            {{ checkoutForm.errors.approval }}
                        </p>
                    </div>

                    <div class="flex flex-col gap-3">
                        <div
                            v-for="(split, index) in checkoutForm.splits"
                            :key="index"
                            class="flex flex-wrap items-end gap-2 rounded-xl border border-slate-200 bg-white px-4 py-4"
                        >
                            <span class="w-full text-sm font-semibold">
                                {{ $t("sales_pages.split_number", { number: String(index + 1) }) }}
                            </span>
                            <label class="flex flex-col gap-1 text-sm">
                                {{ $t("sales.payment_method") }}
                                <select
                                    v-model="split.payment_method_id"
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    @change="onSplitMethodChange(split)"
                                >
                                    <option
                                        v-for="method in props.paymentMethods"
                                        :key="method.id"
                                        :value="method.id"
                                    >
                                        {{ localizedName(method) }}
                                    </option>
                                </select>
                            </label>
                            <label class="flex flex-col gap-1 text-sm">
                                {{ $t("sales.cash_account") }}
                                <select
                                    v-model="split.cash_account_id"
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                >
                                    <option :value="0">—</option>
                                    <option
                                        v-for="account in props.cashAccounts"
                                        :key="account.id"
                                        :value="account.id"
                                    >
                                        {{ localizedName(account) }} (#{{ account.id }})
                                    </option>
                                </select>
                            </label>
                            <label class="flex flex-col gap-1 text-sm">
                                {{ $t("sales.amount") }}
                                <input
                                    v-model="split.amount"
                                    type="text"
                                    inputmode="decimal"
                                    class="w-28 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                            </label>
                            <label class="flex flex-col gap-1 text-sm">
                                {{ $t("sales.operation_reference")
                                }}<span v-if="methodRequiresReference(split.payment_method_id)">
                                    *</span
                                >
                                <input
                                    v-model="split.external_reference"
                                    type="text"
                                    :required="methodRequiresReference(split.payment_method_id)"
                                    class="w-32 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                            </label>
                            <button
                                type="button"
                                :aria-label="$t('sales_pages.remove_line')"
                                :title="$t('sales_pages.remove_line')"
                                @click="removeSplit(index)"
                            >
                                ✕
                            </button>
                        </div>
                        <button
                            type="button"
                            class="self-start rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="addSplit"
                        >
                            + {{ $t("sales.add_split") }}
                        </button>
                    </div>

                    <p
                        v-if="checkoutForm.splits.some((split) => splitAccountMismatch(split))"
                        class="text-sm font-medium text-amber-700"
                        role="alert"
                    >
                        {{ $t("sales.split_account_mismatch") }}
                    </p>
                    <p v-if="checkoutError" class="text-sm font-medium text-red-700" role="alert">
                        {{ checkoutError }}
                    </p>
                    <p>{{ $t("sales.remaining") }}: {{ money(remaining) }}</p>

                    <label class="flex items-center gap-2">
                        {{ $t("sales.cash_tendered") }}
                        <input
                            v-model="checkoutForm.cash_tendered"
                            type="text"
                            inputmode="decimal"
                            class="w-32 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <p>{{ $t("sales.change_due") }}: {{ money(changeDue) }}</p>

                    <div
                        class="flex flex-col gap-1 rounded-xl border border-slate-200 bg-white px-4 py-3"
                    >
                        <h3 class="text-base font-semibold">{{ $t("sales.receipt") }}</h3>
                        <p
                            v-for="(split, index) in checkoutForm.splits"
                            :key="index"
                            class="text-sm"
                        >
                            {{ methodName(split.payment_method_id) }} · {{ money(split.amount) }} ·
                            {{ accountName(split.cash_account_id) }}
                        </p>
                        <p class="text-sm">
                            {{ $t("sales.cash_tendered") }}:
                            {{
                                checkoutForm.cash_tendered ? money(checkoutForm.cash_tendered) : "—"
                            }}
                            · {{ $t("sales.change_due") }}: {{ money(changeDue) }}
                        </p>
                    </div>

                    <div class="flex flex-col gap-2">
                        <p v-if="checkoutState === 'submitting'" class="text-sm text-slate-600">
                            {{ $t("connectivity.checkout_pending") }}
                        </p>
                        <template v-if="checkoutState === 'failed'">
                            <p class="text-sm font-semibold text-red-700">
                                {{ $t("connectivity.checkout_failed") }}
                            </p>
                            <p class="text-sm text-slate-600">
                                {{ $t("connectivity.not_posted_yet") }}
                            </p>
                        </template>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-if="checkoutState === 'failed'"
                                type="button"
                                class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                                @click="confirmCheckout"
                            >
                                {{ $t("connectivity.retry_checkout") }}
                            </button>
                            <button
                                v-else
                                type="button"
                                class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                                :disabled="checkoutState === 'submitting'"
                                @click="confirmCheckout"
                            >
                                {{ $t("sales.checkout") }}
                            </button>
                            <button
                                type="button"
                                class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="checkoutOpen = false"
                            >
                                {{ $t("app.actions.cancel") }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <ConfirmDialog
                :open="discardCartOpen"
                :title="$t('sales_pages.discard_cart_title')"
                :message="$t('sales_pages.discard_cart_message')"
                :confirm-label="$t('sales.new_cart')"
                @confirm="
                    discardCartOpen = false;
                    newCart();
                "
                @cancel="discardCartOpen = false"
            />
        </div>
    </AppLayout>
</template>
