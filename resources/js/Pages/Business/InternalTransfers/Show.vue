<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import LinkedRecords from "../../../components/LinkedRecords.vue";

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
    business: { id: number; name: string };
    transfer: Transfer;
    linkedRecords: LinkedRecordNode | null;
    attachments: { id: number; original_name: string; size: number; created_at: string }[];
    canUpload: boolean;
    canDelete: boolean;
}>();

const approveForm = useForm({});
const dispatchForm = useForm({});
const receiptForm = useForm({});
const reverseForm = useForm({});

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
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div>
                <h1 class="text-2xl font-bold">{{ props.transfer.transfer_number }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ props.transfer.from_account }} ← {{ props.transfer.to_account }}
                </p>
                <p class="mt-1 text-sm text-slate-500">
                    {{ props.transfer.amount }} {{ props.transfer.currency }}
                    ·
                    {{ $t(`internal_transfers.statuses.${props.transfer.status}`) }}
                </p>
            </div>

            <div class="flex flex-wrap gap-3">
                <button
                    v-if="props.transfer.status === 'pending_approval'"
                    type="button"
                    :disabled="approveForm.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
                    @click="approve"
                >
                    {{ $t("internal_transfers.approve") }}
                </button>
                <button
                    v-if="props.transfer.status === 'approved'"
                    type="button"
                    :disabled="dispatchForm.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
                    @click="dispatch"
                >
                    {{ $t("internal_transfers.dispatch") }}
                </button>
                <button
                    v-if="props.transfer.status === 'in_transit'"
                    type="button"
                    :disabled="receiptForm.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
                    @click="confirmReceipt"
                >
                    {{ $t("internal_transfers.confirm_receipt") }}
                </button>
                <button
                    v-if="props.transfer.status === 'completed'"
                    type="button"
                    :disabled="reverseForm.processing"
                    class="rounded-lg border border-red-300 px-4 py-2 text-sm font-semibold text-red-700 disabled:opacity-50"
                    @click="reverse"
                >
                    {{ $t("internal_transfers.reverse") }}
                </button>
            </div>

            <section>
                <h2 class="text-lg font-semibold">{{ $t("internal_transfers.attachments") }}</h2>
                <ul class="mt-2 flex flex-col gap-1">
                    <li
                        v-for="attachment in props.attachments"
                        :key="attachment.id"
                        class="flex items-center gap-2 text-sm"
                    >
                        <span>{{ attachment.original_name }}</span>
                        <button
                            v-if="props.canDelete"
                            type="button"
                            class="text-red-700 underline"
                            @click="deleteAttachment(attachment.id)"
                        >
                            ✕
                        </button>
                    </li>
                </ul>
                <form v-if="props.canUpload" class="mt-2 flex gap-2" @submit.prevent="upload">
                    <input
                        type="file"
                        @change="
                            (event) => {
                                const target = event.target as HTMLInputElement;
                                uploadForm.file = target.files?.[0] ?? null;
                            }
                        "
                    />
                    <button type="submit" class="rounded border px-3 py-1 text-sm">
                        {{ $t("internal_transfers.upload_attachment") }}
                    </button>
                </form>
            </section>
            <LinkedRecords v-if="props.linkedRecords" :records="props.linkedRecords" />
        </div>
    </AppLayout>
</template>
