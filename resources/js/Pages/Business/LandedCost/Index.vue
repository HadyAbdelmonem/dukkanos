<script setup lang="ts">
import { Link } from "@inertiajs/vue3";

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
    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold">{{ $t("landed_cost.title") }}</h1>
                <p class="text-sm text-slate-500">{{ $t("landed_cost.subtitle") }}</p>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t("fx.base_currency") }}: <strong>{{ props.baseCurrency }}</strong>
                </p>
            </div>
            <Link
                :href="`/businesses/${props.business.id}/landed-cost/create`"
                class="rounded bg-slate-900 px-3 py-2 text-sm text-white"
            >
                {{ $t("landed_cost.new_document") }}
            </Link>
        </div>

        <div class="rounded border p-4">
            <p v-if="props.documents.length === 0" class="text-sm text-slate-500">
                {{ $t("landed_cost.no_documents") }}
            </p>
            <table v-else class="w-full text-sm">
                <thead>
                    <tr class="text-start text-slate-500">
                        <th class="py-1 text-start">{{ $t("landed_cost.document") }}</th>
                        <th class="py-1 text-start">{{ $t("landed_cost.supplier") }}</th>
                        <th class="py-1 text-start">{{ $t("landed_cost.allocation_method") }}</th>
                        <th class="py-1 text-start">{{ $t("landed_cost.total") }}</th>
                        <th class="py-1 text-start">{{ $t("landed_cost.status") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="document in props.documents" :key="document.id" class="border-t">
                        <td class="py-2">
                            <Link
                                :href="`/businesses/${props.business.id}/landed-cost/${document.id}`"
                                class="font-semibold text-sky-700"
                            >
                                {{ document.document_number }}
                            </Link>
                        </td>
                        <td class="py-2">{{ document.supplier_name }}</td>
                        <td class="py-2">{{ $t(`landed_cost.${document.allocation_method}`) }}</td>
                        <td class="py-2">{{ document.total_amount }} {{ props.baseCurrency }}</td>
                        <td class="py-2">{{ $t(`landed_cost.${document.status}`) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
