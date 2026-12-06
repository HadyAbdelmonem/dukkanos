<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../../Layouts/AppLayout.vue";

interface Deduction {
    id: number;
    direction: string;
    party_type: string;
    party_name: string | null;
    payment_document_number: string | null;
    payment_type: string | null;
    category: string;
    rate: string;
    base_amount: string;
    withheld_amount: string;
    certificate_number: string | null;
    certificate_date: string | null;
    status: string;
    period_start: string;
    remitted_at: string | null;
    claimed_at: string | null;
    created_at: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    deduction: Deduction;
}>();

const certificateForm = useForm({
    certificate_number: props.deduction.certificate_number ?? "",
    certificate_date: props.deduction.certificate_date ?? "",
});

const claimForm = useForm({});
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("withholding.title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ props.deduction.payment_document_number ?? props.deduction.id }}
                </p>
            </div>

            <div class="grid grid-cols-2 gap-4 md:grid-cols-3">
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <div class="text-sm text-slate-500">{{ $t("withholding.direction") }}</div>
                    <div class="font-semibold">
                        {{ $t(`withholding.direction_${props.deduction.direction}`) }}
                    </div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <div class="text-sm text-slate-500">{{ $t("withholding.party") }}</div>
                    <div class="font-semibold">{{ props.deduction.party_name ?? "—" }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <div class="text-sm text-slate-500">{{ $t("withholding.category") }}</div>
                    <div class="font-semibold">
                        {{ $t(`withholding.category_${props.deduction.category}`) }} —
                        {{ props.deduction.rate }}%
                    </div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <div class="text-sm text-slate-500">{{ $t("withholding.base_amount") }}</div>
                    <div class="font-semibold">{{ props.deduction.base_amount }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <div class="text-sm text-slate-500">
                        {{ $t("withholding.withheld_amount") }}
                    </div>
                    <div class="font-semibold">{{ props.deduction.withheld_amount }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <div class="text-sm text-slate-500">{{ $t("withholding.status") }}</div>
                    <div class="font-semibold">
                        {{ $t(`withholding.status_${props.deduction.status}`) }}
                    </div>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("withholding.record_certificate") }}</h2>
                <form
                    class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2"
                    @submit.prevent="
                        certificateForm.patch(
                            `/businesses/${props.business.id}/withholding-deductions/${props.deduction.id}/certificate`,
                        )
                    "
                >
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("withholding.certificate_number") }}
                        <input
                            v-model="certificateForm.certificate_number"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("withholding.certificate_date") }}
                        <input
                            v-model="certificateForm.certificate_date"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <button
                        type="submit"
                        :disabled="certificateForm.processing"
                        class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("withholding.record_certificate") }}
                    </button>
                </form>
            </div>

            <div
                v-if="
                    props.deduction.direction === 'receivable' &&
                    props.deduction.status === 'pending'
                "
                class="rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">{{ $t("withholding.claim") }}</h2>
                <p class="mb-3 text-sm text-slate-500">{{ $t("withholding.claim_hint") }}</p>
                <form
                    @submit.prevent="
                        claimForm.post(
                            `/businesses/${props.business.id}/withholding-deductions/${props.deduction.id}/claim`,
                        )
                    "
                >
                    <button
                        type="submit"
                        :disabled="claimForm.processing"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("withholding.claim") }}
                    </button>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
