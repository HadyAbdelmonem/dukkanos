<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import { computed, ref } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import { money } from "../../../utils/format";

// One payroll month (HR, Dec 2026): the payslip of every employee, the
// absence days the owner can still correct while the run is a draft,
// and the close action that posts the money to the statements.
interface PayslipRow {
    id: number;
    employee_id: number;
    name: string | null;
    code: string | null;
    job_title: string | null;
    basic: string;
    bonuses: string;
    advances: string;
    deductions: string;
    absence_days: string;
    absence_deduction: string;
    allowance_monthly: string;
    attended_days: string;
    allowance_days: string;
    day_rate: string;
    allowance_adjustment: string;
    days_in_month: number;
    suggested_insurance: number;
    suggested_tax: number;
    daily_wage: number;
    attendance_absent_days: number;
    gross: string;
    insurance_employee: string;
    insurance_employer: string;
    tax: string;
    net: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    run: {
        id: number;
        period: string;
        status: string;
        employees_count: number;
        gross_total: string;
        insurance_total: string;
        employer_insurance_total: string;
        tax_total: string;
        net_total: string;
        closed_at: string | null;
    };
    payslips: PayslipRow[];
    alreadyPaidEmployeeIds: number[];
    rates: { employee: number; employer: number; min_wage: number; max_wage: number };
    locale: string;
}>();

// The numbers the owner types on a payslip. Nothing here is calculated
// for him: what he leaves at zero is simply not applied.
const entry = ref<
    Record<
        number,
        { absence_days: string; absence_deduction: string; insurance: string; tax: string }
    >
>(
    Object.fromEntries(
        props.payslips.map((slip) => [
            slip.id,
            {
                absence_days: String(Number(slip.absence_days)),
                absence_deduction: String(Number(slip.absence_deduction)),
                insurance: String(Number(slip.insurance_employee)),
                tax: String(Number(slip.tax)),
            },
        ]),
    ),
);

const busy = ref<number | null>(null);
const closed = props.run.status === "closed";

// An employee who already has a hand-entered salary payment for this
// month would be paid twice when the run closes.
const doublePaid = computed(() =>
    props.payslips.filter((slip) => props.alreadyPaidEmployeeIds.includes(slip.employee_id)),
);

function monthLabel(period: string): string {
    const [year, month] = period.split("-").map(Number);

    return new Intl.DateTimeFormat(props.locale === "ar" ? "ar-EG-u-nu-latn" : "en-GB", {
        month: "long",
        year: "numeric",
        timeZone: "UTC",
    }).format(new Date(Date.UTC(year, month - 1, 1)));
}

function saveSlip(slip: PayslipRow): void {
    busy.value = slip.id;
    router.patch(
        `/businesses/${props.business.id}/hr/payroll/${props.run.id}/payslips/${slip.id}`,
        entry.value[slip.id],
        { preserveScroll: true, onFinish: () => (busy.value = null) },
    );
}

function hasUnsavedEdits(): boolean {
    return props.payslips.some((slip) => {
        const typed = entry.value[slip.id];

        return (
            Number(typed.absence_days) !== Number(slip.absence_days) ||
            Number(typed.absence_deduction) !== Number(slip.absence_deduction) ||
            Number(typed.insurance) !== Number(slip.insurance_employee) ||
            Number(typed.tax) !== Number(slip.tax)
        );
    });
}

function refreshDraft(): void {
    // The refresh works from what is saved. An edit that was typed but
    // not saved with its row button would be ignored while still showing
    // in the box, so stop and ask for the save first.
    if (hasUnsavedEdits()) {
        window.alert(trans("hr.payroll_refresh_unsaved"));

        return;
    }

    router.post(
        `/businesses/${props.business.id}/hr/payroll/${props.run.id}/refresh`,
        {},
        { preserveScroll: true },
    );
}

function close(): void {
    if (!window.confirm(trans("hr.close_confirm"))) {
        return;
    }

    router.post(`/businesses/${props.business.id}/hr/payroll/${props.run.id}/close`);
}

