<script setup lang="ts">
import { computed } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import AttributionBlock, { type AttributionEntry } from "../../../Components/AttributionBlock.vue";
import PrintButton from "../../../Components/PrintButton.vue";
import { money } from "../../../utils/format";

// Expense show (F9.3): the accrual journal, what is paid and
// what remains, the payment form (one explicit account), the
// payments from the movement ledger, receipt attachments, and
// cancel (unpaid only — a paid expense cannot be cancelled).
interface ExpenseRow {
    id: number;
    expense_number: string;
    incurred_at: string;
    category: { id: number; code: string; name_ar: string; name_en: string } | null;
    supplier: { id: number; name: string } | null;
    branch: { id: number; name_ar: string } | null;
    total_amount: string;
    tax_amount: string;
    paid: string;
    remaining: string;
    currency: string;
    status: string;
    notes: string | null;
    recurring_number: string | null;
    occurrence_date: string | null;
    cancel_reason: string | null;
}

interface PaymentRow {
    id: number;
    movement_number: string;
    amount: string;
    currency: string;
    account: string | null;
    transaction_at: string | null;
    status: string;
}

interface AttachmentRow {
    id: number;
    original_name: string;
    mime_type: string;
    size: number;
    uploaded_by: string | null;
    created_at: string;
    download_url: string;
}

const props = defineProps<{
    attribution?: AttributionEntry[];
    business: { id: number; name: string; currency: string };
    expense: ExpenseRow;
    paid: string;
    remaining: string;
    net: string;
    payments: PaymentRow[];
    attachments: AttachmentRow[];
    accrualJournal: { id: number; document_number: string } | null;
    cancelJournal: { id: number; document_number: string } | null;
    payAccounts: { id: number; name_ar: string; name_en: string; currency: string; type: string }[];
    canManage: boolean;
}>();

const canPay = computed(
    () =>
        props.canManage && props.expense.status !== "paid" && props.expense.status !== "cancelled",
);
const canCancel = computed(
    () => props.canManage && props.expense.status !== "cancelled" && props.paid === "0.0000",
);

const payForm = useForm({
    cash_account_id: "",
    amount: "",
});

function submitPay() {
    payForm.post(`/businesses/${props.business.id}/expenses/${props.expense.id}/pay`);
}

const cancelForm = useForm({
    reason: "",
});

function submitCancel() {
    cancelForm.post(`/businesses/${props.business.id}/expenses/${props.expense.id}/cancel`);
}

const attachForm = useForm({
    file: null as File | null,
});

