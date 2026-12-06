<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Edit a warehouse (F6.1): the name and the
// type may change; the branch is immutable.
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
}>();

const form = useForm({
    name: props.warehouse.name,
    warehouse_type: props.warehouse.warehouse_type,
});

function submit(): void {
    form.put(`/businesses/${props.business.id}/warehouses/${props.warehouse.id}`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ props.warehouse.name }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="submit"
            >
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("warehouses.name") }}
                    <input
                        v-model="form.name"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>

                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("warehouses.type") }}
                    <select
                        v-model="form.warehouse_type"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="sellable">{{ $t("warehouses.types.sellable") }}</option>
                        <option value="quarantine">{{ $t("warehouses.types.quarantine") }}</option>
                        <option value="damaged">{{ $t("warehouses.types.damaged") }}</option>
                        <option value="in_transit">{{ $t("warehouses.types.in_transit") }}</option>
                    </select>
                </label>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("app.actions.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
