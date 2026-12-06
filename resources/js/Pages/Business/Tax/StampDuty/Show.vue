<script setup lang="ts">
import AppLayout from "../../../../Layouts/AppLayout.vue";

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
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("stamp_duty.title") }}</h1>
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
                        <dd class="font-medium">
                            {{ $t(`stamp_duty.status_${props.assessment.status}`) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">{{ $t("stamp_duty.period_start") }}</dt>
                        <dd class="font-medium">{{ props.assessment.period_start }}</dd>
                    </div>
                    <div v-if="props.assessment.remitted_at">
                        <dt class="text-slate-500">{{ $t("stamp_duty.remitted_at") }}</dt>
                        <dd class="font-medium">{{ props.assessment.remitted_at }}</dd>
                    </div>
                </dl>
            </div>
        </div>
    </AppLayout>
</template>
