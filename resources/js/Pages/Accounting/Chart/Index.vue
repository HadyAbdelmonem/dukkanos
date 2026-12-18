<script setup lang="ts">
import { computed, ref } from "vue";
import { Link, router, usePage } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import { money } from "../../../utils/format";
import PrintButton from "../../../Components/PrintButton.vue";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Chart of accounts (F4.1): the tree, ordered by
// code so parents come before their children.
// Indentation is by the code's depth in the tree.
const props = defineProps<{
    business: { id: number; name: string };
    accounts: {
        id: number;
        parent_id: number | null;
        code: string;
        name_ar: string;
        name_en: string | null;
        account_type: string;
        normal_balance: string;
        is_system: boolean;
        is_active: boolean;
        balance_side: string;
        balance: string;
    }[];
    types: string[];
    normalBalances: string[];
}>();

const page = usePage<{ permissions?: string[] }>();
const canManage = computed(
    () =>
        page.props.permissions === undefined ||
        page.props.permissions.includes("accounting.manage"),
);

const search = ref("");
const typeFilter = ref("");
const statusFilter = ref("");

const filtered = computed(() => {
    const needle = search.value.trim().toLowerCase();
    return props.accounts.filter((account) => {
        if (typeFilter.value !== "" && account.account_type !== typeFilter.value) {
            return false;
        }
        if (statusFilter.value === "active" && !account.is_active) {
            return false;
        }
        if (statusFilter.value === "inactive" && account.is_active) {
            return false;
        }
        if (needle === "") {
            return true;
        }
        return (
            account.code.toLowerCase().includes(needle) ||
            account.name_ar.toLowerCase().includes(needle) ||
            (account.name_en ?? "").toLowerCase().includes(needle)
        );
    });
});

function depth(accountId: number): number {
    // Display only: walk the parent chain.
    const byId = new Map(props.accounts.map((a) => [a.id, a]));
    let depth = 0;
    let current = byId.get(accountId);
    while (current?.parent_id !== null && current?.parent_id !== undefined) {
        depth += 1;
        current = byId.get(current.parent_id);
    }
    return depth;
}

function seed(): void {
    router.post(
        `/businesses/${props.business.id}/accounting/chart/seed`,
        {},
        { preserveScroll: true },
    );
}

