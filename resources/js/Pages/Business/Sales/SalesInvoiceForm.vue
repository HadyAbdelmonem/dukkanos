<script setup lang="ts">
import { computed, reactive, ref, watch } from "vue";
import { useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import { Search } from "lucide-vue-next";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Sales invoice form (F8.3): one form for
// a non-POS create and a draft edit. Lines
// are dynamic rows; the product is picked
// from a live autocomplete (name / SKU /
// barcode), the unit select lists the
// chosen product's units (the base unit
// is the default), the variant select its
// variants, and the roll select the
// cuttable cable rolls for the product in
// the chosen warehouse. All amounts are
// recomputed on the server — the form never
// sends a tax amount or a total; the F8.1
// pricing preview below is display only.
// The unit price is an override input only
// when the user may edit prices
// (canEditPrice); the line discount can be
// a percent or a fixed amount, and so can
// the invoice discount.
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

type LineInput = {
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    discount_type: DiscountType;
    discount_value: string;
    discount_percent: string;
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
    discount_type?: string | null;
    discount_value?: string | null;
    unit_price_override?: string | null;
    is_tax_inclusive: boolean;
    cable_roll_id: number | null;
    use_last_price: boolean;
    product: { id: number; name_ar: string; sku: string } | null;
    variant: { id: number; name: string } | null;
    unit: { id: number; name_ar: string } | null;
    cableRoll: { id: number; roll_code: string } | null;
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

type LookupProduct = {
    id: number;
    sku: string;
    name_ar: string;
    name_en: string | null;
    barcode: string | null;
    unit_price: string;
    available_qty: string | null;
    unit_id: number | null;
    unit_name: string | null;
};

type PaymentType = "cash" | "credit" | "partial";

const props = defineProps<{
    business: { id: number; name: string };
    invoice: {
        id: number;
        customer_id: number;
        warehouse_id: number | null;
        branch_id: number | null;
        salesperson_id: number | null;
        discount_amount: string;
        invoice_discount_type?: string | null;
        payment_type?: string | null;
        paid_amount?: string | null;
        cash_account_id?: number | null;
        payment_method_id?: number | null;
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
    }[];
    warehouses: { id: number; name: string }[];
    branches: { id: number; name_ar: string }[];
    salespeople: { id: number; name: string }[];
    currencies: string[];
    baseCurrency: string;
    products: { id: number; name_ar: string; sku: string }[];
    productUnits: {
        product_id: number;
        unit_id: number;
        unit_name: string;
        unit_role: string;
        conversion_factor: string;
    }[];
    productVariants: { id: number; product_id: number; name: string }[];
    canEditPrice?: boolean;
    cashAccounts?: { id: number; name_ar: string }[];
    paymentMethods?: { id: number; name: string }[];
    default_customer_credit_limit?: string | number | null;
}>();

function storedLineToInput(line: StoredLine): LineInput {
    const discountType: DiscountType = line.discount_type === "amount" ? "amount" : "percent";
    const discountValue = line.discount_value ?? line.discount_percent ?? "0";
    return {
        product_id: line.product_id,
        variant_id: line.variant_id,
        unit_id: line.unit_id,
        unit_quantity: line.unit_quantity,
        discount_type: discountType,
        discount_value: discountValue,
        discount_percent: discountType === "percent" ? discountValue : "0",
        unit_price_override: line.unit_price_override ?? "",
        is_tax_inclusive: line.is_tax_inclusive,
        cable_roll_id: line.cable_roll_id,
        use_last_price: line.use_last_price ?? false,
    };
}

function blankLine(): LineInput {
    return {
        product_id: 0,
        variant_id: null,
        unit_id: null,
        unit_quantity: "1",
        discount_type: "percent",
        discount_value: "0",
        discount_percent: "0",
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

const form = useForm({
    customer_id: props.invoice?.customer_id ?? props.customers[0]?.id ?? 0,
    warehouse_id: props.invoice?.warehouse_id ?? props.warehouses[0]?.id ?? null,
    branch_id: props.invoice?.branch_id ?? null,
    salesperson_id: props.invoice?.salesperson_id ?? null,
    payment_type: initialPaymentType,
    paid_amount: props.invoice?.paid_amount ?? "",
    cash_account_id: props.invoice?.cash_account_id ?? props.cashAccounts?.[0]?.id ?? null,
    payment_method_id: props.invoice?.payment_method_id ?? props.paymentMethods?.[0]?.id ?? null,
    invoice_discount_type:
        props.invoice?.invoice_discount_type === "percent" ? "percent" : "amount",
    invoice_discount_value: props.invoice?.discount_amount ?? "0",
    invoice_discount_amount: props.invoice?.discount_amount ?? "0",
    is_tax_inclusive: props.invoice?.is_tax_inclusive ?? false,
    currency: props.invoice?.currency ?? props.baseCurrency,
    exchange_rate: props.invoice?.exchange_rate ?? "",
    notes: props.invoice?.notes ?? "",
    submit_action: "draft" as "draft" | "post",
    approval: null as { approver_email: string; approver_password: string; reason: string } | null,
    lines: (props.invoice !== null
        ? props.invoice.lines.map(storedLineToInput)
        : [blankLine()]) as LineInput[],
});

// The legacy discount fields stay in sync
// with the typed discount: percent lines
// keep sending discount_percent, amount
// lines send 0 there and carry the amount
// in discount_value; the invoice amount
// mirrors the typed invoice discount.
watch(
    () => form.lines,
    () => {
        form.lines.forEach((line) => {
            line.discount_percent = line.discount_type === "percent" ? line.discount_value : "0";
        });
    },
    { deep: true },
);

watch([() => form.invoice_discount_type, () => form.invoice_discount_value], () => {
    form.invoice_discount_amount =
        form.invoice_discount_type === "amount" ? form.invoice_discount_value : "0";
});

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

function onProductChange(index: number): void {
    const line = form.lines[index];
    if (line === undefined) {
        return;
    }
    line.variant_id = null;
    line.unit_id = baseUnitOf(line.product_id)?.unit_id ?? null;
    line.cable_roll_id = null;
    line.use_last_price = false;
    void fetchRolls(index);
    void fetchLastPrice(index);
}

function onLineOptionChange(index: number): void {
    const line = form.lines[index];
    if (line === undefined) {
        return;
    }
    // A different variant or unit has its
    // own history — the applied price is
    // stale.
    line.use_last_price = false;
    void fetchLastPrice(index);
}

function addLine(): void {
    form.lines.push(blankLine());
}

function removeLine(index: number): void {
    if (form.lines.length > 1) {
        form.lines.splice(index, 1);
        delete lineSearch[index];
        delete lineResults[index];
        delete lineSearchOpen[index];
    }
}

// Cable rolls: cuttable rolls for the
// line's product in the chosen warehouse,
// fetched when the product or the
// warehouse changes. A GET — it writes
// nothing.
const rolls = reactive<Record<number, Roll[]>>({});

async function fetchRolls(index: number): Promise<void> {
    const line = form.lines[index];
    if (line === undefined || line.product_id === 0) {
        rolls[index] = [];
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
        if (response.ok) {
            rolls[index] = ((await response.json()) as { rolls: Roll[] }).rolls;
        } else {
            rolls[index] = [];
        }
    } catch {
        rolls[index] = [];
    }
}

function rollsFor(index: number): Roll[] {
    return rolls[index] ?? [];
}

// Last sale price per customer (F8.4):
// fetched per line when its product,
// variant, unit, or the customer changes.
// The walk-in customer has no history (a
// shared anonymous record), so no request
// is made for it.
const lastPrices = reactive<Record<number, LastPriceHistory | null>>({});

function walkInId(): number | null {
    return props.customers.find((customer) => customer.is_walk_in)?.id ?? null;
}

async function fetchLastPrice(index: number): Promise<void> {
    const line = form.lines[index];
    if (
        line === undefined ||
        line.product_id === 0 ||
        line.unit_id === null ||
        form.customer_id === walkInId()
    ) {
        lastPrices[index] = null;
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
        lastPrices[index] = response.ok ? ((await response.json()) as LastPriceHistory) : null;
    } catch {
        lastPrices[index] = null;
    }
}

function applyLastPrice(index: number): void {
    const line = form.lines[index];
    if (line === undefined) {
        return;
    }
    line.use_last_price = true;
    schedulePreview();
}

function clearLastPrice(index: number): void {
    const line = form.lines[index];
    if (line === undefined) {
        return;
    }
    line.use_last_price = false;
    schedulePreview();
}

// Product autocomplete: live search by
// name, SKU or barcode against the
// product-lookup endpoint (debounced
// 250ms), with the selected warehouse's
// stock. Enter with an exact barcode
// match — or a single result — adds the
// item straight away, so barcode scanners
// keep working. If the endpoint is not
// reachable, the search falls back to a
// client-side filter over the products
// prop (name / SKU only, no price or
// stock) so the form stays usable.
const lineSearch = reactive<Record<number, string>>({});
const lineResults = reactive<Record<number, LookupProduct[]>>({});
const lineSearchOpen = reactive<Record<number, boolean>>({});
const lineSearchTimers: Record<number, ReturnType<typeof setTimeout>> = {};

function productName(productId: number): string {
    return props.products.find((product) => product.id === productId)?.name_ar ?? "";
}

function lineQuery(index: number): string {
    const typed = lineSearch[index];
    if (typed !== undefined) {
        return typed;
    }
    const line = form.lines[index];
    return line !== undefined ? productName(line.product_id) : "";
}

async function fetchProductSearch(index: number): Promise<LookupProduct[]> {
    const query = (lineSearch[index] ?? "").trim();
    if (query === "") {
        lineResults[index] = [];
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
        lineResults[index] = data.products;
        lineSearchOpen[index] = true;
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
        lineResults[index] = fallback;
        lineSearchOpen[index] = true;
        return fallback;
    }
}

function scheduleProductSearch(index: number): void {
    if (lineSearchTimers[index] !== undefined) {
        clearTimeout(lineSearchTimers[index]);
    }
    lineSearchTimers[index] = setTimeout(() => void fetchProductSearch(index), 250);
}

function onLineSearchInput(index: number, event: Event): void {
    const value = (event.target as HTMLInputElement).value;
    lineSearch[index] = value;
    if (value.trim() === "") {
        lineResults[index] = [];
        lineSearchOpen[index] = false;
        return;
    }
    scheduleProductSearch(index);
}

function onLineSearchBlur(index: number): void {
    window.setTimeout(() => {
        lineSearchOpen[index] = false;
        // A typed query that was never picked
        // is not a product: show the chosen
        // product's name again.
        delete lineSearch[index];
    }, 150);
}

function selectLineProduct(index: number, product: LookupProduct): void {
    const line = form.lines[index];
    if (line === undefined) {
        return;
    }
    line.product_id = product.id;
    lineSearch[index] = product.name_ar;
    lineResults[index] = [];
    lineSearchOpen[index] = false;
    onProductChange(index);
}

async function onLineSearchEnter(index: number): Promise<void> {
    const results = await fetchProductSearch(index);
    const query = (lineSearch[index] ?? "").trim();
    const exact = results.find((product) => product.barcode !== null && product.barcode === query);
    if (exact !== undefined) {
        selectLineProduct(index, exact);
        return;
    }
    if (results.length === 1 && results[0] !== undefined) {
        selectLineProduct(index, results[0]);
    }
}

// Customer combobox: client-side filter
// over the customers prop by name or
// mobile. New customers created in the
// quick-add modal are appended locally
// and selected at once.
const customerQuery = ref(
    props.customers.find((customer) => customer.id === form.customer_id)?.name ?? "",
);
const customerOpen = ref(false);
const extraCustomers = ref<
    { id: number; name: string; code: string; is_walk_in: boolean; phone: string | null }[]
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
}

function onCustomerBlur(): void {
    window.setTimeout(() => {
        customerOpen.value = false;
        customerQuery.value = selectedCustomer.value?.name ?? "";
    }, 150);
}

// A walk-in customer pays cash only:
// credit and partial are forbidden for
// them, and a switch back to cash happens
// automatically when they are picked.
watch(isWalkIn, (walkIn) => {
    if (walkIn && form.payment_type !== "cash") {
        form.payment_type = "cash";
    }
});

// Quick-add customer modal: posts JSON to
// the customers store route and selects
// the created customer. The credit limit
// starts at the business default.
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

// Payment type: cash pays the net in
// full (no credit check), credit pays
// nothing now, partial pays an amount
// strictly between 0 and the total.
const totalNumber = computed(() => Number(preview.value?.total ?? 0));
const paidNumber = computed(() => Number(form.paid_amount || 0));
const remainingBalance = computed(() => totalNumber.value - paidNumber.value);
const partialValid = computed(
    () =>
        form.payment_type !== "partial" ||
        (paidNumber.value > 0 && paidNumber.value < totalNumber.value),
);

// The pricing preview (F8.1): display
// only, debounced after every change. A
// line without a unit cannot be priced,
// so the preview waits for one.
const preview = ref<Preview | null>(null);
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
                warehouse_id: form.warehouse_id,
                payment_type: form.payment_type,
                paid_amount: form.payment_type === "partial" ? form.paid_amount : null,
                lines: form.lines.map((line) => ({
                    product_id: line.product_id,
                    variant_id: line.variant_id,
                    unit_id: line.unit_id,
                    unit_quantity: line.unit_quantity,
                    discount_type: line.discount_type,
                    discount_value: line.discount_value,
                    discount_percent: line.discount_percent,
                    unit_price_override:
                        line.unit_price_override === "" ? null : line.unit_price_override,
                    is_tax_inclusive: line.is_tax_inclusive,
                    use_last_price: line.use_last_price,
                })),
                invoice_discount_type: form.invoice_discount_type,
                invoice_discount_value: form.invoice_discount_value,
                invoice_discount_amount: form.invoice_discount_amount,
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
        () => form.invoice_discount_amount,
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
        form.lines.forEach((line, index) => {
            if (line.product_id !== 0) {
                line.cable_roll_id = null;
                void fetchRolls(index);
            }
        });
    },
);

// F14.6: changing the currency clears the explicit rate —
// the new currency takes the rate in force today unless the
// user types one.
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
        form.lines.forEach((line, index) => {
            line.use_last_price = false;
            void fetchLastPrice(index);
        });
    },
);

