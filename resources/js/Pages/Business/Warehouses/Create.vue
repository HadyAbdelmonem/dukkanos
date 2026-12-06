<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Create a warehouse (F6.1): name, branch,
// type (sellable / quarantine / damaged /
// in-transit — consignment arrives in Phase 15).
const props = defineProps<{
    business: { id: number; name: string };
    branches: { id: number; name_ar: string }[];
}>();

const form = useForm({
    name: "",
    branch_id: props.branches[0]?.id ?? 0,
    warehouse_type: "sellable",
});

function submit(): void {
    form.post(`/businesses/${props.business.id}/warehouses`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("warehouses.create_warehouse") }}</h1>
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
