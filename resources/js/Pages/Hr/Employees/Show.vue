<script setup lang="ts">
import { ref } from "vue";
import { trans } from "laravel-vue-i18n";
import { router, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import FieldError from "../../../Components/FieldError.vue";
import { formatDate, money } from "../../../utils/format";

// Employee statement (HR, Dec 2026): the record, the standing, the
// month-by-month view and every movement, with one form to add a new
// movement without leaving the page.
interface EmployeeRecord {
    id: number;
    code: string;
    name: string;
    phone: string | null;
    national_id: string | null;
    address: string | null;
    job_title: string | null;
    hire_date: string | null;
    end_date: string | null;
    salary: string;
    status: string;
    termination_reason: string | null;
    gratuity_eligible: boolean;
    notes: string | null;
}

interface LeaveSummary {
    entitlement: number;
    used: number;
    pending: number;
    remaining: number;
    years: number;
}

interface PayslipRow {
    id: number;
    period: string;
    gross: string;
    insurance_employee: string;
    tax: string;
    net: string;
    run_status: string | null;
    run_id: number;
}

interface Settlement {
    service_years: number;
    balance: number;
    leave_days: number;
    daily_wage: number;
    leave_pay: number;
    gratuity_eligible: boolean;
    gratuity: number;
    total: number;
}

interface Movement {
    id: number;
    type: string;
    transaction_date: string;
    amount: string;
    notes: string | null;
    locked: boolean;
}

interface MonthRow {
    period: string;
    salary: number;
    bonus: number;
    advance: number;
    deduction: number;
    payment: number;
    taken: number;
    remaining: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    employee: EmployeeRecord;
    standing: { accrued: number; taken: number; balance: number; months: number };
    totals: { advance: number; deduction: number; bonus: number; payment: number };
    months: MonthRow[];
    transactions: Movement[];
    types: string[];
    leave: LeaveSummary;
    payslips: PayslipRow[];
    settlement: Settlement;
    locale: string;
}>();

const form = useForm({
    type: "advance",
    transaction_date: new Date().toISOString().slice(0, 10),
    amount: "",
    notes: "",
});

function submit(): void {
    form.post(`/businesses/${props.business.id}/hr/employees/${props.employee.id}/transactions`, {
        preserveScroll: true,
        onSuccess: () => form.reset("amount", "notes"),
    });
}

const deleting = ref<number | null>(null);

function remove(movement: Movement): void {
    if (
        !window.confirm(`${trans(useTypeLabel(movement.type))} · ${money(movement.amount, null)}`)
    ) {
        return;
    }
    deleting.value = movement.id;
    router.delete(
        `/businesses/${props.business.id}/hr/employees/${props.employee.id}/transactions/${movement.id}`,
        { preserveScroll: true, onFinish: () => (deleting.value = null) },
    );
}

function useTypeLabel(type: string): string {
    const map: Record<string, string> = {
        advance: "hr.type_advance",
        deduction: "hr.type_deduction",
        bonus: "hr.type_bonus",
        payment: "hr.type_payment",
        insurance: "hr.type_insurance",
        tax: "hr.type_tax",
    };
    return map[type] ?? type;
}

// "2026-12" reads as "ديسمبر 2026" instead of a bare ISO key that
// bidi reorders inside Arabic text.
function monthLabel(period: string): string {
    const [year, month] = period.split("-").map(Number);
    return new Intl.DateTimeFormat(props.locale === "ar" ? "ar-EG-u-nu-latn" : "en-GB", {
        month: "long",
        year: "numeric",
        timeZone: "UTC",
    }).format(new Date(Date.UTC(year, month - 1, 1)));
}

const inputClass = "mt-1 w-full rounded-lg border px-3 py-2 text-sm";
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-4">
            <div
                class="border-line flex flex-wrap items-center justify-between gap-3 border-b pb-3"
            >
                <div>
                    <h1 class="text-ink text-xl font-bold sm:text-2xl">{{ employee.name }}</h1>
                    <p class="text-ink-muted mt-1 text-sm">
                        {{ employee.code }}
                        <span v-if="employee.job_title"> · {{ employee.job_title }}</span>
                        <span v-if="employee.hire_date">
                            · {{ formatDate(employee.hire_date, locale) }}
                        </span>
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a
                        :href="`/businesses/${business.id}/hr/employees/${employee.id}/statement.pdf`"
                        class="btn-ghost"
                    >
                        {{ $t("hr.statement_pdf") }}
                    </a>
                    <a
                        :href="`/businesses/${business.id}/hr/employees/${employee.id}/edit`"
                        class="btn-ghost"
                    >
                        {{ $t("app.edit") }}
                    </a>
                    <a :href="`/businesses/${business.id}/hr/employees`" class="btn-ghost">
                        {{ $t("app.actions.back") }}
                    </a>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                <div class="stat-tile">
                    <div class="stat-label">{{ $t("hr.salary") }}</div>
                    <div class="stat-value">{{ money(employee.salary, "EGP", locale) }}</div>
                </div>
                <div class="stat-tile">
                    <div class="stat-label">{{ $t("hr.taken") }}</div>
                    <div class="stat-value">{{ money(standing.taken, "EGP", locale) }}</div>
                </div>
                <div class="stat-tile">
                    <div class="stat-label">{{ $t("hr.balance") }}</div>
                    <div
                        class="stat-value"
                        :class="
                            standing.balance > 0
                                ? 'text-[var(--in)]'
                                : standing.balance < 0
                                  ? 'text-[var(--out)]'
                                  : ''
                        "
                    >
                        {{ money(standing.balance, "EGP", locale) }}
                    </div>
                    <div class="text-ink-muted text-xs">
                        {{
                            standing.balance > 0
                                ? $t("hr.balance_due_to_employee")
                                : standing.balance < 0
                                  ? $t("hr.balance_due_from_employee")
                                  : $t("hr.settled")
                        }}
                    </div>
                </div>
                <div class="stat-tile">
                    <div class="stat-label">{{ $t("hr.movements_count") }}</div>
                    <div class="stat-value">{{ transactions.length }}</div>
                </div>
            </div>

            <p class="text-ink-muted text-xs">{{ $t("hr.standing_explainer") }}</p>

            <div class="grid gap-4 md:grid-cols-2">
                <section class="border-line bg-surface rounded-xl border px-4 py-4">
                    <h2 class="card-title">{{ $t("hr.personal_data") }}</h2>
                    <dl class="mt-3 grid grid-cols-2 gap-2 text-sm">
                        <div>
                            <dt class="text-ink-muted">{{ $t("hr.phone") }}</dt>
                            <dd class="font-medium">{{ employee.phone ?? "—" }}</dd>
                        </div>
                        <div>
                            <dt class="text-ink-muted">{{ $t("hr.national_id") }}</dt>
                            <dd class="font-medium">{{ employee.national_id ?? "—" }}</dd>
                        </div>
                        <div>
                            <dt class="text-ink-muted">{{ $t("hr.address") }}</dt>
                            <dd class="font-medium">{{ employee.address ?? "—" }}</dd>
                        </div>
                        <div>
                            <dt class="text-ink-muted">{{ $t("hr.status") }}</dt>
                            <dd class="font-medium">
                                {{
                                    employee.status === "active"
                                        ? $t("hr.active")
                                        : $t("hr.inactive")
                                }}
                            </dd>
                        </div>
                    </dl>
                    <p v-if="employee.notes" class="text-ink-soft mt-3 text-sm">
                        {{ employee.notes }}
                    </p>
                </section>

                <section class="border-line bg-surface rounded-xl border px-4 py-4">
                    <h2 class="card-title">{{ $t("hr.add_movement") }}</h2>
                    <form class="mt-3 flex flex-col gap-3" novalidate @submit.prevent="submit">
                        <label class="text-ink-soft text-sm font-medium">
                            {{ $t("hr.movement_type") }}
                            <select v-model="form.type" :class="inputClass">
                                <option value="advance">{{ $t("hr.type_advance") }}</option>
                                <option value="deduction">{{ $t("hr.type_deduction") }}</option>
                                <option value="bonus">{{ $t("hr.type_bonus") }}</option>
                                <option value="payment">{{ $t("hr.type_payment") }}</option>
                            </select>
                            <FieldError :message="form.errors.type" />
                        </label>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="text-ink-soft text-sm font-medium">
                                {{ $t("hr.amount") }}
                                <input
                                    v-model="form.amount"
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                    inputmode="decimal"
                                    required
                                    :class="inputClass"
                                />
                                <FieldError :message="form.errors.amount" />
                            </label>
                            <label class="text-ink-soft text-sm font-medium">
                                {{ $t("hr.date") }}
                                <input
                                    v-model="form.transaction_date"
                                    type="date"
                                    :class="inputClass"
                                />
                                <FieldError :message="form.errors.transaction_date" />
                            </label>
                        </div>
                        <label class="text-ink-soft text-sm font-medium">
                            {{ $t("hr.notes") }}
                            <input v-model="form.notes" type="text" :class="inputClass" />
                            <FieldError :message="form.errors.notes" />
                        </label>
                        <button type="submit" class="btn-primary" :disabled="form.processing">
                            {{ $t("hr.save") }}
                        </button>
                    </form>
                </section>
            </div>

            <section class="border-line bg-surface rounded-xl border px-4 py-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="card-title">{{ $t("hr.leave_balance_title") }}</h2>
                    <a :href="`/businesses/${business.id}/hr/leaves`" class="btn-ghost">
                        {{ $t("hr.leaves") }}
                    </a>
                </div>
                <dl class="mt-3 grid grid-cols-2 gap-2 text-sm md:grid-cols-4">
                    <div>
                        <dt class="text-ink-muted">{{ $t("hr.leave_entitlement") }}</dt>
                        <dd class="font-semibold">{{ leave.entitlement }}</dd>
                    </div>
                    <div>
                        <dt class="text-ink-muted">{{ $t("hr.leave_used") }}</dt>
                        <dd class="font-semibold">{{ leave.used }}</dd>
                    </div>
                    <div>
                        <dt class="text-ink-muted">{{ $t("hr.status_pending") }}</dt>
                        <dd class="font-semibold">{{ leave.pending }}</dd>
                    </div>
                    <div>
                        <dt class="text-ink-muted">{{ $t("hr.leave_remaining") }}</dt>
                        <dd class="font-semibold text-[var(--in)]">{{ leave.remaining }}</dd>
                    </div>
                </dl>
                <p class="text-ink-muted mt-2 text-xs">{{ $t("hr.leave_hint") }}</p>
            </section>

            <section class="border-line bg-surface rounded-xl border px-4 py-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="card-title">{{ $t("hr.payslip_history") }}</h2>
                    <a :href="`/businesses/${business.id}/hr/payroll`" class="btn-ghost">
                        {{ $t("hr.payroll") }}
                    </a>
                </div>
                <EmptyState
                    v-if="payslips.length === 0"
                    class="mt-3"
                    :title="$t('hr.payroll_empty')"
                />
                <div v-else class="border-line mt-3 overflow-hidden rounded-lg border">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-surface-alt text-start">
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.period") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.gross") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.insurance_employee") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.tax") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.net") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                ></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="slip in payslips"
                                :key="slip.id"
                                class="border-line border-t"
                            >
                                <td class="px-3 py-2 font-medium">{{ monthLabel(slip.period) }}</td>
                                <td class="px-3 py-2">{{ money(slip.gross, "EGP", locale) }}</td>
                                <td class="px-3 py-2">
                                    {{ money(slip.insurance_employee, "EGP", locale) }}
                                </td>
                                <td class="px-3 py-2">{{ money(slip.tax, "EGP", locale) }}</td>
                                <td class="px-3 py-2 font-semibold">
                                    {{ money(slip.net, "EGP", locale) }}
                                </td>
                                <td class="px-3 py-2">
                                    <a
                                        :href="`/businesses/${business.id}/hr/payslips/${slip.id}/pdf`"
                                        class="text-brand-ink text-xs font-semibold hover:underline"
                                    >
                                        {{ $t("hr.download_pdf") }}
                                    </a>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section
                v-if="employee.end_date"
                class="border-line bg-surface rounded-xl border px-4 py-4"
            >
                <h2 class="card-title">{{ $t("hr.settlement") }}</h2>
                <dl class="mt-3 grid grid-cols-2 gap-2 text-sm md:grid-cols-3">
                    <div>
                        <dt class="text-ink-muted">{{ $t("hr.service_years") }}</dt>
                        <dd class="font-semibold">{{ settlement.service_years }}</dd>
                    </div>
                    <div>
                        <dt class="text-ink-muted">{{ $t("hr.balance") }}</dt>
                        <dd class="font-semibold">
                            {{ money(settlement.balance, "EGP", locale) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-ink-muted">
                            {{ $t("hr.leave_pay") }} ({{ settlement.leave_days }})
                        </dt>
                        <dd class="font-semibold">
                            {{ money(settlement.leave_pay, "EGP", locale) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-ink-muted">{{ $t("hr.gratuity") }}</dt>
                        <dd class="font-semibold">
                            {{ money(settlement.gratuity, "EGP", locale) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-ink-muted">{{ $t("hr.total_due") }}</dt>
                        <dd class="font-bold text-[var(--in)]">
                            {{ money(settlement.total, "EGP", locale) }}
                        </dd>
                    </div>
                </dl>
                <p class="text-ink-muted mt-2 text-xs">{{ $t("hr.settlement_hint") }}</p>
            </section>

            <section class="border-line bg-surface rounded-xl border px-4 py-4">
                <h2 class="card-title">{{ $t("hr.monthly_view") }}</h2>
                <div v-if="months.length === 0" class="text-ink-muted mt-3 text-sm">
                    {{ $t("hr.no_movements") }}
                </div>
                <div v-else class="border-line mt-3 overflow-hidden rounded-lg border">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-surface-alt text-start">
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.period") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.salary") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.type_bonus") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.taken") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.remaining") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in months"
                                :key="row.period"
                                class="border-line border-t"
                            >
                                <td class="px-3 py-2 font-medium">
                                    {{ monthLabel(row.period) }}
                                </td>
                                <td class="px-3 py-2">{{ money(row.salary, "EGP", locale) }}</td>
                                <td class="px-3 py-2">{{ money(row.bonus, "EGP", locale) }}</td>
                                <td class="px-3 py-2">{{ money(row.taken, "EGP", locale) }}</td>
                                <td
                                    class="px-3 py-2 font-semibold"
                                    :class="
                                        row.remaining < 0 ? 'text-[var(--out)]' : 'text-[var(--in)]'
                                    "
                                >
                                    {{ money(row.remaining, "EGP", locale) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="border-line bg-surface rounded-xl border px-4 py-4">
                <h2 class="card-title">{{ $t("hr.statement") }}</h2>
                <EmptyState
                    v-if="transactions.length === 0"
                    class="mt-3"
                    :title="$t('hr.no_movements')"
                />
                <div v-else class="border-line mt-3 overflow-hidden rounded-lg border">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-surface-alt text-start">
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.date") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.type") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.amount") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.notes") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                ></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="movement in transactions"
                                :key="movement.id"
                                class="border-line border-t"
                            >
                                <td class="px-3 py-2">
                                    {{ formatDate(movement.transaction_date, locale) }}
                                </td>
                                <td class="px-3 py-2">{{ $t(useTypeLabel(movement.type)) }}</td>
                                <td
                                    class="px-3 py-2 font-semibold"
                                    :class="
                                        movement.type === 'bonus'
                                            ? 'text-[var(--in)]'
                                            : 'text-[var(--out)]'
                                    "
                                >
                                    {{ money(movement.amount, "EGP", locale) }}
                                </td>
                                <td class="text-ink-soft px-3 py-2">{{ movement.notes ?? "—" }}</td>
                                <td class="px-3 py-2">
                                    <span v-if="movement.locked" class="text-ink-muted text-xs">
                                        {{ $t("hr.from_payroll") }}
                                    </span>
                                    <button
                                        v-else
                                        type="button"
                                        class="text-xs font-semibold text-[var(--out)] hover:underline"
                                        :disabled="deleting === movement.id"
                                        @click="remove(movement)"
                                    >
                                        {{ $t("hr.delete") }}
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
