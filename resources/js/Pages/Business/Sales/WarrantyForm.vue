<script setup lang="ts">
import { computed, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../../Layouts/AppLayout.vue";
import SalesPageHeader from "../../../Components/Sales/SalesPageHeader.vue";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";
import SalesEntitySearch from "../../../Components/Sales/SalesEntitySearch.vue";

// Warranty form (F8.15): register a card
// from a posted invoice line. Pick the
// invoice, then one of its lines (the lines
// come from the server with the product and
// the existing warranty count); the customer
// and the product come from the line, never
// from the form. The coverage start defaults
// to the invoice date and the end to a year
// later — both editable.
type InvoiceLineRow = {
    id: number;
    product: { id: number; name_ar: string; sku: string | null } | null;
    variant: { id: number; name: string } | null;
    unit: { id: number; name_ar: string } | null;
    unit_quantity: string;
    warranties_count: number;
};

const props = defineProps<{
    business: { id: number; name: string };
    warranty: null;
    invoices: {
        id: number;
        document_number: string;
        customer_name: string | null;
        posted_at: string | null;
    }[];
}>();

const selectedInvoiceId = ref<number | null>(null);
const invoiceLines = ref<InvoiceLineRow[]>([]);
const linesError = ref<string | null>(null);

const form = useForm({
    sales_invoice_line_id: 0,
    serial_number: "",
    lot_number: "",
    coverage_start_date: "",
    coverage_end_date: "",
    terms: "",
});

async function fetchLines(invoiceId: number): Promise<void> {
    linesError.value = null;
    invoiceLines.value = [];
    form.sales_invoice_line_id = 0;
    try {
        const response = await fetch(
            `/businesses/${props.business.id}/sales/invoices/${invoiceId}/warranty-lines`,
            { headers: { Accept: "application/json" } },
        );
        if (!response.ok) throw new Error("fetch failed");
        const data = (await response.json()) as { lines: InvoiceLineRow[] };
        invoiceLines.value = data.lines;
    } catch {
        linesError.value = trans("sales_pages.warranty_lines_error");
    }
}

const selectedInvoice = computed(
    () => props.invoices.find((row) => row.id === selectedInvoiceId.value) ?? null,
);
const selectedLine = computed(
    () => invoiceLines.value.find((line) => line.id === form.sales_invoice_line_id) ?? null,
);

function onInvoiceChange(id: number | null): void {
    selectedInvoiceId.value = id;
    if (selectedInvoiceId.value !== null) {
        const invoice = props.invoices.find((row) => row.id === selectedInvoiceId.value);
        if (invoice?.posted_at) {
            form.coverage_start_date = invoice.posted_at;
            const end = new Date(invoice.posted_at);
            end.setFullYear(end.getFullYear() + 1);
            form.coverage_end_date = end.toISOString().slice(0, 10);
        }
        void fetchLines(selectedInvoiceId.value);
    }
}

function submit(): void {
    form.post(`/businesses/${props.business.id}/sales/warranties`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-6xl flex-col gap-6">
            <SalesPageHeader :title="$t('warranty.register')" />

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="submit"
            >
                <SalesFormErrors :errors="form.errors" />
                <div class="flex flex-col gap-1 text-sm">
                    {{ $t("warranty.invoice") }}
                    <SalesEntitySearch
                        :model-value="selectedInvoiceId"
                        allow-clear
                        :placeholder="$t('sales.invoice_search_placeholder')"
                        :options="
                            props.invoices.map((invoice) => ({
                                id: invoice.id,
                                label: invoice.document_number,
                                sublabel: invoice.customer_name,
                            }))
                        "
                        @update:model-value="onInvoiceChange"
                    />
                </div>

                <label v-if="selectedInvoiceId !== null" class="flex flex-col gap-1 text-sm">
                    {{ $t("warranty.choose_line") }}
                    <select
                        v-model.number="form.sales_invoice_line_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="0">{{ $t("warranty.choose_line") }}</option>
                        <option v-for="line in invoiceLines" :key="line.id" :value="line.id">
                            {{ line.product?.name_ar }} — {{ line.unit_quantity }}
                            {{ line.unit?.name_ar ?? "" }}
                            <template v-if="line.warranties_count > 0">
                                ({{ line.warranties_count }})
                            </template>
                        </option>
                    </select>
                </label>
                <p v-if="linesError !== null" class="text-sm text-red-600">{{ linesError }}</p>
                <p v-if="form.errors.sales_invoice_line_id" class="text-sm text-red-600">
                    {{ form.errors.sales_invoice_line_id }}
                </p>
                <div
                    v-if="selectedInvoice !== null"
                    class="rounded-xl border border-cyan-200 bg-cyan-50 px-4 py-3 text-sm"
                >
                    <p>
                        {{ $t("sales.selected_customer") }}:
                        <strong>{{ selectedInvoice.customer_name ?? "—" }}</strong>
                        · {{ $t("warranty.invoice") }}: {{ selectedInvoice.document_number }}
                    </p>
                    <p v-if="selectedLine !== null">
                        {{ $t("sales.selected_product") }}:
                        <strong>{{ selectedLine.product?.name_ar ?? "—" }}</strong>
                        <span v-if="selectedLine.product?.sku">
                            ({{ selectedLine.product.sku }})
                        </span>
                        · {{ selectedLine.unit_quantity }} {{ selectedLine.unit?.name_ar ?? "" }}
                    </p>
                </div>

                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("warranty.serial_number") }}
                    <input
                        v-model="form.serial_number"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span v-if="form.errors.serial_number" class="text-sm text-red-600">{{
                        form.errors.serial_number
                    }}</span>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("warranty.lot_number") }}
                    <input
                        v-model="form.lot_number"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span v-if="form.errors.lot_number" class="text-sm text-red-600">{{
                        form.errors.lot_number
                    }}</span>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("warranty.coverage_start_date") }}
                    <input
                        v-model="form.coverage_start_date"
                        type="date"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span v-if="form.errors.coverage_start_date" class="text-sm text-red-600">{{
                        form.errors.coverage_start_date
                    }}</span>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("warranty.coverage_end_date") }}
                    <input
                        v-model="form.coverage_end_date"
                        type="date"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span v-if="form.errors.coverage_end_date" class="text-sm text-red-600">{{
                        form.errors.coverage_end_date
                    }}</span>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("warranty.terms") }}
                    <textarea
                        v-model="form.terms"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        rows="3"
                    ></textarea>
                    <span v-if="form.errors.terms" class="text-sm text-red-600">{{
                        form.errors.terms
                    }}</span>
                </label>

                <div class="flex flex-wrap items-center gap-3">
                    <button
                        type="submit"
                        :disabled="form.processing || form.sales_invoice_line_id === 0"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("warranty.register") }}
                    </button>
                    <p
                        v-if="form.sales_invoice_line_id === 0"
                        class="text-sm text-amber-700"
                    >
                        {{ $t("warranty.select_line_first") }}
                    </p>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
