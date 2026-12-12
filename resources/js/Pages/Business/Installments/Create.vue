<script setup lang="ts">
import { computed, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";
import { money, dateOnly } from "../../../Components/Sales/salesFormat";

interface PostedInvoice {
    id: number;
    document_number: string;
    customer_name: string;
    currency: string;
    total_amount: string;
    outstanding_amount: string;
}

interface PaymentMethod {
    id: number;
    name: string;
    code: string;
}

interface CashAccount {
    id: number;
    name_ar: string;
    currency: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    invoices: PostedInvoice[];
    paymentMethods: PaymentMethod[];
    cashAccounts: CashAccount[];
    lateFeePercent: string;
    lateFeeGraceDays: number;
}>();

const form = useForm({
    sales_invoice_id: props.invoices[0]?.id ?? 0,
    down_payment_amount: "0",
    payment_method_id: props.paymentMethods[0]?.id ?? null,
    cash_account_id: props.cashAccounts[0]?.id ?? null,
    installment_count: 6,
    interval: "monthly",
    start_date: "",
    guarantor_name: "",
    guarantor_phone: "",
    guarantor_national_id: "",
    notes: "",
});

// Live invoice search (number / customer) against the server —
// the initial prop is only the most recent page of suggestions.
const searchQuery = ref("");
const searchResults = ref<PostedInvoice[]>(props.invoices);
const searching = ref(false);
let searchTimer: ReturnType<typeof setTimeout> | null = null;

function onSearchInput(): void {
    if (searchTimer !== null) clearTimeout(searchTimer);
    searchTimer = setTimeout(() => void searchInvoices(), 250);
}

async function searchInvoices(): Promise<void> {
    searching.value = true;
    try {
        const params = new URLSearchParams({ q: searchQuery.value });
        const response = await fetch(
            `/businesses/${props.business.id}/installments/invoice-search?${params.toString()}`,
            { headers: { Accept: "application/json" } },
        );
        searchResults.value = response.ok
            ? ((await response.json()) as { invoices: PostedInvoice[] }).invoices
            : [];
    } catch {
        searchResults.value = [];
    } finally {
        searching.value = false;
    }
}

const selectedInvoice = computed(
    () =>
        searchResults.value.find((invoice) => invoice.id === form.sales_invoice_id) ??
        props.invoices.find((invoice) => invoice.id === form.sales_invoice_id) ??
        null,
);

// Schedule preview mirroring the backend math
// (InstallmentScheduleService): balance = invoice outstanding
// − down payment; equal shares rounded to 4 decimals; the
// last installment absorbs the remainder; the first due date
// is the start date + one interval (months without overflow).
function addInterval(start: Date, interval: string, count: number): Date {
    const date = new Date(start.getFullYear(), start.getMonth(), start.getDate());
    if (interval === "weekly") {
        date.setDate(date.getDate() + 7 * count);
        return date;
    }
    const day = date.getDate();
    date.setDate(1);
    date.setMonth(date.getMonth() + count);
    const lastDay = new Date(date.getFullYear(), date.getMonth() + 1, 0).getDate();
    date.setDate(Math.min(day, lastDay));
    return date;
}

const preview = computed(() => {
    const invoice = selectedInvoice.value;
    const count = Number(form.installment_count);
    if (invoice === null || !Number.isInteger(count) || count < 2) return null;
    const outstanding = Number(invoice.outstanding_amount);
    const down = Number(form.down_payment_amount || 0);
    if (Number.isNaN(outstanding) || Number.isNaN(down)) return null;
    const balance = Math.round((outstanding - down) * 10000) / 10000;
    if (balance <= 0) return null;
    const share = Math.round((balance / count) * 10000) / 10000;
    const last = Math.round((balance - share * (count - 1)) * 10000) / 10000;
    const start = form.start_date ? new Date(`${form.start_date}T00:00:00`) : new Date();
    return {
        currency: invoice.currency,
        balance,
        share,
        last,
        count,
        firstDue: addInterval(start, form.interval, 1).toISOString().slice(0, 10),
        lastDue: addInterval(start, form.interval, count).toISOString().slice(0, 10),
    };
});

function submit(): void {
    form.post(`/businesses/${props.business.id}/installments`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("installments.create") }}</h1>
            </div>

            <p class="text-sm text-slate-500">
                {{ $t("installments.late_fee_policy") }}: {{ props.lateFeePercent }}% —
                {{ props.lateFeeGraceDays }} {{ $t("installments.late_fee_grace_days") }}
            </p>

            <SalesFormErrors :errors="form.errors" />

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="submit"
            >
                <label class="flex flex-col gap-1">
                    {{ $t("installments.invoice_search_placeholder") }}
                    <input
                        v-model="searchQuery"
                        type="search"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        @input="onSearchInput"
                    />
                </label>
                <label class="flex flex-col gap-1">
                    {{ $t("installments.invoice") }}
                    <select
                        v-model="form.sales_invoice_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="invoice in searchResults"
                            :key="invoice.id"
                            :value="invoice.id"
                        >
                            {{ invoice.document_number }} — {{ invoice.customer_name }} —
                            {{ money(invoice.outstanding_amount, invoice.currency) }}
                        </option>
                    </select>
                    <span
                        v-if="!searching && searchResults.length === 0"
                        class="text-sm text-slate-500"
                    >
                        {{ $t("installments.invoice_search_empty") }}
                    </span>
                    <span v-if="selectedInvoice" class="text-sm text-slate-500">
                        {{ $t("installments.invoice_outstanding") }}:
                        {{ money(selectedInvoice.outstanding_amount, selectedInvoice.currency) }}
                    </span>
                    <p v-if="form.errors.sales_invoice_id" class="text-sm text-red-600">
                        {{ form.errors.sales_invoice_id }}
                    </p>
                </label>
                <label class="flex flex-col gap-1">
                    {{ $t("installments.down_payment") }}
                    <input
                        v-model="form.down_payment_amount"
                        type="text"
                        inputmode="decimal"
                        class="w-28 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.down_payment_amount" class="text-sm text-red-600">
                        {{ form.errors.down_payment_amount }}
                    </p>
                </label>
                <label class="flex flex-col gap-1">
                    {{ $t("installments.payment_method") }}
                    <select
                        v-model="form.payment_method_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option :value="null">—</option>
                        <option
                            v-for="method in props.paymentMethods"
                            :key="method.id"
                            :value="method.id"
                        >
                            {{ method.name }}
                        </option>
                    </select>
                    <p v-if="form.errors.payment_method_id" class="text-sm text-red-600">
                        {{ form.errors.payment_method_id }}
                    </p>
                </label>
                <label class="flex flex-col gap-1">
                    {{ $t("installments.cash_account") }}
                    <select
                        v-model="form.cash_account_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option :value="null">—</option>
                        <option
                            v-for="account in props.cashAccounts"
                            :key="account.id"
                            :value="account.id"
                        >
                            {{ account.name_ar }} ({{ account.currency }})
                        </option>
                    </select>
                    <p v-if="form.errors.cash_account_id" class="text-sm text-red-600">
                        {{ form.errors.cash_account_id }}
                    </p>
                </label>
                <label class="flex flex-col gap-1">
                    {{ $t("installments.installment_count") }}
                    <input
                        v-model.number="form.installment_count"
                        type="number"
                        min="2"
                        max="120"
                        class="w-24 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.installment_count" class="text-sm text-red-600">
                        {{ form.errors.installment_count }}
                    </p>
                </label>
                <label class="flex flex-col gap-1">
                    {{ $t("installments.interval") }}
                    <select
                        v-model="form.interval"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="monthly">{{ $t("installments.interval_monthly") }}</option>
                        <option value="weekly">{{ $t("installments.interval_weekly") }}</option>
                    </select>
                    <p v-if="form.errors.interval" class="text-sm text-red-600">
                        {{ form.errors.interval }}
                    </p>
                </label>
                <label class="flex flex-col gap-1">
                    {{ $t("installments.start_date") }}
                    <input
                        v-model="form.start_date"
                        type="date"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.start_date" class="text-sm text-red-600">
                        {{ $date(form.errors.start_date) }}
                    </p>
                </label>

                <div
                    v-if="preview"
                    class="flex flex-col gap-1 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm"
                >
                    <p class="font-semibold">{{ $t("installments.preview_title") }}</p>
                    <p>
                        {{ $t("installments.preview_remaining_after_down") }}:
                        {{ money(preview.balance, preview.currency) }}
                    </p>
                    <p>
                        {{ $t("installments.preview_installment_value") }}:
                        {{ money(preview.share, preview.currency) }}
                        <span v-if="preview.last !== preview.share">
                            · {{ $t("installments.preview_last_installment") }}:
                            {{ money(preview.last, preview.currency) }}
                        </span>
                    </p>
                    <p>
                        {{ $t("installments.preview_count") }}: {{ preview.count }} ·
                        {{ $t("installments.interval") }}:
                        {{ $t(`installments.interval_${form.interval}`) }}
                    </p>
                    <p>
                        {{ $t("installments.preview_first_due") }}:
                        {{ dateOnly(preview.firstDue) }} ·
                        {{ $t("installments.preview_last_due") }}:
                        {{ dateOnly(preview.lastDue) }}
                    </p>
                    <p class="text-xs text-slate-500">{{ $t("installments.preview_note") }}</p>
                </div>

                <label class="flex flex-col gap-1">
                    {{ $t("installments.guarantor_name") }}
                    <input
                        v-model="form.guarantor_name"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.guarantor_name" class="text-sm text-red-600">
                        {{ form.errors.guarantor_name }}
                    </p>
                </label>
                <label class="flex flex-col gap-1">
                    {{ $t("installments.guarantor_phone") }}
                    <input
                        v-model="form.guarantor_phone"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.guarantor_phone" class="text-sm text-red-600">
                        {{ form.errors.guarantor_phone }}
                    </p>
                </label>
                <label class="flex flex-col gap-1">
                    {{ $t("installments.guarantor_national_id") }}
                    <input
                        v-model="form.guarantor_national_id"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.guarantor_national_id" class="text-sm text-red-600">
                        {{ form.errors.guarantor_national_id }}
                    </p>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("installments.notes") }}
                    <textarea
                        v-model="form.notes"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.notes" class="text-sm text-red-600">
                        {{ form.errors.notes }}
                    </p>
                </label>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("installments.create") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
