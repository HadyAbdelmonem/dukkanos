<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";
import ListFilters from "../../../Components/ListFilters.vue";
import Pagination from "../../../Components/Pagination.vue";

// Purchase receipts index (F7.3): status
// filter, paginated list.
const props = defineProps<{
    business: { id: number; name: string };
    receipts: {
        data: {
            id: number;
            document_number: string;
            status: string;
            order: { id: number; document_number: string } | null;
            supplier: { id: number; name: string } | null;
            received_at: string;
        }[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    suppliers: { id: number; name: string }[];
    filters: {
        supplier_id: string | null;
        status: string | null;
        date_from: string | null;
        date_to: string | null;
        search: string | null;
    };
    canManage: boolean;
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("purchasing.receipts") }}</h1>
            </div>

            <ListFilters
                :filters="props.filters"
                :suppliers="props.suppliers"
                :suppliers-url="`/businesses/${props.business.id}/purchasing/receipts/supplier-lookup`"
                :statuses="['draft', 'posted']"
                status-prefix="purchasing"
                lang-prefix="purchasing"
                :clear-href="`/businesses/${props.business.id}/purchasing/receipts`"
            />

            <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.document_number") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.order") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.supplier") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.status") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.date") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="props.receipts.data.length === 0">
                            <td colspan="5" class="px-4 py-6 text-center text-slate-500">
                                {{ $t("purchasing.no_results") }}
                            </td>
                        </tr>
                        <tr
                            v-for="receipt in props.receipts.data"
                            :key="receipt.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">
                                <a
                                    :href="`/businesses/${props.business.id}/purchasing/receipts/${receipt.id}`"
                                    class="text-cyan-700 underline"
                                >
                                    {{ receipt.document_number }}
                                </a>
                            </td>
                            <td class="px-4 py-2">{{ receipt.order?.document_number }}</td>
                            <td class="px-4 py-2">{{ receipt.supplier?.name ?? "—" }}</td>
                            <td class="px-4 py-2">
                                <span
                                    class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                                >
                                    {{ $t(`purchasing.${receipt.status}`) }}
                                </span>
                            </td>
                            <td class="px-4 py-2">{{ $datetime(receipt.received_at) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Pagination :links="props.receipts.links" />
        </div>
    </AppLayout>
</template>
