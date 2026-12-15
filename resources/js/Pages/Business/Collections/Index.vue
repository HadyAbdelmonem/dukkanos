<script setup lang="ts">
// Collections (F9.6): the overdue worklist — one row per customer
// with POSTED invoices past their due date, sorted by outstanding
// desc, then by oldest age desc. The bucket cards are the
// overdue-by-age report at a glance.
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import Pagination from "../../../Components/Pagination.vue";
import { money, dateOnly } from "../../../Components/Sales/salesFormat";

interface OverdueInvoice {
    id: number;
    document_number: string;
    due_date: string;
    age_days: number;
    total: string;
    outstanding: string;
    branch_id: number | null;
    salesperson_id: number | null;
}

interface OverdueRow {
    customer_id: number;
    customer_name: string;
    group_id: number | null;
    outstanding: string;
    oldest_due_date: string;
    max_age_days: number;
    invoice_count: number;
    bucket: string;
    invoices: OverdueInvoice[];
}

interface Bucket {
    total: string;
    customers: number;
    invoices: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    rows: {
        data: OverdueRow[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    buckets: Record<string, Bucket>;
    currency: string;
    filters: {
        branch_id?: string;
        salesperson_id?: string;
        group_id?: string;
        min_age_days?: string;
        q?: string;
    };
    branches: { id: number; name_ar: string }[];
    salespeople: { id: number; name: string }[];
    groups: { id: number; name_ar: string }[];
    canManage: boolean;
}>();

const bucketLabel = (bucket: string): string => {
    if (bucket === "1_30") return "collections.bucket_1_30";
    if (bucket === "31_60") return "collections.bucket_31_60";
    if (bucket === "61_90") return "collections.bucket_61_90";
    return "collections.bucket_90_plus";
};

// Quick filters keep the other filters (branch / salesperson /
// group) and only swap the minimum age. The 7+ chip is the
// F9.6 patch quick filter: "overdue a week or more".
const quickFilterHref = (minAge: number | null): string => {
    const params = new URLSearchParams();
    if (props.filters.branch_id) params.set("branch_id", props.filters.branch_id);
    if (props.filters.salesperson_id) params.set("salesperson_id", props.filters.salesperson_id);
    if (props.filters.group_id) params.set("group_id", props.filters.group_id);
    if (props.filters.q) params.set("q", props.filters.q);
    if (minAge !== null) params.set("min_age_days", String(minAge));
    const query = params.toString();
    return `/businesses/${props.business.id}/collections${query === "" ? "" : `?${query}`}`;
};
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex items-center justify-between gap-4">
                    <h1 class="text-2xl font-bold">{{ $t("collections.title") }}</h1>
                    <a
                        :href="`/businesses/${props.business.id}/collections/reports`"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium"
                    >
                        {{ $t("collections.reports") }}
                    </a>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                <div
                    v-for="bucket in ['1_30', '31_60', '61_90', '90_plus']"
                    :key="bucket"
                    class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                >
                    <p class="text-xs text-slate-500">
                        {{ $t(bucketLabel(bucket)) }}
                    </p>
                    <p class="mt-1 text-lg font-bold">
                        {{ money(props.buckets[bucket]?.total ?? "0.0000", props.currency) }}
                    </p>
                    <p class="text-xs text-slate-500">
                        {{ props.buckets[bucket]?.customers ?? 0 }}
                        {{ $t("collections.customer") }} ·
                        {{ props.buckets[bucket]?.invoices ?? 0 }}
                        {{ $t("collections.invoice_count") }}
                    </p>
                </div>
            </div>

            <div class="flex gap-2 text-sm">
                <a
                    :href="quickFilterHref(null)"
                    :class="[
                        'rounded-full px-4 py-1.5 font-medium',
                        props.filters.min_age_days
                            ? 'border border-slate-300 bg-white'
                            : 'bg-slate-900 text-white',
                    ]"
                >
                    {{ $t("collections.all") }}
                </a>
                <a
                    :href="quickFilterHref(7)"
                    :class="[
                        'rounded-full px-4 py-1.5 font-medium',
                        props.filters.min_age_days === '7'
                            ? 'bg-red-700 text-white'
                            : 'border border-slate-300 bg-white',
                    ]"
                >
                    {{ $t("collections.overdue_7_plus") }}
                </a>
            </div>

            <form
                method="get"
                :action="`/businesses/${props.business.id}/collections`"
                class="grid grid-cols-2 gap-3 rounded-xl border border-slate-200 bg-white p-4 text-sm shadow-sm md:grid-cols-3"
            >
                <input
                    type="hidden"
                    name="min_age_days"
                    :value="props.filters.min_age_days ?? ''"
                />
                <div>
                    <label class="block text-xs text-slate-500">{{
                        $t("collections.search_customer")
                    }}</label>
                    <input
                        type="search"
                        name="q"
                        :value="props.filters.q ?? ''"
                        :placeholder="$t('collections.search_placeholder')"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                    />
                </div>
                <div>
                    <label class="block text-xs text-slate-500">{{
                        $t("collections.branch")
                    }}</label>
                    <select
                        name="branch_id"
                        :value="props.filters.branch_id ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                    >
                        <option value="">—</option>
                        <option
                            v-for="branch in props.branches"
                            :key="branch.id"
                            :value="branch.id"
                        >
                            {{ branch.name_ar }}
                        </option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs text-slate-500">{{
                        $t("collections.salesperson")
                    }}</label>
                    <select
                        name="salesperson_id"
                        :value="props.filters.salesperson_id ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                    >
                        <option value="">—</option>
                        <option
                            v-for="person in props.salespeople"
                            :key="person.id"
                            :value="person.id"
                        >
                            {{ person.name }}
                        </option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs text-slate-500">{{
                        $t("collections.group")
                    }}</label>
                    <select
                        name="group_id"
                        :value="props.filters.group_id ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                    >
                        <option value="">—</option>
                        <option v-for="group in props.groups" :key="group.id" :value="group.id">
                            {{ group.name_ar }}
                        </option>
                    </select>
                </div>
                <div class="col-span-2 flex items-end md:col-span-3">
                    <button
                        type="submit"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white"
                    >
                        {{ $t("app.filter") }}
                    </button>
                </div>
            </form>

            <div
                v-if="props.rows.data.length === 0"
                class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm"
            >
                <EmptyState :title="$t('collections.no_overdue')" />
            </div>

            <div
                v-for="row in props.rows.data"
                :key="row.customer_id"
                class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <div class="flex items-center justify-between gap-4">
                    <div>
                        <a
                            :href="`/businesses/${props.business.id}/collections/${row.customer_id}`"
                            class="text-base font-bold underline"
                        >
                            {{ row.customer_name }}
                        </a>
                        <p class="text-xs text-slate-500">
                            {{ $t("collections.oldest_due_date") }}:
                            {{ $date(dateOnly(row.oldest_due_date)) }} ·
                            {{ $t("collections.invoice_count") }}:
                            {{ row.invoice_count }}
                        </p>
                    </div>
                    <div class="text-end">
                        <p class="text-lg font-bold">
                            {{ money(row.outstanding, props.currency) }}
                        </p>
                        <p
                            class="mt-1 inline-block rounded-full bg-red-100 px-3 py-1 text-sm font-bold text-red-700"
                        >
                            {{ row.max_age_days }} {{ $t("collections.days") }}
                        </p>
                        <a
                            v-if="props.canManage"
                            :href="`/businesses/${props.business.id}/collections/${row.customer_id}`"
                            class="mt-2 inline-block rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-medium text-white"
                        >
                            {{ $t("collections.collect_action") }}
                        </a>
                    </div>
                </div>
            </div>

            <Pagination :links="props.rows.links" />
        </div>
    </AppLayout>
</template>
