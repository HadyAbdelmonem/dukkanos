<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { ref } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import Pagination from "../../../Components/Pagination.vue";
import { money } from "../../../utils/format";

// Employees list (HR, Dec 2026). One row per employee with his salary,
// what he has taken so far and where he stands, so the owner can see
// the whole payroll position without opening anyone.
interface EmployeeRow {
    id: number;
    code: string;
    name: string;
    phone: string | null;
    job_title: string | null;
    hire_date: string | null;
    salary: string;
    status: string;
    taken: number;
    balance: number;
}

interface Paginator {
    data: EmployeeRow[];
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    employees: Paginator;
    filters: { q: string | null; status: string | null };
    totals: { salary: number; count: number };
    locale: string;
}>();

const q = ref(props.filters.q ?? "");
const status = ref(props.filters.status ?? "");

function apply(): void {
    router.get(
        `/businesses/${props.business.id}/hr/employees`,
        { q: q.value || undefined, status: status.value || undefined },
        { preserveState: true },
    );
}

function balanceTone(balance: number): string {
    if (balance > 0) {
        return "text-[var(--in)]";
    }
    if (balance < 0) {
        return "text-[var(--out)]";
    }
    return "text-ink-muted";
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-4">
            <div
                class="border-line flex flex-wrap items-center justify-between gap-3 border-b pb-3"
            >
                <div>
                    <h1 class="text-ink text-xl font-bold sm:text-2xl">{{ $t("hr.title") }}</h1>
                    <p class="text-ink-muted mt-1 text-sm">{{ $t("hr.subtitle") }}</p>
                </div>
                <a :href="`/businesses/${business.id}/hr/employees/create`" class="btn-primary">
                    {{ $t("hr.new_employee") }}
                </a>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div class="stat-tile">
                    <div class="stat-label">{{ $t("hr.active_count") }}</div>
                    <div class="stat-value">{{ totals.count }}</div>
                </div>
                <div class="stat-tile">
                    <div class="stat-label">{{ $t("hr.monthly_payroll") }}</div>
                    <div class="stat-value">{{ money(totals.salary, "EGP", locale) }}</div>
                </div>
            </div>

            <form
                class="border-line bg-surface flex flex-wrap items-end gap-3 rounded-xl border px-4 py-3"
                @submit.prevent="apply"
            >
                <label class="text-ink-soft flex min-w-0 flex-1 flex-col text-sm font-medium">
                    {{ $t("app.actions.search") }}
                    <input
                        v-model="q"
                        type="search"
                        :placeholder="$t('hr.search_placeholder')"
                        class="mt-1 w-full rounded-lg border px-3 py-2 text-sm"
                    />
                </label>
                <label class="text-ink-soft flex flex-col text-sm font-medium">
                    {{ $t("hr.status") }}
                    <select v-model="status" class="mt-1 rounded-lg border px-3 py-2 text-sm">
                        <option value="">{{ $t("hr.all_statuses") }}</option>
                        <option value="active">{{ $t("hr.active") }}</option>
                        <option value="inactive">{{ $t("hr.inactive") }}</option>
                    </select>
                </label>
                <button type="submit" class="btn-primary">{{ $t("app.actions.show") }}</button>
            </form>

            <EmptyState v-if="employees.data.length === 0" :title="$t('hr.no_employees')" />

            <div v-else class="border-line bg-surface overflow-hidden rounded-xl border">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-surface-alt text-start">
                            <th scope="col" class="text-ink-muted px-4 py-2 text-start font-medium">
                                {{ $t("hr.name") }}
                            </th>
                            <th scope="col" class="text-ink-muted px-4 py-2 text-start font-medium">
                                {{ $t("hr.job_title") }}
                            </th>
                            <th scope="col" class="text-ink-muted px-4 py-2 text-start font-medium">
                                {{ $t("hr.salary") }}
                            </th>
                            <th scope="col" class="text-ink-muted px-4 py-2 text-start font-medium">
                                {{ $t("hr.taken") }}
                            </th>
                            <th scope="col" class="text-ink-muted px-4 py-2 text-start font-medium">
                                {{ $t("hr.balance") }}
                            </th>
                            <th
                                scope="col"
                                class="text-ink-muted px-4 py-2 text-start font-medium"
                            ></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="employee in employees.data"
                            :key="employee.id"
                            class="border-line border-t"
                        >
                            <td class="px-4 py-2">
                                <a
                                    :href="`/businesses/${business.id}/hr/employees/${employee.id}`"
                                    class="text-brand-ink font-semibold hover:underline"
                                >
                                    {{ employee.name }}
                                </a>
                                <div class="text-ink-muted text-xs">
                                    {{ employee.code }}
                                    <span v-if="employee.phone"> · {{ employee.phone }}</span>
                                </div>
                            </td>
                            <td class="text-ink-soft px-4 py-2">{{ employee.job_title ?? "—" }}</td>
                            <td class="px-4 py-2">{{ money(employee.salary, "EGP", locale) }}</td>
                            <td class="px-4 py-2">{{ money(employee.taken, "EGP", locale) }}</td>
                            <td
                                class="px-4 py-2 font-semibold"
                                :class="balanceTone(employee.balance)"
                            >
                                {{ money(employee.balance, "EGP", locale) }}
                            </td>
                            <td class="px-4 py-2">
                                <a
                                    :href="`/businesses/${business.id}/hr/employees/${employee.id}/edit`"
                                    class="text-brand-ink text-xs font-semibold hover:underline"
                                >
                                    {{ $t("app.edit") }}
                                </a>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Pagination :links="employees.links" />
        </div>
    </AppLayout>
</template>
