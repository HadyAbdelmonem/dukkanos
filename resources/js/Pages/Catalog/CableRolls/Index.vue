<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Cable rolls (F3.12): one row per physical roll,
// filterable by product and status.
const props = defineProps<{
    business: { id: number; name: string };
    rolls: {
        data: {
            id: number;
            roll_code: string;
            barcode: string | null;
            product_name: string;
            product_sku: string;
            original_length_m: string;
            remaining_length_m: string;
            cost_per_meter: string;
            status: string;
        }[];
    };
    products: { id: number; name_ar: string; sku: string }[];
    statuses: string[];
    filters: { product_id: string | null; status: string | null };
}>();
</script>

<template>
    <AppLayout>
        <h1>{{ $t("catalog.cable_rolls") }}</h1>

        <form method="get">
            <label>
                {{ $t("catalog.product") }}
                <select name="product_id">
                    <option value="">{{ $t("app.all") }}</option>
                    <option
                        v-for="product in props.products"
                        :key="product.id"
                        :value="product.id"
                        :selected="String(product.id) === props.filters.product_id"
                    >
                        {{ product.name_ar }} ({{ product.sku }})
                    </option>
                </select>
            </label>
            <label>
                {{ $t("catalog.roll_status") }}
                <select name="status">
                    <option value="">{{ $t("app.all") }}</option>
                    <option
                        v-for="status in props.statuses"
                        :key="status"
                        :value="status"
                        :selected="status === props.filters.status"
                    >
                        {{ $t(`catalog.roll_status_${status}`) }}
                    </option>
                </select>
            </label>
            <button type="submit">{{ $t("app.actions.filter") }}</button>
        </form>

        <Link :href="`/businesses/${props.business.id}/catalog/cable-rolls/create`">
            {{ $t("catalog.cable_roll") }}
        </Link>

        <ul>
            <li v-for="roll in props.rolls.data" :key="roll.id">
                <Link :href="`/businesses/${props.business.id}/catalog/cable-rolls/${roll.id}`">
                    {{ roll.roll_code }}
                </Link>
                — {{ roll.product_name }} — {{ roll.remaining_length_m }} /
                {{ roll.original_length_m }} م —
                {{ $t(`catalog.roll_status_${roll.status}`) }}
            </li>
        </ul>
    </AppLayout>
</template>
