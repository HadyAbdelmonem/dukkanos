<script setup lang="ts">
import { computed, reactive } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Purchase invoice form (F7.1): one form for
// create and edit. Lines are dynamic rows;
// the unit select lists the chosen product's
// units (the base unit is the default). All
// amounts are recomputed on the server — the
// form never sends a total.
type LineInput = {
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    unit_cost: string;
    discount_amount: string;
};

type StoredLine = {
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    unit_cost: string;
    discount_amount: string;
};

const props = defineProps<{
    business: { id: number; name: string };
    invoice: {
        id: number;
        supplier_id: number;
        warehouse_id: number | null;
        branch_id: number | null;
        currency: string;
        exchange_rate: string;
        freight_amount: string;
        freight_allocation: string;
        discount_amount: string;
        is_tax_inclusive: boolean;
        notes: string | null;
        lines: StoredLine[];
    } | null;
    currencies: { code: string; name_ar: string; name_en: string; symbol: string }[];
    baseCurrency: string;
    suppliers: { id: number; name: string }[];
    warehouses: { id: number; name: string }[];
    branches: { id: number; name_ar: string }[];
    products: { id: number; name_ar: string; sku: string }[];
    productUnits: {
        product_id: number;
        unit_id: number;
        unit_name: string;
        unit_role: string;
        conversion_factor: string;
    }[];
}>();

const form = useForm({
    supplier_id: props.invoice?.supplier_id ?? props.suppliers[0]?.id ?? 0,
    warehouse_id: props.invoice?.warehouse_id ?? props.warehouses[0]?.id ?? null,
    branch_id: props.invoice?.branch_id ?? null,
    currency: props.invoice?.currency ?? props.baseCurrency,
    exchange_rate: props.invoice?.exchange_rate ?? "",
    freight_amount: props.invoice?.freight_amount ?? "0",
    freight_allocation: props.invoice?.freight_allocation ?? "by_value",
    discount_amount: props.invoice?.discount_amount ?? "0",
    is_tax_inclusive: props.invoice?.is_tax_inclusive ?? false,
    notes: props.invoice?.notes ?? "",
    lines: (props.invoice !== null
        ? props.invoice.lines.map((line) => ({
              product_id: line.product_id,
              variant_id: line.variant_id,
              unit_id: line.unit_id,
              unit_quantity: line.unit_quantity,
              unit_cost: line.unit_cost,
              discount_amount: line.discount_amount,
          }))
        : [
              {
                  product_id: 0,
                  variant_id: null,
                  unit_id: null,
                  unit_quantity: "1",
                  unit_cost: "0",
                  discount_amount: "0",
              },
          ]) as LineInput[],
});

function unitsFor(productId: number) {
    return props.productUnits.filter((unit) => unit.product_id === productId);
}

function addLine(): void {
    form.lines.push({
        product_id: 0,
        variant_id: null,
        unit_id: null,
        unit_quantity: "1",
        unit_cost: "0",
        discount_amount: "0",
    });
}

function removeLine(index: number): void {
    if (form.lines.length > 1) {
        form.lines.splice(index, 1);
    }
}

const estimatedTotal = computed(() =>
    form.lines
        .reduce(
            (sum, line) =>
                sum +
                Number(line.unit_quantity || 0) * Number(line.unit_cost || 0) -
                Number(line.discount_amount || 0),
            0,
        )
        .toFixed(2),
);

// Price intelligence (F7.6): per line, the
// last prices, the lowest in 12 months and
// the average cost, fetched from the read
// endpoint when the product, the supplier
// or the cost changes. The change is
// flagged when it reaches the business
// threshold.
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

const intelligence = reactive<Record<number, Intelligence>>({});

async function fetchIntelligence(index: number): Promise<void> {
    const line = form.lines[index];
    if (line === undefined || line.product_id === 0 || form.supplier_id === 0) {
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
        if (response.ok) {
            intelligence[index] = (await response.json()) as Intelligence;
        }
    } catch {
        // The intelligence is advisory; a
        // failed lookup never blocks the form.
    }
}

