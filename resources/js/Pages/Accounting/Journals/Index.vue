<script setup lang="ts">
import { Link, router, usePage } from "@inertiajs/vue3";
import { computed, reactive } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import { money } from "../../../utils/format";
import Pagination from "../../../Components/Pagination.vue";

const locale = (usePage().props.locale as string) ?? "ar";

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
    sources: { value: string; label: string }[];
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

const page = usePage<{ permissions?: string[] }>();
const canManage = computed(
    () =>
        page.props.permissions === undefined ||
        page.props.permissions.includes("accounting.manage"),
);

function sourceLabel(source: string): string {
    return props.sources.find((s) => s.value === source)?.label ?? source;
}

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
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("accounting.journal_list") }}</h1>
                <Link
                    v-if="canManage"
                    :href="`/businesses/${props.business.id}/accounting/journals/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("accounting.journal_create") }}
                </Link>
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
                                {{ period.fiscal_year }} — {{ $date(period.period_start) }}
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
                            <option
                                v-for="source in props.sources"
                                :key="source.value"
                                :value="source.value"
                            >
                                {{ source.label }}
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
                            <option value="posted">
                                {{ $t("accounting.journal_status_posted") }}
                            </option>
                            <option value="reversed">
                                {{ $t("accounting.journal_status_reversed") }}
                            </option>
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

            <p
                v-if="props.entries.data.length === 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500"
            >
                {{ $t("accounting.journal_empty") }}
            </p>
            <ul v-else class="flex flex-col gap-2">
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
                    <span
                        class="ms-2 rounded-full px-2 py-0.5 text-xs font-medium"
                        :class="
                            entry.status === 'posted'
                                ? 'bg-emerald-100 text-emerald-800'
                                : 'bg-red-100 text-red-800'
                        "
                    >
                        {{ $t(`accounting.journal_status_${entry.status}`) }}
                    </span>
                    <span class="text-slate-500">
                        · {{ sourceLabel(entry.source_type) }} ·
                        <template v-if="entry.period">
                            {{ $t("accounting.journal_filter_period") }}:
                            {{ $date(entry.period) }} ·
                        </template>
                        {{ $t("accounting.journal_posted_at") }}: {{ $datetime(entry.posted_at) }} ·
                        {{ entry.currency }} ·
                        {{ $t("accounting.journal_total_debit") }}
                        {{ money(entry.debit_total, "EGP", locale) }} /
                        {{ $t("accounting.journal_total_credit") }}
                        {{ money(entry.credit_total, "EGP", locale) }}
                    </span>
                </li>
            </ul>

            <Pagination :links="props.entries.links" />
        </div>
    </AppLayout>
</template>
