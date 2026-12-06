<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Warehouse list (F6.1): only the warehouses
// the user's scope allows are shown.
interface WarehouseRow {
    id: number;
    name: string;
    branch_id: number;
    warehouse_type: string;
    status: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    warehouses: { data: WarehouseRow[] };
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

            <ul class="flex flex-col gap-3">
                <li
                    v-for="warehouse in props.warehouses.data"
                    :key="warehouse.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <Link
                        :href="`/businesses/${props.business.id}/warehouses/${warehouse.id}`"
                        class="text-sm font-medium text-slate-900 hover:underline"
                    >
                        {{ warehouse.name }} —
                        {{ $t(`warehouses.types.${warehouse.warehouse_type}`) }} —
                        {{ $t(`warehouses.statuses.${warehouse.status}`) }}
                    </Link>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
