<script setup lang="ts">
import { computed, ref } from "vue";
import { router, useForm, usePage } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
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

const page = usePage<{ permissions?: string[] }>();
const canManage = computed(
    () =>
        page.props.permissions === undefined ||
        page.props.permissions.includes("accounting.manage"),
);

const yearFilter = ref("");
const years = computed(() => [...new Set(props.periods.map((p) => p.fiscal_year))]);
const filteredPeriods = computed(() =>
    yearFilter.value === ""
        ? props.periods
        : props.periods.filter((p) => p.fiscal_year === yearFilter.value),
);
const reopenErrors = ref<Record<number, string>>({});

function reopen(periodId: number): void {
    if (!confirm(trans("accounting.period_reopen_confirm"))) {
        return;
    }
    router.patch(
        `/businesses/${props.business.id}/accounting/periods/${periodId}/reopen`,
        { reason: reopenReasons.value[periodId] ?? "" },
        {
            preserveScroll: true,
            onError: (errors) => {
                reopenErrors.value = {
                    ...reopenErrors.value,
                    [periodId]: errors.reason ?? Object.values(errors)[0] ?? "",
                };
            },
        },
    );
}

function yearEndClose(periodId: number): void {
    if (!confirm(trans("accounting.year_end_confirm"))) {
        return;
    }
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
    if (!confirm(trans("accounting.period_close_confirm"))) {
        return;
    }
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
                novalidate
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
                    v-if="canManage"
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("accounting.period_generate") }}
                </button>
            </form>

            <label class="flex flex-col gap-1 text-sm">
                {{ $t("accounting.period_fiscal_year") }}
                <select
                    v-model="yearFilter"
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                >
                    <option value="">{{ $t("accounting.period_all_years") }}</option>
                    <option v-for="year in years" :key="year" :value="year">{{ year }}</option>
                </select>
            </label>

            <p
                v-if="filteredPeriods.length === 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500"
            >
                {{ $t("accounting.period_empty") }}
            </p>

            <ul class="flex flex-col gap-2">
                <li
                    v-for="period in filteredPeriods"
                    :key="period.id"
                    class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >
                    <span>
                        {{ period.fiscal_year }} — {{ $date(period.period_start) }} →
                        {{ $date(period.period_end) }} —
                        {{
                            period.status === "open"
                                ? $t("accounting.period_open")
                                : $t("accounting.period_closed")
                        }}
                    </span>
                    <span class="flex flex-wrap items-center gap-2">
                        <button
                            v-if="period.status === 'open' && canManage"
                            type="button"
                            class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="close(period.id)"
                        >
                            {{ $t("accounting.period_close_action") }}
                        </button>
                        <button
                            v-if="period.status === 'open' && isLastOfYear(period) && canManage"
                            type="button"
                            class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="yearEndClose(period.id)"
                        >
                            {{ $t("accounting.year_end_close") }}
                        </button>
                        <template v-if="period.status !== 'open'">
                            <button
                                v-if="!reopenForms[period.id] && canManage"
                                type="button"
                                class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="askReopen(period.id)"
                            >
                                {{ $t("accounting.period_reopen_action") }}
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
                                    {{ $t("accounting.period_reopen_action") }}
                                </button>
                                <span
                                    v-if="reopenErrors[period.id]"
                                    class="w-full text-sm text-red-600"
                                >
                                    {{ reopenErrors[period.id] }}
                                </span>
                            </span>
                        </template>
                    </span>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
