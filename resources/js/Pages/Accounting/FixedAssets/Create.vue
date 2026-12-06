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
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("fixed_assets.add_asset") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="
                    form.post(`/businesses/${props.business.id}/accounting/fixed-assets`)
                "
            >
                <div>
                    <label for="name" class="block text-sm font-medium text-slate-700">
                        {{ $t("fixed_assets.name") }}
                    </label>
                    <input
                        id="name"
                        v-model="form.name"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span v-if="form.errors.name" class="mt-1 text-sm text-red-600">
                        {{ form.errors.name }}
                    </span>
                </div>

                <div>
                    <label for="category" class="block text-sm font-medium text-slate-700">
                        {{ $t("fixed_assets.category") }}
                    </label>
                    <select
                        id="category"
                        v-model="form.category"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="category in props.categories"
                            :key="category"
                            :value="category"
                        >
                            {{ $t(`fixed_assets.category_${category}`) }}
                        </option>
                    </select>
                </div>

                <div>
                    <label for="acquisition_date" class="block text-sm font-medium text-slate-700">
                        {{ $t("fixed_assets.acquisition_date") }}
                    </label>
                    <input
                        id="acquisition_date"
                        v-model="form.acquisition_date"
                        type="date"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span v-if="form.errors.acquisition_date" class="mt-1 text-sm text-red-600">
                        {{ form.errors.acquisition_date }}
                    </span>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <label for="cost" class="block text-sm font-medium text-slate-700">
                            {{ $t("fixed_assets.cost") }}
                        </label>
                        <input
                            id="cost"
                            v-model="form.cost"
                            type="number"
                            step="0.0001"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <span v-if="form.errors.cost" class="mt-1 text-sm text-red-600">
                            {{ form.errors.cost }}
                        </span>
                    </div>
                    <div>
                        <label for="salvage_value" class="block text-sm font-medium text-slate-700">
                            {{ $t("fixed_assets.salvage_value") }}
                        </label>
                        <input
                            id="salvage_value"
                            v-model="form.salvage_value"
                            type="number"
                            step="0.0001"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label
                            for="useful_life_months"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("fixed_assets.useful_life_months") }}
                        </label>
                        <input
                            id="useful_life_months"
                            v-model="form.useful_life_months"
                            type="number"
                            min="1"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                </div>

                <div>
                    <label for="payment" class="block text-sm font-medium text-slate-700">
                        {{ $t("fixed_assets.payment") }}
                    </label>
                    <select
                        id="payment"
                        v-model="form.payment"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="cash">{{ $t("fixed_assets.payment_cash") }}</option>
                        <option value="credit">{{ $t("fixed_assets.payment_credit") }}</option>
                    </select>
                </div>

                <div v-if="form.payment === 'cash'">
                    <label for="cash_account_id" class="block text-sm font-medium text-slate-700">
                        {{ $t("fixed_assets.cash_account") }}
                    </label>
                    <select
                        id="cash_account_id"
                        v-model="form.cash_account_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="account in props.cashAccounts"
                            :key="account.id"
                            :value="account.id"
                        >
                            {{ account.name_ar }}
                        </option>
                    </select>
                </div>

                <div v-if="form.payment === 'credit'">
                    <label for="supplier_id" class="block text-sm font-medium text-slate-700">
                        {{ $t("fixed_assets.supplier") }}
                    </label>
                    <select
                        id="supplier_id"
                        v-model="form.supplier_id"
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

                <div>
                    <label for="notes" class="block text-sm font-medium text-slate-700">
                        {{ $t("fixed_assets.notes") }}
                    </label>
                    <textarea
                        id="notes"
                        v-model="form.notes"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    ></textarea>
                </div>

                <button
                    type="submit"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    :disabled="form.processing"
                >
                    {{ $t("fixed_assets.add_asset") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
