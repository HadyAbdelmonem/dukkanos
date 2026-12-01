<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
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

function submitSettings(): void {
    settingsForm.patch(`/businesses/${props.business.id}/catalog/tax/settings`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <AppLayout>
        <h1>{{ $t("catalog.tax") }}</h1>

        <form @submit.prevent="submitSettings">
            <label>
                <input v-model="settingsForm.vat_enabled" type="checkbox" />
                {{ $t("catalog.vat_enabled") }}
            </label>
            <label>
                {{ $t("catalog.tax_class") }}
                <select v-model="settingsForm.default_tax_class">
                    <option v-for="taxClass in taxClasses" :key="taxClass" :value="taxClass">
                        {{ $t(`catalog.tax_class_${taxClass}`) }}
                    </option>
                </select>
            </label>
            <label>
                <input v-model="settingsForm.tax_inclusive" type="checkbox" />
                {{ $t("catalog.tax_inclusive") }}
            </label>
            <button type="submit" :disabled="settingsForm.processing">
                {{ $t("app.actions.save") }}
            </button>
        </form>

        <h2>{{ $t("catalog.tax_rates") }}</h2>
        <EmptyState v-if="!hasRates" :title="$t('catalog.tax_no_rates')" />
        <ul v-else>
            <li v-for="rate in rates" :key="rate.id">
                {{ rate.name }} — {{ rate.rate }}% —
                {{ rate.effective_from }}
                <span v-if="rate.effective_to">— {{ rate.effective_to }}</span>
            </li>
        </ul>

        <form @submit.prevent="submitRate">
            <label>
                {{ $t("catalog.name_ar") }}
                <input v-model="rateForm.name" type="text" />
            </label>
            <label>
                {{ $t("catalog.tax_rate") }}
                <input v-model="rateForm.rate" type="number" step="0.01" min="0" max="100" />
            </label>
            <label>
                <input v-model="rateForm.effective_from" type="date" />
            </label>
            <button type="submit" :disabled="rateForm.processing">
                {{ $t("app.create") }}
            </button>
        </form>
    </AppLayout>
</template>
