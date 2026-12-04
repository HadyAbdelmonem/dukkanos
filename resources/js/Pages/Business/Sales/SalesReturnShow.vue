<script setup lang="ts">
import { computed, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Sales return show page (F8.9): the
// lines with their server-computed value,
// tax, and cost; the settlement that was
// recorded at posting (credit, a refund
// payment, or an offset against another
// invoice); the draft post form (the
// settlement is chosen here, at posting);
// and the exchange flow — create the
// exchange sale, then complete it with
// the extra payment splits. The net due
// is the exchange invoice total minus
// the return total, floored at zero; the
// server re-prices the exchange invoice
// at completion and refuses splits that
// do not sum to the exact net due.
type ReturnLine = {
    id: number;
    product: { id: number; name_ar: string; sku: string } | null;
    variant: { id: number; name: string } | null;
    unit: { id: number; name_ar: string } | null;
    unit_quantity: string;
    value_amount: string;
    tax_amount: string;
    cost_amount: string;
    line_total: string;
};

const props = defineProps<{
    business: { id: number; name: string };
    salesReturn: {
        id: number;
        document_number: string;
        status: string;
        return_type: string;
        disposition: string;
        settlement: string;
        subtotal_amount: string;
        tax_amount: string;
        total_amount: string;
        reason: string | null;
        applied_amount: string | null;
        customer: { id: number; name: string; code: string; is_walk_in: boolean } | null;
        invoice: { id: number; document_number: string } | null;
        warehouse: { id: number; name: string } | null;
        quarantineWarehouse: { id: number; name: string } | null;
        appliedToInvoice: { id: number; document_number: string } | null;
        refundPayment: { id: number; document_number: string } | null;
        exchangeInvoice: {
            id: number;
            document_number: string;
            status: string;
            total_amount: string;
        } | null;
        lines: ReturnLine[];
    };
    offsetInvoices: {
        id: number;
        document_number: string;
        total_amount: string;
        outstanding_amount: string;
    }[];
    canManage: boolean;
    canPost: boolean;
    canExchange: boolean;
    canDelete: boolean;
    paymentMethods: { id: number; name_ar: string; name_en: string }[];
    cashAccounts: { id: number; name_ar: string; name_en: string; type: string }[];
}>();

const isDraft = computed(() => props.salesReturn.status === "draft");
const isWalkIn = computed(() => props.salesReturn.customer?.is_walk_in === true);

const postForm = useForm({
    settlement: isWalkIn.value ? "refund" : "credit",
    cash_account_id: props.cashAccounts[0]?.id ?? 0,
    payment_method_id: props.paymentMethods[0]?.id ?? 0,
    applied_to_invoice_id: props.offsetInvoices[0]?.id ?? (null as number | null),
});

const exchangeForm = useForm({
    idempotency_key: crypto.randomUUID(),
});
const createExchangeForm = useForm({});

const splitRows = ref([
    {
        payment_method_id: props.paymentMethods[0]?.id ?? 0,
        cash_account_id: props.cashAccounts[0]?.id ?? 0,
        amount: "",
    },
]);

const netDue = computed(() => {
    const exchangeTotal = Number(props.salesReturn.exchangeInvoice?.total_amount ?? 0);
    const returnTotal = Number(props.salesReturn.total_amount);
    return Math.max(0, exchangeTotal - returnTotal).toFixed(4);
});

function postReturn(): void {
    postForm.post(`/businesses/${props.business.id}/sales/returns/${props.salesReturn.id}/post`);
}

function deleteReturn(): void {
    useForm({}).delete(`/businesses/${props.business.id}/sales/returns/${props.salesReturn.id}`);
}

function createExchangeSale(): void {
    createExchangeForm.post(
        `/businesses/${props.business.id}/sales/returns/${props.salesReturn.id}/exchange-sale`,
    );
}

function addSplitRow(): void {
    splitRows.value.push({
        payment_method_id: props.paymentMethods[0]?.id ?? 0,
        cash_account_id: props.cashAccounts[0]?.id ?? 0,
        amount: "",
    });
}

function removeSplitRow(index: number): void {
    splitRows.value.splice(index, 1);
}

function completeExchange(): void {
    exchangeForm
        .transform((data) => ({
            ...data,
            splits: splitRows.value
                .filter((row) => parseFloat(row.amount) > 0)
                .map((row) => ({
                    payment_method_id: row.payment_method_id,
                    cash_account_id: row.cash_account_id,
                    amount: row.amount,
                })),
        }))
        .post(
            `/businesses/${props.business.id}/sales/returns/${props.salesReturn.id}/complete-exchange`,
        );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-6xl flex-col gap-6">
            <div class="flex items-center justify-between">
                <h1 class="text-2xl font-bold">{{ props.salesReturn.document_number }}</h1>
                <div class="flex gap-2">
                    <a
                        :href="`/businesses/${props.business.id}/sales/returns/${props.salesReturn.id}/print`"
                        target="_blank"
                        class="rounded border px-4 py-2"
                    >
                        {{ $t("sales.return_print") }}
                    </a>
                    <a
                        v-if="isDraft && props.canManage"
                        :href="`/businesses/${props.business.id}/sales/returns/${props.salesReturn.id}/edit`"
                        class="rounded border px-4 py-2"
                    >
                        {{ $t("sales.edit") }}
                    </a>
                    <button
                        v-if="isDraft && props.canDelete"
                        type="button"
                        class="rounded border border-red-700 px-4 py-2 text-red-700"
                        @click="deleteReturn"
                    >
                        {{ $t("app.actions.delete") }}
                    </button>
                </div>
            </div>

            <dl class="grid grid-cols-2 gap-2 rounded border p-4 text-sm md:grid-cols-3">
                <div>
                    <dt class="text-slate-500">{{ $t("sales.status") }}</dt>
                    <dd>{{ $t(`sales.${props.salesReturn.status}`) }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">{{ $t("sales.return_type") }}</dt>
                    <dd>{{ $t(`sales.return_${props.salesReturn.return_type}`) }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">{{ $t("sales.disposition") }}</dt>
                    <dd>{{ $t(`sales.disposition_${props.salesReturn.disposition}`) }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">{{ $t("sales.customer") }}</dt>
                    <dd>{{ props.salesReturn.customer?.name }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">{{ $t("sales.linked_invoice") }}</dt>
                    <dd>
                        <a
                            v-if="props.salesReturn.invoice !== null"
                            :href="`/businesses/${props.business.id}/sales/invoices/${props.salesReturn.invoice.id}`"
                            class="text-cyan-700 underline"
                        >
                            {{ props.salesReturn.invoice.document_number }}
                        </a>
                        <span v-else>—</span>
                    </dd>
                </div>
                <div>
                    <dt class="text-slate-500">{{ $t("sales.warehouse") }}</dt>
                    <dd>{{ props.salesReturn.warehouse?.name }}</dd>
                </div>
                <div v-if="props.salesReturn.quarantineWarehouse !== null">
                    <dt class="text-slate-500">{{ $t("sales.disposition_quarantine") }}</dt>
                    <dd>{{ props.salesReturn.quarantineWarehouse.name }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">{{ $t("sales.subtotal") }}</dt>
                    <dd>{{ props.salesReturn.subtotal_amount }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">{{ $t("sales.tax") }}</dt>
                    <dd>{{ props.salesReturn.tax_amount }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">{{ $t("sales.total") }}</dt>
                    <dd class="font-semibold">{{ props.salesReturn.total_amount }}</dd>
                </div>
                <div v-if="props.salesReturn.reason !== null">
                    <dt class="text-slate-500">{{ $t("sales.return_reason") }}</dt>
                    <dd>{{ props.salesReturn.reason }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">{{ $t("sales.settlement") }}</dt>
                    <dd>{{ $t(`sales.settlement_${props.salesReturn.settlement}`) }}</dd>
                </div>
                <div v-if="props.salesReturn.appliedToInvoice !== null">
                    <dt class="text-slate-500">{{ $t("sales.applied_to") }}</dt>
                    <dd>
                        <a
                            :href="`/businesses/${props.business.id}/sales/invoices/${props.salesReturn.appliedToInvoice.id}`"
                            class="text-cyan-700 underline"
                        >
                            {{ props.salesReturn.appliedToInvoice.document_number }}
                        </a>
                        — {{ props.salesReturn.applied_amount }}
                    </dd>
                </div>
                <div v-if="props.salesReturn.refundPayment !== null">
                    <dt class="text-slate-500">{{ $t("sales.refund_payment") }}</dt>
                    <dd>{{ props.salesReturn.refundPayment.document_number }}</dd>
                </div>
                <div v-if="props.salesReturn.exchangeInvoice !== null">
                    <dt class="text-slate-500">{{ $t("sales.exchange_invoice") }}</dt>
                    <dd>
                        <a
                            :href="`/businesses/${props.business.id}/sales/invoices/${props.salesReturn.exchangeInvoice.id}`"
                            class="text-cyan-700 underline"
                        >
                            {{ props.salesReturn.exchangeInvoice.document_number }}
                        </a>
                        — {{ $t(`sales.${props.salesReturn.exchangeInvoice.status}`) }}
                    </dd>
                </div>
            </dl>

            <table class="w-full border">
                <thead>
                    <tr class="bg-slate-100">
                        <th class="border p-2 text-start">{{ $t("sales.product") }}</th>
                        <th class="border p-2 text-start">{{ $t("sales.quantity") }}</th>
                        <th class="border p-2 text-start">{{ $t("sales.return_value") }}</th>
                        <th class="border p-2 text-start">{{ $t("sales.tax") }}</th>
                        <th class="border p-2 text-start">{{ $t("sales.cost") }}</th>
                        <th class="border p-2 text-start">{{ $t("sales.total") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="line in props.salesReturn.lines" :key="line.id">
                        <td class="border p-2">
                            {{ line.product?.name_ar ?? "" }}
                            <span v-if="line.variant !== null">— {{ line.variant.name }}</span>
                        </td>
                        <td class="border p-2">
                            {{ line.unit_quantity }} {{ line.unit?.name_ar ?? "" }}
                        </td>
                        <td class="border p-2">{{ line.value_amount }}</td>
                        <td class="border p-2">{{ line.tax_amount }}</td>
                        <td class="border p-2">{{ line.cost_amount }}</td>
                        <td class="border p-2">{{ line.line_total }}</td>
                    </tr>
                </tbody>
            </table>

            <form
                v-if="isDraft && props.canPost"
                class="flex flex-col gap-4 rounded border p-4"
                @submit.prevent="postReturn"
            >
                <h2 class="font-semibold">{{ $t("sales.post") }}</h2>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.settlement") }}
                    <select v-model="postForm.settlement" class="rounded border p-2">
                        <option value="credit">{{ $t("sales.settlement_credit") }}</option>
                        <option value="refund">{{ $t("sales.settlement_refund") }}</option>
                        <option value="offset">{{ $t("sales.settlement_offset") }}</option>
                    </select>
                </label>
                <p v-if="isWalkIn && postForm.settlement !== 'refund'" class="text-sm text-red-700">
                    {{ $t("sales.return_walkin_refund_only") }}
                </p>
                <div v-if="postForm.settlement === 'refund'" class="flex flex-wrap gap-2">
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.refund_cash_account") }}
                        <select v-model="postForm.cash_account_id" class="rounded border p-2">
                            <option
                                v-for="account in props.cashAccounts"
                                :key="account.id"
                                :value="account.id"
                            >
                                {{ account.name_ar }}
                            </option>
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.refund_payment_method") }}
                        <select v-model="postForm.payment_method_id" class="rounded border p-2">
                            <option
                                v-for="method in props.paymentMethods"
                                :key="method.id"
                                :value="method.id"
                            >
                                {{ method.name_ar }}
                            </option>
                        </select>
                    </label>
                </div>
                <div v-if="postForm.settlement === 'offset'" class="flex flex-wrap gap-2">
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.offset_invoice") }}
                        <select v-model="postForm.applied_to_invoice_id" class="rounded border p-2">
                            <option
                                v-for="invoice in props.offsetInvoices"
                                :key="invoice.id"
                                :value="invoice.id"
                            >
                                {{ invoice.document_number }} — {{ invoice.outstanding_amount }}
                            </option>
                        </select>
                    </label>
                </div>
                <button type="submit" class="self-start rounded bg-cyan-700 px-4 py-2 text-white">
                    {{ $t("sales.post") }}
                </button>
            </form>

            <div
                v-if="isDraft && props.canExchange && !isWalkIn"
                class="flex flex-col gap-4 rounded border p-4"
            >
                <h2 class="font-semibold">{{ $t("sales.exchange") }}</h2>
                <button
                    v-if="props.salesReturn.exchangeInvoice === null"
                    type="button"
                    class="self-start rounded bg-cyan-700 px-4 py-2 text-white"
                    @click="createExchangeSale"
                >
                    {{ $t("sales.exchange_create_sale") }}
                </button>
                <form v-else class="flex flex-col gap-4" @submit.prevent="completeExchange">
                    <p class="text-sm">{{ $t("sales.exchange_net_due") }}: {{ netDue }}</p>
                    <div
                        v-for="(row, index) in splitRows"
                        :key="index"
                        class="flex flex-wrap items-center gap-2"
                    >
                        <select v-model="row.payment_method_id" class="rounded border p-2">
                            <option
                                v-for="method in props.paymentMethods"
                                :key="method.id"
                                :value="method.id"
                            >
                                {{ method.name_ar }}
                            </option>
                        </select>
                        <select v-model="row.cash_account_id" class="rounded border p-2">
                            <option
                                v-for="account in props.cashAccounts"
                                :key="account.id"
                                :value="account.id"
                            >
                                {{ account.name_ar }}
                            </option>
                        </select>
                        <input
                            v-model="row.amount"
                            type="text"
                            inputmode="decimal"
                            :placeholder="$t('sales.amount')"
                            class="w-28 rounded border p-2"
                        />
                        <button type="button" @click="removeSplitRow(index)">✕</button>
                    </div>
                    <button
                        type="button"
                        class="self-start rounded border px-3 py-1"
                        @click="addSplitRow"
                    >
                        + {{ $t("app.actions.add_line") }}
                    </button>
                    <button
                        type="submit"
                        class="self-start rounded bg-cyan-700 px-4 py-2 text-white"
                    >
                        {{ $t("sales.exchange_complete") }}
                    </button>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
