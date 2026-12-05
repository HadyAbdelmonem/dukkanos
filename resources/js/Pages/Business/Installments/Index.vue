<script setup lang="ts">
import { Link } from "@inertiajs/vue3";

interface InstallmentPlan {
    id: number;
    customer_name: string;
    document_number: string;
    currency: string;
    total_amount: string;
    down_payment_amount: string;
    installment_count: number;
    status: string;
    created_at: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    plans: InstallmentPlan[];
}>();
</script>

<template>
    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <h1 class="text-2xl font-bold">{{ $t("installments.title") }}</h1>
            <Link
                :href="`/businesses/${props.business.id}/installments/create`"
                class="rounded bg-slate-900 px-3 py-2 text-sm text-white"
            >
                {{ $t("installments.create") }}
            </Link>
        </div>

        <div class="rounded border p-4">
            <p v-if="props.plans.length === 0" class="text-sm text-slate-500">—</p>
            <table v-else class="w-full text-sm">
                <thead>
                    <tr class="text-start text-slate-500">
                        <th class="py-1 text-start">{{ $t("installments.customer") }}</th>
                        <th class="py-1 text-start">{{ $t("installments.invoice") }}</th>
                        <th class="py-1 text-start">{{ $t("installments.total") }}</th>
                        <th class="py-1 text-start">{{ $t("installments.down_payment") }}</th>
                        <th class="py-1 text-start">{{ $t("installments.installment_count") }}</th>
                        <th class="py-1 text-start">{{ $t("installments.status") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="plan in props.plans" :key="plan.id" class="border-t">
                        <td class="py-2">
                            <Link
                                :href="`/businesses/${props.business.id}/installments/${plan.id}`"
                                class="font-semibold text-sky-700"
                            >
                                {{ plan.customer_name }}
                            </Link>
                        </td>
                        <td class="py-2">{{ plan.document_number }}</td>
                        <td class="py-2">{{ plan.total_amount }} {{ plan.currency }}</td>
                        <td class="py-2">{{ plan.down_payment_amount }} {{ plan.currency }}</td>
                        <td class="py-2">{{ plan.installment_count }}</td>
                        <td class="py-2">{{ plan.status }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
