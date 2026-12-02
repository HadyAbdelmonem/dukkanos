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
        <h1>{{ $t("accounting.journal_list") }}</h1>

        <form @submit.prevent="applyFilters">
            <label>
                {{ $t("accounting.journal_filter_period") }}
                <select v-model="filters.period_id">
                    <option value="">{{ $t("app.none") }}</option>
                    <option v-for="period in props.periods" :key="period.id" :value="period.id">
                        {{ period.fiscal_year }} — {{ period.period_start }}
                    </option>
                </select>
            </label>
            <label>
                {{ $t("accounting.journal_filter_source") }}
                <select v-model="filters.source_type">
                    <option value="">{{ $t("app.none") }}</option>
                    <option value="manual_journal">{{ $t("accounting.manual_journal") }}</option>
                    <option value="journal_reversal">journal_reversal</option>
                    <option value="opening_balances">
                        {{ $t("accounting.opening_balances") }}
                    </option>
                </select>
            </label>
            <label>
                {{ $t("accounting.journal_filter_status") }}
                <select v-model="filters.status">
                    <option value="">{{ $t("app.none") }}</option>
                    <option value="posted">{{ $t("accounting.journal_posted") }}</option>
                    <option value="reversed">reversed</option>
                </select>
            </label>
            <label>
                {{ $t("accounting.journal_filter_from") }}
                <input v-model="filters.from" type="date" />
            </label>
            <label>
                {{ $t("accounting.journal_filter_to") }}
                <input v-model="filters.to" type="date" />
            </label>
            <label>
                {{ $t("accounting.journal_search") }}
                <input v-model="filters.q" type="search" />
            </label>
            <button type="submit">{{ $t("app.actions.search") }}</button>
        </form>

        <p>{{ props.entries.total }}</p>

        <ul>
            <li v-for="entry in props.entries.data" :key="entry.id">
                <Link :href="`/businesses/${props.business.id}/accounting/journals/${entry.id}`">
                    {{ entry.document_number }}
                </Link>
                — {{ entry.source_type }} — {{ entry.status }} — {{ entry.period }} —
                {{ $t("accounting.journal_total_debit") }} {{ entry.debit_total }} /
                {{ $t("accounting.journal_total_credit") }} {{ entry.credit_total }}
            </li>
        </ul>

        <nav>
            <Link
                v-for="link in props.entries.links"
                :key="link.label"
                :href="link.url ?? ''"
                :class="{ active: link.active }"
            >
                {{ link.label }}
            </Link>
        </nav>
    </AppLayout>
</template>
