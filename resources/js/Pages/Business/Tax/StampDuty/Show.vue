<script setup lang="ts">
interface Assessment {
    id: number;
    document_type: string;
    document_id: number | null;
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
    <div class="space-y-6 p-6">
        <div>
            <h1 class="text-2xl font-bold">{{ $t("stamp_duty.title") }}</h1>
            <p class="text-sm text-slate-500">{{ $t("stamp_duty.subtitle") }}</p>
        </div>

        <div class="rounded border p-4">
            <dl class="grid grid-cols-2 gap-4 text-sm">
                <div>
                    <dt class="text-slate-500">{{ $t("stamp_duty.document_type") }}</dt>
                    <dd>{{ $t(`stamp_duty.document_${props.assessment.document_type}`) }}</dd>
                </div>
                <div v-if="props.assessment.reference">
                    <dt class="text-slate-500">{{ $t("stamp_duty.reference") }}</dt>
                    <dd>{{ props.assessment.reference }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">{{ $t("stamp_duty.base_amount") }}</dt>
                    <dd>{{ props.assessment.base_amount }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">{{ $t("stamp_duty.duty_amount") }}</dt>
                    <dd>{{ props.assessment.duty_amount }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">{{ $t("stamp_duty.status") }}</dt>
                    <dd>{{ $t(`stamp_duty.status_${props.assessment.status}`) }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">{{ $t("stamp_duty.period_start") }}</dt>
                    <dd>{{ props.assessment.period_start }}</dd>
                </div>
                <div v-if="props.assessment.remitted_at">
                    <dt class="text-slate-500">{{ $t("stamp_duty.remitted_at") }}</dt>
                    <dd>{{ props.assessment.remitted_at }}</dd>
                </div>
            </dl>
        </div>
    </div>
</template>
