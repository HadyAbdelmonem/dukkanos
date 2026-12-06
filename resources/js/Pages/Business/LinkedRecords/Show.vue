<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";
import LinkedRecords from "../../../components/LinkedRecords.vue";

// The standalone drill-down page (F5.10):
// the linked-records graph for any record.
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
    type: string;
    records: LinkedRecordNode;
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("linked_records.title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ props.records.label }}
                    <span v-if="props.records.number">({{ props.records.number }})</span>
                </p>
            </div>

            <LinkedRecords :records="props.records" />
        </div>
    </AppLayout>
</template>
