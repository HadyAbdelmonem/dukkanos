<script setup lang="ts">
import { ref } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Accounting periods (F4.3): the monthly periods
// of a fiscal year, generated from the business
// settings' fiscal-year start, plus explicit
// close/reopen.
type Period = {
    id: number;
    fiscal_year: string;
    period_start: string;
    period_end: string;
    status: string;
};

const props = defineProps<{
    business: { id: number; name: string };
    periods: Period[];
}>();

const form = useForm({
    fiscal_year: new Date().getFullYear(),
});

// Reopen reason per closed period (F11.2/E11.6):
// the reason is mandatory and stored in the audit
// row. The year-end close button shows on the last
// period of each fiscal year while it is open.
const reopenReasons = ref<Record<number, string>>({});
const reopenForms = ref<Record<number, boolean>>({});

function isLastOfYear(period: Period): boolean {
    return !props.periods.some(
        (p) => p.fiscal_year === period.fiscal_year && p.period_start > period.period_start,
    );
}

function askReopen(periodId: number): void {
    reopenForms.value = { ...reopenForms.value, [periodId]: true };
}

function reopen(periodId: number): void {
    router.patch(
        `/businesses/${props.business.id}/accounting/periods/${periodId}/reopen`,
        { reason: reopenReasons.value[periodId] ?? "" },
        { preserveScroll: true },
    );
}

function yearEndClose(periodId: number): void {
    router.post(
        `/businesses/${props.business.id}/accounting/periods/${periodId}/year-end-close`,
        {},
        { preserveScroll: true },
    );
}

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
                <button
                    v-if="period.status === 'open' && isLastOfYear(period)"
                    type="button"
                    @click="yearEndClose(period.id)"
                >
                    {{ $t("accounting.year_end_close") }}
                </button>
                <template v-if="period.status !== 'open'">
                    <button
                        v-if="!reopenForms[period.id]"
                        type="button"
                        @click="askReopen(period.id)"
                    >
                        {{ $t("accounting.period_open") }}
                    </button>
                    <span v-else>
                        <label>
                            {{ $t("accounting.reopen_reason") }}
                            <input v-model="reopenReasons[period.id]" type="text" required />
                        </label>
                        <button type="button" @click="reopen(period.id)">
                            {{ $t("accounting.period_open") }}
                        </button>
                    </span>
                </template>
            </li>
        </ul>
    </AppLayout>
</template>
