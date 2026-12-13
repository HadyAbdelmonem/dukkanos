<script setup lang="ts">
// Collections (F9.6): one customer's detail — their overdue
// invoices, promises to pay, call log and reminder history.
// A WhatsApp reminder is opened from its wa.me link; the click
// is recorded when the link opens, and "clicked" is the
// strongest claim v1 makes — delivery is never claimed.
import { computed, ref } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";
import { money, dateOnly } from "../../../Components/Sales/salesFormat";

interface OverdueInvoice {
    id: number;
    document_number: string;
    due_date: string;
    age_days: number;
    total: string;
    outstanding: string;
    branch_id: number | null;
    salesperson_id: number | null;
}

interface OverdueRow {
    customer_id: number;
    customer_name: string;
    group_id: number | null;
    outstanding: string;
    oldest_due_date: string;
    max_age_days: number;
    invoice_count: number;
    bucket: string;
    invoices: OverdueInvoice[];
}

interface PromiseRow {
    id: number;
    amount: string;
    promised_date: string;
    note: string | null;
    status: string;
    sales_invoice_id: number | null;
    cancelled_reason: string | null;
}

interface NoteRow {
    id: number;
    type: string;
    note: string;
    outcome: string;
    sales_invoice_id: number | null;
    created_at: string;
}

interface ReminderRow {
    id: number;
    channel: string;
    template_key: string;
    rendered_text: string;
    status: string;
    failure_reason: string | null;
    sales_invoice_id: number | null;
    created_at: string;
    whatsapp_url: string | null;
}

interface OutstandingInvoice {
    id: number;
    document_number: string;
    currency: string;
    total: string;
    outstanding: string;
    due_date: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    currency: string;
    outstandingInvoices: OutstandingInvoice[];
    paymentMethods: { id: number; name: string; code: string }[];
    cashAccounts: { id: number; name_ar: string; currency: string }[];
    customer: {
        id: number;
        name: string;
        phone: string | null;
        credit_limit: string;
        payment_terms_days: number;
    };
    overdue: OverdueRow | null;
    outstanding: string;
    promises: PromiseRow[];
    notes: NoteRow[];
    reminders: ReminderRow[];
    canManage: boolean;
}>();

const promiseForm = useForm({
    customer_id: props.customer.id,
    sales_invoice_id: null as number | null,
    amount: "",
    promised_date: "",
    note: "",
});

const noteForm = useForm({
    customer_id: props.customer.id,
    sales_invoice_id: null as number | null,
    type: "call",
    note: "",
    outcome: "no_answer",
});

const reminderForm = useForm({
    customer_id: props.customer.id,
    sales_invoice_id: null as number | null,
    channel: "whatsapp",
    template_key: "overdue",
});

const cancelForm = useForm({ reason: "" });

// Actual collection payment: the entered amount is distributed
// oldest-invoice-first by default; each share stays editable.
const paymentForm = useForm({
    customer_id: props.customer.id,
    amount: props.outstanding,
    payment_method_id: props.paymentMethods[0]?.id ?? null,
    cash_account_id: props.cashAccounts.length === 1 ? (props.cashAccounts[0]?.id ?? null) : null,
    allocations: props.outstandingInvoices.map((invoice) => ({
        sales_invoice_id: invoice.id,
        amount: "0",
    })),
    notes: "",
});

function distributePayment(): void {
    let remaining = Number(paymentForm.amount || 0);
    paymentForm.allocations = props.outstandingInvoices.map((invoice) => {
        const share = Math.max(0, Math.min(Number(invoice.outstanding), remaining));
        remaining -= share;
        return {
            sales_invoice_id: invoice.id,
            amount: share.toFixed(4),
        };
    });
}
distributePayment();

const allocatedTotal = computed(() =>
    paymentForm.allocations.reduce((sum, allocation) => sum + Number(allocation.amount || 0), 0),
);

const confirmPaymentOpen = ref(false);

const submitPayment = (): void => {
    confirmPaymentOpen.value = false;
    paymentForm.post(`/businesses/${props.business.id}/collections/payments`, {
        preserveScroll: true,
    });
};

const openPromiseIds = computed(() =>
    props.promises.filter((p) => p.status === "promised").map((p) => p.id),
);

