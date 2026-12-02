<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Cash accounts list (F2.9, E2.6). The server sends only the
// accounts this user may view, and a balance only when they may
// view that account's balance — a null balance is a permission,
// not missing data.
interface AccountRow {
    id: number;
    name_ar: string;
    name_en: string;
    type: string;
    currency: string;
    status: string;
    masked_identifier: string | null;
    balance: string | null;
}

interface Paginator {
    data: AccountRow[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    accounts: Paginator;
    canManage: boolean;
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold">{{ $t("cash_accounts.title") }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ props.business.name }}</p>
                </div>
                <a
                    v-if="props.canManage"
                    :href="`/businesses/${props.business.id}/cash-accounts/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white"
                >
                    {{ $t("cash_accounts.create_account") }}
                </a>
            </div>

            <EmptyState
                v-if="props.accounts.data.length === 0"
                :title="$t('cash_accounts.no_accounts')"
                :message="$t('cash_accounts.no_accounts_hint')"
            />

            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="account in props.accounts.data"
                    :key="account.id"
                    class="flex items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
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
                        </p>
                    </div>
                    <p class="text-sm font-medium text-slate-900">
                        <span v-if="account.balance !== null">
                            {{ account.balance }} {{ account.currency }}
                        </span>
                        <span v-else class="text-slate-400">—</span>
                    </p>
                </li>
            </ul>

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
