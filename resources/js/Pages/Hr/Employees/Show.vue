<script setup lang="ts">
import { ref } from "vue";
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
    salary: string;
    status: string;
    notes: string | null;
}

interface Movement {
    id: number;
    type: string;
    transaction_date: string;
    amount: string;
    notes: string | null;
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
    if (!window.confirm(String(useTypeLabel(movement.type)) + " — " + String(movement.amount))) {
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
                    <form class="mt-3 flex flex-col gap-3" @submit.prevent="submit">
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
                <h2 class="card-title">{{ $t("hr.monthly_view") }}</h2>
                <div v-if="months.length === 0" class="text-ink-muted mt-3 text-sm">
                    {{ $t("hr.no_movements") }}
                </div>
                <div v-else class="border-line mt-3 overflow-hidden rounded-lg border">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-surface-alt text-start">
                                <th class="text-ink-muted px-3 py-2 text-start font-medium">
                                    {{ $t("hr.period") }}
                                </th>
                                <th class="text-ink-muted px-3 py-2 text-start font-medium">
                                    {{ $t("hr.salary") }}
                                </th>
                                <th class="text-ink-muted px-3 py-2 text-start font-medium">
                                    {{ $t("hr.type_bonus") }}
                                </th>
                                <th class="text-ink-muted px-3 py-2 text-start font-medium">
                                    {{ $t("hr.taken") }}
                                </th>
                                <th class="text-ink-muted px-3 py-2 text-start font-medium">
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
                                <th class="text-ink-muted px-3 py-2 text-start font-medium">
                                    {{ $t("hr.date") }}
                                </th>
                                <th class="text-ink-muted px-3 py-2 text-start font-medium">
                                    {{ $t("hr.type") }}
                                </th>
                                <th class="text-ink-muted px-3 py-2 text-start font-medium">
                                    {{ $t("hr.amount") }}
                                </th>
                                <th class="text-ink-muted px-3 py-2 text-start font-medium">
                                    {{ $t("hr.notes") }}
                                </th>
                                <th class="text-ink-muted px-3 py-2 text-start font-medium"></th>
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
                                    <button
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
