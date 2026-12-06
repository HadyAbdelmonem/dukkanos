<script setup lang="ts">
import { Link, router } from "@inertiajs/vue3";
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
    }[];
    types: string[];
    normalBalances: string[];
}>();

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
                <Link
                    :href="`/businesses/${props.business.id}/accounting/chart/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("accounting.chart_account") }}
                </Link>
            </div>

            <button
                v-if="props.accounts.length === 0"
                type="button"
                class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                @click="seed"
            >
                {{ $t("accounting.chart_seed") }}
            </button>

            <ul class="flex flex-col gap-2">
                <li
                    v-for="account in props.accounts"
                    :key="account.id"
                    :style="{ marginInlineStart: `${depth(account.id) * 24}px` }"
                    class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <p class="text-sm">
                        <Link
                            :href="`/businesses/${props.business.id}/accounting/chart/${account.id}/edit`"
                            class="font-medium text-slate-900 hover:underline"
                        >
                            {{ account.code }} — {{ account.name_ar }}
                        </Link>
                        <span class="text-slate-500">
                            —
                            {{ $t(`accounting.chart_type_${account.account_type}`) }}
                            —
                            {{ $t(`accounting.chart_normal_${account.normal_balance}`) }}
                            —
                            {{
                                account.is_system
                                    ? $t("accounting.chart_system")
                                    : $t("accounting.chart_custom")
                            }}
                            —
                            {{
                                account.is_active
                                    ? $t("accounting.chart_active")
                                    : $t("accounting.chart_inactive")
                            }}
                        </span>
                    </p>
                    <button
                        type="button"
                        class="shrink-0 rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="setActive(account.id, !account.is_active)"
                    >
                        {{
                            account.is_active
                                ? $t("accounting.chart_deactivated")
                                : $t("accounting.chart_activated")
                        }}
                    </button>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
