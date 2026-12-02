<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// One warehouse's stock ledger (F6.2):
// the movements, newest first, with a
// reversal button for each.
interface MovementRow {
    id: number;
    product_id: number;
    movement_type: string;
    source_type: string;
    source_number: string | null;
    base_quantity: string;
    unit_cost: string;
    created_at: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    warehouse: { id: number; name: string };
    movements: { data: MovementRow[] };
    canManage: boolean;
}>();

function reverse(movement: MovementRow): void {
    useForm({}).post(`/businesses/${props.business.id}/stock-movements/${movement.id}/reverse`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <h1 class="text-2xl font-bold">
                {{ $t("stock.movements") }} — {{ props.warehouse.name }}
            </h1>

            <ul class="flex flex-col gap-2">
                <li
                    v-for="movement in props.movements.data"
                    :key="movement.id"
                    class="flex items-center justify-between gap-2"
                >
                    <span>
                        {{ $t(`stock.movement_types.${movement.movement_type}`) }} —
                        {{ movement.base_quantity }}
                    </span>
                    <button
                        v-if="props.canManage"
                        type="button"
                        class="rounded border px-2 py-1"
                        @click="reverse(movement)"
                    >
                        {{ $t("app.actions.reverse") }}
                    </button>
                </li>
            </ul>

            <Link
                :href="`/businesses/${props.business.id}/warehouses/${props.warehouse.id}/balances`"
            >
                {{ $t("stock.balances") }}
            </Link>
        </div>
    </AppLayout>
</template>
