<script setup lang="ts">
import { useForm, usePage } from "@inertiajs/vue3";
import { computed } from "vue";
import { trans } from "laravel-vue-i18n";
import FieldError from "../../../../Components/FieldError.vue";
import PrintButton from "../../../../Components/PrintButton.vue";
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
const page = usePage<{ permissions?: string[] }>();
const canManage = computed(
    () => page.props.permissions === undefined || page.props.permissions.includes("tax.manage"),
);

function claim(): void {
    if (!confirm(trans("withholding.claim_confirm"))) {
        return;
    }
    claimForm.post(
        `/businesses/${props.business.id}/withholding-deductions/${props.deduction.id}/claim`,
    );
}

function statusBadgeClass(status: string): string {
    if (status === "remitted" || status === "claimed") {
        return "bg-emerald-100 text-emerald-800";
    }
    if (status === "reversed") {
        return "bg-red-100 text-red-800";
    }
    return "bg-amber-100 text-amber-800";
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <h1 class="text-2xl font-bold">{{ $t("withholding.title") }}</h1>
                    <PrintButton />
                </div>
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
                    <span
                        class="mt-1 inline-block rounded-full px-2.5 py-0.5 text-xs font-medium"
                        :class="statusBadgeClass(props.deduction.status)"
                    >
                        {{ $t(`withholding.status_${props.deduction.status}`) }}
                    </span>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <div class="text-sm text-slate-500">{{ $t("withholding.period") }}</div>
                    <div class="font-semibold">{{ props.deduction.period_start }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <div class="text-sm text-slate-500">{{ $t("withholding.payment_type") }}</div>
                    <div class="font-semibold">
                        {{
                            props.deduction.payment_type
                                ? $t(`withholding.payment_type_${props.deduction.payment_type}`)
                                : "—"
                        }}
                    </div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <div class="text-sm text-slate-500">{{ $t("withholding.certificate") }}</div>
                    <div class="font-semibold">
                        {{ props.deduction.certificate_number ?? "—" }}
                        <span v-if="props.deduction.certificate_date" class="text-slate-500">
                            · {{ $date(props.deduction.certificate_date) }}
                        </span>
                    </div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <div class="text-sm text-slate-500">{{ $t("withholding.remitted_at") }}</div>
                    <div class="font-semibold">
                        {{ $datetime(props.deduction.remitted_at ?? "—") }}
                    </div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <div class="text-sm text-slate-500">{{ $t("withholding.claimed_at") }}</div>
                    <div class="font-semibold">
                        {{ $datetime(props.deduction.claimed_at ?? "—") }}
                    </div>
                </div>
            </div>

            <div v-if="canManage" class="rounded-xl border border-slate-200 bg-white px-4 py-4">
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
                        <FieldError :message="certificateForm.errors.certificate_number" />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("withholding.certificate_date") }}
                        <input
                            v-model="certificateForm.certificate_date"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <FieldError :message="certificateForm.errors.certificate_date" />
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
                    canManage &&
                    props.deduction.direction === 'receivable' &&
                    props.deduction.status === 'pending'
                "
                class="rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">{{ $t("withholding.claim") }}</h2>
                <p class="mb-3 text-sm text-slate-500">{{ $t("withholding.claim_hint") }}</p>
                <form @submit.prevent="claim">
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