function submit(): void {
    if (props.invoice !== null) {
        form.put(`/businesses/${props.business.id}/purchasing/invoices/${props.invoice.id}`);
    } else {
        form.post(`/businesses/${props.business.id}/purchasing/invoices`);
    }
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">
                    {{ props.invoice !== null ? $t("purchasing.edit") : $t("purchasing.create") }}
                </h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="submit"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("purchasing.supplier") }}
                        </label>
                        <select
                            v-model="form.supplier_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option
                                v-for="supplier in props.suppliers"
                                :key="supplier.id"
                                :value="supplier.id"
                            >
                                {{ supplier.name }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("purchasing.warehouse") }}
                        </label>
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
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("purchasing.branch") }}
                        </label>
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
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("purchasing.currency") }}
                        </label>
                        <select
                            v-model="form.currency"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option
                                v-for="currency in props.currencies"
                                :key="currency.code"
                                :value="currency.code"
                            >
                                {{ currency.code }} — {{ currency.name_ar }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("purchasing.exchange_rate") }}
                        </label>
                        <input
                            v-model="form.exchange_rate"
                            type="text"
                            inputmode="decimal"
                            :placeholder="$t('purchasing.exchange_rate_hint')"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("purchasing.freight_amount") }}
                        </label>
                        <input
                            v-model="form.freight_amount"
                            type="text"
                            inputmode="decimal"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("purchasing.freight_allocation") }}
                        </label>
                        <select
                            v-model="form.freight_allocation"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="by_value">{{ $t("purchasing.by_value") }}</option>
                            <option value="by_quantity">
                                {{ $t("purchasing.by_quantity") }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("purchasing.discount_amount") }}
                        </label>
                        <input
                            v-model="form.discount_amount"
                            type="text"
                            inputmode="decimal"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                </div>
                <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                    <input v-model="form.is_tax_inclusive" type="checkbox" />
                    {{ $t("purchasing.is_tax_inclusive") }}
                </label>
                <div>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("purchasing.notes") }}
                    </label>
                    <textarea
                        v-model="form.notes"
                        rows="2"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>

                <div class="flex flex-col gap-3">
                    <div
                        v-for="(line, index) in form.lines"
                        :key="index"
                        class="grid grid-cols-1 gap-3 rounded-lg border border-slate-200 p-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_1fr_auto] lg:items-end"
                    >
                        <div>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("purchasing.product") }}
                            </label>
                            <select
                                v-model="line.product_id"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                @change="line.unit_id = null"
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
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("purchasing.unit") }}
                            </label>
                            <select
                                v-model="line.unit_id"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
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
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("purchasing.quantity") }}
                            </label>
                            <input
                                v-model="line.unit_quantity"
                                type="text"
                                inputmode="decimal"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("purchasing.unit_cost") }}
                            </label>
                            <input
                                v-model="line.unit_cost"
                                type="text"
                                inputmode="decimal"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                @change="fetchIntelligence(index)"
                            />
                        </div>
                        <button
                            type="button"
                            class="rounded-lg border border-red-300 px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50"
                            @click="removeLine(index)"
                        >
                            ✕
                        </button>
                        <div class="sm:col-span-2 lg:col-span-full">
                            <button
                                type="button"
                                class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="fetchIntelligence(index)"
                            >
                                {{ $t("purchasing.supplier_prices") }}
                            </button>
                            <p
                                v-if="intelligence[index] !== undefined"
                                class="mt-2 text-xs"
                                :class="
                                    intelligence[index].flagged ? 'text-red-700' : 'text-slate-600'
                                "
                            >
                                {{ $t("purchasing.last_from_supplier") }}:
                                {{ intelligence[index].summary.last_from_supplier?.cost ?? "—" }}
                                ·
                                {{ $t("purchasing.last_from_any") }}:
                                {{ intelligence[index].summary.last_from_any?.cost ?? "—" }}
                                ·
                                {{ $t("purchasing.lowest_12m") }}:
                                {{ intelligence[index].summary.lowest_12m ?? "—" }}
                                ·
                                {{ $t("purchasing.average_cost") }}:
                                {{ intelligence[index].summary.average_cost ?? "—" }}
                                <span v-if="intelligence[index].change_percent !== null">
                                    ·
                                    {{ $t("purchasing.price_change") }}:
                                    {{ intelligence[index].change_percent }}%
                                    <span v-if="intelligence[index].flagged">
                                        ({{ $t("purchasing.price_flagged") }})
                                    </span>
                                </span>
                            </p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("purchasing.line_discount") }}
                            </label>
                            <input
                                v-model="line.discount_amount"
                                type="text"
                                inputmode="decimal"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </div>
                    </div>
                    <button
                        type="button"
                        class="self-start rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="addLine"
                    >
                        + {{ $t("purchasing.lines") }}
                    </button>
                </div>

                <p class="text-base font-semibold">
                    {{ $t("purchasing.total_amount") }}: {{ estimatedTotal }}
                </p>

                <button
                    type="submit"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("app.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
