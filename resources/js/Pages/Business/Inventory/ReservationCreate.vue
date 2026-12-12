<script setup lang="ts">
import { computed, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import InventoryProductPicker from "../../../Components/Inventory/InventoryProductPicker.vue";
import {
    balanceFor,
    type InventoryLookupProduct,
} from "../../../Components/Inventory/inventoryTypes";

// Stock reservation create form (F6.8, Batch C): live search
// with variant, available quantity shown, source fields the
// request already accepted, inline errors.
const props = defineProps<{
    business: { id: number; name: string };
    warehouses: { id: number; name: string }[];
}>();

const form = useForm({
    warehouse_id: props.warehouses[0]?.id ?? 0,
    product_id: 0,
    variant_id: null as number | null,
    quantity: "",
    source_type: "manual",
    source_number: "",
    expires_at: "",
    notes: "",
});

const selected = ref<InventoryLookupProduct | null>(null);
const exceedsAvailable = computed(() => {
    const balance = balanceFor(selected.value, form.warehouse_id, form.variant_id);
    const quantity = Number(form.quantity);
    return (
        selected.value !== null &&
        form.quantity !== "" &&
        Number.isFinite(quantity) &&
        quantity > Number(balance?.available ?? 0)
    );
});

function submit(): void {
    form.transform((data) => ({
        ...data,
        source_number: data.source_number === "" ? null : data.source_number,
        expires_at: data.expires_at === "" ? null : data.expires_at,
    })).post(`/businesses/${props.business.id}/inventory/reservations`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("stock.reservation") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="submit"
            >
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("stock.warehouse") }}
                    <select
                        v-model="form.warehouse_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="warehouse in props.warehouses"
                            :key="warehouse.id"
                            :value="warehouse.id"
                        >
                            {{ warehouse.name }}
                        </option>
                    </select>
                    <span
                        v-if="form.errors.warehouse_id"
                        class="mt-1 block text-sm font-normal text-red-600"
                    >
                        {{ form.errors.warehouse_id }}
                    </span>
                </label>
                <InventoryProductPicker
                    :business-id="props.business.id"
                    :product-id="form.product_id"
                    :variant-id="form.variant_id"
                    :warehouse-id="form.warehouse_id"
                    :error="form.errors.product_id"
                    :variant-error="form.errors.variant_id"
                    @update:product-id="form.product_id = $event"
                    @update:variant-id="form.variant_id = $event"
                    @select="selected = $event"
                />
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("stock.quantity") }}
                    <input
                        v-model="form.quantity"
                        type="text"
                        inputmode="decimal"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span
                        v-if="exceedsAvailable"
                        class="mt-1 block text-sm font-normal text-red-600"
                    >
                        {{ $t("stock.quantity_exceeds_available") }}
                    </span>
                    <span
                        v-if="form.errors.quantity"
                        class="mt-1 block text-sm font-normal text-red-600"
                    >
                        {{ form.errors.quantity }}
                    </span>
                </label>
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("stock.source_type") }}
                    <input
                        v-model="form.source_type"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span
                        v-if="form.errors.source_type"
                        class="mt-1 block text-sm font-normal text-red-600"
                    >
                        {{ form.errors.source_type }}
                    </span>
                </label>
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("stock.source_number") }}
                    <input
                        v-model="form.source_number"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span class="mt-1 block text-sm font-normal text-slate-500">
                        {{ $t("stock.source_hint") }}
                    </span>
                    <span
                        v-if="form.errors.source_number"
                        class="mt-1 block text-sm font-normal text-red-600"
                    >
                        {{ form.errors.source_number }}
                    </span>
                </label>
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("stock.expires_at") }}
                    <input
                        v-model="form.expires_at"
                        type="datetime-local"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span
                        v-if="form.errors.expires_at"
                        class="mt-1 block text-sm font-normal text-red-600"
                    >
                        {{ $datetime(form.errors.expires_at) }}
                    </span>
                </label>
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("app.notes") }}
                    <textarea
                        v-model="form.notes"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span
                        v-if="form.errors.notes"
                        class="mt-1 block text-sm font-normal text-red-600"
                    >
                        {{ form.errors.notes }}
                    </span>
                </label>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("app.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
