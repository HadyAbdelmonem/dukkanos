<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// VAT basics (F3.9): tax rates with effective dates +
// the business VAT settings. A rate is never edited in
// place — creating a new rate closes the previous
// open-ended one, so posted documents never change.
// No rate is seeded: the owner adds one only after
// verifying the current official rules with an
// accountant.
interface TaxRateRow {
    id: number;
    name: string;
    rate: string;
    effective_from: string;
    effective_to: string | null;
    is_active: boolean;
}

const props = defineProps<{
    business: { id: number; name: string };
    settings: {
        vat_enabled: boolean;
        default_tax_class: string;
        tax_inclusive: boolean;
    };
    taxClasses: string[];
    rates: TaxRateRow[];
    hasRates: boolean;
}>();

const rateForm = useForm({
    name: "",
    rate: "",
    effective_from: "",
});

const settingsForm = useForm({
    vat_enabled: props.settings.vat_enabled,
    default_tax_class: props.settings.default_tax_class,
    tax_inclusive: props.settings.tax_inclusive,
});

function submitRate(): void {
    rateForm.post(`/businesses/${props.business.id}/catalog/tax/rates`, { preserveScroll: true });
}

function deactivate(rateId: number): void {
    router.post(
        `/businesses/${props.business.id}/catalog/tax/rates/${rateId}/deactivate`,
        {},
        { preserveScroll: true },
    );
}

function submitSettings(): void {
    settingsForm.patch(`/businesses/${props.business.id}/catalog/tax/settings`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("catalog.tax") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="submitSettings"
            >
                <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                    <input
                        v-model="settingsForm.vat_enabled"
                        type="checkbox"
                        class="h-4 w-4 rounded border-slate-300"
                    />
                    {{ $t("catalog.vat_enabled") }}
                </label>
                <div>
                    <label for="default_tax_class" class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.tax_class") }}
                    </label>
                    <select
                        id="default_tax_class"
                        v-model="settingsForm.default_tax_class"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option v-for="taxClass in taxClasses" :key="taxClass" :value="taxClass">
                            {{ $t(`catalog.tax_class_${taxClass}`) }}
                        </option>
                    </select>
                </div>
                <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                    <input
                        v-model="settingsForm.tax_inclusive"
                        type="checkbox"
                        class="h-4 w-4 rounded border-slate-300"
                    />
                    {{ $t("catalog.tax_inclusive") }}
                </label>
                <p v-if="settingsForm.errors.vat_enabled" class="text-sm text-red-600">
                    {{ settingsForm.errors.vat_enabled }}
                </p>
                <p v-if="settingsForm.errors.default_tax_class" class="text-sm text-red-600">
                    {{ settingsForm.errors.default_tax_class }}
                </p>
                <p v-if="settingsForm.errors.tax_inclusive" class="text-sm text-red-600">
                    {{ settingsForm.errors.tax_inclusive }}
                </p>
                <button
                    type="submit"
                    :disabled="settingsForm.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("app.actions.save") }}
                </button>
            </form>

            <h2 class="text-base font-semibold">{{ $t("catalog.tax_rates") }}</h2>
            <EmptyState v-if="!hasRates" :title="$t('catalog.tax_no_rates')" />
            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="rate in rates"
                    :key="rate.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >
                    <div class="flex items-center justify-between gap-4">
                        <span>
                            {{ rate.name }} — {{ rate.rate }}% — {{ rate.effective_from }}
                            <span v-if="rate.effective_to">— {{ rate.effective_to }}</span>
                            <span
                                :class="
                                    rate.is_active
                                        ? 'rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800'
                                        : 'rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700'
                                "
                            >
                                {{
                                    rate.is_active
                                        ? $t("catalog.active")
                                        : $t("catalog.tax_inactive")
                                }}
                            </span>
                        </span>
                        <button
                            v-if="rate.is_active"
                            type="button"
                            class="shrink-0 rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                            @click="deactivate(rate.id)"
                        >
                            {{ $t("catalog.tax_deactivate") }}
                        </button>
                    </div>
                </li>
            </ul>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="submitRate"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="rate_name" class="block text-sm font-medium text-slate-700">
                            {{ $t("catalog.name_ar") }}
                        </label>
                        <input
                            id="rate_name"
                            v-model="rateForm.name"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label for="rate_value" class="block text-sm font-medium text-slate-700">
                            {{ $t("catalog.tax_rate") }}
                        </label>
                        <input
                            id="rate_value"
                            v-model="rateForm.rate"
                            type="number"
                            step="0.01"
                            min="0"
                            max="100"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label
                            for="effective_from"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("fx.effective_from") }}
                        </label>
                        <input
                            id="effective_from"
                            v-model="rateForm.effective_from"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                </div>
                <p v-if="rateForm.errors.name" class="text-sm text-red-600">
                    {{ rateForm.errors.name }}
                </p>
                <p v-if="rateForm.errors.rate" class="text-sm text-red-600">
                    {{ rateForm.errors.rate }}
                </p>
                <p v-if="rateForm.errors.effective_from" class="text-sm text-red-600">
                    {{ rateForm.errors.effective_from }}
                </p>
                <button
                    type="submit"
                    :disabled="rateForm.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("app.create") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
