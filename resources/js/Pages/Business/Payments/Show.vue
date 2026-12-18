<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import AttributionBlock, { type AttributionEntry } from "../../../Components/AttributionBlock.vue";
import LinkedRecords from "../../../components/LinkedRecords.vue";
import PrintButton from "../../../Components/PrintButton.vue";
import WhatsAppButton from "../../../Components/WhatsAppButton.vue";

// Payment detail (F5.6): splits, allocations,
// unapplied credit, reversal. A split's
// verification status is staff-recorded —
// never a provider-verified claim (E5.2).
interface PaymentData {
    id: number;
    document_number: string;
    payment_type: string;
    party_type: string | null;
    party_id: number | null;
    total_amount: string;
    currency: string;
    status: string;
    has_duplicate_reference: boolean;
    unapplied_amount: string;
    payment_date: string | null;
    reverses_payment_id: number | null;
    reversed_by_id: number | null;
    splits: {
        method_code: string;
        method_name_ar: string;
        account_name_ar: string;
        amount: string;
        external_reference: string | null;
        verification_status: string;
    }[];
    allocations: {
        allocatable_type: string;
        allocatable_id: string;
        allocated_amount: string;
        status: string;
    }[];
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
    payment: PaymentData;
    canReverse: boolean;
    linkedRecords: LinkedRecordNode | null;
    attachments: { id: number; original_name: string; size: number; created_at: string }[];
    canUpload: boolean;
    canDelete: boolean;
    realizedFxJournal: {
        id: number;
        document_number: string;
        amount: string;
        baseCurrency: string;
    } | null;
}>();

function reverse(): void {
    useForm({}).post(`/businesses/${props.business.id}/payments/${props.payment.id}/reverse`);
}

const uploadForm = useForm({
    file: null as File | null,
});

function upload(): void {
    uploadForm.post(`/businesses/${props.business.id}/payments/${props.payment.id}/attachments`, {
        forceFormData: true,
    });
}

function deleteAttachment(attachmentId: number): void {
    useForm({}).delete(
        `/businesses/${props.business.id}/payments/${props.payment.id}/attachments/${attachmentId}`,
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <AttributionBlock :entries="props.attribution ?? []" />
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 class="text-2xl font-bold">{{ props.payment.document_number }}</h1>
                        <p class="mt-1 text-sm text-slate-500">
                            {{ $t(`payments.${props.payment.payment_type}`) }}
                            ·
                            {{ props.payment.total_amount }} {{ props.payment.currency }}
                            <template v-if="props.payment.payment_date">
                                · {{ $t("payments.payment_date") }}:
                                {{ $date(props.payment.payment_date) }}
                            </template>
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <span
                            class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                        >
                            {{ $t(`payments.${props.payment.status}`) }}
                        </span>
                        <PrintButton label-key="payments.print_voucher" />
                        <WhatsAppButton
                            :business-id="props.business.id"
                            type="payment"
                            :id="props.payment.id"
                        />
                        <a
                            :href="`/businesses/${props.business.id}/payments/${props.payment.id}/receipt`"
                            class="w-fit rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 print:hidden"
                        >
                            {{ $t("payments.receipt_pdf") }}
                        </a>
                    </div>
                </div>
                <p v-if="props.payment.has_duplicate_reference" class="mt-3 text-sm text-amber-600">
                    {{ $t("payments.duplicate_reference_warning") }}
                </p>
            </div>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("payments.splits") }}</h2>
                <ul class="mt-3 flex flex-col gap-2">
                    <li
                        v-for="(split, index) in props.payment.splits"
                        :key="index"
                        class="rounded-lg bg-slate-50 px-3 py-2 text-sm font-medium"
                    >
                        {{ split.method_name_ar }} — {{ split.account_name_ar }}: {{ split.amount }}
                        {{ props.payment.currency }}
                        <span v-if="split.external_reference">
                            ({{ split.external_reference }})</span
                        >
                    </li>
                </ul>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("payments.allocations") }}</h2>
                <p
                    v-if="props.payment.allocations.length === 0"
                    class="mt-3 text-sm text-slate-500"
                >
                    {{ $t("payments.no_allocations") }}
                </p>
                <ul v-else class="mt-3 flex flex-col gap-2">
                    <li
                        v-for="(allocation, index) in props.payment.allocations"
                        :key="index"
                        class="rounded-lg bg-slate-50 px-3 py-2 text-sm font-medium"
                    >
                        {{ allocation.allocatable_type }} #{{ allocation.allocatable_id }}:
                        {{ allocation.allocated_amount }} {{ props.payment.currency }} ({{
                            $t(`payments.${allocation.status}`)
                        }})
                    </li>
                </ul>
                <p class="mt-3 text-sm text-slate-500">
                    {{ $t("payments.unapplied_amount") }}: {{ props.payment.unapplied_amount }}
                    {{ props.payment.currency }}
                </p>
            </section>

            <section
                v-if="props.realizedFxJournal"
                class="rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">{{ $t("fx.realized_fx") }}</h2>
                <p class="mt-3 rounded-lg bg-slate-50 px-3 py-2 text-sm">
                    <a
                        :href="`/businesses/${props.business.id}/accounting/journals/${props.realizedFxJournal.id}`"
                        class="font-semibold text-cyan-700 underline"
                    >
                        {{ props.realizedFxJournal.document_number }}
                    </a>
                    — {{ props.realizedFxJournal.amount }}
                    {{ props.realizedFxJournal.baseCurrency }}
                </p>
                <p class="mt-2 text-sm text-slate-500">{{ $t("fx.realized_fx_hint") }}</p>
            </section>

            <button
                v-if="props.canReverse && props.payment.status === 'posted'"
                type="button"
                class="w-fit rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                @click="reverse"
            >
                {{ $t("payments.reverse_payment") }}
            </button>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("payments.attachments") }}</h2>
                <p v-if="props.attachments.length === 0" class="mt-3 text-sm text-slate-500">
                    {{ $t("payments.no_attachments") }}
                </p>
                <ul v-if="props.attachments.length > 0" class="mt-3 flex flex-col gap-2 text-sm">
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
                <form
                    v-if="props.canUpload"
                    class="mt-4 flex flex-wrap items-center gap-2"
                    @submit.prevent="upload"
                >
                    <input
                        type="file"
                        class="text-sm"
                        @change="
                            (event) => {
                                const target = event.target as HTMLInputElement;
                                uploadForm.file = target.files?.[0] ?? null;
                            }
                        "
                    />
                    <button
                        type="submit"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("payments.upload_attachment") }}
                    </button>
                    <p v-if="uploadForm.errors.file" class="w-full text-sm text-red-600">
                        {{ uploadForm.errors.file }}
                    </p>
                </form>
            </section>
            <LinkedRecords v-if="props.linkedRecords" :records="props.linkedRecords" />
        </div>
    </AppLayout>
</template>
