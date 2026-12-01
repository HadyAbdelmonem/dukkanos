<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Cash account detail (F2.9, E2.6). The balance is sent only when
// the user may view it; the ledger is empty until F5.7.
const props = defineProps<{
    business: { id: number; name: string };
    account: {
        id: number;
        name_ar: string;
        name_en: string;
        type: string;
        currency: string;
        status: string;
        masked_identifier: string | null;
        balance: string | null;
        opening_date: string | null;
    };
    canViewBalances: boolean;
    canViewLedger: boolean;
    movements: unknown[];
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div>
                <h1 class="text-2xl font-bold">
                    {{ props.account.name_ar }} / {{ props.account.name_en }}
                </h1>
                <p class="mt-1 text-sm text-slate-500">{{ props.business.name }}</p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <dl class="flex flex-col gap-2 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ $t("cash_accounts.type") }}</dt>
                        <dd class="font-medium">
                            {{ $t(`cash_accounts.types.${props.account.type}`) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ $t("cash_accounts.status") }}</dt>
                        <dd class="font-medium">
                            {{ $t(`cash_accounts.statuses.${props.account.status}`) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ $t("cash_accounts.currency") }}</dt>
                        <dd class="font-medium">{{ props.account.currency }}</dd>
                    </div>
                    <div v-if="props.account.masked_identifier" class="flex justify-between gap-4">
                        <dt class="text-slate-500">
                            {{ $t("cash_accounts.masked_identifier") }}
                        </dt>
                        <dd class="font-medium">{{ props.account.masked_identifier }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ $t("cash_accounts.balance") }}</dt>
                        <dd class="font-medium">
                            <span v-if="props.canViewBalances && props.account.balance !== null">
                                {{ props.account.balance }} {{ props.account.currency }}
                            </span>
                            <span v-else class="text-slate-400">
                                {{ $t("cash_accounts.balance_hidden") }}
                            </span>
                        </dd>
                    </div>
                    <div v-if="props.account.opening_date" class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ $t("cash_accounts.opening_date") }}</dt>
                        <dd class="font-medium">{{ props.account.opening_date }}</dd>
                    </div>
                </dl>
            </div>

            <div>
                <h2 class="text-base font-semibold">{{ $t("cash_accounts.ledger") }}</h2>
                <div v-if="props.canViewLedger" class="mt-3">
                    <EmptyState
                        v-if="props.movements.length === 0"
                        :title="$t('cash_accounts.no_movements')"
                        message=""
                    />
                </div>
                <p v-else class="mt-3 text-sm text-slate-500">
                    {{ $t("cash_accounts.ledger_hidden") }}
                </p>
            </div>
        </div>
    </AppLayout>
</template>
