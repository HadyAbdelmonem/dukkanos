<script setup lang="ts">
import { computed } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import FieldError from "../../../Components/FieldError.vue";

// Edit a recurring expense template (F9.3, E9.6). The edit
// applies to FUTURE occurrences only — already generated
// expenses are untouched.
interface Template {
    id: number;
    recurring_number: string;
    gl_account_id: number;
    branch_id: number | null;
    supplier_id: number | null;
    default_cash_account_id: number | null;
    amount: string;
    tax_amount: string;
    frequency: string;
    interval: number;
    next_due_at: string;
    ends_at: string | null;
    notes: string | null;
}

const props = defineProps<{
    business: { id: number; name: string; currency: string };
    template: Template;
    categories: { id: number; code: string; name_ar: string; name_en: string }[];
    branches: { id: number; name_ar: string }[];
    suppliers: { id: number; name: string }[];
    payAccounts?: { id: number; name_ar: string; name_en: string; currency: string }[];
}>();

const form = useForm({
    gl_account_id: props.template.gl_account_id,
    branch_id: props.template.branch_id ?? "",
    supplier_id: props.template.supplier_id ?? "",
    default_cash_account_id: props.template.default_cash_account_id ?? "",
    amount: props.template.amount,
    tax_amount: props.template.tax_amount,
    frequency: props.template.frequency,
    interval: props.template.interval,
    next_due_at: props.template.next_due_at.slice(0, 10),
    ends_at: props.template.ends_at ? props.template.ends_at.slice(0, 10) : "",
    notes: props.template.notes ?? "",
});

// Upcoming generation preview (Batch D): the next occurrence
// dates from next_due_at, mirroring the server calendar math.
const upcomingDates = computed<string[]>(() => {
    if (!form.next_due_at) return [];
    const dates: string[] = [];
    let due = new Date(`${form.next_due_at}T00:00:00`);
    const interval = Math.max(1, Number(form.interval) || 1);
    while (dates.length < 5) {
        const iso = due.toISOString().slice(0, 10);
        if (form.ends_at && iso > form.ends_at) break;
        dates.push(iso);
        const next = new Date(due);
        if (form.frequency === "weekly") next.setDate(next.getDate() + 7 * interval);
        else if (form.frequency === "yearly") next.setFullYear(next.getFullYear() + interval);
        else {
            const day = next.getDate();
            next.setDate(1);
            next.setMonth(next.getMonth() + interval);
            const lastDay = new Date(next.getFullYear(), next.getMonth() + 1, 0).getDate();
            next.setDate(Math.min(day, lastDay));
        }
        due = next;
    }
    return dates;
});

