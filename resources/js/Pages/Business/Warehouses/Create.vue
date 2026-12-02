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
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <h1 class="text-2xl font-bold">{{ $t("warehouses.create_warehouse") }}</h1>

            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <label class="flex flex-col gap-1">
                    {{ $t("warehouses.name") }}
                    <input v-model="form.name" type="text" class="rounded border p-2" />
                </label>

                <label class="flex flex-col gap-1">
                    {{ $t("warehouses.branch") }}
                    <select v-model="form.branch_id" class="rounded border p-2">
                        <option
                            v-for="branch in props.branches"
                            :key="branch.id"
                            :value="branch.id"
                        >
                            {{ branch.name_ar }}
                        </option>
                    </select>
                </label>

                <label class="flex flex-col gap-1">
                    {{ $t("warehouses.type") }}
                    <select v-model="form.warehouse_type" class="rounded border p-2">
                        <option value="sellable">{{ $t("warehouses.types.sellable") }}</option>
                        <option value="quarantine">{{ $t("warehouses.types.quarantine") }}</option>
                        <option value="damaged">{{ $t("warehouses.types.damaged") }}</option>
                        <option value="in_transit">{{ $t("warehouses.types.in_transit") }}</option>
                    </select>
                </label>

                <button type="submit" class="rounded bg-cyan-700 px-4 py-2 text-white">
                    {{ $t("app.actions.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