function setActive(accountId: number, isActive: boolean): void {
    const account = props.accounts.find((row) => row.id === accountId);
    if (
        !isActive &&
        account &&
        Number(account.balance) !== 0 &&
        !window.confirm(
            trans("accounting.chart_deactivate_balance", { balance: money(account.balance, null) }),
        )
    ) {
        return;
    }
    router.patch(
        `/businesses/${props.business.id}/accounting/chart/${accountId}/active`,
        { is_active: isActive },
        { preserveScroll: true },
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("accounting.chart_of_accounts") }}</h1>
                <PrintButton />
                <Link
                    v-if="canManage"
                    :href="`/businesses/${props.business.id}/accounting/chart/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("accounting.chart_account") }}
                </Link>
            </div>

            <div
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 print:hidden"
            >
                <label class="flex min-w-52 flex-1 flex-col gap-1 text-sm">
                    {{ $t("accounting.chart_search") }}
                    <input
                        v-model="search"
                        type="search"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("accounting.chart_type") }}
                    <select
                        v-model="typeFilter"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("accounting.chart_all_types") }}</option>
                        <option v-for="type in props.types" :key="type" :value="type">
                            {{ $t(`accounting.chart_type_${type}`) }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("accounting.journal_filter_status") }}
                    <select
                        v-model="statusFilter"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("accounting.chart_all_statuses") }}</option>
                        <option value="active">{{ $t("accounting.chart_active") }}</option>
                        <option value="inactive">{{ $t("accounting.chart_inactive") }}</option>
                    </select>
                </label>
            </div>

            <p
                v-if="props.accounts.length === 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500"
            >
                {{ $t("accounting.chart_empty") }}
            </p>
            <p
                v-else-if="filtered.length === 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500"
            >
                {{ $t("accounting.chart_no_results") }}
            </p>

            <button
                v-if="props.accounts.length === 0 && canManage"
                type="button"
                class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                @click="seed"
            >
                {{ $t("accounting.chart_seed") }}
            </button>

            <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full table-fixed text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-start">
                            <th
                                class="w-20 px-4 py-2 text-start font-medium text-slate-500"
                            >
                                {{ $t("accounting.chart_code") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("accounting.chart_name") }}
                            </th>
                            <th
                                class="w-24 px-4 py-2 text-start font-medium text-slate-500"
                            >
                                {{ $t("accounting.chart_type") }}
                            </th>
                            <th
                                class="w-20 px-4 py-2 text-start font-medium text-slate-500"
                            >
                                {{ $t("accounting.chart_normal_balance") }}
                            </th>
                            <th
                                class="w-20 px-4 py-2 text-start font-medium text-slate-500"
                            >
                                {{ $t("accounting.chart_system") }}
                            </th>
                            <th
                                class="w-20 px-4 py-2 text-start font-medium text-slate-500"
                            >
                                {{ $t("accounting.chart_status") }}
                            </th>
                            <th class="w-44 px-4 py-2 text-end font-medium text-slate-500">
                                {{ $t("accounting.chart_balance") }}
                            </th>
                            <th class="w-28 px-4 py-2 print:hidden"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="account in filtered"
                            :key="account.id"
                            class="border-b border-slate-200 last:border-0 md:h-12"
                        >
                            <td class="whitespace-nowrap px-4 py-2 align-middle">
                                <Link
                                    :href="`/businesses/${props.business.id}/accounting/chart/${account.id}/edit`"
                                    class="font-medium text-slate-900 hover:underline"
                                >
                                    {{ account.code }}
                                </Link>
                            </td>
                            <td class="px-4 py-2 align-middle md:max-w-0">
                                <span
                                    class="chart-name md:block md:truncate"
                                    :style="{
                                        '--indent': `${depth(account.id) * 20}px`,
                                    }"
                                    :title="
                                        account.name_en
                                            ? `${account.name_ar} — ${account.name_en}`
                                            : account.name_ar
                                    "
                                >
                                    {{ account.name_ar }}
                                    <span v-if="account.name_en" class="text-slate-500">
                                        ({{ account.name_en }})
                                    </span>
                                </span>
                            </td>
                            <td
                                class="whitespace-nowrap px-4 py-2 align-middle text-slate-600"
                            >
                                {{ $t(`accounting.chart_type_${account.account_type}`) }}
                            </td>
                            <td
                                class="whitespace-nowrap px-4 py-2 align-middle text-slate-600"
                            >
                                {{ $t(`accounting.chart_normal_${account.normal_balance}`) }}
                            </td>
                            <td
                                class="whitespace-nowrap px-4 py-2 align-middle text-slate-600"
                            >
                                {{
                                    account.is_system
                                        ? $t("accounting.chart_system")
                                        : $t("accounting.chart_custom")
                                }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-2 align-middle">
                                <span
                                    class="rounded-full px-2 py-0.5 text-xs font-medium"
                                    :class="
                                        account.is_active
                                            ? 'bg-emerald-100 text-emerald-800'
                                            : 'bg-slate-100 text-slate-600'
                                    "
                                >
                                    {{
                                        account.is_active
                                            ? $t("accounting.chart_active")
                                            : $t("accounting.chart_inactive")
                                    }}
                                </span>
                            </td>
                            <td
                                class="whitespace-nowrap px-4 py-2 align-middle text-end tabular-nums"
                            >
                                <span class="font-medium">{{
                                    money(account.balance, null)
                                }}</span>
                                <span
                                    class="ms-1 rounded-full bg-slate-100 px-1.5 py-0.5 text-xs text-slate-600"
                                >
                                    {{
                                        account.balance_side === "credit"
                                            ? $t("accounting.chart_normal_credit")
                                            : $t("accounting.chart_normal_debit")
                                    }}
                                </span>
                            </td>
                            <td class="px-4 py-2 align-middle print:hidden">
                                <button
                                    v-if="canManage"
                                    type="button"
                                    class="whitespace-nowrap rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                    @click="setActive(account.id, !account.is_active)"
                                >
                                    {{
                                        account.is_active
                                            ? $t("accounting.chart_deactivate")
                                            : $t("accounting.chart_activate")
                                    }}
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

        </div>
    </AppLayout>
</template>

<style scoped>
/* The tree indent rides on the name so the codes stay in one straight
   column. Phones keep the plain card layout, so it applies from md up. */
@media (min-width: 768px) {
    .chart-name {
        padding-inline-start: var(--indent, 0);
    }
}
</style>