function submit() {
    form.transform((data) => ({
        gl_account_id: data.gl_account_id,
        branch_id: data.branch_id === "" ? null : Number(data.branch_id),
        supplier_id: data.supplier_id === "" ? null : Number(data.supplier_id),
        default_cash_account_id:
            data.default_cash_account_id === "" ? null : Number(data.default_cash_account_id),
        amount: data.amount,
        tax_amount: data.tax_amount === "" ? null : data.tax_amount,
        frequency: data.frequency,
        interval: data.interval,
        next_due_at: data.next_due_at,
        ends_at: data.ends_at === "" ? null : data.ends_at,
        notes: data.notes === "" ? null : data.notes,
    })).patch(`/businesses/${props.business.id}/recurring-expenses/${props.template.id}`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ props.template.recurring_number }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                novalidate
                @submit.prevent="submit"
            >
                <div>
                    <label for="gl_account_id" class="block text-sm font-medium text-slate-700">
                        {{ $t("expenses.category") }}
                    </label>
                    <select
                        id="gl_account_id"
                        v-model="form.gl_account_id"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="category in props.categories"
                            :key="category.id"
                            :value="category.id"
                        >
                            {{ category.code }} · {{ category.name_ar }}
                        </option>
                    </select>
                    <p v-if="form.errors.gl_account_id" class="mt-1 text-xs text-red-600">
                        {{ form.errors.gl_account_id }}
                    </p>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="branch_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("expenses.branch") }}
                        </label>
                        <select
                            id="branch_id"
                            v-model="form.branch_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">—</option>
                            <option
                                v-for="branch in props.branches"
                                :key="branch.id"
                                :value="branch.id"
                            >
                                {{ branch.name_ar }}
                            </option>
                        </select>
                        <FieldError :message="form.errors.branch_id" />
                    </div>
                    <div>
                        <label for="supplier_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("expenses.supplier") }}
                        </label>
                        <select
                            id="supplier_id"
                            v-model="form.supplier_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">—</option>
                            <option
                                v-for="supplier in props.suppliers"
                                :key="supplier.id"
                                :value="supplier.id"
                            >
                                {{ supplier.name }}
                            </option>
                        </select>
                        <FieldError :message="form.errors.supplier_id" />
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="amount" class="block text-sm font-medium text-slate-700">
                            {{ $t("expenses.amount") }} ({{ props.business.currency }})
                        </label>
                        <input
                            id="amount"
                            v-model="form.amount"
                            type="number"
                            step="0.0001"
                            min="0"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.amount" class="mt-1 text-xs text-red-600">
                            {{ form.errors.amount }}
                        </p>
                    </div>
                    <div>
                        <label for="tax_amount" class="block text-sm font-medium text-slate-700">
                            {{ $t("expenses.tax_amount") }}
                        </label>
                        <input
                            id="tax_amount"
                            v-model="form.tax_amount"
                            type="number"
                            step="0.0001"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.tax_amount" class="mt-1 text-xs text-red-600">
                            {{ form.errors.tax_amount }}
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="frequency" class="block text-sm font-medium text-slate-700">
                            {{ $t("expenses.frequency") }}
                        </label>
                        <select
                            id="frequency"
                            v-model="form.frequency"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="weekly">{{ $t("expenses.weekly") }}</option>
                            <option value="monthly">{{ $t("expenses.monthly") }}</option>
                            <option value="yearly">{{ $t("expenses.yearly") }}</option>
                        </select>
                        <FieldError :message="form.errors.frequency" />
                    </div>
                    <div>
                        <label for="interval" class="block text-sm font-medium text-slate-700">
                            {{ $t("expenses.interval") }}
                        </label>
                        <input
                            id="interval"
                            v-model.number="form.interval"
                            type="number"
                            min="1"
                            step="1"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.interval" class="mt-1 text-xs text-red-600">
                            {{ form.errors.interval }}
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="next_due_at" class="block text-sm font-medium text-slate-700">
                            {{ $t("expenses.next_due_at") }}
                        </label>
                        <input
                            id="next_due_at"
                            v-model="form.next_due_at"
                            type="date"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.next_due_at" class="mt-1 text-xs text-red-600">
                            {{ $datetime(form.errors.next_due_at) }}
                        </p>
                    </div>
                    <div>
                        <label for="ends_at" class="block text-sm font-medium text-slate-700">
                            {{ $t("expenses.ends_at") }}
                        </label>
                        <input
                            id="ends_at"
                            v-model="form.ends_at"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.ends_at" class="mt-1 text-xs text-red-600">
                            {{ $datetime(form.errors.ends_at) }}
                        </p>
                    </div>
                </div>

                <div>
                    <label
                        for="default_cash_account_id"
                        class="block text-sm font-medium text-slate-700"
                    >
                        {{ $t("expenses.default_cash_account") }}
                    </label>
                    <select
                        id="default_cash_account_id"
                        v-model="form.default_cash_account_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">—</option>
                        <option
                            v-for="account in props.payAccounts ?? []"
                            :key="account.id"
                            :value="account.id"
                        >
                            {{ account.name_ar }} · {{ account.currency }}
                        </option>
                    </select>
                    <FieldError :message="form.errors.default_cash_account_id" />
                </div>

                <div
                    v-if="upcomingDates.length > 0"
                    class="rounded-lg border border-slate-200 p-3 text-sm"
                >
                    <p class="font-medium text-slate-700">
                        {{ $t("expenses.upcoming_dates") }}
                    </p>
                    <p class="mt-1 text-slate-600">{{ upcomingDates.join(" · ") }}</p>
                </div>

                <div>
                    <label for="notes" class="block text-sm font-medium text-slate-700">
                        {{ $t("expenses.notes") }}
                    </label>
                    <textarea
                        id="notes"
                        v-model="form.notes"
                        rows="2"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <FieldError :message="form.errors.notes" />
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                >
                    {{ $t("app.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
