<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Expenses (F9.3): one row per expense, newest incurred first.
// The status is derived from the movement ledger — paid is the
// sum of the expense's POSTED expense_payout movements.
interface ExpenseRow {
    id: number;
    expense_number: string;
    incurred_at: string;
    category: { id: number; code: string; name_ar: string; name_en: string } | null;
    supplier: { id: number; name: string } | null;
    branch: { id: number; name_ar: string } | null;
    total_amount: string;
    tax_amount: string;
    paid: string;
    remaining: string;
    currency: string;
    status: string;
}

interface Paginator {
    data: ExpenseRow[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    expenses: Paginator;
    filters: {
        status?: string;
        gl_account_id?: string;
        branch_id?: string;
        supplier_id?: string;
        date_from?: string;
        date_to?: string;
    };
    categories: { id: number; code: string; name_ar: string; name_en: string }[];
    branches: { id: number; name_ar: string }[];
    suppliers: { id: number; name: string }[];
    canManage: boolean;
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex items-center justify-between gap-4">
                    <h1 class="text-2xl font-bold">{{ $t("expenses.title") }}</h1>
                    <div class="flex gap-2">
                        <a
                            :href="`/businesses/${props.business.id}/recurring-expenses`"
                            class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium"
                        >
                            {{ $t("expenses.recurring") }}
                        </a>
                        <a
                            v-if="props.canManage"
                            :href="`/businesses/${props.business.id}/expenses/create`"
                            class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white"
                        >
                            {{ $t("expenses.new_expense") }}
                        </a>
                    </div>
                </div>
            </div>

            <form
                method="get"
                :action="`/businesses/${props.business.id}/expenses`"
                class="grid grid-cols-2 gap-3 rounded-xl border border-slate-200 bg-white p-4 text-sm shadow-sm md:grid-cols-3"
            >
                <div>
                    <label class="block text-xs text-slate-500">{{ $t("expenses.status") }}</label>
                    <select
                        name="status"
                        :value="props.filters.status ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                    >
                        <option value="">—</option>
                        <option value="unpaid">{{ $t("expenses.unpaid") }}</option>
                        <option value="partially_paid">{{ $t("expenses.partially_paid") }}</option>
                        <option value="paid">{{ $t("expenses.paid_status") }}</option>
                        <option value="cancelled">{{ $t("expenses.cancelled") }}</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs text-slate-500">{{
                        $t("expenses.category")
                    }}</label>
                    <select
                        name="gl_account_id"
                        :value="props.filters.gl_account_id ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                    >
                        <option value="">—</option>
                        <option
                            v-for="category in props.categories"
                            :key="category.id"
                            :value="category.id"
                        >
                            {{ category.code }} · {{ category.name_ar }}
                        </option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs text-slate-500">{{ $t("expenses.branch") }}</label>
                    <select
                        name="branch_id"
                        :value="props.filters.branch_id ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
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
                </div>
                <div>
                    <label class="block text-xs text-slate-500">{{
                        $t("expenses.supplier")
                    }}</label>
                    <select
                        name="supplier_id"
                        :value="props.filters.supplier_id ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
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
                </div>
                <div>
                    <label class="block text-xs text-slate-500"> {{ $t("expenses.from") }} </label>
                    <input
                        name="date_from"
                        type="date"
                        :value="props.filters.date_from ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                    />
                </div>
                <div>
                    <label class="block text-xs text-slate-500"> {{ $t("expenses.to") }} </label>
                    <input
                        name="date_to"
                        type="date"
                        :value="props.filters.date_to ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                    />
                </div>
                <div class="flex items-end">
                    <button
                        type="submit"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white"
                    >
                        {{ $t("app.filter") }}
                    </button>
                </div>
            </form>

            <EmptyState
                v-if="props.expenses.data.length === 0"
                :title="$t('expenses.no_expenses')"
            />

            <div v-else class="flex flex-col gap-3">
                <a
                    v-for="expense in props.expenses.data"
                    :key="expense.id"
                    :href="`/businesses/${props.business.id}/expenses/${expense.id}`"
                    class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                >
                    <div class="flex items-center justify-between gap-3">
                        <div class="font-semibold">{{ expense.expense_number }}</div>
                        <span
                            class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                        >
                            {{ $t(`expenses.${expense.status}`) }}
                        </span>
                    </div>
                    <dl class="mt-3 grid grid-cols-3 gap-3 text-sm">
                        <div>
                            <dt class="text-xs text-slate-500">{{ $t("expenses.category") }}</dt>
                            <dd class="font-medium">{{ expense.category?.name_ar ?? "—" }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">
                                {{ $t("expenses.total_amount") }}
                            </dt>
                            <dd class="font-medium">
                                {{ expense.total_amount }} {{ expense.currency }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">{{ $t("expenses.remaining") }}</dt>
                            <dd class="font-medium">
                                {{ expense.remaining }} {{ expense.currency }}
                            </dd>
                        </div>
                    </dl>
                    <p class="mt-2 text-xs text-slate-500">
                        {{ expense.incurred_at }} ·
                        {{ expense.supplier?.name ?? $t("expenses.no_supplier") }}
                    </p>
                </a>
            </div>

            <div
                v-if="props.expenses.last_page > 1"
                class="flex items-center justify-between text-sm"
            >
                <a
                    v-if="props.expenses.prev_page_url"
                    :href="props.expenses.prev_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5"
                >
                    {{ $t("app.previous") }}
                </a>
                <span class="text-slate-500">
                    {{ props.expenses.current_page }} / {{ props.expenses.last_page }}
                </span>
                <a
                    v-if="props.expenses.next_page_url"
                    :href="props.expenses.next_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5"
                >
                    {{ $t("app.next") }}
                </a>
            </div>
        </div>
    </AppLayout>
</template>
