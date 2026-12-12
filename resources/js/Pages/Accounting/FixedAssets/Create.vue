<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import { money } from "../../../utils/format";
import { computed } from "vue";
import FieldError from "../../../Components/FieldError.vue";
import SearchSelect from "../../../Components/SearchSelect.vue";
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

// Display-only straight-line preview, mirroring the server
// service: (cost - salvage) / life, 4dp. The server
// recomputes on save; the last month takes the remainder.
const monthlyPreview = computed<number | null>(() => {
    const cost = Number(form.cost);
    const salvage = Number(form.salvage_value || 0);
    const life = Number(form.useful_life_months);
    if (!Number.isFinite(cost) || !Number.isFinite(salvage) || !Number.isFinite(life)) {
        return null;
    }
    if (cost <= 0 || salvage < 0 || salvage >= cost || life < 1) {
        return null;
    }
    return (cost - salvage) / life;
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
                    <FieldError :message="form.errors.category" />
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
                        {{ $date(form.errors.acquisition_date) }}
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
                        <FieldError :message="form.errors.salvage_value" />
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
                        <FieldError :message="form.errors.useful_life_months" />
                    </div>
                </div>

                <div
                    v-if="monthlyPreview !== null"
                    class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm"
                >
                    <span class="font-medium">
                        {{ $t("fixed_assets.monthly_depreciation_preview") }}:
                        {{ money(monthlyPreview, null) }}
                    </span>
                    <p class="mt-1 text-slate-500">
                        {{ $t("fixed_assets.monthly_depreciation_hint") }}
                    </p>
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
                    <FieldError :message="form.errors.payment" />
                </div>

                <div v-if="form.payment === 'cash'">
                    <label for="cash_account_id" class="block text-sm font-medium text-slate-700">
                        {{ $t("fixed_assets.cash_account") }}
                    </label>
                    <SearchSelect
                        id="cash_account_id"
                        v-model="form.cash_account_id"
                        :options="
                            props.cashAccounts.map((account) => ({
                                id: account.id,
                                label: account.name_ar,
                            }))
                        "
                    />
                    <FieldError :message="form.errors.cash_account_id" />
                </div>

                <div v-if="form.payment === 'credit'">
                    <label for="supplier_id" class="block text-sm font-medium text-slate-700">
                        {{ $t("fixed_assets.supplier") }}
                    </label>
                    <SearchSelect
                        id="supplier_id"
                        v-model="form.supplier_id"
                        :options="
                            props.suppliers.map((supplier) => ({
                                id: supplier.id,
                                label: supplier.name,
                            }))
                        "
                    />
                    <FieldError :message="form.errors.supplier_id" />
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
                    <FieldError :message="form.errors.notes" />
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
