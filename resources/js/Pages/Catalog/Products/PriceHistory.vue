<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { ref } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Price history viewer (F3.3, E3.4). Read-only by design.
interface HistoryRow {
    id: number;
    change_type: string;
    old_value: string | null;
    new_value: string | null;
    reason: string | null;
    batch_id: string | null;
    created_at: string;
    changed_by: { id: number; name: string } | null;
}

interface Paginator {
    data: HistoryRow[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    product: { id: number; name_ar: string };
    history: Paginator;
    price_lists: { id: number; name: string }[];
    filters: { price_list_id?: string | null; from?: string | null; to?: string | null };
}>();

const priceListId = ref(props.filters.price_list_id ?? "");
const from = ref(props.filters.from ?? "");
const to = ref(props.filters.to ?? "");

function applyFilters(): void {
    router.get(
        `/businesses/${props.business.id}/products/${props.product.id}/price-history`,
        {
            price_list_id: priceListId.value || undefined,
            from: from.value || undefined,
            to: to.value || undefined,
        },
        { preserveState: true },
    );
}
</script>

<template>
    <AppLayout :title="$t('pricing.history')">
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">
                    {{ $t("pricing.history") }} — {{ product.name_ar }}
                </h1>
            </div>

            <form
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="applyFilters"
            >
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("pricing.title") }}
                    <select
                        v-model="priceListId"
                        class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("app.all") }}</option>
                        <option v-for="list in price_lists" :key="list.id" :value="list.id">
                            {{ list.name }}
                        </option>
                    </select>
                </label>
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("pricing.filter_from") }}
                    <input
                        v-model="from"
                        type="date"
                        class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("pricing.filter_to") }}
                    <input
                        v-model="to"
                        type="date"
                        class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("app.filter") }}
                </button>
            </form>

            <EmptyState v-if="history.data.length === 0" :title="$t('pricing.empty_history')" />

            <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("pricing.change_type") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("pricing.old_value") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("pricing.new_value") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("pricing.reason") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("pricing.changed_by") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("pricing.changed_at") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in history.data"
                            :key="row.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2 font-medium">
                                <span
                                    class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                                >
                                    {{ $t(`pricing.change_type_${row.change_type}`) }}
                                </span>
                            </td>
                            <td class="px-4 py-2">{{ row.old_value ?? "—" }}</td>
                            <td class="px-4 py-2">{{ row.new_value ?? "—" }}</td>
                            <td class="px-4 py-2">{{ row.reason ?? "—" }}</td>
                            <td class="px-4 py-2">{{ row.changed_by?.name ?? "—" }}</td>
                            <td class="px-4 py-2 whitespace-nowrap text-slate-500">
                                {{ $datetime(row.created_at) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="history.last_page > 1" class="flex items-center gap-3 text-sm">
                <a
                    v-if="history.prev_page_url"
                    :href="history.prev_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("app.previous") }}
                </a>
                <span>{{ history.current_page }} / {{ history.last_page }}</span>
                <a
                    v-if="history.next_page_url"
                    :href="history.next_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("app.next") }}
                </a>
            </div>
        </div>
    </AppLayout>
</template>
