<script setup lang="ts">
import { computed, reactive } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EstimateBadge from "../../../Components/EstimateBadge.vue";

// Suggested purchase list (F7.8):
// the live suggestions grouped by
// default supplier, one click per
// group creates a draft purchase
// order. The quantities are editable
// before clicking — the quantities
// sent are the ones ordered.
const props = defineProps<{
    business: { id: number; name: string };
    suggestions: {
        product_id: number;
        product_name: string;
        sku: string;
        on_hand: string;
        minimum_stock: string;
        velocity_per_day: string;
        run_out_days: string | null;
        suggested_quantity: string;
        unit_cost: string;
        reasons: string[];
        supplier_id: number | null;
        supplier_name: string | null;
    }[];
    suppliers: { id: number; name: string }[];
    canManage: boolean;
}>();

const quantities = reactive<Record<number, string>>({});
const chosenSupplier = reactive<Record<string, number>>({});

props.suggestions.forEach((suggestion) => {
    quantities[suggestion.product_id] = suggestion.suggested_quantity;
});

const groups = computed(() => {
    const map = new Map<string, typeof props.suggestions>();
    props.suggestions.forEach((suggestion) => {
        const key = suggestion.supplier_id !== null ? String(suggestion.supplier_id) : "none";
        const group = map.get(key) ?? [];
        group.push(suggestion);
        map.set(key, group);
    });
    return [...map.entries()];
});

function groupName(key: string): string {
    if (key === "none") return "—";
    return props.suggestions.find((s) => String(s.supplier_id) === key)?.supplier_name ?? "—";
}

function createOrder(key: string): void {
    const group = groups.value.find(([groupKey]) => groupKey === key)?.[1] ?? [];
    const supplierId =
        key === "none" ? (chosenSupplier[key] ?? props.suppliers[0]?.id ?? 0) : Number(key);
    useForm({
        supplier_id: supplierId,
        items: group.map((suggestion) => ({
            product_id: suggestion.product_id,
            quantity: quantities[suggestion.product_id] ?? suggestion.suggested_quantity,
        })),
    }).post(`/businesses/${props.business.id}/purchasing/suggested/orders`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("purchasing.suggested_purchases") }}</h1>
                <EstimateBadge :reason="$t('estimates.suggested_live')" />
            </div>

            <div
                v-if="props.suggestions.length === 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm"
            >
                {{ $t("purchasing.no_suggestions") }}
            </div>

            <div
                v-for="[key, group] in groups"
                :key="key"
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">
                    {{ key === "none" ? $t("purchasing.no_supplier") : groupName(key) }}
                </h2>

                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.product") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.on_hand") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.minimum_stock") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.velocity_per_day") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.run_out_days") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.suggested_quantity") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.reason") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="suggestion in group"
                                :key="suggestion.product_id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">
                                    {{ suggestion.product_name }} ({{ suggestion.sku }})
                                </td>
                                <td class="px-4 py-2">{{ suggestion.on_hand }}</td>
                                <td class="px-4 py-2">{{ suggestion.minimum_stock }}</td>
                                <td class="px-4 py-2">{{ suggestion.velocity_per_day }}</td>
                                <td class="px-4 py-2">{{ suggestion.run_out_days ?? "—" }}</td>
                                <td class="px-4 py-2">
                                    <label class="sr-only" :for="`qty-${suggestion.product_id}`">
                                        {{ $t("purchasing.suggested_quantity") }}
                                    </label>
                                    <input
                                        :id="`qty-${suggestion.product_id}`"
                                        v-model="quantities[suggestion.product_id]"
                                        type="text"
                                        inputmode="decimal"
                                        class="w-24 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    />
                                </td>
                                <td class="px-4 py-2">
                                    {{
                                        suggestion.reasons
                                            .map((reason) => $t(`purchasing.${reason}`))
                                            .join("، ")
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="props.canManage" class="flex flex-wrap items-end gap-2">
                    <div v-if="key === 'none'">
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("purchasing.supplier") }}
                        </label>
                        <select
                            v-model="chosenSupplier[key]"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option
                                v-for="supplier in props.suppliers"
                                :key="supplier.id"
                                :value="supplier.id"
                            >
                                {{ supplier.name }}
                            </option>
                        </select>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                        @click="createOrder(key)"
                    >
                        {{ $t("purchasing.create_order") }}
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
