<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import { trans } from "laravel-vue-i18n";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import { formatDate } from "../../../utils/format";
import DateField from "../../../Components/DateField.vue";
import { businessToday } from "../../../utils/today";

// Leave (HR, Dec 2026): the yearly balance per employee under Labor Law
// 14/2025, the requests waiting for a decision, and one form to add a
// request without leaving the page.
interface LeaveRow {
    id: number;
    employee_id: number;
    employee_name: string | null;
    employee_code: string | null;
    type: string;
    start_date: string;
    end_date: string;
    days: string;
    status: string;
    reason: string | null;
}

interface BalanceRow {
    id: number;
    name: string;
    code: string;
    entitlement: number;
    used: number;
    pending: number;
    remaining: number;
    years: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    year: number;
    requests: LeaveRow[];
    balances: BalanceRow[];
    employees: { id: number; name: string; code: string }[];
    types: string[];
    locale: string;
}>();

const decisionError = ref<Record<string, string | undefined>>({});
const form = useForm({
    employee_id: props.employees[0]?.id ?? null,
    type: "annual",
    start_date: businessToday(),
    end_date: businessToday(),
    reason: "",
});

function submit(): void {
    form.post(`/businesses/${props.business.id}/hr/leaves`, {
        preserveScroll: true,
        onSuccess: () => form.reset("reason"),
    });
}

function decide(row: LeaveRow, decision: "approve" | "reject"): void {
    decisionError.value = {};
    router.post(
        `/businesses/${props.business.id}/hr/leaves/${row.id}/${decision}`,
        {},
        {
            preserveScroll: true,
            onError: (errors) => {
                decisionError.value = errors;
            },
        },
    );
}

function destroy(row: LeaveRow): void {
    if (!window.confirm(trans("hr.confirm_delete_leave"))) {
        return;
    }

    router.delete(`/businesses/${props.business.id}/hr/leaves/${row.id}`, {
        preserveScroll: true,
    });
}

function statusTone(status: string): string {
    if (status === "approved") {
        return "bg-[var(--in)]/10 text-[var(--in)]";
    }
    if (status === "rejected") {
        return "bg-[var(--out)]/10 text-[var(--out)]";
    }

    return "bg-surface-alt text-ink-soft";
}

