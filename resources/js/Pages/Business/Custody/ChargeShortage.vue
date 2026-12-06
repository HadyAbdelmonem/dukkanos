<script setup lang="ts">
// Custody & advances (F9.7): charge a stock-count shortage
// to an employee. Only applied counts with a negative
// variance that were never charged appear here, each with
// its loss-value cap. The charge needs a reason and a second
// member's approval — never the maker's.
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

interface EmployeeOption {
    id: number;
    name: string;
}

interface Candidate {
    stock_count_line_id: number;
    count_number: string;
    product: { id: number; name: string | null };
    variance: string;
    average_cost: string;
    loss_value: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    employees: EmployeeOption[];
    candidates: Candidate[];
}>();

const form = useForm({
    employee_id: "",
    stock_count_line_id: "",
    amount: "",
    reason: "",
    approval: {
        approver_email: "",
        approver_password: "",
        reason: "",
    },
});

const selected = (): Candidate | undefined =>
    props.candidates.find(
        (candidate) => String(candidate.stock_count_line_id) === String(form.stock_count_line_id),
    );

const submit = (): void => {
    form.post(`/businesses/${props.business.id}/shortage-charges`);
};
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">
                    {{ $t("custody.charge_shortage") }}
                </h1>
                <a
                    :href="`/businesses/${props.business.id}/custody`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium"
                >
                    {{ $t("custody.title") }}
                </a>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white shadow-sm">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b text-start text-xs text-slate-500">
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.count_number") }}
                            </th>
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.product") }}
                            </th>
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.variance") }}
                            </th>
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.average_cost") }}
                            </th>
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.loss_value") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="candidate in props.candidates"
                            :key="candidate.stock_count_line_id"
                            class="border-b last:border-0"
                        >
                            <td class="px-4 py-2">
                                {{ candidate.count_number }}
                            </td>
                            <td class="px-4 py-2">
                                {{ candidate.product.name }}
                            </td>
                            <td class="px-4 py-2">{{ candidate.variance }}</td>
                            <td class="px-4 py-2">
                                {{ candidate.average_cost }}
                            </td>
                            <td class="px-4 py-2 font-medium">
                                {{ candidate.loss_value }}
                            </td>
                        </tr>
                    </tbody>
                </table>
                <EmptyState
                    v-if="props.candidates.length === 0"
                    :title="$t('custody.no_candidates')"
                />
            </div>

            <form
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 text-sm shadow-sm"
                @submit.prevent="submit"
            >
                <div>
                    <label class="block text-xs text-slate-500">{{
                        $t("custody.count_line")
                    }}</label>
                    <select
                        v-model="form.stock_count_line_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                    >
                        <option value="">—</option>
                        <option
                            v-for="candidate in props.candidates"
                            :key="candidate.stock_count_line_id"
                            :value="candidate.stock_count_line_id"
                        >
                            {{ candidate.count_number }} · {{ candidate.product.name }} ·
                            {{ candidate.loss_value }}
                        </option>
                    </select>
                    <p v-if="form.errors.stock_count_line_id" class="mt-1 text-xs text-red-600">
                        {{ form.errors.stock_count_line_id }}
                    </p>
                    <p v-if="selected()" class="mt-1 text-xs text-slate-500">
                        {{ $t("custody.loss_value") }}:
                        {{ selected()?.loss_value }}
                    </p>
                </div>
                <div>
                    <label class="block text-xs text-slate-500">{{ $t("custody.employee") }}</label>
                    <select
                        v-model="form.employee_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                    >
                        <option value="">—</option>
                        <option
                            v-for="employee in props.employees"
                            :key="employee.id"
                            :value="employee.id"
                        >
                            {{ employee.name }}
                        </option>
                    </select>
                    <p v-if="form.errors.employee_id" class="mt-1 text-xs text-red-600">
                        {{ form.errors.employee_id }}
                    </p>
                </div>
                <div>
                    <label class="block text-xs text-slate-500">{{ $t("custody.amount") }}</label>
                    <input
                        v-model="form.amount"
                        type="number"
                        step="0.0001"
                        min="0"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                    />
                    <p v-if="form.errors.amount" class="mt-1 text-xs text-red-600">
                        {{ form.errors.amount }}
                    </p>
                </div>
                <div>
                    <label class="block text-xs text-slate-500">{{ $t("custody.reason") }}</label>
                    <input
                        v-model="form.reason"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                    />
                    <p v-if="form.errors.reason" class="mt-1 text-xs text-red-600">
                        {{ form.errors.reason }}
                    </p>
                </div>
                <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                    <p class="font-medium">{{ $t("custody.approval") }}</p>
                    <div class="mt-2 flex flex-col gap-3">
                        <div>
                            <label class="block text-xs text-slate-500">{{
                                $t("custody.approver_email")
                            }}</label>
                            <input
                                v-model="form.approval.approver_email"
                                type="email"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                            />
                        </div>
                        <div>
                            <label class="block text-xs text-slate-500">{{
                                $t("custody.approver_password")
                            }}</label>
                            <input
                                v-model="form.approval.approver_password"
                                type="password"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                            />
                        </div>
                        <div>
                            <label class="block text-xs text-slate-500">{{
                                $t("custody.reason")
                            }}</label>
                            <input
                                v-model="form.approval.reason"
                                type="text"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                            />
                        </div>
                        <p v-if="form.errors.approval" class="text-xs text-red-600">
                            {{ form.errors.approval }}
                        </p>
                    </div>
                </div>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("custody.charge_shortage") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
