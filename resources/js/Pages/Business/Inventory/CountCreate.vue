<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Stock count create form (F6.6): the
// warehouse (the snapshot comes later,
// as its own step).
const props = defineProps<{
    business: { id: number; name: string };
    warehouses: { id: number; name: string }[];
}>();

const form = useForm({
    warehouse_id: props.warehouses[0]?.id ?? 0,
    notes: "",
});

function submit(): void {
    form.post(`/businesses/${props.business.id}/inventory/counts`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <h1 class="text-2xl font-bold">{{ $t("stock.count") }}</h1>

            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <select v-model="form.warehouse_id" class="rounded border p-2">
                    <option
                        v-for="warehouse in props.warehouses"
                        :key="warehouse.id"
                        :value="warehouse.id"
                    >
                        {{ warehouse.name }}
                    </option>
                </select>
                <textarea
                    v-model="form.notes"
                    :placeholder="$t('app.notes')"
                    class="rounded border p-2"
                />
                <button type="submit" class="rounded bg-cyan-700 px-4 py-2 text-white">
                    {{ $t("app.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