function submitAttach() {
    attachForm.post(`/businesses/${props.business.id}/expenses/${props.expense.id}/attachments`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <AttributionBlock :entries="props.attribution ?? []" />
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex items-center justify-between gap-4">
                    <div>
                        <h1 class="text-2xl font-bold">{{ props.expense.expense_number }}</h1>
                        <p class="mt-1 text-sm text-slate-500">
                            {{ $datetime(props.expense.incurred_at) }} ·
                            {{ props.expense.category?.name_ar ?? "—" }}
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <span
                            class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                        >
                            {{ $t(`expenses.${props.expense.status}`) }}
                        </span>
                        <PrintButton label-key="expenses.print_voucher" />
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <p class="text-xs text-slate-500">{{ $t("expenses.total_amount") }}</p>
                    <p class="mt-1 font-semibold">
                        {{ money(props.expense.total_amount, props.expense.currency) }}
                    </p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <p class="text-xs text-slate-500">{{ $t("expenses.net_amount") }}</p>
                    <p class="mt-1 font-semibold">{{ money(props.net, props.expense.currency) }}</p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <p class="text-xs text-slate-500">{{ $t("expenses.paid") }}</p>
                    <p class="mt-1 font-semibold">{{ money(props.paid, props.expense.currency) }}</p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <p class="text-xs text-slate-500">{{ $t("expenses.remaining") }}</p>
                    <p class="mt-1 font-semibold">
                        {{ money(props.remaining, props.expense.currency) }}
                    </p>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 text-sm shadow-sm">
                <dl class="grid grid-cols-2 gap-3">
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t("expenses.supplier") }}</dt>
                        <dd class="font-medium">
                            {{ props.expense.supplier?.name ?? $t("expenses.no_supplier") }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t("expenses.branch") }}</dt>
                        <dd class="font-medium">{{ props.expense.branch?.name_ar ?? "—" }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t("expenses.tax_amount") }}</dt>
                        <dd class="font-medium">
                            {{ money(props.expense.tax_amount, props.expense.currency) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t("expenses.accrual_journal") }}</dt>
                        <dd class="font-medium">
                            <a
                                v-if="props.accrualJournal"
                                :href="`/businesses/${props.business.id}/accounting/journals/${props.accrualJournal.id}`"
                                class="text-cyan-700 underline"
                            >
                                {{ props.accrualJournal.document_number }}
                            </a>
                            <span v-else>—</span>
                        </dd>
                    </div>
                    <div v-if="props.expense.recurring_number">
                        <dt class="text-xs text-slate-500">
                            {{ $t("expenses.recurring_number") }}
                        </dt>
                        <dd class="font-medium">{{ props.expense.recurring_number }}</dd>
                    </div>
                    <div v-if="props.expense.cancel_reason">
                        <dt class="text-xs text-slate-500">{{ $t("expenses.cancel_reason") }}</dt>
                        <dd class="font-medium">{{ props.expense.cancel_reason }}</dd>
                    </div>
                </dl>
                <p v-if="props.expense.notes" class="mt-3 text-slate-600">
                    {{ props.expense.notes }}
                </p>
            </div>

            <form
                v-if="canPay"
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                novalidate
                @submit.prevent="submitPay"
            >
                <h2 class="text-base font-semibold">{{ $t("expenses.pay_expense") }}</h2>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="pay_account" class="block text-sm font-medium text-slate-700">
                            {{ $t("expenses.cash_account") }}
                        </label>
                        <select
                            id="pay_account"
                            v-model="payForm.cash_account_id"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="" disabled>—</option>
                            <option
                                v-for="account in props.payAccounts"
                                :key="account.id"
                                :value="account.id"
                            >
                                {{ account.name_ar }} · {{ account.currency }}
                            </option>
                        </select>
                        <p v-if="payForm.errors.cash_account_id" class="mt-1 text-xs text-red-600">
                            {{ payForm.errors.cash_account_id }}
                        </p>
                    </div>
                    <div>
                        <label for="pay_amount" class="block text-sm font-medium text-slate-700">
                            {{ $t("expenses.amount") }} ({{ $t("expenses.remaining") }}:
                            {{ money(props.remaining, props.expense.currency) }})
                        </label>
                        <input
                            id="pay_amount"
                            v-model="payForm.amount"
                            type="number"
                            step="0.0001"
                            min="0"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="payForm.errors.amount" class="mt-1 text-xs text-red-600">
                            {{ payForm.errors.amount }}
                        </p>
                    </div>
                </div>
                <button
                    type="submit"
                    :disabled="payForm.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                >
                    {{ $t("expenses.pay") }}
                </button>
            </form>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="text-base font-semibold">{{ $t("expenses.payments") }}</h2>
                <p v-if="props.payments.length === 0" class="mt-2 text-sm text-slate-500">—</p>
                <ul v-else class="mt-2 flex flex-col gap-2 text-sm">
                    <li
                        v-for="payment in props.payments"
                        :key="payment.id"
                        class="flex items-center justify-between gap-3 border-b border-slate-100 pb-2 last:border-0"
                    >
                        <span>{{ payment.movement_number }} · {{ payment.account ?? "—" }}</span>
                        <span class="font-medium">{{ money(payment.amount, payment.currency) }}</span>
                    </li>
                </ul>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="text-base font-semibold">{{ $t("expenses.attachments") }}</h2>
                <form
                    v-if="props.canManage"
                    class="mt-3 flex items-center gap-2"
                    novalidate
                    @submit.prevent="submitAttach"
                >
                    <input
                        type="file"
                        required
                        class="text-sm"
                        @change="
                            (event) => {
                                const target = event.target as HTMLInputElement;
                                attachForm.file = target.files?.[0] ?? null;
                            }
                        "
                    />
                    <button
                        type="submit"
                        :disabled="attachForm.processing"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                    >
                        {{ $t("expenses.upload_attachment") }}
                    </button>
                </form>
                <p v-if="attachForm.errors.file" class="mt-1 text-xs text-red-600">
                    {{ attachForm.errors.file }}
                </p>
                <ul v-if="props.attachments.length > 0" class="mt-3 flex flex-col gap-2 text-sm">
                    <li v-for="attachment in props.attachments" :key="attachment.id">
                        <a :href="attachment.download_url" class="text-cyan-700 underline">
                            {{ attachment.original_name }}
                        </a>
                        <span class="text-xs text-slate-500">
                            · {{ attachment.uploaded_by ?? "" }} ·
                            {{ $datetime(attachment.created_at) }}
                        </span>
                    </li>
                </ul>
            </div>

            <form
                v-if="canCancel"
                class="flex flex-col gap-4 rounded-xl border border-red-200 bg-white p-4 shadow-sm"
                novalidate
                @submit.prevent="submitCancel"
            >
                <h2 class="text-base font-semibold">{{ $t("expenses.cancel") }}</h2>
                <div>
                    <label for="cancel_reason" class="block text-sm font-medium text-slate-700">
                        {{ $t("expenses.cancel_reason") }}
                    </label>
                    <input
                        id="cancel_reason"
                        v-model="cancelForm.reason"
                        type="text"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="cancelForm.errors.reason" class="mt-1 text-xs text-red-600">
                        {{ cancelForm.errors.reason }}
                    </p>
                </div>
                <button
                    type="submit"
                    :disabled="cancelForm.processing"
                    class="self-start rounded-lg bg-red-700 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                >
                    {{ $t("expenses.cancel") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
