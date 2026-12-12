<script setup lang="ts">
import { Link, router } from "@inertiajs/vue3";
import { reactive, watch } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import Pagination from "../../../Components/Pagination.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// The aging report (F5.9, E5.12): every
// party with a non-zero outstanding and
// its buckets — current, 1–30, 31–60,
// 61–90, 90+. The buckets sum to the
// party's total outstanding. Batch B:
// as_of picker, live search, bucket totals,
// pagination, document detail rows, party
// + statement links, and print.
interface AgingParty {
    party: { id: number; name: string; code: string };
    as_of: string;
    rows: Array<{
        type: string;
        number: string | null;
        due_at: string;
        total: string;
        outstanding: string;
        bucket: string;
    }>;
    buckets: {
        current: string;
        days_1_30: string;
        days_31_60: string;
        days_61_90: string;
        days_90_plus: string;
    };
    total_outstanding: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    partyType: string;
    asOf: string;
    parties: {
        data: AgingParty[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
    filters: { q?: string | null; as_of?: string | null };
    totals: {
        current: string;
        days_1_30: string;
        days_31_60: string;
        days_61_90: string;
        days_90_plus: string;
        total_outstanding: string;
    };
}>();

const filters = reactive({
    as_of: props.filters.as_of ?? props.asOf,
    q: props.filters.q ?? "",
});

function applyFilters(): void {
    router.get(`/businesses/${props.business.id}/parties/${props.partyType}/aging`, filters, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

// Live search (Batch B): debounced typing, as_of preserved.
let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(
    () => filters.q,
    () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(applyFilters, 300);
    },
);

function printAging(): void {
    window.print();
}

function partyHref(party: AgingParty): string {
    const segment = props.partyType === "supplier" ? "suppliers" : "customers";
    return `/businesses/${props.business.id}/parties/${segment}/${party.party.id}`;
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("statements.aging") }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ props.asOf }}</p>
                <button
                    type="button"
                    class="no-print mt-3 rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    @click="printAging"
                >
                    {{ $t("statements.print") }}
                </button>
            </div>

            <form
                class="no-print flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="applyFilters"
            >
                <div>
                    <label for="as_of" class="block text-sm font-medium text-slate-700">
                        {{ $t("statements.as_of") }}
                    </label>
                    <input
                        id="as_of"
                        v-model="filters.as_of"
                        type="date"
                        class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        @change="applyFilters"
                    />
                </div>
                <div class="min-w-52 flex-1">
                    <label for="q" class="block text-sm font-medium text-slate-700">
                        {{ $t("statements.search_party") }}
                    </label>
                    <input
                        id="q"
                        v-model="filters.q"
                        type="search"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>
            </form>

            <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white px-4 py-3">
                <p class="text-sm font-semibold">{{ $t("statements.totals") }}</p>
                <table class="mt-2 w-full border-collapse text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("statements.bucket_current") }}
                            </th>
                            <th class="px-4 py-2 text-end font-medium text-slate-500">
                                {{ $t("statements.bucket_days_1_30") }}
                            </th>
                            <th class="px-4 py-2 text-end font-medium text-slate-500">
                                {{ $t("statements.bucket_days_31_60") }}
                            </th>
                            <th class="px-4 py-2 text-end font-medium text-slate-500">
                                {{ $t("statements.bucket_days_61_90") }}
                            </th>
                            <th class="px-4 py-2 text-end font-medium text-slate-500">
                                {{ $t("statements.bucket_days_90_plus") }}
                            </th>
                            <th class="px-4 py-2 text-end font-medium text-slate-500">
                                {{ $t("statements.total_outstanding") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="font-semibold">
                            <td class="px-4 py-2">{{ props.totals.current }}</td>
                            <td class="px-4 py-2 text-end">{{ props.totals.days_1_30 }}</td>
                            <td class="px-4 py-2 text-end">{{ props.totals.days_31_60 }}</td>
                            <td class="px-4 py-2 text-end">{{ props.totals.days_61_90 }}</td>
                            <td class="px-4 py-2 text-end">{{ props.totals.days_90_plus }}</td>
                            <td class="px-4 py-2 text-end">
                                {{ props.totals.total_outstanding }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <EmptyState
                v-if="props.parties.data.length === 0"
                :title="$t('statements.no_aging')"
                message=""
            />

            <div
                v-for="party in props.parties.data"
                :key="party.party.id"
                class="rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <p class="flex flex-wrap items-center gap-3 font-semibold">
                    <Link :href="partyHref(party)" class="text-slate-900 hover:underline">
                        {{ party.party.name }} ({{ party.party.code }})
                    </Link>
                    <Link
                        :href="`/businesses/${props.business.id}/parties/${props.partyType}/${party.party.id}/statement`"
                        class="no-print text-sm font-medium text-slate-700 hover:underline"
                    >
                        {{ $t("statements.statement") }}
                    </Link>
                </p>
                <div class="overflow-x-auto">
                    <table class="mt-3 w-full border-collapse text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("statements.bucket_current") }}
                                </th>
                                <th class="px-4 py-2 text-end font-medium text-slate-500">
                                    {{ $t("statements.bucket_days_1_30") }}
                                </th>
                                <th class="px-4 py-2 text-end font-medium text-slate-500">
                                    {{ $t("statements.bucket_days_31_60") }}
                                </th>
                                <th class="px-4 py-2 text-end font-medium text-slate-500">
                                    {{ $t("statements.bucket_days_61_90") }}
                                </th>
                                <th class="px-4 py-2 text-end font-medium text-slate-500">
                                    {{ $t("statements.bucket_days_90_plus") }}
                                </th>
                                <th class="px-4 py-2 text-end font-medium text-slate-500">
                                    {{ $t("statements.total_outstanding") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="px-4 py-2">{{ party.buckets.current }}</td>
                                <td class="px-4 py-2 text-end">{{ party.buckets.days_1_30 }}</td>
                                <td class="px-4 py-2 text-end">{{ party.buckets.days_31_60 }}</td>
                                <td class="px-4 py-2 text-end">{{ party.buckets.days_61_90 }}</td>
                                <td class="px-4 py-2 text-end">{{ party.buckets.days_90_plus }}</td>
                                <td class="px-4 py-2 text-end font-semibold">
                                    {{ party.total_outstanding }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <p class="mt-4 text-sm font-semibold">
                    {{ $t("statements.document_details") }}
                </p>
                <div class="overflow-x-auto">
                    <table class="mt-2 w-full border-collapse text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("statements.document") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("statements.due_at") }}
                                </th>
                                <th class="px-4 py-2 text-end font-medium text-slate-500">
                                    {{ $t("statements.document_total") }}
                                </th>
                                <th class="px-4 py-2 text-end font-medium text-slate-500">
                                    {{ $t("statements.outstanding") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("statements.aging") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(row, index) in party.rows"
                                :key="index"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">
                                    {{ row.number ?? $t(`statements.${row.type}`) }}
                                </td>
                                <td class="px-4 py-2">{{ $datetime(row.due_at) }}</td>
                                <td class="px-4 py-2 text-end">{{ row.total }}</td>
                                <td class="px-4 py-2 text-end font-semibold">
                                    {{ row.outstanding }}
                                </td>
                                <td class="px-4 py-2">
                                    {{ $t(`statements.bucket_${row.bucket}`) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <Pagination :links="props.parties.links" />
        </div>
    </AppLayout>
</template>

<style>
@media print {
    header,
    footer,
    .no-print {
        display: none !important;
    }

    @page {
        size: A4;
        margin: 12mm;
    }
}
</style>
