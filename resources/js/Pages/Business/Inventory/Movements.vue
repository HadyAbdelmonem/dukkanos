<script setup lang="ts">
import { ref } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ListFilters from "../../../Components/ListFilters.vue";
import Pagination from "../../../Components/Pagination.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";

// One warehouse's stock ledger (F6.2):
// product, source document, unit cost and
// date per movement, with search/filter,
// pagination and confirm-before-reverse.
interface MovementRow {
    id: number;
    product_id: number;
    product: { id: number; name_ar: string; sku: string } | null;
    variant: { id: number; name: string; sku: string } | null;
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
    movements: {
        data: MovementRow[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    movementTypes: string[];
    filters: {
        search: string | null;
        movement_type: string | null;
        date_from: string | null;
        date_to: string | null;
    };
    canManage: boolean;
}>();

const pendingReverse = ref<MovementRow | null>(null);

function confirmReverse(): void {
    const movement = pendingReverse.value;
    pendingReverse.value = null;
    if (movement !== null) {
        useForm({}).post(`/businesses/${props.business.id}/stock-movements/${movement.id}/reverse`);
    }
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <h1 class="text-2xl font-bold">
                {{ $t("stock.movements") }} — {{ props.warehouse.name }}
            </h1>

            <ListFilters
                :filters="props.filters"
                :extra-select="{
                    name: 'movement_type',
                    labelKey: 'stock.movement_type',
                    value: props.filters.movement_type,
                    options: props.movementTypes.map((type) => ({
                        value: type,
                        labelKey: `stock.movement_types.${type}`,
                    })),
                }"
                status-prefix="stock.statuses"
                lang-prefix="stock"
                :clear-href="`/businesses/${props.business.id}/warehouses/${props.warehouse.id}/movements`"
            />

            <p
                v-if="props.movements.data.length === 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500"
            >
                {{ $t("stock.no_results") }}
            </p>
            <ul v-else class="flex flex-col gap-2">
                <li
                    v-for="movement in props.movements.data"
                    :key="movement.id"
                    class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2"
                >
                    <span class="text-sm font-medium">
                        {{ movement.product?.name_ar ?? "—" }}
                        <span v-if="movement.variant">— {{ movement.variant.name }}</span>
                        ({{ $t("stock.sku") }}: {{ movement.product?.sku ?? "—" }}) —
                        {{ $t(`stock.movement_types.${movement.movement_type}`) }} —
                        {{ movement.base_quantity }} — {{ $t("stock.document") }}:
                        {{ movement.source_number ?? "—" }} — {{ $t("stock.unit_cost") }}:
                        {{ movement.unit_cost }} — {{ $t("stock.date") }}:
                        {{ movement.created_at?.slice(0, 10) ?? "—" }}
                    </span>
                    <button
                        v-if="props.canManage"
                        type="button"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="pendingReverse = movement"
                    >
                        {{ $t("app.actions.reverse") }}
                    </button>
                </li>
            </ul>

            <Pagination :links="props.movements.links" />

            <Link
                :href="`/businesses/${props.business.id}/warehouses/${props.warehouse.id}/balances`"
                class="text-sm font-medium text-cyan-700 hover:underline"
            >
                {{ $t("stock.balances") }}
            </Link>

            <ConfirmDialog
                :open="pendingReverse !== null"
                :title="$t('stock.confirm_reverse_title')"
                :message="$t('stock.confirm_reverse_message')"
                :confirm-label="$t('app.actions.reverse')"
                @confirm="confirmReverse"
                @cancel="pendingReverse = null"
            />
        </div>
    </AppLayout>
</template>
