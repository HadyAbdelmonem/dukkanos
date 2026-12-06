<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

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
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("installments.title") }}</h1>
                <Link
                    :href="`/businesses/${props.business.id}/installments/create`"
                    class="rounded bg-slate-900 px-3 py-2 text-sm text-white"
                >
                    {{ $t("installments.create") }}
                </Link>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <p v-if="props.plans.length === 0" class="text-sm text-slate-500">—</p>
                <table v-else class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("installments.customer") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("installments.invoice") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("installments.total") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("installments.down_payment") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("installments.installment_count") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("installments.status") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="plan in props.plans"
                            :key="plan.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">
                                <Link
                                    :href="`/businesses/${props.business.id}/installments/${plan.id}`"
                                    class="font-semibold text-sky-700"
                                >
                                    {{ plan.customer_name }}
                                </Link>
                            </td>
                            <td class="px-4 py-2">{{ plan.document_number }}</td>
                            <td class="px-4 py-2">{{ plan.total_amount }} {{ plan.currency }}</td>
                            <td class="px-4 py-2">
                                {{ plan.down_payment_amount }} {{ plan.currency }}
                            </td>
                            <td class="px-4 py-2">{{ plan.installment_count }}</td>
                            <td class="px-4 py-2">{{ plan.status }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
