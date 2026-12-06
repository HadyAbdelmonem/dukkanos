<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Stock adjustments (F6.4): the list, with
// an approve button for pending ones.
interface AdjustmentRow {
    id: number;
    product_id: number;
    quantity: string;
    value: string;
    reason: string;
    status: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    adjustments: { data: AdjustmentRow[] };
}>();

function approve(adjustment: AdjustmentRow): void {
    useForm({}).post(
        `/businesses/${props.business.id}/inventory/adjustments/${adjustment.id}/approve`,
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <h1 class="text-2xl font-bold">{{ $t("stock.adjustments") }}</h1>
                <Link
                    :href="`/businesses/${props.business.id}/inventory/adjustments/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("app.create") }}
                </Link>
            </div>

            <ul class="flex flex-col gap-2">
                <li
                    v-for="adjustment in props.adjustments.data"
                    :key="adjustment.id"
                    class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2"
                >
                    <span class="text-sm font-medium">
                        {{ $t(`stock.reasons.${adjustment.reason}`) }} — {{ adjustment.quantity }} —
                        {{ $t(`stock.statuses.${adjustment.status}`) }}
                    </span>
                    <button
                        v-if="adjustment.status === 'pending_approval'"
                        type="button"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="approve(adjustment)"
                    >
                        {{ $t("app.actions.approve") }}
                    </button>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