const estimatedTotal = computed(() => preview.value?.total ?? "—");

// A line is below cost when the preview
// flags it in its warnings (per-line
// line_index). The invoice-level
// price_approval_required warning below
// covers the case where the preview
// reports no per-line flag.
function lineBelowCost(index: number): boolean {
    return preview.value?.warnings.some((warning) => warning.line_index === index) ?? false;
}

// Price protection (F8.5): a preview
// violation needs a manager's login +
// reason before the draft saves. An
// approval covers one save only.
const approvalOpen = ref(false);
const approvalForm = ref({ approver_email: "", approver_password: "", reason: "" });
const pendingAction = ref<"draft" | "post">("draft");
const submitError = ref<string | null>(null);

function submitApproval(): void {
    form.approval = { ...approvalForm.value };
    approvalOpen.value = false;
    submit(pendingAction.value);
}

function submit(action: "draft" | "post"): void {
    if (action === "post" && form.payment_type === "partial" && !partialValid.value) {
        submitError.value = trans("sales.partial_amount_invalid");
        return;
    }
    submitError.value = null;
    if (preview.value !== null && preview.value.violations.length > 0 && form.approval === null) {
        pendingAction.value = action;
        approvalOpen.value = true;
        return;
    }
    form.submit_action = action;
    // Normalize the payment fields for the
    // chosen type: cash pays the net in
    // full (the server computes it), credit
    // pays 0, partial pays the typed amount.
    // The account and method ride along
    // only for cash/partial (the server
    // ignores them for a credit invoice);
    // they are left untouched here so
    // switching back to cash keeps the
    // previous selection.
    if (form.payment_type === "cash") {
        form.paid_amount = "";
    } else if (form.payment_type === "credit") {
        form.paid_amount = "0";
    }
    if (props.invoice !== null) {
        form.put(`/businesses/${props.business.id}/sales/invoices/${props.invoice.id}`);
    } else {
        form.post(`/businesses/${props.business.id}/sales/invoices`);
    }
}

