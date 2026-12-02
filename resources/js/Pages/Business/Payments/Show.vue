<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import LinkedRecords from "../../../components/LinkedRecords.vue";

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
    business: { id: number; name: string };
    payment: PaymentData;
    canReverse: boolean;
    linkedRecords: LinkedRecordNode | null;
}>();

function reverse(): void {
    useForm({}).post(`/businesses/${props.business.id}/payments/${props.payment.id}/reverse`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div>
                <h1 class="text-2xl font-bold">{{ props.payment.document_number }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t(`payments.${props.payment.payment_type}`) }}
                    ·
                    {{ props.payment.total_amount }} {{ props.payment.currency }}
                    ·
                    {{ $t(`payments.${props.payment.status}`) }}
                </p>
                <p v-if="props.payment.has_duplicate_reference" class="mt-1 text-sm text-amber-600">
                    {{ $t("payments.duplicate_reference_warning") }}
                </p>
            </div>

            <section>
                <h2 class="text-lg font-semibold">{{ $t("payments.splits") }}</h2>
                <ul class="mt-2 flex flex-col gap-2">
                    <li
                        v-for="(split, index) in props.payment.splits"
                        :key="index"
                        class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                    >
                        {{ split.method_name_ar }} — {{ split.account_name_ar }}: {{ split.amount }}
                        {{ props.payment.currency }}
                        <span v-if="split.external_reference">
                            ({{ split.external_reference }})</span
                        >
                    </li>
                </ul>
            </section>

            <section>
                <h2 class="text-lg font-semibold">{{ $t("payments.allocations") }}</h2>
                <ul class="mt-2 flex flex-col gap-2">
                    <li
                        v-for="(allocation, index) in props.payment.allocations"
                        :key="index"
                        class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                    >
                        {{ allocation.allocatable_type }} #{{ allocation.allocatable_id }}:
                        {{ allocation.allocated_amount }} {{ props.payment.currency }} ({{
                            $t(`payments.${allocation.status}`)
                        }})
                    </li>
                </ul>
                <p class="mt-2 text-sm text-slate-500">
                    {{ $t("payments.unapplied_amount") }}: {{ props.payment.unapplied_amount }}
                    {{ props.payment.currency }}
                </p>
            </section>

            <button
                v-if="props.canReverse && props.payment.status === 'posted'"
                type="button"
                class="w-fit rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold"
                @click="reverse"
            >
                {{ $t("payments.reverse_payment") }}
            </button>
            <LinkedRecords v-if="props.linkedRecords" :records="props.linkedRecords" />
        </div>
    </AppLayout>
</template>
