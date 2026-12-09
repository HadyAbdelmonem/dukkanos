<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Edit a warehouse (F6.1, Batch C): name, type including
// consignment with its supplier; the branch is immutable and
// shown read-only. Inline errors.
interface WarehouseData {
    id: number;
    name: string;
    branch_id: number;
    branch_name: string | null;
    warehouse_type: string;
    supplier_id: number | null;
    supplier_name: string | null;
    status: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    warehouse: WarehouseData;
    suppliers: { id: number; name: string }[];
}>();

const form = useForm({
    name: props.warehouse.name,
    warehouse_type: props.warehouse.warehouse_type,
    supplier_id: props.warehouse.supplier_id,
});

function submit(): void {
    form.transform((data) => ({
        ...data,
        supplier_id: data.warehouse_type === "consignment" ? data.supplier_id : null,
    })).put(`/businesses/${props.business.id}/warehouses/${props.warehouse.id}`);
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
                    <span
                        v-if="form.errors.name"
                        class="mt-1 block text-sm font-normal text-red-600"
                    >
                        {{ form.errors.name }}
                    </span>
                </label>

                <p class="text-sm text-slate-700">
                    {{ $t("warehouses.branch") }}:
                    <span class="font-medium">{{ props.warehouse.branch_name ?? "—" }}</span>
                </p>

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
                        <option value="consignment">
                            {{ $t("warehouses.types.consignment") }}
                        </option>
                    </select>
                    <span
                        v-if="form.errors.warehouse_type"
                        class="mt-1 block text-sm font-normal text-red-600"
                    >
                        {{ form.errors.warehouse_type }}
                    </span>
                </label>

                <label
                    v-if="form.warehouse_type === 'consignment'"
                    class="block text-sm font-medium text-slate-700"
                >
                    {{ $t("warehouses.supplier") }}
                    <select
                        v-model="form.supplier_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option :value="null" disabled>
                            {{ $t("warehouses.choose_supplier") }}
                        </option>
                        <option
                            v-for="supplier in props.suppliers"
                            :key="supplier.id"
                            :value="supplier.id"
                        >
                            {{ supplier.name }}
                        </option>
                    </select>
                    <span
                        v-if="form.errors.supplier_id"
                        class="mt-1 block text-sm font-normal text-red-600"
                    >
                        {{ form.errors.supplier_id }}
                    </span>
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