// Load the rolls and the last prices
// for pre-filled lines (draft edit) on
// first render.
form.lines.forEach((line, index) => {
    if (line.product_id !== 0) {
        void fetchRolls(index);
        void fetchLastPrice(index);
    }
});
void fetchPreview();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-4xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">
                    {{ props.invoice !== null ? $t("sales.edit") : $t("sales.create") }}
                </h1>
            </div>

            <form class="flex flex-col gap-4" @submit.prevent="submit('draft')">
                <div class="flex flex-col gap-1 text-sm">
                    <label>{{ $t("sales.customer") }}</label>
                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                        />
                        <input
                            v-model="customerQuery"
                            type="text"
                            :placeholder="$t('sales.customer_search_placeholder')"
                            class="mt-1 w-full rounded-lg border border-slate-300 py-2 ps-9 pe-3 text-sm"
                            @focus="customerOpen = true"
                            @blur="onCustomerBlur"
                        />
                        <ul
                            v-if="customerOpen && filteredCustomers.length > 0"
                            class="absolute z-10 mt-1 max-h-56 w-full overflow-auto rounded-lg border border-slate-300 bg-white shadow-lg"
                        >
                            <li v-for="customer in filteredCustomers" :key="customer.id">
                                <button
                                    type="button"
                                    class="w-full px-3 py-2 text-start text-sm hover:bg-slate-50"
                                    @mousedown.prevent="selectCustomer(customer)"
                                >
                                    {{ customer.name }}
                                    <span v-if="customer.is_walk_in">({{ customer.code }})</span>
                                    <span v-if="customer.phone" class="text-slate-500">
                                        · {{ customer.phone }}
                                    </span>
                                </button>
                            </li>
                        </ul>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <p
                            v-if="preview?.credit !== null && preview?.credit !== undefined"
                            class="text-sm text-slate-600"
                        >
                            {{ $t("sales.customer_balance") }}: {{ preview.credit.outstanding }} ·
                            {{ $t("sales.credit_position_limit") }}:
                            {{ preview.credit.limit }}
                        </p>
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 px-2 py-1 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="customerModalOpen = true"
                        >
                            {{ $t("sales.new_customer") }}
                        </button>
                    </div>
                </div>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.warehouse") }}
                    <select
                        v-model="form.warehouse_id"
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
                        v-model="form.branch_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option :value="null">—</option>
                        <option
                            v-for="branch in props.branches"
                            :key="branch.id"
                            :value="branch.id"
                        >
                            {{ branch.name_ar }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.salesperson") }}
                    <select
                        v-model="form.salesperson_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option :value="null">—</option>
                        <option
                            v-for="person in props.salespeople"
                            :key="person.id"
                            :value="person.id"
                        >
                            {{ person.name }}
                        </option>
                    </select>
                </label>

                <fieldset
                    class="flex flex-col gap-2 rounded-xl border border-slate-200 bg-white px-4 py-4"
                >
                    <legend class="text-sm font-medium">{{ $t("sales.payment_type") }}</legend>
                    <label class="flex items-center gap-2 text-sm">
                        <input v-model="form.payment_type" type="radio" value="cash" />
                        {{ $t("sales.payment_cash") }}
                    </label>
                    <label class="flex items-center gap-2 text-sm">
                        <input
                            v-model="form.payment_type"
                            type="radio"
                            value="credit"
                            :disabled="isWalkIn"
                        />
                        {{ $t("sales.payment_credit") }}
                    </label>
                    <label class="flex items-center gap-2 text-sm">
                        <input
                            v-model="form.payment_type"
                            type="radio"
                            value="partial"
                            :disabled="isWalkIn"
                        />
                        {{ $t("sales.payment_partial") }}
                    </label>
                    <p v-if="form.payment_type === 'cash'" class="text-sm text-slate-600">
                        {{ $t("sales.payment_cash_note") }}
                    </p>
                    <p v-if="isWalkIn" class="text-sm text-amber-700">
                        {{ $t("sales.payment_walkin_credit_forbidden") }}
                    </p>
                    <label
                        v-if="form.payment_type === 'partial'"
                        class="flex items-center gap-2 text-sm"
                    >
                        {{ $t("sales.paid_amount") }}
                        <input
                            v-model="form.paid_amount"
                            type="text"
                            inputmode="decimal"
                            class="w-28 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <span class="text-slate-600">
                            {{ $t("sales.remaining") }}: {{ remainingBalance }}
                        </span>
                    </label>
                    <p
                        v-if="form.payment_type === 'partial' && !partialValid"
                        class="text-sm text-red-700"
                    >
                        {{ $t("sales.partial_amount_invalid") }}
                    </p>
                    <div
                        v-if="
                            (form.payment_type === 'cash' || form.payment_type === 'partial') &&
                            props.cashAccounts !== undefined &&
                            props.cashAccounts.length > 0
                        "
                        class="flex flex-wrap gap-2"
                    >
                        <label class="flex flex-col gap-1 text-sm">
                            {{ $t("sales.cash_account") }}
                            <select
                                v-model="form.cash_account_id"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option
                                    v-for="account in props.cashAccounts"
                                    :key="account.id"
                                    :value="account.id"
                                >
                                    {{ account.name_ar }}
                                </option>
                            </select>
                        </label>
                        <label
                            v-if="
                                props.paymentMethods !== undefined &&
                                props.paymentMethods.length > 0
                            "
                            class="flex flex-col gap-1 text-sm"
                        >
                            {{ $t("sales.payment_method") }}
                            <select
                                v-model="form.payment_method_id"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option
                                    v-for="method in props.paymentMethods"
                                    :key="method.id"
                                    :value="method.id"
                                >
                                    {{ method.name }}
                                </option>
                            </select>
                        </label>
                    </div>
                </fieldset>

                <label class="flex items-center gap-2">
                    {{ $t("sales.currency") }}
                    <select
                        v-model="form.currency"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option v-for="code in props.currencies" :key="code" :value="code">
                            {{ code }}
                        </option>
                    </select>
                </label>
                <label class="flex items-center gap-2">
                    {{ $t("sales.exchange_rate") }}
                    <input
                        v-model="form.exchange_rate"
                        type="text"
                        inputmode="decimal"
                        :placeholder="$t('sales.exchange_rate_today')"
                        class="w-28 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <div class="flex items-center gap-2">
                    <label class="flex items-center gap-2 text-sm">
                        {{ $t("sales.invoice_discount") }}
                        <select
                            v-model="form.invoice_discount_type"
                            class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="percent">
                                {{ $t("sales.discount_type_percent") }}
                            </option>
                            <option value="amount">
                                {{ $t("sales.discount_type_amount") }}
                            </option>
                        </select>
                        <input
                            v-model="form.invoice_discount_value"
                            type="text"
                            inputmode="decimal"
                            class="w-28 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                </div>
                <label class="flex items-center gap-2">
                    <input v-model="form.is_tax_inclusive" type="checkbox" />
                    {{ $t("sales.tax_inclusive") }}
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.notes") }}
                    <textarea
                        v-model="form.notes"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>

                <div class="flex flex-col gap-3">
                    <div
                        v-for="(line, index) in form.lines"
                        :key="index"
                        class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-4"
                        :class="lineBelowCost(index) ? 'border-red-300 bg-red-50/40' : ''"
                    >
                        <div class="relative w-full">
                            <Search
                                class="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                            />
                            <input
                                :value="lineQuery(index)"
                                type="text"
                                :placeholder="$t('sales.product_search_placeholder')"
                                class="mt-1 w-full rounded-lg border border-slate-300 py-2 ps-9 pe-3 text-sm"
                                @input="onLineSearchInput(index, $event)"
                                @keydown.enter.prevent="void onLineSearchEnter(index)"
                                @focus="
                                    () => {
                                        if ((lineResults[index] ?? []).length > 0) {
                                            lineSearchOpen[index] = true;
                                        }
                                    }
                                "
                                @blur="onLineSearchBlur(index)"
                            />
                            <ul
                                v-if="
                                    lineSearchOpen[index] && (lineResults[index] ?? []).length > 0
                                "
                                class="absolute z-10 mt-1 max-h-56 w-full overflow-auto rounded-lg border border-slate-300 bg-white shadow-lg"
                            >
                                <li v-for="product in lineResults[index]" :key="product.id">
                                    <button
                                        type="button"
                                        class="w-full px-3 py-2 text-start text-sm hover:bg-slate-50"
                                        @mousedown.prevent="selectLineProduct(index, product)"
                                    >
                                        {{ product.name_ar }} ({{ product.sku }})
                                        <span v-if="product.unit_price !== ''">
                                            · {{ product.unit_price }}
                                        </span>
                                        <span v-if="product.available_qty !== null">
                                            · {{ $t("sales.product_available") }}:
                                            {{ product.available_qty }}
                                        </span>
                                    </button>
                                </li>
                            </ul>
                        </div>
                        <select
                            v-model="line.variant_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            @change="onLineOptionChange(index)"
                        >
                            <option :value="null">—</option>
                            <option
                                v-for="variant in variantsFor(line.product_id)"
                                :key="variant.id"
                                :value="variant.id"
                            >
                                {{ variant.name }}
                            </option>
                        </select>
                        <select
                            v-model="line.unit_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            @change="onLineOptionChange(index)"
                        >
                            <option :value="null">—</option>
                            <option
                                v-for="unit in unitsFor(line.product_id)"
                                :key="unit.unit_id"
                                :value="unit.unit_id"
                            >
                                {{ unit.unit_name }}
                            </option>
                        </select>
                        <input
                            v-model="line.unit_quantity"
                            type="text"
                            inputmode="decimal"
                            :placeholder="$t('sales.quantity')"
                            class="w-24 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <input
                            v-if="props.canEditPrice === true"
                            v-model="line.unit_price_override"
                            type="text"
                            inputmode="decimal"
                            :placeholder="
                                preview?.lines[index]?.unit_price ?? $t('sales.unit_price')
                            "
                            class="w-28 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <select
                            v-model="line.discount_type"
                            class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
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
                            :placeholder="$t('sales.discount_value')"
                            class="w-24 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <label class="flex items-center gap-1 text-sm text-slate-600">
                            {{ $t("sales.cable_roll") }}
                            <select
                                v-model="line.cable_roll_id"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option :value="null">—</option>
                                <option
                                    v-for="roll in rollsFor(index)"
                                    :key="roll.id"
                                    :value="roll.id"
                                >
                                    {{ roll.roll_code }} ({{ roll.remaining_length_m }})
                                </option>
                            </select>
                        </label>
                        <p class="w-full text-sm text-slate-600">
                            <span v-if="props.canEditPrice !== true">
                                {{ $t("sales.unit_price") }}:
                                {{ preview?.lines[index]?.unit_price ?? "—" }} ·
                            </span>
                            {{ $t("sales.total") }}:
                            {{ preview?.lines[index]?.line_total ?? "—" }}
                        </p>
                        <p
                            v-if="lineBelowCost(index)"
                            class="w-full rounded bg-red-100 px-2 py-1 text-sm text-red-800"
                        >
                            {{ $t("sales.below_cost_line") }} —
                            {{
                                preview?.warnings.find((warning) => warning.line_index === index)
                                    ?.product_name ?? ""
                            }}
                        </p>
                        <p
                            v-if="lastPrices[index] !== undefined && lastPrices[index] !== null"
                            class="w-full text-sm"
                        >
                            <span v-if="lastPrices[index]!.last !== null">
                                {{ $t("sales.last_price") }}:
                                {{ lastPrices[index]!.last!.unit_price }}
                                ({{ lastPrices[index]!.last!.date }}، {{ $t("sales.quantity") }}:
                                {{ lastPrices[index]!.last!.unit_quantity }}) ·
                                {{ $t("sales.last_price_average") }}:
                                {{ lastPrices[index]!.average }}
                                <span
                                    v-for="(point, pointIndex) in lastPrices[index]!.last_three"
                                    :key="pointIndex"
                                >
                                    <span v-if="pointIndex > 0"> · </span>{{ point.unit_price }} ({{
                                        point.date
                                    }})
                                </span>
                            </span>
                            <span v-else>{{ $t("sales.last_price_none") }}</span>
                            <button
                                v-if="lastPrices[index]!.last !== null && !line.use_last_price"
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
                        </p>
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 px-2 py-1 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="removeLine(index)"
                        >
                            ✕
                        </button>
                    </div>
                    <button
                        type="button"
                        class="self-start rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="addLine"
                    >
                        + {{ $t("sales.lines") }}
                    </button>
                </div>

                <p class="text-sm text-slate-600">
                    {{ $t("sales.pricing_preview") }}: {{ $t("sales.subtotal") }}
                    {{ preview?.net_total ?? "—" }} · {{ $t("sales.tax") }}
                    {{ preview?.tax_total ?? "—" }} ·
                    <strong>{{ $t("sales.total") }}: {{ estimatedTotal }}</strong>
                </p>
                <p v-if="previewErrorText" class="text-sm text-red-700">{{ previewErrorText }}</p>
                <p v-else-if="previewError" class="text-sm text-red-700">{{ $t(previewError) }}</p>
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
                    {{ preview.credit.outstanding }} · {{ $t("sales.credit_position_limit") }}:
                    {{ preview.credit.limit }}
                    <span v-if="preview.credit.has_overdue" class="text-red-700">
                        · {{ $t("sales.credit_position_overdue") }}:
                        {{ preview.credit.overdue_outstanding }}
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

                <p v-if="submitError" class="text-sm text-red-700">{{ submitError }}</p>
                <div class="flex flex-wrap gap-2">
                    <button
                        type="button"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                        @click="submit('post')"
                    >
                        {{ $t("sales.save_and_post") }}
                    </button>
                    <button
                        type="submit"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("sales.save_as_draft") }}
                    </button>
                </div>

                <div
                    v-if="approvalOpen"
                    class="fixed inset-0 flex items-center justify-center bg-black/40 p-4"
                >
                    <div class="flex w-full max-w-md flex-col gap-4 rounded-xl bg-white p-6">
                        <h2 class="text-base font-semibold">
                            {{ $t("sales.price_approval_title") }}
                        </h2>
                        <p class="text-sm text-slate-600">
                            {{ $t("sales.price_approval_required") }}
                        </p>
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

                <div
                    v-if="customerModalOpen"
                    class="fixed inset-0 flex items-center justify-center bg-black/40 p-4"
                >
                    <div class="flex w-full max-w-md flex-col gap-4 rounded-xl bg-white p-6">
                        <h2 class="text-base font-semibold">
                            {{ $t("sales.new_customer_title") }}
                        </h2>
                        <label class="flex flex-col gap-1 text-sm">
                            {{ $t("sales.customer") }}
                            <input
                                v-model="newCustomerForm.name"
                                type="text"
                                required
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </label>
                        <label class="flex flex-col gap-1 text-sm">
                            {{ $t("sales.customer_phone") }}
                            <input
                                v-model="newCustomerForm.phone"
                                type="text"
                                inputmode="tel"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </label>
                        <label class="flex flex-col gap-1 text-sm">
                            {{ $t("parties.customer_credit_limit") }}
                            <input
                                v-model="newCustomerForm.credit_limit"
                                type="text"
                                inputmode="decimal"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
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
        </div>
    </AppLayout>
</template>
