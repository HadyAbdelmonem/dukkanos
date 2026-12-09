<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// One warehouse (F6.1): its branch, type
// and status, with archive/reactivate.
interface WarehouseData {
    id: number;
    name: string;
    branch_id: number;
    branch_name: string | null;
    warehouse_type: string;
    status: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    warehouse: WarehouseData;
    summary: {
        product_count: number;
        stock_value: string;
        last_movement_at: string | null;
    };
    canManage: boolean;
    canViewStock: boolean;
    canManageStock: boolean;
}>();

function setStatus(status: string): void {
    useForm({ status }).post(
        `/businesses/${props.business.id}/warehouses/${props.warehouse.id}/status`,
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="flex items-center justify-between">
                <h1 class="text-2xl font-bold">{{ props.warehouse.name }}</h1>
                <Link
                    v-if="props.canManage"
                    :href="`/businesses/${props.business.id}/warehouses/${props.warehouse.id}/edit`"
                    class="font-semibold text-cyan-700"
                >
                    {{ $t("app.edit") }}
                </Link>
            </div>

            <dl class="flex flex-col gap-2">
                <div class="flex gap-2">
                    <dt>{{ $t("warehouses.branch") }}</dt>
                    <dd class="font-medium">{{ props.warehouse.branch_name }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt>{{ $t("warehouses.type") }}</dt>
                    <dd class="font-medium">
                        {{ $t(`warehouses.types.${props.warehouse.warehouse_type}`) }}
                    </dd>
                </div>
                <div class="flex gap-2">
                    <dt>{{ $t("warehouses.status") }}</dt>
                    <dd class="font-medium">
                        {{ $t(`warehouses.statuses.${props.warehouse.status}`) }}
                    </dd>
                </div>
                <div class="flex gap-2">
                    <dt>{{ $t("stock.product_count") }}</dt>
                    <dd class="font-medium">{{ props.summary.product_count }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt>{{ $t("stock.stock_value") }}</dt>
                    <dd class="font-medium">{{ props.summary.stock_value }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt>{{ $t("stock.last_movement") }}</dt>
                    <dd class="font-medium">
                        {{ props.summary.last_movement_at?.slice(0, 10) ?? "—" }}
                    </dd>
                </div>
            </dl>

            <div class="flex flex-wrap gap-2">
                <Link
                    v-if="props.canViewStock"
                    :href="`/businesses/${props.business.id}/warehouses/${props.warehouse.id}/balances`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("stock.balances") }}
                </Link>
                <Link
                    v-if="props.canViewStock"
                    :href="`/businesses/${props.business.id}/warehouses/${props.warehouse.id}/movements`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("stock.movements") }}
                </Link>
                <Link
                    v-if="props.canManageStock"
                    :href="`/businesses/${props.business.id}/inventory/costs/create`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("stock.cost_adjustment") }}
                </Link>
            </div>

            <div v-if="props.canManage" class="flex gap-2">
                <button
                    v-if="props.warehouse.status === 'active'"
                    type="button"
                    class="rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50"
                    @click="setStatus('archived')"
                >
                    {{ $t("warehouses.archive") }}
                </button>
                <button
                    v-else
                    type="button"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="setStatus('active')"
                >
                    {{ $t("warehouses.reactivate") }}
                </button>
            </div>
        </div>
    </AppLayout>
</template>
