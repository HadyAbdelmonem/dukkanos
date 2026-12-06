<script setup lang="ts">
import { Link, router } from "@inertiajs/vue3";
import { reactive } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Journal viewer (F4.7): filtered, paginated
// list of entries with their totals.
const props = defineProps<{
    business: { id: number; name: string };
    entries: {
        data: {
            id: number;
            document_number: string;
            source_type: string;
            status: string;
            currency: string;
            period: string | null;
            posted_at: string;
            debit_total: string;
            credit_total: string;
        }[];
        links: { url: string | null; label: string; active: boolean }[];
        current_page: number;
        last_page: number;
        total: number;
    };
    periods: {
        id: number;
        fiscal_year: string;
        period_start: string;
        period_end: string;
        status: string;
    }[];
    filters: {
        period_id?: string;
        source_type?: string;
        status?: string;
        from?: string;
        to?: string;
        q?: string;
    };
}>();

const filters = reactive({
    period_id: props.filters.period_id ?? "",
    source_type: props.filters.source_type ?? "",
    status: props.filters.status ?? "",
    from: props.filters.from ?? "",
    to: props.filters.to ?? "",
    q: props.filters.q ?? "",
});

function applyFilters(): void {
    router.get(`/businesses/${props.business.id}/accounting/journals`, filters, {
        preserveState: true,
        replace: true,
    });
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("accounting.journal_list") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="applyFilters"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="period_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("accounting.journal_filter_period") }}
                        </label>
                        <select
                            id="period_id"
                            v-model="filters.period_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("app.none") }}</option>
                            <option
                                v-for="period in props.periods"
                                :key="period.id"
                                :value="period.id"
                            >
                                {{ period.fiscal_year }} — {{ period.period_start }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label for="source_type" class="block text-sm font-medium text-slate-700">
                            {{ $t("accounting.journal_filter_source") }}
                        </label>
                        <select
                            id="source_type"
                            v-model="filters.source_type"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("app.none") }}</option>
                            <option value="manual_journal">
                                {{ $t("accounting.manual_journal") }}
                            </option>
                            <option value="journal_reversal">journal_reversal</option>
                            <option value="opening_balances">
                                {{ $t("accounting.opening_balances") }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label for="status" class="block text-sm font-medium text-slate-700">
                            {{ $t("accounting.journal_filter_status") }}
                        </label>
                        <select
                            id="status"
                            v-model="filters.status"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("app.none") }}</option>
                            <option value="posted">{{ $t("accounting.journal_posted") }}</option>
                            <option value="reversed">reversed</option>
                        </select>
                    </div>
                    <div>
                        <label for="from" class="block text-sm font-medium text-slate-700">
                            {{ $t("accounting.journal_filter_from") }}
                        </label>
                        <input
                            id="from"
                            v-model="filters.from"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label for="to" class="block text-sm font-medium text-slate-700">
                            {{ $t("accounting.journal_filter_to") }}
                        </label>
                        <input
                            id="to"
                            v-model="filters.to"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label for="q" class="block text-sm font-medium text-slate-700">
                            {{ $t("accounting.journal_search") }}
                        </label>
                        <input
                            id="q"
                            v-model="filters.q"
                            type="search"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                </div>
                <button
                    type="submit"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("app.actions.search") }}
                </button>
            </form>

            <p class="text-sm text-slate-500">{{ props.entries.total }}</p>

            <ul class="flex flex-col gap-2">
                <li
                    v-for="entry in props.entries.data"
                    :key="entry.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >
                    <Link
                        :href="`/businesses/${props.business.id}/accounting/journals/${entry.id}`"
                        class="font-medium text-slate-900 hover:underline"
                    >
                        {{ entry.document_number }}
                    </Link>
                    <span class="text-slate-500">
                        — {{ entry.source_type }} — {{ entry.status }} — {{ entry.period }} —
                        {{ $t("accounting.journal_total_debit") }} {{ entry.debit_total }} /
                        {{ $t("accounting.journal_total_credit") }} {{ entry.credit_total }}
                    </span>
                </li>
            </ul>

            <nav class="flex flex-wrap items-center gap-2 text-sm">
                <Link
                    v-for="link in props.entries.links"
                    :key="link.label"
                    :href="link.url ?? ''"
                    :class="{ active: link.active }"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ link.label }}
                </Link>
            </nav>
        </div>
    </AppLayout>
</template>
