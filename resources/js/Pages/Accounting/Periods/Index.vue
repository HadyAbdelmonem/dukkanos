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
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("accounting.accounting_periods") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="generate"
            >
                <div>
                    <label for="fiscal_year" class="block text-sm font-medium text-slate-700">
                        {{ $t("accounting.period_fiscal_year") }}
                    </label>
                    <input
                        id="fiscal_year"
                        v-model.number="form.fiscal_year"
                        type="number"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <div v-if="form.errors.fiscal_year" class="mt-1 text-sm text-red-600">
                        {{ form.errors.fiscal_year }}
                    </div>
                </div>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("accounting.period_generate") }}
                </button>
            </form>

            <ul class="flex flex-col gap-2">
                <li
                    v-for="period in props.periods"
                    :key="period.id"
                    class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >
                    <span>
                        {{ period.fiscal_year }} — {{ period.period_start }} →
                        {{ period.period_end }} —
                        {{
                            period.status === "open"
                                ? $t("accounting.period_open")
                                : $t("accounting.period_closed")
                        }}
                    </span>
                    <span class="flex flex-wrap items-center gap-2">
                        <button
                            v-if="period.status === 'open'"
                            type="button"
                            class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="close(period.id)"
                        >
                            {{ $t("accounting.period_closed") }}
                        </button>
                        <button
                            v-if="period.status === 'open' && isLastOfYear(period)"
                            type="button"
                            class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="yearEndClose(period.id)"
                        >
                            {{ $t("accounting.year_end_close") }}
                        </button>
                        <template v-if="period.status !== 'open'">
                            <button
                                v-if="!reopenForms[period.id]"
                                type="button"
                                class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="askReopen(period.id)"
                            >
                                {{ $t("accounting.period_open") }}
                            </button>
                            <span v-else class="flex flex-wrap items-center gap-2">
                                <label
                                    class="flex flex-wrap items-center gap-2 text-sm font-medium text-slate-700"
                                >
                                    {{ $t("accounting.reopen_reason") }}
                                    <input
                                        v-model="reopenReasons[period.id]"
                                        type="text"
                                        required
                                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm sm:w-56"
                                    />
                                </label>
                                <button
                                    type="button"
                                    class="rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-slate-800"
                                    @click="reopen(period.id)"
                                >
                                    {{ $t("accounting.period_open") }}
                                </button>
                            </span>
                        </template>
                    </span>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
