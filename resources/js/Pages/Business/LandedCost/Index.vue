<script setup lang="ts">
import { computed } from "vue";
import { Link, usePage } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ListFilters from "../../../Components/ListFilters.vue";
import Pagination from "../../../Components/Pagination.vue";

interface LandedCostDocument {
    id: number;
    document_number: string;
    supplier_name: string;
    allocation_method: string;
    total_amount: string;
    status: string;
    posted_at: string | null;
    created_at: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    baseCurrency: string;
    documents: {
        data: LandedCostDocument[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    filters: {
        supplier_id: string | null;
        status: string | null;
        date_from: string | null;
        date_to: string | null;
        search: string | null;
    };
    suppliers: { id: number; name: string }[];
}>();

// UI permission gate (shared `permissions` prop): hide the
// create button the role cannot use instead of a 403.
const page = usePage<{ permissions?: string[] }>();
const canManage = computed(
    () =>
        page.props.permissions === undefined ||
        page.props.permissions.includes("landed_cost.manage"),
);

function statusClass(status: string): string {
    return (
        {
            draft: "bg-amber-100 text-amber-800",
            posted: "bg-emerald-100 text-emerald-800",
            cancelled: "bg-red-100 text-red-800",
        }[status] ?? "bg-slate-100 text-slate-700"
    );
}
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
                    v-if="canManage"
                    :href="`/businesses/${props.business.id}/landed-cost/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("landed_cost.new_document") }}
                </Link>
            </div>

            <ListFilters
                :filters="props.filters"
                :suppliers="props.suppliers"
                :suppliers-url="`/businesses/${props.business.id}/landed-cost/supplier-lookup`"
                :statuses="['draft', 'posted', 'cancelled']"
                status-prefix="landed_cost"
                lang-prefix="landed_cost"
                :clear-href="`/businesses/${props.business.id}/landed-cost`"
            />

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <p v-if="props.documents.data.length === 0" class="text-sm text-slate-500">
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
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("landed_cost.date") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("landed_cost.posted_at") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="document in props.documents.data"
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
                                    <span
                                        :class="`rounded-full px-2 py-0.5 text-xs font-medium ${statusClass(document.status)}`"
                                    >
                                        {{ $t(`landed_cost.${document.status}`) }}
                                    </span>
                                </td>
                                <td class="px-4 py-2">{{ $datetime(document.created_at) }}</td>
                                <td class="px-4 py-2">
                                    {{ $datetime(document.posted_at ?? "—") }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <Pagination class="mt-3" :links="props.documents.links" />
            </div>
        </div>
    </AppLayout>
</template>
