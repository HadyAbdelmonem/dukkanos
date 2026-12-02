<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Stock adjustment create form (F6.4):
// warehouse + product + signed quantity
// + reason + notes.
const props = defineProps<{
    business: { id: number; name: string };
    warehouses: { id: number; name: string }[];
    reasons: string[];
}>();

const form = useForm({
    warehouse_id: props.warehouses[0]?.id ?? 0,
    product_id: 0,
    variant_id: null as number | null,
    quantity: "0",
    reason: props.reasons[0] ?? "other",
    notes: "",
});

function submit(): void {
    form.post(`/businesses/${props.business.id}/inventory/adjustments`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <h1 class="text-2xl font-bold">{{ $t("stock.adjustment") }}</h1>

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
                <input
                    v-model.number="form.product_id"
                    type="number"
                    min="1"
                    :placeholder="$t('stock.product')"
                    class="rounded border p-2"
                />
                <input
                    v-model="form.quantity"
                    type="text"
                    inputmode="decimal"
                    :placeholder="$t('stock.quantity')"
                    class="rounded border p-2"
                />
                <select v-model="form.reason" class="rounded border p-2">
                    <option v-for="reason in props.reasons" :key="reason" :value="reason">
                        {{ $t(`stock.reasons.${reason}`) }}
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
