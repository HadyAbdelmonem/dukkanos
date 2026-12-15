<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import Pagination from "../../../Components/Pagination.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Cable rolls (F3.12): one row per physical roll,
// filterable by product and status.
const props = defineProps<{
    business: { id: number; name: string };
    rolls: {
        links: { url: string | null; label: string; active: boolean }[];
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
    filters: { product_id: string | null; status: string | null; q: string | null };
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div
                class="flex items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("catalog.cable_rolls") }}</h1>
                <Link
                    :href="`/businesses/${props.business.id}/catalog/cable-rolls/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("catalog.cable_roll") }}
                </Link>
            </div>

            <form
                method="get"
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <label for="q" class="block text-sm font-medium text-slate-700">
                            {{ $t("app.actions.search") }}
                        </label>
                        <input
                            id="q"
                            name="q"
                            type="search"
                            :value="props.filters.q ?? ''"
                            :placeholder="$t('catalog.search_roll')"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label for="product_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("catalog.product") }}
                        </label>
                        <select
                            id="product_id"
                            name="product_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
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
                    </div>
                    <div>
                        <label for="status" class="block text-sm font-medium text-slate-700">
                            {{ $t("catalog.roll_status") }}
                        </label>
                        <select
                            id="status"
                            name="status"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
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
                    </div>
                </div>
                <button
                    type="submit"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("app.actions.filter") }}
                </button>
            </form>

            <EmptyState
                v-if="props.rolls.data.length === 0"
                :title="$t('catalog.no_cable_rolls')"
            />
            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="roll in props.rolls.data"
                    :key="roll.id"
                    class="flex items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >
                    <div>
                        <Link
                            :href="`/businesses/${props.business.id}/catalog/cable-rolls/${roll.id}`"
                            class="font-medium text-slate-900 hover:underline"
                        >
                            {{ roll.roll_code }}
                        </Link>
                        <span class="text-slate-500">
                            — {{ roll.product_name }} — {{ roll.remaining_length_m }} /
                            {{ roll.original_length_m }} م —
                            {{ $t(`catalog.roll_status_${roll.status}`) }}
                            <span v-if="roll.barcode">
                                — {{ $t("catalog.barcode") }}: {{ roll.barcode }}
                            </span>
                            — {{ $t("catalog.cost_per_meter") }}: {{ roll.cost_per_meter }}
                        </span>
                    </div>
                </li>
            </ul>
            <Pagination :links="props.rolls.links" />
        </div>
    </AppLayout>
</template>
