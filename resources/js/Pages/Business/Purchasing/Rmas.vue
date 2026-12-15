<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";
import ListFilters from "../../../Components/ListFilters.vue";
import Pagination from "../../../Components/Pagination.vue";

// Supplier RMA index (F7.7): the open
// RMAs with their age in days (since
// logging) and a per-supplier summary
// block (open / replaced / credited /
// repaired / rejected counts).
const props = defineProps<{
    business: { id: number; name: string };
    rmas: {
        data: {
            id: number;
            document_number: string;
            status: string;
            supplier: { id: number; name: string } | null;
            warehouse: { id: number; name: string } | null;
            created_at: string;
            logged_at: string | null;
            age_days: number | null;
            total_amount: string;
        }[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    summary: { supplier_id: number; status: string; count: number }[];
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

function supplierName(id: number): string {
    return props.suppliers.find((supplier) => supplier.id === id)?.name ?? "—";
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("purchasing.rmas") }}</h1>
                <a
                    v-if="props.canManage"
                    :href="`/businesses/${props.business.id}/purchasing/rmas/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("purchasing.create_rma") }}
                </a>
            </div>

            <ListFilters
                :filters="props.filters"
                :suppliers="props.suppliers"
                :suppliers-url="`/businesses/${props.business.id}/purchasing/rmas/supplier-lookup`"
                :statuses="[
                    'draft',
                    'logged',
                    'sent',
                    'replaced',
                    'credited',
                    'repaired',
                    'rejected',
                    'closed',
                ]"
                status-prefix="purchasing"
                lang-prefix="purchasing"
                :clear-href="`/businesses/${props.business.id}/purchasing/rmas`"
            />

            <div
                v-if="props.summary.length > 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">{{ $t("purchasing.rmas") }}</h2>
                <ul class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="row in props.summary"
                        :key="`${row.supplier_id}-${row.status}`"
                        class="rounded-lg bg-slate-50 px-3 py-2 font-medium"
                    >
                        {{ supplierName(row.supplier_id) }} — {{ $t(`purchasing.${row.status}`) }}:
                        {{ row.count }}
                    </li>
                </ul>
            </div>

            <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.document_number") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.supplier") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.status") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.age_days") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.total_amount") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="props.rmas.data.length === 0">
                            <td colspan="5" class="px-4 py-6 text-center text-slate-500">
                                {{ $t("purchasing.no_results") }}
                            </td>
                        </tr>
                        <tr
                            v-for="rma in props.rmas.data"
                            :key="rma.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">
                                <a
                                    :href="`/businesses/${props.business.id}/purchasing/rmas/${rma.id}`"
                                    class="text-cyan-700 underline"
                                >
                                    {{ rma.document_number }}
                                </a>
                            </td>
                            <td class="px-4 py-2">{{ rma.supplier?.name ?? "—" }}</td>
                            <td class="px-4 py-2">
                                <span
                                    class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                                >
                                    {{ $t(`purchasing.${rma.status}`) }}
                                </span>
                            </td>
                            <td class="px-4 py-2">{{ rma.age_days ?? "—" }}</td>
                            <td class="px-4 py-2">{{ rma.total_amount }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Pagination :links="props.rmas.links" />
        </div>
    </AppLayout>
</template>
