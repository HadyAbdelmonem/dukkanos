<script setup lang="ts">
import { computed, reactive, ref, watch } from "vue";
import { useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Sales invoice form (F8.3): one form for
// a non-POS create and a draft edit. Lines
// are dynamic rows; the unit select lists
// the chosen product's units (the base unit
// is the default), the variant select its
// variants, and the roll select the
// cuttable cable rolls for the product in
// the chosen warehouse. All amounts are
// recomputed on the server — the form never
// sends a price, a tax amount, or a total;
// the F8.1 pricing preview below is
// display only.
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

type LineInput = {
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    discount_percent: string;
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

const props = defineProps<{
    business: { id: number; name: string };
    invoice: {
        id: number;
        customer_id: number;
        warehouse_id: number | null;
        branch_id: number | null;
        salesperson_id: number | null;
        discount_amount: string;
        is_tax_inclusive: boolean;
        currency: string;
        exchange_rate: string;
        notes: string | null;
        lines: StoredLine[];
    } | null;
    customers: { id: number; name: string; code: string; is_walk_in: boolean }[];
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
}>();

const form = useForm({
    customer_id: props.invoice?.customer_id ?? props.customers[0]?.id ?? 0,
    warehouse_id: props.invoice?.warehouse_id ?? props.warehouses[0]?.id ?? null,
    branch_id: props.invoice?.branch_id ?? null,
    salesperson_id: props.invoice?.salesperson_id ?? null,
    invoice_discount_amount: props.invoice?.discount_amount ?? "0",
    is_tax_inclusive: props.invoice?.is_tax_inclusive ?? false,
    currency: props.invoice?.currency ?? props.baseCurrency,
    exchange_rate: props.invoice?.exchange_rate ?? "",
    notes: props.invoice?.notes ?? "",
    approval: null as { approver_email: string; approver_password: string; reason: string } | null,
    lines: (props.invoice !== null
        ? props.invoice.lines.map((line) => ({
              product_id: line.product_id,
              variant_id: line.variant_id,
              unit_id: line.unit_id,
              unit_quantity: line.unit_quantity,
              discount_percent: line.discount_percent,
              is_tax_inclusive: line.is_tax_inclusive,
              cable_roll_id: line.cable_roll_id,
              use_last_price: line.use_last_price ?? false,
          }))
        : [
              {
                  product_id: 0,
                  variant_id: null,
                  unit_id: null,
                  unit_quantity: "1",
                  discount_percent: "0",
                  is_tax_inclusive: null,
                  cable_roll_id: null,
                  use_last_price: false,
              },
          ]) as LineInput[],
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
    form.lines.push({
        product_id: 0,
        variant_id: null,
        unit_id: null,
        unit_quantity: "1",
        discount_percent: "0",
        is_tax_inclusive: null,
        cable_roll_id: null,
        use_last_price: false,
    });
}

function removeLine(index: number): void {
    if (form.lines.length > 1) {
        form.lines.splice(index, 1);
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
                lines: form.lines.map((line) => ({
                    product_id: line.product_id,
                    variant_id: line.variant_id,
                    unit_id: line.unit_id,
                    unit_quantity: line.unit_quantity,
                    discount_percent: line.discount_percent,
                    is_tax_inclusive: line.is_tax_inclusive,
                    use_last_price: line.use_last_price,
                })),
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

// Price protection (F8.5): a preview
// violation needs a manager's login +
// reason before the draft saves. An
// approval covers one save only.
const approvalOpen = ref(false);
const approvalForm = ref({ approver_email: "", approver_password: "", reason: "" });

function submitApproval(): void {
    form.approval = { ...approvalForm.value };
    approvalOpen.value = false;
    submit();
}

function submit(): void {
    if (preview.value !== null && preview.value.violations.length > 0 && form.approval === null) {
        approvalOpen.value = true;
        return;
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

            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.customer") }}
                    <select
                        v-model="form.customer_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="customer in props.customers"
                            :key="customer.id"
                            :value="customer.id"
                        >
                            {{ customer.name }}
                            <span v-if="customer.is_walk_in">({{ customer.code }})</span>
                        </option>
                    </select>
                </label>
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
                <label class="flex items-center gap-2">
                    {{ $t("sales.invoice_discount") }}
                    <input
                        v-model="form.invoice_discount_amount"
                        type="text"
                        inputmode="decimal"
                        class="w-28 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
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
                    >
                        <select
                            v-model="line.product_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            @change="onProductChange(index)"
                        >
                            <option :value="0">—</option>
                            <option
                                v-for="product in props.products"
                                :key="product.id"
                                :value="product.id"
                            >
                                {{ product.name_ar }} ({{ product.sku }})
                            </option>
                        </select>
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
                            v-model="line.discount_percent"
                            type="text"
                            inputmode="decimal"
                            :placeholder="$t('sales.line_discount')"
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
                            {{ $t("sales.unit_price") }}:
                            {{ preview?.lines[index]?.unit_price ?? "—" }} ·
                            {{ $t("sales.total") }}:
                            {{ preview?.lines[index]?.line_total ?? "—" }}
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

                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("app.save") }}
                </button>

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
            </form>
        </div>
    </AppLayout>
</template>