function destroy(): void {
    if (!window.confirm(trans("hr.confirm_delete_run"))) {
        return;
    }

    router.delete(`/businesses/${props.business.id}/hr/payroll/${props.run.id}`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-4">
            <div
                class="border-line flex flex-wrap items-center justify-between gap-3 border-b pb-3"
            >
                <div>
                    <h1 class="text-ink text-xl font-bold sm:text-2xl">
                        {{ $t("hr.payroll") }} — {{ monthLabel(run.period) }}
                    </h1>
                    <p class="text-ink-muted mt-1 text-sm">
                        {{ run.employees_count }} {{ $t("hr.employee") }} ·
                        {{ run.status === "closed" ? $t("hr.closed") : $t("hr.draft") }}
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a
                        :href="`/businesses/${business.id}/hr/payroll/${run.id}/pdf`"
                        class="btn-ghost"
                    >
                        {{ $t("hr.download_pdf") }}
                    </a>
                    <button v-if="!closed" type="button" class="btn-ghost" @click="refreshDraft">
                        {{ $t("hr.payroll_refresh") }}
                    </button>
                    <button v-if="!closed" type="button" class="btn-primary" @click="close">
                        {{ $t("hr.close_run") }}
                    </button>
                    <button
                        v-if="!closed"
                        type="button"
                        class="btn-ghost text-[var(--out)]"
                        @click="destroy"
                    >
                        {{ $t("hr.delete") }}
                    </button>
                    <a :href="`/businesses/${business.id}/hr/payroll`" class="btn-ghost">
                        {{ $t("app.actions.back") }}
                    </a>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                <div class="stat-tile">
                    <div class="stat-label">{{ $t("hr.gross") }}</div>
                    <div class="stat-value">{{ money(run.gross_total, "EGP", locale) }}</div>
                </div>
                <div class="stat-tile">
                    <div class="stat-label">{{ $t("hr.insurance_employee") }}</div>
                    <div class="stat-value">{{ money(run.insurance_total, "EGP", locale) }}</div>
                </div>
                <div class="stat-tile">
                    <div class="stat-label">{{ $t("hr.tax") }}</div>
                    <div class="stat-value">{{ money(run.tax_total, "EGP", locale) }}</div>
                </div>
                <div class="stat-tile">
                    <div class="stat-label">{{ $t("hr.net_total") }}</div>
                    <div class="stat-value">{{ money(run.net_total, "EGP", locale) }}</div>
                </div>
            </div>

            <div class="border-line bg-surface rounded-xl border px-4 py-3 text-sm">
                <span class="text-ink-muted">{{ $t("hr.insurance_employer") }}: </span>
                <span class="font-semibold">
                    {{ money(run.employer_insurance_total, "EGP", locale) }}
                </span>
                <p class="text-ink-muted mt-1 text-xs">{{ $t("hr.payroll_rates_hint") }}</p>
            </div>

            <div
                v-if="!closed && doublePaid.length > 0"
                class="rounded-xl border border-[var(--out)]/40 bg-[var(--out)]/5 px-4 py-3 text-sm"
            >
                <p class="font-semibold text-[var(--out)]">{{ $t("hr.double_payment_title") }}</p>
                <p class="text-ink-soft mt-1 text-xs">
                    {{ $t("hr.double_payment_hint") }}
                    {{ doublePaid.map((slip) => slip.name).join(locale === "ar" ? "، " : ", ") }}
                </p>
            </div>

            <EmptyState v-if="payslips.length === 0" :title="$t('hr.payroll_empty')" />

            <div v-else class="border-line bg-surface overflow-hidden rounded-xl border">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-surface-alt text-start">
                            <th scope="col" class="text-ink-muted px-3 py-2 text-start font-medium">
                                {{ $t("hr.name") }}
                            </th>
                            <th scope="col" class="text-ink-muted px-3 py-2 text-start font-medium">
                                {{ $t("hr.basic") }}
                            </th>
                            <th scope="col" class="text-ink-muted px-3 py-2 text-start font-medium">
                                {{ $t("hr.bonuses") }}
                            </th>
                            <th scope="col" class="text-ink-muted px-3 py-2 text-start font-medium">
                                {{ $t("hr.absence_days") }}
                            </th>
                            <th scope="col" class="text-ink-muted px-3 py-2 text-start font-medium">
                                {{ $t("hr.absence_deduction") }}
                            </th>
                            <th scope="col" class="text-ink-muted px-3 py-2 text-start font-medium">
                                {{ $t("hr.advances_and_deductions") }}
                            </th>
                            <th scope="col" class="text-ink-muted px-3 py-2 text-start font-medium">
                                {{ $t("hr.insurance_employee") }}
                            </th>
                            <th scope="col" class="text-ink-muted px-3 py-2 text-start font-medium">
                                {{ $t("hr.tax") }}
                            </th>
                            <th scope="col" class="text-ink-muted px-3 py-2 text-start font-medium">
                                {{ $t("hr.net") }}
                            </th>
                            <th
                                scope="col"
                                class="text-ink-muted px-3 py-2 text-start font-medium"
                            ></th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-for="slip in payslips" :key="slip.id">
                            <tr class="border-line border-t">
                                <td class="px-3 py-2">
                                    <a
                                        :href="`/businesses/${business.id}/hr/employees/${slip.employee_id}`"
                                        class="text-brand-ink font-semibold hover:underline"
                                    >
                                        {{ slip.name }}
                                    </a>
                                    <div class="text-ink-muted text-xs">
                                        {{ slip.code }}
                                        <span v-if="slip.job_title"> · {{ slip.job_title }}</span>
                                    </div>
                                </td>
                                <td class="px-3 py-2">{{ money(slip.basic, "EGP", locale) }}</td>
                                <td class="px-3 py-2">{{ money(slip.bonuses, "EGP", locale) }}</td>
                                <td class="px-3 py-2">
                                    <input
                                        v-model="entry[slip.id].absence_days"
                                        :aria-label="`${$t('hr.absence_days')} — ${slip.name ?? ''}`"
                                        type="number"
                                        min="0"
                                        max="31"
                                        step="0.5"
                                        :disabled="closed"
                                        class="w-16 rounded-lg border px-2 py-1 text-sm"
                                    />
                                    <div class="text-ink-muted mt-1 text-xs">
                                        {{ $t("hr.daily_wage") }}:
                                        {{ money(slip.daily_wage, "EGP", locale) }}
                                    </div>
                                    <div
                                        v-if="slip.attendance_absent_days > 0"
                                        class="text-ink-muted mt-1 text-xs"
                                    >
                                        {{ $t("hr.attendance_absent_hint") }}
                                        {{ slip.attendance_absent_days }}
                                    </div>
                                </td>
                                <td class="px-3 py-2">
                                    <input
                                        v-model="entry[slip.id].absence_deduction"
                                        :aria-label="`${$t('hr.absence_deduction')} — ${slip.name ?? ''}`"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        :disabled="closed"
                                        class="w-24 rounded-lg border px-2 py-1 text-sm"
                                    />
                                </td>
                                <td class="px-3 py-2">
                                    {{
                                        money(
                                            Number(slip.advances) + Number(slip.deductions),
                                            "EGP",
                                            locale,
                                        )
                                    }}
                                </td>
                                <td class="px-3 py-2">
                                    <input
                                        v-model="entry[slip.id].insurance"
                                        :aria-label="`${$t('hr.insurance_employee')} — ${slip.name ?? ''}`"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        :disabled="closed"
                                        class="w-24 rounded-lg border px-2 py-1 text-sm"
                                    />
                                    <div class="text-ink-muted mt-1 text-xs">
                                        {{ $t("hr.hint_insurance") }}
                                        {{ money(slip.suggested_insurance, "EGP", locale) }}
                                    </div>
                                </td>
                                <td class="px-3 py-2">
                                    <input
                                        v-model="entry[slip.id].tax"
                                        :aria-label="`${$t('hr.tax')} — ${slip.name ?? ''}`"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        :disabled="closed"
                                        class="w-24 rounded-lg border px-2 py-1 text-sm"
                                    />
                                    <div class="text-ink-muted mt-1 text-xs">
                                        {{ $t("hr.hint_tax") }}
                                        {{ money(slip.suggested_tax, "EGP", locale) }}
                                    </div>
                                </td>
                                <td class="px-3 py-2 font-semibold">
                                    {{ money(slip.net, "EGP", locale) }}
                                </td>
                                <td class="px-3 py-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <button
                                            v-if="!closed"
                                            type="button"
                                            class="btn-ghost !py-1 text-xs"
                                            :disabled="busy === slip.id"
                                            @click="saveSlip(slip)"
                                        >
                                            {{
                                                busy === slip.id
                                                    ? $t("hr.saving")
                                                    : $t("hr.save_row")
                                            }}
                                        </button>
                                        <a
                                            :href="`/businesses/${business.id}/hr/payslips/${slip.id}/pdf`"
                                            class="text-brand-ink text-xs font-semibold hover:underline"
                                        >
                                            {{ $t("hr.payslip") }}
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="Number(slip.allowance_monthly) > 0" class="border-line">
                                <td
                                    colspan="10"
                                    class="text-ink-muted px-3 pb-2 text-start text-xs"
                                >
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <span>
                                            {{ $t("hr.allowance_days_label") }}:
                                            {{ Number(slip.allowance_monthly) }} × ({{
                                                $t("hr.attended")
                                            }}
                                            {{ Number(slip.attended_days) }} ÷
                                            {{ slip.days_in_month }}) =
                                            {{ Number(slip.allowance_days) }}
                                        </span>
                                        <span>·</span>
                                        <span>
                                            {{ $t("hr.daily_wage") }}:
                                            {{ money(slip.day_rate, "EGP", locale) }}
                                        </span>
                                        <template v-if="Number(slip.allowance_adjustment) !== 0">
                                            <span>·</span>
                                            <span
                                                class="font-semibold"
                                                :class="
                                                    Number(slip.allowance_adjustment) > 0
                                                        ? 'text-[var(--in)]'
                                                        : 'text-[var(--out)]'
                                                "
                                            >
                                                {{
                                                    Number(slip.allowance_adjustment) > 0
                                                        ? $t("hr.allowance_bonus")
                                                        : $t("hr.allowance_deduction")
                                                }}:
                                                {{
                                                    money(
                                                        Math.abs(Number(slip.allowance_adjustment)),
                                                        "EGP",
                                                        locale,
                                                    )
                                                }}
                                            </span>
                                        </template>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
