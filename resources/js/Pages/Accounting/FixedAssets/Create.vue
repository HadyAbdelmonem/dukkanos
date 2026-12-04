<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Register a fixed asset (F11.5): the acquisition journal
// is posted by the server — paid from a cash account, or on
// credit from a supplier.
const props = defineProps<{
    business: { id: number; name: string };
    categories: string[];
    cashAccounts: { id: number; name_ar: string; type: string }[];
    suppliers: { id: number; name: string }[];
}>();

const form = useForm({
    name: "",
    category: "equipment",
    acquisition_date: "",
    cost: "",
    salvage_value: "0",
    useful_life_months: 12,
    payment: "cash",
    cash_account_id: null as number | null,
    supplier_id: null as number | null,
    notes: "",
});
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <h1 class="text-2xl font-bold">{{ $t("fixed_assets.add_asset") }}</h1>

            <form
                class="flex flex-col gap-4 rounded border p-4"
                @submit.prevent="
                    form.post(`/businesses/${props.business.id}/accounting/fixed-assets`)
                "
            >
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("fixed_assets.name") }}
                    <input v-model="form.name" type="text" class="rounded border px-2 py-1" />
                    <span v-if="form.errors.name" class="text-red-600">
                        {{ form.errors.name }}
                    </span>
                </label>

                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("fixed_assets.category") }}
                    <select v-model="form.category" class="rounded border px-2 py-1">
                        <option
                            v-for="category in props.categories"
                            :key="category"
                            :value="category"
                        >
                            {{ $t(`fixed_assets.category_${category}`) }}
                        </option>
                    </select>
                </label>

                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("fixed_assets.acquisition_date") }}
                    <input
                        v-model="form.acquisition_date"
                        type="date"
                        class="rounded border px-2 py-1"
                    />
                    <span v-if="form.errors.acquisition_date" class="text-red-600">
                        {{ form.errors.acquisition_date }}
                    </span>
                </label>

                <div class="grid grid-cols-3 gap-3">
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("fixed_assets.cost") }}
                        <input
                            v-model="form.cost"
                            type="number"
                            step="0.0001"
                            min="0"
                            class="rounded border px-2 py-1"
                        />
                        <span v-if="form.errors.cost" class="text-red-600">
                            {{ form.errors.cost }}
                        </span>
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("fixed_assets.salvage_value") }}
                        <input
                            v-model="form.salvage_value"
                            type="number"
                            step="0.0001"
                            min="0"
                            class="rounded border px-2 py-1"
                        />
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("fixed_assets.useful_life_months") }}
                        <input
                            v-model="form.useful_life_months"
                            type="number"
                            min="1"
                            class="rounded border px-2 py-1"
                        />
                    </label>
                </div>

                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("fixed_assets.payment") }}
                    <select v-model="form.payment" class="rounded border px-2 py-1">
                        <option value="cash">{{ $t("fixed_assets.payment_cash") }}</option>
                        <option value="credit">{{ $t("fixed_assets.payment_credit") }}</option>
                    </select>
                </label>

                <label v-if="form.payment === 'cash'" class="flex flex-col gap-1 text-sm">
                    {{ $t("fixed_assets.cash_account") }}
                    <select v-model="form.cash_account_id" class="rounded border px-2 py-1">
                        <option
                            v-for="account in props.cashAccounts"
                            :key="account.id"
                            :value="account.id"
                        >
                            {{ account.name_ar }}
                        </option>
                    </select>
                </label>

                <label v-if="form.payment === 'credit'" class="flex flex-col gap-1 text-sm">
                    {{ $t("fixed_assets.supplier") }}
                    <select v-model="form.supplier_id" class="rounded border px-2 py-1">
                        <option
                            v-for="supplier in props.suppliers"
                            :key="supplier.id"
                            :value="supplier.id"
                        >
                            {{ supplier.name }}
                        </option>
                    </select>
                </label>

                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("fixed_assets.notes") }}
                    <textarea v-model="form.notes" class="rounded border px-2 py-1" />
                </label>

                <button
                    type="submit"
                    class="rounded bg-cyan-600 px-4 py-2 text-sm font-semibold text-white"
                    :disabled="form.processing"
                >
                    {{ $t("fixed_assets.add_asset") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
