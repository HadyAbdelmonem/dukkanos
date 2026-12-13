<script setup lang="ts">
import PrintButton from "../../../../Components/PrintButton.vue";
import AppLayout from "../../../../Layouts/AppLayout.vue";

interface Assessment {
    id: number;
    document_type: string;
    document_id: number | null;
    document_url: string | null;
    rule: {
        id: number;
        document_type: string;
        calculation: string;
        amount: string | null;
        rate: string | null;
        effective_from: string;
        effective_to: string | null;
        is_active: boolean;
    } | null;
    reference: string | null;
    rule_id: number | null;
    base_amount: string;
    duty_amount: string;
    status: string;
    period_start: string;
    remitted_at: string | null;
    created_at: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    assessment: Assessment;
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <h1 class="text-2xl font-bold">{{ $t("stamp_duty.title") }}</h1>
                    <PrintButton />
                </div>
                <p class="mt-1 text-sm text-slate-500">{{ $t("stamp_duty.subtitle") }}</p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <dl class="grid grid-cols-2 gap-4 text-sm">
                    <div>
                        <dt class="text-slate-500">{{ $t("stamp_duty.document_type") }}</dt>
                        <dd class="font-medium">
                            {{ $t(`stamp_duty.document_${props.assessment.document_type}`) }}
                        </dd>
                    </div>
                    <div v-if="props.assessment.reference">
                        <dt class="text-slate-500">{{ $t("stamp_duty.reference") }}</dt>
                        <dd class="font-medium">{{ props.assessment.reference }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">{{ $t("stamp_duty.base_amount") }}</dt>
                        <dd class="font-medium">{{ props.assessment.base_amount }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">{{ $t("stamp_duty.duty_amount") }}</dt>
                        <dd class="font-medium">{{ props.assessment.duty_amount }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">{{ $t("stamp_duty.status") }}</dt>
                        <dd>
                            <span
                                class="mt-1 inline-block rounded-full px-2.5 py-0.5 text-xs font-medium"
                                :class="
                                    props.assessment.status === 'remitted'
                                        ? 'bg-emerald-100 text-emerald-800'
                                        : props.assessment.status === 'reversed'
                                          ? 'bg-red-100 text-red-800'
                                          : 'bg-amber-100 text-amber-800'
                                "
                            >
                                {{ $t(`stamp_duty.status_${props.assessment.status}`) }}
                            </span>
                        </dd>
                    </div>
                    <div v-if="props.assessment.document_url">
                        <dt class="text-slate-500">{{ $t("stamp_duty.source_document") }}</dt>
                        <dd>
                            <a
                                :href="props.assessment.document_url"
                                class="font-medium text-cyan-700 hover:underline"
                            >
                                {{ $t(`stamp_duty.document_${props.assessment.document_type}`) }}
                                #{{ props.assessment.document_id }}
                            </a>
                        </dd>
                    </div>
                    <div v-if="props.assessment.rule">
                        <dt class="text-slate-500">{{ $t("stamp_duty.rule_used") }}</dt>
                        <dd class="font-medium">
                            <a
                                :href="`/businesses/${props.business.id}/stamp-duty-rules`"
                                class="text-cyan-700 hover:underline"
                            >
                                {{
                                    $t(`stamp_duty.document_${props.assessment.rule.document_type}`)
                                }}
                                —
                                {{
                                    props.assessment.rule.calculation === "fixed"
                                        ? props.assessment.rule.amount
                                        : `${props.assessment.rule.rate}%`
                                }}
                            </a>
                            <span class="text-slate-500">
                                ({{ props.assessment.rule.effective_from }} —
                                {{ props.assessment.rule.effective_to ?? "…" }})
                            </span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">{{ $t("stamp_duty.created_at") }}</dt>
                        <dd class="font-medium">{{ $datetime(props.assessment.created_at) }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">{{ $t("stamp_duty.period_start") }}</dt>
                        <dd class="font-medium">{{ $date(props.assessment.period_start) }}</dd>
                    </div>
                    <div v-if="props.assessment.remitted_at">
                        <dt class="text-slate-500">{{ $t("stamp_duty.remitted_at") }}</dt>
                        <dd class="font-medium">{{ $datetime(props.assessment.remitted_at) }}</dd>
                    </div>
                </dl>
            </div>
        </div>
    </AppLayout>
</template>
