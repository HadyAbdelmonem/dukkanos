<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import AttributionBlock, { type AttributionEntry } from "../../../Components/AttributionBlock.vue";
import LinkedRecords from "../../../components/LinkedRecords.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import { money } from "../../../utils/format";

// One internal transfer (F5.8) with its
// workflow buttons: approve, dispatch,
// confirm receipt, reverse.
interface Transfer {
    id: number;
    transfer_number: string;
    from_account: string;
    to_account: string;
    amount: string;
    fee_amount: string;
    currency: string;
    in_transit: boolean;
    status: string;
    dispatched_at: string | null;
    received_at: string | null;
    notes: string | null;
    transfer_date: string | null;
    reversal_reason: string | null;
}

interface LinkedRecordLink {
    type: string;
    id: number | string;
    label: string;
    number: string | null;
    status: string;
    url: string | null;
    amount: string | null;
}

interface LinkedRecordNode extends LinkedRecordLink {
    links: LinkedRecordLink[];
}

const props = defineProps<{
    attribution?: AttributionEntry[];
    business: { id: number; name: string };
    transfer: Transfer;
    linkedRecords: LinkedRecordNode | null;
    canApprove: boolean;
    canDispatch: boolean;
    canConfirmReceipt: boolean;
    canReverse: boolean;
    attachments: { id: number; original_name: string; size: number; created_at: string }[];
    canUpload: boolean;
    canDelete: boolean;
}>();

const approveForm = useForm({});
const dispatchForm = useForm({});
const receiptForm = useForm({});
const reverseForm = useForm({ reversal_reason: "" });

function approve(): void {
    approveForm.post(
        `/businesses/${props.business.id}/internal-transfers/${props.transfer.id}/approve`,
    );
}

function dispatch(): void {
    dispatchForm.post(
        `/businesses/${props.business.id}/internal-transfers/${props.transfer.id}/dispatch`,
    );
}

function confirmReceipt(): void {
    receiptForm.post(
        `/businesses/${props.business.id}/internal-transfers/${props.transfer.id}/confirm-receipt`,
    );
}

function reverse(): void {
    reverseForm.post(
        `/businesses/${props.business.id}/internal-transfers/${props.transfer.id}/reverse`,
    );
}

const uploadForm = useForm({
    file: null as File | null,
});

function upload(): void {
    uploadForm.post(
        `/businesses/${props.business.id}/internal-transfers/${props.transfer.id}/attachments`,
        { forceFormData: true },
    );
}

function deleteAttachment(attachmentId: number): void {
    useForm({}).delete(
        `/businesses/${props.business.id}/internal-transfers/${props.transfer.id}/attachments/${attachmentId}`,
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <AttributionBlock :entries="props.attribution ?? []" />
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ props.transfer.transfer_number }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ props.transfer.from_account }} ← {{ props.transfer.to_account }}
                </p>
                <p class="mt-1 text-sm text-slate-500">
                    {{ money(props.transfer.amount, props.transfer.currency) }}
                    ·
                    {{ $t(`internal_transfers.statuses.${props.transfer.status}`) }}
                </p>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t("internal_transfers.fee") }}: {{ money(props.transfer.fee_amount, props.transfer.currency) }}
                    <span v-if="props.transfer.transfer_date">
                        · {{ $t("internal_transfers.transfer_date") }}:
                        {{ $date(props.transfer.transfer_date) }}
                    </span>
                </p>
                <p v-if="props.transfer.notes" class="mt-1 text-sm text-slate-500">
                    {{ $t("internal_transfers.notes") }}: {{ props.transfer.notes }}
                </p>
                <p v-if="props.transfer.reversal_reason" class="mt-1 text-sm text-slate-500">
                    {{ $t("internal_transfers.reversal_reason") }}:
                    {{ props.transfer.reversal_reason }}
                </p>
            </div>

            <div class="flex flex-wrap gap-3">
                <button
                    v-if="props.transfer.status === 'pending_approval' && props.canApprove"
                    type="button"
                    :disabled="approveForm.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    @click="approve"
                >
                    {{ $t("internal_transfers.approve") }}
                </button>
                <button
                    v-if="props.transfer.status === 'approved' && props.canDispatch"
                    type="button"
                    :disabled="dispatchForm.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    @click="dispatch"
                >
                    {{ $t("internal_transfers.dispatch") }}
                </button>
                <button
                    v-if="props.transfer.status === 'in_transit' && props.canConfirmReceipt"
                    type="button"
                    :disabled="receiptForm.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    @click="confirmReceipt"
                >
                    {{ $t("internal_transfers.confirm_receipt") }}
                </button>
            </div>

            <form
                v-if="props.transfer.status === 'completed' && props.canReverse"
                class="flex flex-wrap items-end gap-2 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="reverse"
            >
                <label class="block min-w-44 flex-1 text-sm font-medium text-slate-700">
                    {{ $t("internal_transfers.reversal_reason") }}
                    <input
                        v-model="reverseForm.reversal_reason"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span
                        v-if="reverseForm.errors.reversal_reason"
                        class="mt-1 block text-sm text-red-600"
                    >
                        {{ reverseForm.errors.reversal_reason }}
                    </span>
                </label>
                <button
                    type="submit"
                    :disabled="reverseForm.processing"
                    class="rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50 disabled:opacity-50"
                >
                    {{ $t("internal_transfers.reverse") }}
                </button>
            </form>

            <p
                v-for="(error, key) in approveForm.errors"
                :key="`approve-${key}`"
                class="text-sm text-red-600"
            >
                {{ error }}
            </p>
            <p
                v-for="(error, key) in dispatchForm.errors"
                :key="`dispatch-${key}`"
                class="text-sm text-red-600"
            >
                {{ error }}
            </p>
            <p
                v-for="(error, key) in receiptForm.errors"
                :key="`receipt-${key}`"
                class="text-sm text-red-600"
            >
                {{ error }}
            </p>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("internal_transfers.attachments") }}</h2>
                <EmptyState
                    v-if="props.attachments.length === 0"
                    :title="$t('internal_transfers.no_attachments')"
                    message=""
                />
                <ul v-else class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="attachment in props.attachments"
                        :key="attachment.id"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2"
                    >
                        <span class="font-medium">{{ attachment.original_name }}</span>
                        <button
                            v-if="props.canDelete"
                            type="button"
                            class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                            @click="deleteAttachment(attachment.id)"
                        >
                            {{ $t("app.delete") }}
                        </button>
                    </li>
                </ul>
                <span v-if="uploadForm.errors.file" class="mt-2 block text-sm text-red-600">
                    {{ uploadForm.errors.file }}
                </span>
                <form
                    v-if="props.canUpload"
                    class="mt-4 flex flex-wrap items-center gap-2 border-t border-slate-200 pt-4"
                    @submit.prevent="upload"
                >
                    <input
                        type="file"
                        class="min-w-0 flex-1 text-sm"
                        @change="
                            (event) => {
                                const target = event.target as HTMLInputElement;
                                uploadForm.file = target.files?.[0] ?? null;
                            }
                        "
                    />
                    <button
                        type="submit"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("internal_transfers.upload_attachment") }}
                    </button>
                </form>
            </section>
            <LinkedRecords v-if="props.linkedRecords" :records="props.linkedRecords" />
        </div>
    </AppLayout>
</template>
