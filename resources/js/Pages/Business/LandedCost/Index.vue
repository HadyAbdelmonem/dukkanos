<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

interface LandedCostDocument {
    id: number;
    document_number: string;
    supplier_name: string;
    allocation_method: string;
    total_amount: string;
    status: string;
    posted_at: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    baseCurrency: string;
    documents: LandedCostDocument[];
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div
                class="flex flex-wrap items-start justify-between gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <div>
                    <h1 class="text-2xl font-bold">{{ $t("landed_cost.title") }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ $t("landed_cost.subtitle") }}</p>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $t("fx.base_currency") }}: <strong>{{ props.baseCurrency }}</strong>
                    </p>
                </div>
                <Link
                    :href="`/businesses/${props.business.id}/landed-cost/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("landed_cost.new_document") }}
                </Link>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <p v-if="props.documents.length === 0" class="text-sm text-slate-500">
                    {{ $t("landed_cost.no_documents") }}
                </p>
                <div v-else class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("landed_cost.document") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("landed_cost.supplier") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("landed_cost.allocation_method") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("landed_cost.total") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("landed_cost.status") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="document in props.documents"
                                :key="document.id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">
                                    <Link
                                        :href="`/businesses/${props.business.id}/landed-cost/${document.id}`"
                                        class="font-medium text-cyan-700 hover:underline"
                                    >
                                        {{ document.document_number }}
                                    </Link>
                                </td>
                                <td class="px-4 py-2">{{ document.supplier_name }}</td>
                                <td class="px-4 py-2">
                                    {{ $t(`landed_cost.${document.allocation_method}`) }}
                                </td>
                                <td class="px-4 py-2">
                                    {{ document.total_amount }} {{ props.baseCurrency }}
                                </td>
                                <td class="px-4 py-2">
                                    {{ $t(`landed_cost.${document.status}`) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
