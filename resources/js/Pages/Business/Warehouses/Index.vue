<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import Pagination from "../../../Components/Pagination.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Warehouse list (F6.1): only the warehouses
// the user's scope allows are shown.
interface WarehouseRow {
    id: number;
    name: string;
    branch_id: number;
    branch_name: string | null;
    warehouse_type: string;
    status: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    warehouses: {
        data: WarehouseRow[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    branches: { id: number; name_ar: string }[];
    filters: { q: string | null; status: string | null; branch_id: string | null };
    canManage: boolean;
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <h1 class="text-2xl font-bold">{{ $t("warehouses.title") }}</h1>
                <Link
                    v-if="props.canManage"
                    :href="`/businesses/${props.business.id}/warehouses/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("app.create") }}
                </Link>
            </div>

            <form
                method="get"
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3 sm:flex-row sm:items-end"
            >
                <div class="w-full">
                    <label for="q" class="block text-sm font-medium text-slate-700">
                        {{ $t("app.actions.search") }}
                    </label>
                    <input
                        id="q"
                        name="q"
                        type="search"
                        :value="props.filters.q ?? ''"
                        :placeholder="$t('warehouses.search')"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>
                <div class="w-full">
                    <label for="branch_id" class="block text-sm font-medium text-slate-700">
                        {{ $t("warehouses.branch") }}
                    </label>
                    <select
                        id="branch_id"
                        name="branch_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="" :selected="!props.filters.branch_id">
                            {{ $t("app.all") }}
                        </option>
                        <option
                            v-for="branch in props.branches"
                            :key="branch.id"
                            :value="branch.id"
                            :selected="String(branch.id) === props.filters.branch_id"
                        >
                            {{ branch.name_ar }}
                        </option>
                    </select>
                </div>
                <div class="w-full">
                    <label for="status" class="block text-sm font-medium text-slate-700">
                        {{ $t("warehouses.status") }}
                    </label>
                    <select
                        id="status"
                        name="status"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="" :selected="!props.filters.status">
                            {{ $t("app.all") }}
                        </option>
                        <option value="active" :selected="props.filters.status === 'active'">
                            {{ $t("warehouses.statuses.active") }}
                        </option>
                        <option value="archived" :selected="props.filters.status === 'archived'">
                            {{ $t("warehouses.statuses.archived") }}
                        </option>
                    </select>
                </div>
                <button
                    type="submit"
                    class="shrink-0 rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("app.actions.filter") }}
                </button>
            </form>

            <EmptyState
                v-if="props.warehouses.data.length === 0"
                :title="$t('warehouses.no_warehouses')"
            />
            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="warehouse in props.warehouses.data"
                    :key="warehouse.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <Link
                        :href="`/businesses/${props.business.id}/warehouses/${warehouse.id}`"
                        class="text-sm font-medium text-slate-900 hover:underline"
                    >
                        {{ warehouse.name }} — {{ $t("warehouses.branch") }}:
                        {{ warehouse.branch_name ?? "—" }} —
                        {{ $t(`warehouses.types.${warehouse.warehouse_type}`) }} —
                        {{ $t(`warehouses.statuses.${warehouse.status}`) }}
                    </Link>
                </li>
            </ul>
            <Pagination :links="props.warehouses.links" />
        </div>
    </AppLayout>
</template>