const markClicked = (reminder: ReminderRow): void => {
    router.post(
        `/businesses/${props.business.id}/collections/reminders/${reminder.id}/clicked`,
        {},
        { preserveScroll: true },
    );
};

const submitPromise = (): void => {
    promiseForm.post(`/businesses/${props.business.id}/collections/promises`, {
        preserveScroll: true,
        onSuccess: () => promiseForm.reset("amount", "promised_date", "note"),
    });
};

const submitNote = (): void => {
    noteForm.post(`/businesses/${props.business.id}/collections/notes`, {
        preserveScroll: true,
        onSuccess: () => noteForm.reset("note"),
    });
};

const submitReminder = (): void => {
    reminderForm.post(`/businesses/${props.business.id}/collections/reminders`, {
        preserveScroll: true,
    });
};

const cancelPromise = (promiseId: number): void => {
    cancelForm.post(`/businesses/${props.business.id}/collections/promises/${promiseId}/cancel`, {
        preserveScroll: true,
        onSuccess: () => cancelForm.reset("reason"),
    });
};
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex items-center justify-between gap-4">
                    <div>
                        <h1 class="text-2xl font-bold">
                            {{ props.customer.name }}
                        </h1>
                        <p class="text-sm text-slate-500">
                            {{ $t("collections.outstanding") }}:
                            {{ money(props.outstanding, props.currency) }}
                        </p>
                        <p v-if="props.customer.phone" class="text-sm text-slate-500">
                            {{ $t("collections.customer_phone") }}: {{ props.customer.phone }}
                        </p>
                        <p class="text-sm text-slate-500">
                            {{ $t("collections.credit_limit") }}:
                            {{ money(props.customer.credit_limit, props.currency) }} ·
                            {{ $t("collections.payment_terms") }}:
                            {{ props.customer.payment_terms_days }}
                        </p>
                    </div>
                    <a
                        :href="`/businesses/${props.business.id}/collections`"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium"
                    >
                        {{ $t("collections.worklist") }}
                    </a>
                </div>
            </div>

            <div
                v-if="props.overdue"
                class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <h2 class="text-base font-semibold">{{ $t("collections.worklist") }}</h2>
                <div
                    v-for="invoice in props.overdue.invoices"
                    :key="invoice.id"
                    class="mt-2 flex items-center justify-between gap-4 border-t border-slate-100 pt-2 text-sm"
                >
                    <span>{{ invoice.document_number }}</span>
                    <span class="flex items-center gap-2">
                        <span class="text-slate-500">
                            {{ $t("collections.due_date") }}: {{ $date(invoice.due_date) }}
                        </span>
                        <span
                            class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-bold text-red-700"
                        >
                            {{ invoice.age_days }} {{ $t("collections.days") }}
                        </span>
                    </span>
                    <span class="font-bold">{{ money(invoice.outstanding, props.currency) }}</span>
                </div>
            </div>

            <div
                v-if="props.canManage"
                class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <h2 class="text-base font-semibold">{{ $t("collections.record_payment") }}</h2>
                <SalesFormErrors :errors="paymentForm.errors" />
                <p
                    v-if="props.outstandingInvoices.length === 0"
                    class="mt-2 text-sm text-slate-500"
                >
                    {{ $t("collections.no_outstanding_invoices") }}
                </p>
                <form
                    v-else
                    class="mt-3 grid grid-cols-2 gap-3 text-sm"
                    novalidate
                    @submit.prevent="confirmPaymentOpen = true"
                >
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("collections.payment_amount")
                        }}</label>
                        <input
                            v-model="paymentForm.amount"
                            type="text"
                            inputmode="decimal"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                            @input="distributePayment"
                        />
                        <p v-if="paymentForm.errors.amount" class="text-sm text-red-600">
                            {{ paymentForm.errors.amount }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("collections.payment_method")
                        }}</label>
                        <select
                            v-model="paymentForm.payment_method_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        >
                            <option
                                v-for="method in props.paymentMethods"
                                :key="method.id"
                                :value="method.id"
                            >
                                {{ method.name }}
                            </option>
                        </select>
                        <p v-if="paymentForm.errors.payment_method_id" class="text-sm text-red-600">
                            {{ paymentForm.errors.payment_method_id }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("collections.cash_account")
                        }}</label>
                        <select
                            v-model="paymentForm.cash_account_id"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        >
                            <option :value="null" disabled>
                                {{ $t("cash_accounts.choose_receiving_account") }}
                            </option>
                            <option
                                v-for="account in props.cashAccounts"
                                :key="account.id"
                                :value="account.id"
                            >
                                {{ account.name_ar }} ({{ account.currency }} · #{{ account.id }})
                            </option>
                        </select>
                        <p v-if="paymentForm.errors.cash_account_id" class="text-sm text-red-600">
                            {{ paymentForm.errors.cash_account_id }}
                        </p>
                    </div>
                    <div class="col-span-2">
                        <p class="text-xs text-slate-500">
                            {{ $t("collections.payment_invoices") }}
                        </p>
                        <p class="text-xs text-slate-400">
                            {{ $t("collections.payment_allocation_hint") }}
                        </p>
                        <div
                            v-for="(invoice, index) in props.outstandingInvoices"
                            :key="invoice.id"
                            class="mt-2 flex items-center justify-between gap-4 border-t border-slate-100 pt-2"
                        >
                            <span>
                                {{ invoice.document_number }}
                                <span v-if="invoice.due_date" class="text-slate-500">
                                    · {{ $t("collections.due_date") }}:
                                    {{ $date(dateOnly(invoice.due_date)) }}
                                </span>
                                <span class="text-slate-500">
                                    · {{ $t("collections.outstanding") }}:
                                    {{ money(invoice.outstanding, invoice.currency) }}
                                </span>
                            </span>
                            <input
                                v-model="paymentForm.allocations[index].amount"
                                type="text"
                                inputmode="decimal"
                                class="w-32 rounded-lg border border-slate-300 px-2 py-1.5"
                            />
                        </div>
                        <p v-if="paymentForm.errors.allocations" class="text-sm text-red-600">
                            {{ paymentForm.errors.allocations }}
                        </p>
                        <p class="mt-2 text-slate-500">
                            {{ $t("collections.total") }}:
                            {{ money(allocatedTotal, props.currency) }}
                        </p>
                    </div>
                    <div class="col-span-2">
                        <button
                            type="submit"
                            :disabled="paymentForm.processing"
                            class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white"
                        >
                            {{ $t("collections.record_payment") }}
                        </button>
                    </div>
                </form>
            </div>

            <div
                v-if="props.canManage"
                class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <h2 class="text-base font-semibold">{{ $t("collections.new_promise") }}</h2>
                <form class="mt-3 grid grid-cols-2 gap-3 text-sm" @submit.prevent="submitPromise">
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("collections.amount")
                        }}</label>
                        <input
                            v-model="promiseForm.amount"
                            type="number"
                            step="0.0001"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        />
                        <p v-if="promiseForm.errors.amount" class="text-sm text-red-600">
                            {{ promiseForm.errors.amount }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("collections.promised_date")
                        }}</label>
                        <input
                            v-model="promiseForm.promised_date"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        />
                        <p v-if="promiseForm.errors.promised_date" class="text-sm text-red-600">
                            {{ $date(promiseForm.errors.promised_date) }}
                        </p>
                        <p v-if="promiseForm.errors.customer_id" class="text-sm text-red-600">
                            {{ promiseForm.errors.customer_id }}
                        </p>
                    </div>

                    <div class="col-span-2">
                        <label class="block text-xs text-slate-500">{{
                            $t("collections.invoice_picker")
                        }}</label>
                        <select
                            v-model="promiseForm.sales_invoice_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        >
                            <option :value="null">
                                {{ $t("collections.invoice_picker_none") }}
                            </option>
                            <option
                                v-for="invoice in props.outstandingInvoices"
                                :key="invoice.id"
                                :value="invoice.id"
                            >
                                {{ invoice.document_number }} —
                                {{ money(invoice.outstanding, invoice.currency) }}
                            </option>
                        </select>
                        <p v-if="promiseForm.errors.sales_invoice_id" class="text-sm text-red-600">
                            {{ promiseForm.errors.sales_invoice_id }}
                        </p>
                    </div>
                    <div class="col-span-2">
                        <label class="block text-xs text-slate-500">{{
                            $t("collections.note")
                        }}</label>
                        <input
                            v-model="promiseForm.note"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        />
                        <p v-if="promiseForm.errors.note" class="text-sm text-red-600">
                            {{ promiseForm.errors.note }}
                        </p>
                    </div>
                    <div class="col-span-2">
                        <button
                            type="submit"
                            class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white"
                        >
                            {{ $t("collections.new_promise") }}
                        </button>
                    </div>
                </form>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="text-base font-semibold">{{ $t("collections.promises") }}</h2>
                <EmptyState
                    v-if="props.promises.length === 0"
                    :title="$t('collections.no_promises')"
                />
                <div
                    v-for="promise in props.promises"
                    :key="promise.id"
                    class="mt-2 flex items-center justify-between gap-4 border-t border-slate-100 pt-2 text-sm"
                >
                    <span>
                        {{ money(promise.amount, props.currency) }} ·
                        {{ $date(dateOnly(promise.promised_date)) }}
                        <span class="text-slate-500">
                            ({{ $t(`collections.${promise.status}`) }})
                        </span>
                    </span>
                    <form
                        v-if="props.canManage && openPromiseIds.includes(promise.id)"
                        class="flex items-center gap-2"
                        @submit.prevent="cancelPromise(promise.id)"
                    >
                        <input
                            v-model="cancelForm.reason"
                            type="text"
                            :placeholder="$t('collections.cancel_reason')"
                            class="w-40 rounded-lg border border-slate-300 px-2 py-1.5"
                        />
                        <button
                            type="submit"
                            class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm"
                        >
                            {{ $t("collections.cancel_promise") }}
                        </button>
                        <p v-if="cancelForm.errors.reason" class="text-sm text-red-600">
                            {{ cancelForm.errors.reason }}
                        </p>
                    </form>
                </div>
            </div>

            <div
                v-if="props.canManage"
                class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <h2 class="text-base font-semibold">{{ $t("collections.new_note") }}</h2>
                <form class="mt-3 grid grid-cols-2 gap-3 text-sm" @submit.prevent="submitNote">
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("collections.type")
                        }}</label>
                        <select
                            v-model="noteForm.type"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        >
                            <option value="call">{{ $t("collections.call") }}</option>
                            <option value="visit">{{ $t("collections.visit") }}</option>
                            <option value="message">{{ $t("collections.message") }}</option>
                            <option value="other">{{ $t("collections.other") }}</option>
                        </select>
                        <p v-if="noteForm.errors.type" class="text-sm text-red-600">
                            {{ noteForm.errors.type }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("collections.outcome")
                        }}</label>
                        <select
                            v-model="noteForm.outcome"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        >
                            <option value="promised">{{ $t("collections.promised") }}</option>
                            <option value="paid">{{ $t("collections.paid") }}</option>
                            <option value="no_answer">{{ $t("collections.no_answer") }}</option>
                            <option value="refused">{{ $t("collections.refused") }}</option>
                            <option value="other">{{ $t("collections.other") }}</option>
                        </select>
                        <p v-if="noteForm.errors.outcome" class="text-sm text-red-600">
                            {{ noteForm.errors.outcome }}
                        </p>
                    </div>

                    <div class="col-span-2">
                        <label class="block text-xs text-slate-500">{{
                            $t("collections.invoice_picker")
                        }}</label>
                        <select
                            v-model="noteForm.sales_invoice_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        >
                            <option :value="null">
                                {{ $t("collections.invoice_picker_none") }}
                            </option>
                            <option
                                v-for="invoice in props.outstandingInvoices"
                                :key="invoice.id"
                                :value="invoice.id"
                            >
                                {{ invoice.document_number }} —
                                {{ money(invoice.outstanding, invoice.currency) }}
                            </option>
                        </select>
                        <p v-if="noteForm.errors.sales_invoice_id" class="text-sm text-red-600">
                            {{ noteForm.errors.sales_invoice_id }}
                        </p>
                    </div>
                    <div class="col-span-2">
                        <label class="block text-xs text-slate-500">{{
                            $t("collections.note")
                        }}</label>
                        <textarea
                            v-model="noteForm.note"
                            rows="2"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        />
                        <p v-if="noteForm.errors.note" class="text-sm text-red-600">
                            {{ noteForm.errors.note }}
                        </p>
                    </div>
                    <div class="col-span-2">
                        <button
                            type="submit"
                            class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white"
                        >
                            {{ $t("collections.new_note") }}
                        </button>
                    </div>
                </form>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="text-base font-semibold">{{ $t("collections.notes") }}</h2>
                <EmptyState v-if="props.notes.length === 0" :title="$t('collections.no_notes')" />
                <div
                    v-for="note in props.notes"
                    :key="note.id"
                    class="mt-2 border-t border-slate-100 pt-2 text-sm"
                >
                    <p class="font-medium">
                        {{ $t(`collections.${note.type}`) }} ·
                        {{ $t(`collections.${note.outcome}`) }}
                    </p>
                    <p class="text-slate-600">{{ note.note }}</p>
                </div>
            </div>

            <div
                v-if="props.canManage"
                class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <h2 class="text-base font-semibold">{{ $t("collections.new_reminder") }}</h2>
                <form class="mt-3 grid grid-cols-2 gap-3 text-sm" @submit.prevent="submitReminder">
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("collections.channel")
                        }}</label>
                        <select
                            v-model="reminderForm.channel"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        >
                            <option value="whatsapp">{{ $t("collections.whatsapp") }}</option>
                            <option value="sms">{{ $t("collections.sms") }}</option>
                            <option value="email">{{ $t("collections.email") }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("collections.template")
                        }}</label>
                        <select
                            v-model="reminderForm.template_key"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        >
                            <option value="first">{{ $t("collections.template_first") }}</option>
                            <option value="overdue">
                                {{ $t("collections.template_overdue") }}
                            </option>
                            <option value="final">{{ $t("collections.template_final") }}</option>
                        </select>
                    </div>

                    <div class="col-span-2">
                        <label class="block text-xs text-slate-500">{{
                            $t("collections.invoice_picker")
                        }}</label>
                        <select
                            v-model="reminderForm.sales_invoice_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        >
                            <option :value="null">
                                {{ $t("collections.invoice_picker_none") }}
                            </option>
                            <option
                                v-for="invoice in props.outstandingInvoices"
                                :key="invoice.id"
                                :value="invoice.id"
                            >
                                {{ invoice.document_number }} —
                                {{ money(invoice.outstanding, invoice.currency) }}
                            </option>
                        </select>
                        <p v-if="reminderForm.errors.sales_invoice_id" class="text-sm text-red-600">
                            {{ reminderForm.errors.sales_invoice_id }}
                        </p>
                    </div>
                    <div class="col-span-2">
                        <p v-if="reminderForm.errors.channel" class="text-sm text-red-600">
                            {{ reminderForm.errors.channel }}
                        </p>
                        <p v-if="reminderForm.errors.template_key" class="text-sm text-red-600">
                            {{ reminderForm.errors.template_key }}
                        </p>
                        <p v-if="reminderForm.errors.customer_id" class="text-sm text-red-600">
                            {{ reminderForm.errors.customer_id }}
                        </p>
                        <button
                            type="submit"
                            class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white"
                        >
                            {{ $t("collections.new_reminder") }}
                        </button>
                    </div>
                </form>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="text-base font-semibold">{{ $t("collections.reminders") }}</h2>
                <EmptyState
                    v-if="props.reminders.length === 0"
                    :title="$t('collections.no_reminders')"
                />
                <div
                    v-for="reminder in props.reminders"
                    :key="reminder.id"
                    class="mt-2 flex items-center justify-between gap-4 border-t border-slate-100 pt-2 text-sm"
                >
                    <span>
                        {{ $t(`collections.${reminder.channel}`) }} ·
                        {{ $t(`collections.template_${reminder.template_key}`) }} ·
                        {{ $t(`collections.${reminder.status}`) }}
                        <span v-if="reminder.failure_reason" class="text-slate-500">
                            ({{ $t(`collections.${reminder.failure_reason}`) }})
                        </span>
                    </span>
                    <a
                        v-if="reminder.whatsapp_url"
                        :href="reminder.whatsapp_url"
                        target="_blank"
                        rel="noopener"
                        class="rounded-lg bg-green-700 px-3 py-1.5 text-sm font-medium text-white"
                        @click="markClicked(reminder)"
                    >
                        {{ $t("collections.open_whatsapp") }}
                    </a>
                </div>
            </div>
            <ConfirmDialog
                :open="confirmPaymentOpen"
                :title="$t('collections.payment_confirm_title')"
                :message="$t('collections.payment_confirm_message')"
                @confirm="submitPayment"
                @cancel="confirmPaymentOpen = false"
            />
        </div>
    </AppLayout>
</template>