const inputClass = "mt-1 w-full rounded-lg border px-3 py-2 text-sm";
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-4">
            <div
                class="border-line flex flex-wrap items-center justify-between gap-3 border-b pb-3"
            >
                <div>
                    <h1 class="text-ink text-xl font-bold sm:text-2xl">{{ $t("hr.leaves") }}</h1>
                    <p class="text-ink-muted mt-1 text-sm">{{ $t("hr.leaves_subtitle") }}</p>
                </div>
                <a :href="`/businesses/${business.id}/hr/employees`" class="btn-ghost">
                    {{ $t("hr.title") }}
                </a>
            </div>

            <p class="text-ink-muted text-xs">{{ $t("hr.leave_hint") }}</p>

            <section class="border-line bg-surface rounded-xl border px-4 py-4">
                <h2 class="card-title">{{ $t("hr.new_leave") }}</h2>
                <SalesFormErrors :errors="form.errors" />
                <form class="mt-3 grid gap-3 sm:grid-cols-2" @submit.prevent="submit">
                    <label class="text-ink-soft flex flex-col text-sm font-medium">
                        {{ $t("hr.name") }}
                        <select v-model="form.employee_id" :class="inputClass">
                            <option
                                v-for="employee in employees"
                                :key="employee.id"
                                :value="employee.id"
                            >
                                {{ employee.name }} — {{ employee.code }}
                            </option>
                        </select>
                    </label>
                    <label class="text-ink-soft flex flex-col text-sm font-medium">
                        {{ $t("hr.leave_type") }}
                        <select v-model="form.type" :class="inputClass">
                            <option v-for="type in types" :key="type" :value="type">
                                {{ $t(`hr.type_${type}`) }}
                            </option>
                        </select>
                    </label>
                    <label class="text-ink-soft flex flex-col text-sm font-medium">
                        {{ $t("hr.from_date") }}
                        <DateField v-model="form.start_date" />
                    </label>
                    <label class="text-ink-soft flex flex-col text-sm font-medium">
                        {{ $t("hr.to_date") }}
                        <DateField v-model="form.end_date" />
                    </label>
                    <label class="text-ink-soft flex flex-col text-sm font-medium sm:col-span-2">
                        {{ $t("hr.notes") }}
                        <input v-model="form.reason" type="text" :class="inputClass" />
                    </label>
                    <div class="sm:col-span-2">
                        <button type="submit" class="btn-primary" :disabled="form.processing">
                            {{ $t("hr.save") }}
                        </button>
                    </div>
                </form>
            </section>

            <section class="border-line bg-surface rounded-xl border px-4 py-4">
                <h2 class="card-title">{{ $t("hr.leave_requests_title") }}</h2>
                <SalesFormErrors :errors="decisionError" />
                <EmptyState v-if="requests.length === 0" class="mt-3" :title="$t('hr.no_leaves')" />
                <div v-else class="border-line mt-3 overflow-hidden rounded-lg border">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-surface-alt text-start">
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.name") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.leave_type") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.from_date") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.to_date") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.days") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.status") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                ></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in requests" :key="row.id" class="border-line border-t">
                                <td class="px-3 py-2">
                                    <a
                                        :href="`/businesses/${business.id}/hr/employees/${row.employee_id}`"
                                        class="text-brand-ink font-semibold hover:underline"
                                    >
                                        {{ row.employee_name }}
                                    </a>
                                    <div class="text-ink-muted text-xs">
                                        {{ row.employee_code }}
                                    </div>
                                </td>
                                <td class="px-3 py-2">{{ $t(`hr.type_${row.type}`) }}</td>
                                <td class="px-3 py-2">{{ formatDate(row.start_date, locale) }}</td>
                                <td class="px-3 py-2">{{ formatDate(row.end_date, locale) }}</td>
                                <td class="px-3 py-2">{{ Number(row.days) }}</td>
                                <td class="px-3 py-2">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-xs font-semibold"
                                        :class="statusTone(row.status)"
                                    >
                                        {{ $t(`hr.status_${row.status}`) }}
                                    </span>
                                </td>
                                <td class="px-3 py-2">
                                    <div class="flex flex-wrap gap-2">
                                        <button
                                            v-if="row.status === 'pending'"
                                            type="button"
                                            class="min-h-11 text-xs font-semibold text-[var(--in)] hover:underline"
                                            :aria-label="`${$t('hr.approve')} — ${row.employee_name ?? ''}`"
                                            @click="decide(row, 'approve')"
                                        >
                                            {{ $t("hr.approve") }}
                                        </button>
                                        <button
                                            v-if="row.status === 'pending'"
                                            type="button"
                                            class="min-h-11 text-xs font-semibold text-[var(--out)] hover:underline"
                                            :aria-label="`${$t('hr.reject')} — ${row.employee_name ?? ''}`"
                                            @click="decide(row, 'reject')"
                                        >
                                            {{ $t("hr.reject") }}
                                        </button>
                                        <button
                                            type="button"
                                            class="text-ink-muted min-h-11 text-xs font-semibold hover:underline"
                                            :aria-label="`${$t('hr.delete')} — ${row.employee_name ?? ''}`"
                                            @click="destroy(row)"
                                        >
                                            {{ $t("hr.delete") }}
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="border-line bg-surface rounded-xl border px-4 py-4">
                <h2 class="card-title">{{ $t("hr.leave_balance_title") }} — {{ year }}</h2>
                <div class="border-line mt-3 overflow-hidden rounded-lg border">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-surface-alt text-start">
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.name") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.leave_entitlement") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.leave_used") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.status_pending") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.leave_remaining") }}
                                </th>
                                <th
                                    scope="col"
                                    class="text-ink-muted px-3 py-2 text-start font-medium"
                                >
                                    {{ $t("hr.leave_years") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in balances" :key="row.id" class="border-line border-t">
                                <td class="px-3 py-2">
                                    <a
                                        :href="`/businesses/${business.id}/hr/employees/${row.id}`"
                                        class="text-brand-ink font-semibold hover:underline"
                                    >
                                        {{ row.name }}
                                    </a>
                                    <div class="text-ink-muted text-xs">{{ row.code }}</div>
                                </td>
                                <td class="px-3 py-2">{{ row.entitlement }}</td>
                                <td class="px-3 py-2">{{ row.used }}</td>
                                <td class="px-3 py-2">{{ row.pending }}</td>
                                <td class="px-3 py-2 font-semibold">{{ row.remaining }}</td>
                                <td class="px-3 py-2">{{ row.years }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
