<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { reactive, watch } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import { money } from "../../../utils/format";
import { usePage } from "@inertiajs/vue3";
import EmptyState from "../../../components/ui/EmptyState.vue";

const locale = (usePage().props.locale as string) ?? "ar";

// Cash accounts center (F2.9, E2.6; overview F9.1). The server
// sends only the accounts this user may view, and money columns
// only when they may view that account's balance — a null money
// value is a permission, not missing data. The expected balance
// is opening + all posted/reversed movements; the opening balance
// is its own column, never the balance.
interface AccountRow {
    id: number;
    name_ar: string;
    name_en: string;
    type: string;
    currency: string;
    status: string;
    masked_identifier: string | null;
    branch_id: number | null;
    branch_name: string | null;
    opening_balance: string | null;
    period_inflows: string | null;
    period_outflows: string | null;
    expected_balance: string | null;
    last_reconciliation_date: string | null;
}

interface Paginator {
    data: AccountRow[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
}

interface Totals {
    currency: string;
    opening_balance: string;
    period_inflows: string;
    period_outflows: string;
    expected_balance: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    accounts: Paginator;
    period: { from: string; to: string };
    totals: Totals | null;
    filters: {
        q: string;
        type: string | null;
        status: string | null;
        branch_id: number | null;
    };
    types: string[];
    statuses: string[];
    branches: { id: number; name_ar: string }[];
    canManage: boolean;
}>();

const filters = reactive({
    q: props.filters.q,
    type: props.filters.type ?? "",
    status: props.filters.status ?? "",
    branch_id: props.filters.branch_id === null ? "" : String(props.filters.branch_id),
    date_from: props.period.from,
    date_to: props.period.to,
});

function applyFilters(): void {
    router.get(`/businesses/${props.business.id}/cash-accounts`, filters, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

// Live name search (Batch C): debounced, other filters preserved.
let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(
    () => filters.q,
    () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(applyFilters, 300);
    },
);
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold">{{ $t("cash_accounts.title") }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ props.business.name }}</p>
                </div>
                <div class="flex items-center gap-2">
                    <a
                        :href="`/businesses/${props.business.id}/cash/search`"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700"
                    >
                        {{ $t("cash_accounts.search_transactions") }}
                    </a>
                    <a
                        v-if="props.canManage"
                        :href="`/businesses/${props.business.id}/cash-accounts/create`"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white"
                    >
                        {{ $t("cash_accounts.create_account") }}
                    </a>
                </div>
            </div>

            <form
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="applyFilters"
            >
                <label class="flex min-w-44 flex-1 flex-col gap-1 text-sm text-slate-600">
                    {{ $t("app.actions.search") }}
                    <input
                        v-model="filters.q"
                        type="search"
                        :placeholder="$t('cash_accounts.search_by_name')"
                        class="rounded-lg border border-slate-300 px-2 py-1.5"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm text-slate-600">
                    {{ $t("cash_accounts.type") }}
                    <select
                        v-model="filters.type"
                        class="rounded-lg border border-slate-300 px-2 py-1.5"
                        @change="applyFilters"
                    >
                        <option value="">{{ $t("cash_accounts.all_types") }}</option>
                        <option v-for="type in props.types" :key="type" :value="type">
                            {{ $t(`cash_accounts.types.${type}`) }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm text-slate-600">
                    {{ $t("cash_accounts.status") }}
                    <select
                        v-model="filters.status"
                        class="rounded-lg border border-slate-300 px-2 py-1.5"
                        @change="applyFilters"
                    >
                        <option value="">{{ $t("cash_accounts.all_statuses") }}</option>
                        <option v-for="status in props.statuses" :key="status" :value="status">
                            {{ $t(`cash_accounts.statuses.${status}`) }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm text-slate-600">
                    {{ $t("cash_accounts.branch") }}
                    <select
                        v-model="filters.branch_id"
                        class="rounded-lg border border-slate-300 px-2 py-1.5"
                        @change="applyFilters"
                    >
                        <option value="">{{ $t("cash_accounts.all_branches") }}</option>
                        <option
                            v-for="branch in props.branches"
                            :key="branch.id"
                            :value="String(branch.id)"
                        >
                            {{ branch.name_ar }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm text-slate-600">
                    {{ $t("cash_accounts.period_from") }}
                    <input
                        v-model="filters.date_from"
                        type="date"
                        class="rounded-lg border border-slate-300 px-2 py-1.5"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm text-slate-600">
                    {{ $t("cash_accounts.period_to") }}
                    <input
                        v-model="filters.date_to"
                        type="date"
                        class="rounded-lg border border-slate-300 px-2 py-1.5"
                    />
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white"
                >
                    {{ $t("cash_accounts.apply_period") }}
                </button>
            </form>

            <EmptyState
                v-if="props.accounts.data.length === 0"
                :title="$t('cash_accounts.no_accounts')"
                :message="$t('cash_accounts.no_accounts_hint')"
            />

            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="account in props.accounts.data"
                    :key="account.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <div class="flex items-center justify-between gap-4">
                        <div>
                            <a
                                :href="`/businesses/${props.business.id}/cash-accounts/${account.id}`"
                                class="text-base font-semibold text-slate-900 hover:underline"
                            >
                                {{ account.name_ar }} / {{ account.name_en }}
                            </a>
                            <p class="mt-0.5 text-sm text-slate-500">
                                {{ $t(`cash_accounts.types.${account.type}`) }} ·
                                {{ $t(`cash_accounts.statuses.${account.status}`) }} ·
                                {{ account.currency }}
                                <span v-if="account.masked_identifier">
                                    · {{ account.masked_identifier }}
                                </span>
                                <span v-if="account.branch_name">
                                    · {{ account.branch_name }}
                                </span>
                            </p>
                        </div>
                        <p class="text-sm font-medium text-slate-900">
                            <span v-if="account.expected_balance !== null">
                                {{
                                    account.expected_balance === null
                                        ? "—"
                                        : money(account.expected_balance, account.currency, locale)
                                }}
                            </span>
                            <span v-else class="text-slate-400">—</span>
                        </p>
                    </div>
                    <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-1 text-sm sm:grid-cols-4">
                        <div>
                            <dt class="text-slate-500">
                                {{ $t("cash_accounts.opening_balance") }}
                            </dt>
                            <dd class="font-medium text-slate-900">
                                <span v-if="account.opening_balance !== null">
                                    {{
                                        account.opening_balance === null
                                            ? "—"
                                            : money(
                                                  account.opening_balance,
                                                  account.currency,
                                                  locale,
                                              )
                                    }}
                                </span>
                                <span v-else class="text-slate-400">—</span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">{{ $t("cash_accounts.period_inflows") }}</dt>
                            <dd class="font-medium text-slate-900">
                                <span v-if="account.period_inflows !== null">
                                    {{ money(account.period_inflows, account.currency, locale) }}
                                </span>
                                <span v-else class="text-slate-400">—</span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">
                                {{ $t("cash_accounts.period_outflows") }}
                            </dt>
                            <dd class="font-medium text-slate-900">
                                <span v-if="account.period_outflows !== null">
                                    {{ money(account.period_outflows, account.currency, locale) }}
                                </span>
                                <span v-else class="text-slate-400">—</span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">
                                {{ $t("cash_accounts.last_reconciliation_date") }}
                            </dt>
                            <dd class="font-medium text-slate-900">
                                {{
                                    account.last_reconciliation_date ??
                                    $t("cash_accounts.never_reconciled")
                                }}
                            </dd>
                        </div>
                    </dl>
                    <p class="mt-2 text-sm">
                        <a
                            :href="`/businesses/${props.business.id}/cash-accounts/${account.id}/movements`"
                            class="font-semibold text-slate-700 hover:underline"
                        >
                            {{ $t("cash_accounts.ledger") }}
                        </a>
                    </p>
                </li>
            </ul>

            <div
                v-if="props.totals !== null"
                class="flex items-center justify-between gap-4 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-semibold text-slate-900"
            >
                <span>{{ $t("cash_accounts.totals") }} ({{ props.totals.currency }})</span>
                <span>
                    {{ $t("cash_accounts.expected_balance") }}:
                    {{ money(props.totals.expected_balance, props.totals.currency, locale) }}
                </span>
            </div>

            <div
                v-if="props.accounts.last_page > 1"
                class="flex items-center justify-between text-sm text-slate-500"
            >
                <a
                    v-if="props.accounts.prev_page_url"
                    :href="props.accounts.prev_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 hover:bg-slate-50"
                >
                    {{ $t("audit.previous") }}
                </a>
                <span v-else />
                <span>
                    {{ $t("audit.page") }} {{ props.accounts.current_page }} /
                    {{ props.accounts.last_page }}
                </span>
                <a
                    v-if="props.accounts.next_page_url"
                    :href="props.accounts.next_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 hover:bg-slate-50"
                >
                    {{ $t("audit.next") }}
                </a>
                <span v-else />
            </div>
        </div>
    </AppLayout>
</template>
