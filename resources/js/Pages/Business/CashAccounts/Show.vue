<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import LinkedRecords from "../../../components/LinkedRecords.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Cash account detail (F2.9, E2.6). The balance is sent only when
// the user may view it; the ledger is empty until F5.7.
interface LinkedRecordLink {
    type: string;
    id: number | string;
    label: string;
    number: string | null;
    status: string;
    url: string | null;
    amount: string | null;
}

interface LinkedRecordNode extends LinkedRecordLink {
    links: LinkedRecordLink[];
}

const props = defineProps<{
    business: { id: number; name: string };
    account: {
        id: number;
        name_ar: string;
        name_en: string;
        type: string;
        branch_id: number | null;
        currency: string;
        status: string;
        masked_identifier: string | null;
        balance: string | null;
        opening_balance: string;
        opening_date: string | null;
        reconciliation_policy: string;
        overdraft_allowed: boolean;
        allowed_methods: string[] | null;
        assigned_user_ids: number[];
        branch_name: string | null;
    };
    canViewBalances: boolean;
    canViewLedger: boolean;
    canManage: boolean;
    assignedUsers: { id: number; name: string }[];
    movements: {
        id: number;
        movement_number: string;
        direction: string;
        signed_amount: string;
        currency: string;
        movement_type: string;
        source_number: string | null;
        posting_status: string;
        transaction_at: string;
    }[];
    linkedRecords: LinkedRecordNode | null;
}>();

const base = `/businesses/${props.business.id}/cash-accounts/${props.account.id}`;
// Sessions are drawer-only (the backend refuses other types);
// statements belong to bank/wallet-style accounts.
const showSessions = props.account.type === "cashbox";
const showStatements = !["cashbox", "custody"].includes(props.account.type);

function setStatus(status: string): void {
    useForm({ status }).post(
        `/businesses/${props.business.id}/cash-accounts/${props.account.id}/status`,
    );
}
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
                        <dt class="text-slate-500">{{ $t("cash_accounts.branch") }}</dt>
                        <dd class="font-medium">{{ props.account.branch_name ?? "—" }}</dd>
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
                        <dt class="text-slate-500">{{ $t("cash_accounts.current_balance") }}</dt>
                        <dd class="font-medium">
                            <span v-if="props.canViewBalances && props.account.balance !== null">
                                {{ props.account.balance }} {{ props.account.currency }}
                            </span>
                            <span v-else class="text-slate-400">
                                {{ $t("cash_accounts.balance_hidden") }}
                            </span>
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ $t("cash_accounts.opening_balance") }}</dt>
                        <dd class="font-medium">
                            <span v-if="props.canViewBalances">
                                {{ props.account.opening_balance }} {{ props.account.currency }}
                            </span>
                            <span v-else class="text-slate-400">—</span>
                        </dd>
                    </div>
                    <div v-if="props.account.opening_date" class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ $t("cash_accounts.opening_date") }}</dt>
                        <dd class="font-medium">{{ $date(props.account.opening_date) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">
                            {{ $t("cash_accounts.reconciliation_policy") }}
                        </dt>
                        <dd class="font-medium">
                            {{
                                $t(
                                    `cash_accounts.reconciliation_policies.${props.account.reconciliation_policy}`,
                                )
                            }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ $t("cash_accounts.overdraft_allowed") }}</dt>
                        <dd class="font-medium">
                            {{ props.account.overdraft_allowed ? "✓" : "—" }}
                        </dd>
                    </div>
                    <div v-if="props.account.allowed_methods" class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ $t("cash_accounts.allowed_methods") }}</dt>
                        <dd class="font-medium">{{ props.account.allowed_methods.join(", ") }}</dd>
                    </div>
                    <div v-if="props.assignedUsers.length > 0" class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ $t("cash_accounts.assigned_users") }}</dt>
                        <dd class="font-medium">
                            {{ props.assignedUsers.map((user) => user.name).join(", ") }}
                        </dd>
                    </div>
                </dl>
            </div>

            <div v-if="props.canManage" class="flex flex-wrap gap-3">
                <a
                    :href="`/businesses/${props.business.id}/cash-accounts/${props.account.id}/edit`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold"
                >
                    {{ $t("cash_accounts.edit_account") }}
                </a>
                <button
                    v-if="props.account.status === 'active'"
                    type="button"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold"
                    @click="setStatus('frozen')"
                >
                    {{ $t("cash_accounts.statuses.frozen") }}
                </button>
                <button
                    v-if="props.account.status === 'frozen'"
                    type="button"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold"
                    @click="setStatus('active')"
                >
                    {{ $t("cash_accounts.statuses.active") }}
                </button>
                <button
                    v-if="props.account.status !== 'archived'"
                    type="button"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold"
                    @click="setStatus('archived')"
                >
                    {{ $t("cash_accounts.statuses.archived") }}
                </button>
            </div>

            <div v-if="props.canViewLedger" class="flex flex-wrap gap-3">
                <a
                    :href="`${base}/movements`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold"
                >
                    {{ $t("cash_accounts.ledger") }}
                </a>
                <a
                    v-if="showSessions"
                    :href="`${base}/sessions`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold"
                >
                    {{ $t("cash_accounts.sessions") }}
                </a>
                <a
                    :href="`${base}/reconciliations`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold"
                >
                    {{ $t("cash_accounts.reconciliations") }}
                </a>
                <a
                    v-if="showStatements"
                    :href="`${base}/statements`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold"
                >
                    {{ $t("cash_accounts.bank_statements") }}
                </a>
            </div>

            <div>
                <h2 class="text-base font-semibold">{{ $t("cash_accounts.recent_movements") }}</h2>
                <div v-if="props.canViewLedger" class="mt-3">
                    <EmptyState
                        v-if="props.movements.length === 0"
                        :title="$t('cash_accounts.no_movements')"
                        message=""
                    />
                    <ul v-else class="flex flex-col gap-2">
                        <li
                            v-for="movement in props.movements"
                            :key="movement.id"
                            class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                        >
                            <div class="flex items-center justify-between gap-4">
                                <span class="font-semibold">{{ movement.movement_number }}</span>
                                <span class="font-medium">
                                    {{ movement.signed_amount }} {{ movement.currency }}
                                </span>
                            </div>
                            <p class="mt-1 text-slate-500">
                                {{
                                    $t(
                                        `cash_account_movements.movement_types.${movement.movement_type}`,
                                    )
                                }}
                                <span v-if="movement.source_number">
                                    · {{ movement.source_number }}
                                </span>
                                · {{ $datetime(movement.transaction_at) }}
                            </p>
                        </li>
                    </ul>
                </div>
                <p v-else class="mt-3 text-sm text-slate-500">
                    {{ $t("cash_accounts.ledger_hidden") }}
                </p>
            </div>
        </div>
        <LinkedRecords v-if="props.linkedRecords" :records="props.linkedRecords" />
    </AppLayout>
</template>
