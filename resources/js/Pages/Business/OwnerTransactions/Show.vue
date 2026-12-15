<script setup lang="ts">
import { computed } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import AttributionBlock, { type AttributionEntry } from "../../../Components/AttributionBlock.vue";
import PrintButton from "../../../Components/PrintButton.vue";

// Owner transaction show (F9.4): the record, its cash movements,
// the journal + the reversal journal, evidence attachments, and
// reverse (reason required — a posted record cannot be edited).
interface RecordRow {
    id: number;
    kind: string;
    document_number: string;
    occurred_at: string;
    amount: string;
    currency: string;
    status: string;
    notes: string | null;
    reversal_reason: string | null;
    cash_account: { id: number; name_ar: string; name_en: string } | null;
    counter_account: {
        id: number;
        code: string;
        name_ar: string;
        name_en: string;
    } | null;
    branch: { id: number; name_ar: string } | null;
}

interface MovementRow {
    id: number;
    movement_number: string;
    movement_type: string;
    direction: string;
    signed_amount: string;
    currency: string;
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
    record: RecordRow;
    movements: MovementRow[];
    attachments: AttachmentRow[];
    journal: { id: number; document_number: string } | null;
    reversalJournal: { id: number; document_number: string } | null;
    canManage: boolean;
}>();

const canReverse = computed(() => props.canManage && props.record.status !== "reversed");

const reverseForm = useForm({
    reason: "",
});

function submitReverse() {
    reverseForm.post(
        `/businesses/${props.business.id}/owner-transactions/${props.record.id}/reverse`,
    );
}

const attachForm = useForm({
    file: null as File | null,
});

function submitAttach() {
    attachForm.post(
        `/businesses/${props.business.id}/owner-transactions/${props.record.id}/attachments`,
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <AttributionBlock :entries="props.attribution ?? []" />
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex items-center justify-between gap-4">
                    <h1 class="text-2xl font-bold">{{ props.record.document_number }}</h1>
                    <div class="flex items-center gap-2">
                        <span
                            class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                        >
                            {{ $t(`owner_transactions.${props.record.status}`) }}
                        </span>
                        <PrintButton label-key="owner_transactions.print_voucher" />
                    </div>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <dl class="grid grid-cols-2 gap-3 text-sm md:grid-cols-3">
                    <div>
                        <dt class="text-xs text-slate-500">
                            {{ $t("owner_transactions.kind") }}
                        </dt>
                        <dd class="font-medium">
                            {{ $t(`owner_transactions.${props.record.kind}`) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">
                            {{ $t("owner_transactions.amount") }}
                        </dt>
                        <dd class="font-medium">
                            {{ props.record.amount }} {{ props.record.currency }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">
                            {{ $t("owner_transactions.occurred_at") }}
                        </dt>
                        <dd class="font-medium">{{ $datetime(props.record.occurred_at) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">
                            {{ $t("owner_transactions.cash_account") }}
                        </dt>
                        <dd class="font-medium">
                            {{ props.record.cash_account?.name_ar ?? "—" }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">
                            {{ $t("owner_transactions.counter_account") }}
                        </dt>
                        <dd class="font-medium">
                            {{ props.record.counter_account?.name_ar ?? "—" }}
                            <span class="text-xs text-slate-500">
                                ({{ props.record.counter_account?.code ?? "—" }})
                            </span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">
                            {{ $t("owner_transactions.branch") }}
                        </dt>
                        <dd class="font-medium">
                            {{ props.record.branch?.name_ar ?? "—" }}
                        </dd>
                    </div>
                </dl>
                <p v-if="props.record.notes" class="mt-3 text-sm text-slate-600">
                    {{ props.record.notes }}
                </p>
                <p v-if="props.record.reversal_reason" class="mt-3 text-sm text-red-600">
                    {{ $t("owner_transactions.reverse_reason") }}:
                    {{ props.record.reversal_reason }}
                </p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="text-base font-semibold">{{ $t("owner_transactions.movements") }}</h2>
                <ul class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="movement in props.movements"
                        :key="movement.id"
                        class="flex items-center justify-between gap-3 border-b border-slate-100 pb-2 last:border-0 last:pb-0"
                    >
                        <div>
                            <div class="font-medium">{{ movement.movement_number }}</div>
                            <div class="text-xs text-slate-500">
                                {{ $t(`owner_transactions.${movement.direction}`) }} ·
                                {{ $datetime(movement.transaction_at) }} ·
                                {{ $t(`owner_transactions.${movement.status}`) }}
                            </div>
                        </div>
                        <div class="font-medium">
                            {{ movement.signed_amount }} {{ movement.currency }}
                        </div>
                    </li>
                </ul>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="text-base font-semibold">{{ $t("owner_transactions.journal") }}</h2>
                <div class="mt-2 flex flex-col gap-1 text-sm">
                    <a
                        v-if="props.journal"
                        :href="`/businesses/${props.business.id}/accounting/journals/${props.journal.id}`"
                        class="font-medium text-slate-900 underline"
                    >
                        {{ props.journal.document_number }}
                    </a>
                    <span v-else class="text-slate-500">—</span>
                    <a
                        v-if="props.reversalJournal"
                        :href="`/businesses/${props.business.id}/accounting/journals/${props.reversalJournal.id}`"
                        class="font-medium text-red-700 underline"
                    >
                        {{ $t("owner_transactions.reversal_journal") }}:
                        {{ props.reversalJournal.document_number }}
                    </a>
                </div>
            </div>

            <form
                v-if="props.canManage"
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                @submit.prevent="submitAttach"
            >
                <h2 class="text-base font-semibold">{{ $t("owner_transactions.attachments") }}</h2>
                <ul v-if="props.attachments.length > 0" class="flex flex-col gap-2 text-sm">
                    <li v-for="attachment in props.attachments" :key="attachment.id">
                        <a :href="attachment.download_url" class="text-cyan-700 underline">
                            {{ attachment.original_name }}
                        </a>
                        <span class="text-xs text-slate-500">
                            · {{ attachment.uploaded_by ?? "—" }} ·
                            {{ $datetime(attachment.created_at) }}
                        </span>
                    </li>
                </ul>
                <div>
                    <input
                        type="file"
                        class="w-full text-sm"
                        @change="
                            (event) => {
                                const target = event.target as HTMLInputElement;
                                attachForm.file = target.files?.[0] ?? null;
                            }
                        "
                    />
                    <p v-if="attachForm.errors.file" class="mt-1 text-xs text-red-600">
                        {{ attachForm.errors.file }}
                    </p>
                </div>
                <button
                    type="submit"
                    :disabled="attachForm.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                >
                    {{ $t("owner_transactions.upload_attachment") }}
                </button>
            </form>

            <form
                v-if="canReverse"
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                novalidate
                @submit.prevent="submitReverse"
            >
                <h2 class="text-base font-semibold">{{ $t("owner_transactions.reverse") }}</h2>
                <div>
                    <label for="reason" class="block text-sm font-medium text-slate-700">
                        {{ $t("owner_transactions.reverse_reason") }}
                    </label>
                    <input
                        id="reason"
                        v-model="reverseForm.reason"
                        type="text"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="reverseForm.errors.reason" class="mt-1 text-xs text-red-600">
                        {{ reverseForm.errors.reason }}
                    </p>
                </div>
                <button
                    type="submit"
                    :disabled="reverseForm.processing"
                    class="self-start rounded-lg bg-red-700 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                >
                    {{ $t("owner_transactions.reverse") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
