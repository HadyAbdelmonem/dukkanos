<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";

// One warehouse's on-hand balances (F6.2).
interface BalanceRow {
    id: number;
    product_id: number;
    variant_id: number | null;
    on_hand: string;
    reserved: string;
    average_cost: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    warehouse: { id: number; name: string };
    balances: { data: BalanceRow[] };
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <h1 class="text-2xl font-bold">
                {{ $t("stock.balances") }} — {{ props.warehouse.name }}
            </h1>

            <ul class="flex flex-col gap-3">
                <li
                    v-for="balance in props.balances.data"
                    :key="balance.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >
                    <span class="font-medium"
                        >{{ $t("stock.product") }} #{{ balance.product_id }}</span
                    >
                    <span class="text-slate-500">
                        — {{ $t("stock.on_hand") }}: {{ balance.on_hand }} —
                        {{ $t("stock.reserved") }}: {{ balance.reserved }} —
                        {{ $t("stock.average_cost") }}: {{ balance.average_cost }}
                    </span>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
