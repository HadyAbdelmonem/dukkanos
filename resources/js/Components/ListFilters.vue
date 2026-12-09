<script setup lang="ts">
// Shared GET filter bar for document lists
// (Purchasing Batch A): search by document
// number/supplier, supplier and status
// selects, date range. Plain GET form so
// filters survive pagination via the
// paginator query string; clear link
// returns to the unfiltered list.
const props = withDefaults(
    defineProps<{
        filters: {
            supplier_id?: string | null;
            warehouse_id?: string | null;
            status?: string | null;
            date_from?: string | null;
            date_to?: string | null;
            search?: string | null;
        };
        suppliers?: { id: number; name: string }[];
        warehouses?: { id: number; name: string }[];
        statuses?: string[];
        // One extra labelled select (e.g. movement type,
        // availability) whose options carry full i18n keys.
        extraSelect?: {
            name: string;
            labelKey: string;
            value?: string | null;
            options: { value: string; labelKey: string }[];
        };
        showDates?: boolean;
        statusPrefix: string;
        langPrefix: string;
        clearHref: string;
    }>(),
    { showDates: true },
);
</script>

<template>
    <form
        method="get"
        class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
    >
        <label class="flex min-w-52 flex-1 flex-col gap-1 text-sm">
            {{ $t("app.actions.search") }}
            <input
                type="search"
                name="search"
                :value="props.filters.search ?? ''"
                :placeholder="$t(`${props.langPrefix}.search_document`)"
                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
            />
        </label>
        <label v-if="props.suppliers" class="flex flex-col gap-1 text-sm">
            {{ $t(`${props.langPrefix}.supplier`) }}
            <select
                name="supplier_id"
                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
            >
                <option value="">{{ $t("sales.all") }}</option>
                <option
                    v-for="supplier in props.suppliers"
                    :key="supplier.id"
                    :value="supplier.id"
                    :selected="String(props.filters.supplier_id ?? '') === String(supplier.id)"
                >
                    {{ supplier.name }}
                </option>
            </select>
        </label>
        <label v-if="props.warehouses" class="flex flex-col gap-1 text-sm">
            {{ $t(`${props.langPrefix}.warehouse`) }}
            <select
                name="warehouse_id"
                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
            >
                <option value="">{{ $t("sales.all") }}</option>
                <option
                    v-for="warehouse in props.warehouses"
                    :key="warehouse.id"
                    :value="warehouse.id"
                    :selected="String(props.filters.warehouse_id ?? '') === String(warehouse.id)"
                >
                    {{ warehouse.name }}
                </option>
            </select>
        </label>
        <label v-if="props.extraSelect" class="flex flex-col gap-1 text-sm">
            {{ $t(props.extraSelect.labelKey) }}
            <select
                :name="props.extraSelect.name"
                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
            >
                <option value="">{{ $t("sales.all") }}</option>
                <option
                    v-for="option in props.extraSelect.options"
                    :key="option.value"
                    :value="option.value"
                    :selected="props.extraSelect.value === option.value"
                >
                    {{ $t(option.labelKey) }}
                </option>
            </select>
        </label>
        <label v-if="props.statuses" class="flex flex-col gap-1 text-sm">
            {{ $t(`${props.langPrefix}.status`) }}
            <select
                name="status"
                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
            >
                <option value="">{{ $t("sales.all") }}</option>
                <option
                    v-for="status in props.statuses"
                    :key="status"
                    :value="status"
                    :selected="props.filters.status === status"
                >
                    {{ $t(`${props.statusPrefix}.${status}`) }}
                </option>
            </select>
        </label>
        <label v-if="props.showDates" class="flex flex-col gap-1 text-sm">
            {{ $t("sales.from") }}
            <input
                type="date"
                name="date_from"
                :value="props.filters.date_from ?? ''"
                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
            />
        </label>
        <label v-if="props.showDates" class="flex flex-col gap-1 text-sm">
            {{ $t("sales.to") }}
            <input
                type="date"
                name="date_to"
                :value="props.filters.date_to ?? ''"
                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
            />
        </label>
        <button
            type="submit"
            class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
        >
            {{ $t("sales.filters") }}
        </button>
        <a
            :href="props.clearHref"
            class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
        >
            {{ $t(`${props.langPrefix}.clear_filters`) }}
        </a>
    </form>
</template>
