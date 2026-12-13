<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Create a warehouse (F6.1, Batch C): name, branch, type
// including consignment with its supplier, inline errors.
const props = defineProps<{
    business: { id: number; name: string };
    branches: { id: number; name_ar: string }[];
    canCreateBranch: boolean;
    suppliers: { id: number; name: string }[];
}>();

const form = useForm({
    name: "",
    branch_id: props.branches[0]?.id ?? 0,
    warehouse_type: "sellable",
    supplier_id: null as number | null,
});

function submit(): void {
    if (props.branches.length === 0) return;

    form.transform((data) => ({
        ...data,
        supplier_id: data.warehouse_type === "consignment" ? data.supplier_id : null,
    })).post(`/businesses/${props.business.id}/warehouses`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("warehouses.create_warehouse") }}</h1>
            </div>

            <div
                v-if="props.branches.length === 0"
                class="rounded-xl border border-slate-200 bg-white p-4"
                role="status"
            >
                <p>{{ $t("warehouses.no_branch_for_warehouse") }}</p>
                <a
                    v-if="props.canCreateBranch"
                    :href="`/businesses/${props.business.id}/branches/create`"
                    class="mt-2 inline-block font-medium underline"
                    >{{ $t("business.create_branch") }}</a
                >
            </div>

            <form
                v-else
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

                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("warehouses.branch") }}
                    <select
                        v-model="form.branch_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="branch in props.branches"
                            :key="branch.id"
                            :value="branch.id"
                        >
                            {{ branch.name_ar }}
                        </option>
                    </select>
                    <span
                        v-if="form.errors.branch_id"
                        class="mt-1 block text-sm font-normal text-red-600"
                    >
                        {{ form.errors.branch_id }}
                    </span>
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
