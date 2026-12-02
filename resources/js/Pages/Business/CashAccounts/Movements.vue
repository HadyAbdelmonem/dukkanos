<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// The cash-account ledger (F5.7): movements
// in posting order with the running balance
// per row. The balance is computed in the
// query order, never stored.
interface MovementRow {
    id: number;
    movement_number: string;
    direction: string;
    signed_amount: string;
    currency: string;
    movement_type: string;
    source_type: string;
    source_number: string | null;
    method_code: string | null;
    external_reference: string | null;
    transaction_at: string;
    posting_status: string;
    running_balance: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    account: { id: number; name_ar: string; name_en: string; currency: string; balance: string };
    movements: {
        data: MovementRow[];
        current_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div>
                <h1 class="text-2xl font-bold">{{ $t("cash_account_movements.title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ props.account.name_ar }} / {{ props.account.name_en }}
                </p>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t("cash_account_movements.balance") }}: {{ props.account.balance }}
                    {{ props.account.currency }}
                </p>
            </div>

            <EmptyState
                v-if="props.movements.data.length === 0"
                :title="$t('cash_account_movements.no_movements')"
                message=""
            />

            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="movement in props.movements.data"
                    :key="movement.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <div class="flex items-center justify-between gap-4">
                        <span class="text-base font-semibold text-slate-900">
                            {{ movement.movement_number }}
                        </span>
                        <span class="text-sm text-slate-500">
                            {{ movement.signed_amount }} {{ movement.currency }}
                        </span>
                    </div>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $t(`cash_account_movements.movement_types.${movement.movement_type}`) }}
                        ·
                        {{ movement.source_number ?? movement.source_type }}
                        ·
                        {{ $t(`payments.${movement.posting_status}`) }}
                    </p>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $t("cash_account_movements.running_balance") }}:
                        {{ movement.running_balance }} {{ movement.currency }}
                    </p>
                </li>
            </ul>

            <div class="flex items-center justify-between gap-4">
                <a
                    v-if="props.movements.prev_page_url"
                    :href="props.movements.prev_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1 text-sm font-semibold"
                >
                    {{ $t("app.previous") }}
                </a>
                <span v-else />
                <a
                    v-if="props.movements.next_page_url"
                    :href="props.movements.next_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1 text-sm font-semibold"
                >
                    {{ $t("app.next") }}
                </a>
            </div>
        </div>
    </AppLayout>
</template>
