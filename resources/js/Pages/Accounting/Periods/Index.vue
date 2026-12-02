<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Accounting periods (F4.3): the monthly periods
// of a fiscal year, generated from the business
// settings' fiscal-year start, plus explicit
// close/reopen.
const props = defineProps<{
    business: { id: number; name: string };
    periods: {
        id: number;
        fiscal_year: string;
        period_start: string;
        period_end: string;
        status: string;
    }[];
}>();

const form = useForm({
    fiscal_year: new Date().getFullYear(),
});

function generate(): void {
    form.post(`/businesses/${props.business.id}/accounting/periods/generate`, {
        preserveScroll: true,
    });
}

function close(periodId: number): void {
    router.patch(
        `/businesses/${props.business.id}/accounting/periods/${periodId}/close`,
        {},
        { preserveScroll: true },
    );
}

function reopen(periodId: number): void {
    router.patch(
        `/businesses/${props.business.id}/accounting/periods/${periodId}/reopen`,
        {},
        { preserveScroll: true },
    );
}
</script>

<template>
    <AppLayout>
        <h1>{{ $t("accounting.accounting_periods") }}</h1>

        <form @submit.prevent="generate">
            <label>
                {{ $t("accounting.period_fiscal_year") }}
                <input v-model.number="form.fiscal_year" type="number" required />
            </label>
            <div v-if="form.errors.fiscal_year">{{ form.errors.fiscal_year }}</div>
            <button type="submit" :disabled="form.processing">
                {{ $t("accounting.period_generate") }}
            </button>
        </form>

        <ul>
            <li v-for="period in props.periods" :key="period.id">
                {{ period.fiscal_year }} — {{ period.period_start }} → {{ period.period_end }} —
                {{
                    period.status === "open"
                        ? $t("accounting.period_open")
                        : $t("accounting.period_closed")
                }}
                <button v-if="period.status === 'open'" type="button" @click="close(period.id)">
                    {{ $t("accounting.period_closed") }}
                </button>
                <button v-else type="button" @click="reopen(period.id)">
                    {{ $t("accounting.period_open") }}
                </button>
            </li>
        </ul>
    </AppLayout>
</template>
