<script setup lang="ts">
// Collections (F9.6): one customer's detail — their overdue
// invoices, promises to pay, call log and reminder history.
// A WhatsApp reminder is opened from its wa.me link; the click
// is recorded when the link opens, and "clicked" is the
// strongest claim v1 makes — delivery is never claimed.
import { computed } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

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

const props = defineProps<{
    business: { id: number; name: string };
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
    sales_invoice_id: "",
    amount: "",
    promised_date: "",
    note: "",
});

const noteForm = useForm({
    customer_id: props.customer.id,
    sales_invoice_id: "",
    type: "call",
    note: "",
    outcome: "no_answer",
});

const reminderForm = useForm({
    customer_id: props.customer.id,
    sales_invoice_id: "",
    channel: "whatsapp",
    template_key: "overdue",
});

const cancelForm = useForm({ reason: "" });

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
                            {{ props.outstanding }}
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
                            {{ $t("collections.due_date") }}: {{ invoice.due_date }}
                        </span>
                        <span
                            class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-bold text-red-700"
                        >
                            {{ invoice.age_days }} {{ $t("collections.days") }}
                        </span>
                    </span>
                    <span class="font-bold">{{ invoice.outstanding }}</span>
                </div>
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
                            {{ promiseForm.errors.promised_date }}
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
                <div
                    v-for="promise in props.promises"
                    :key="promise.id"
                    class="mt-2 flex items-center justify-between gap-4 border-t border-slate-100 pt-2 text-sm"
                >
                    <span>
                        {{ promise.amount }} · {{ promise.promised_date }}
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
        </div>
    </AppLayout>
</template>
