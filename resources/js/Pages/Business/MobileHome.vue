<script setup lang="ts">
// Owner mobile home (F12.5, PWA read-only): one compact screen over
// today's KPIs, the open alerts, the pending internal transfers and the
// recent price-override trail. The only write on this page is the
// transfer approve POST; everything else is a link to a read page.
import { Link, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../components/ui/ConfirmDialog.vue";

interface AlertItem {
    id: number;
    severity: string;
    title: string;
    url: string | null;
    created_at: string | null;
}

interface PendingTransfer {
    id: number;
    transfer_number: string;
    amount: string;
    currency: string;
    from_account: string | null;
    to_account: string | null;
    approve_url: string;
}

interface RecentOverride {
    id: number;
    amount: string;
    decided_at: string | null;
}

interface MobileDashboard {
    sales: { net_sales: string; invoice_count: number };
    collections: { total: string };
    receivables: string;
    payables: string;
    expenses: string;
    due_cheques: { count: number; total: string; overdue_count: number; overdue_total: string };
}

const props = defineProps<{
    business: { id: number; name: string };
    today: string;
    dashboard: MobileDashboard;
    alerts: AlertItem[];
    pendingTransfers: PendingTransfer[];
    recentOverrides: RecentOverride[];
}>();

const pendingApproval = ref<PendingTransfer | null>(null);

function confirmApprove(): void {
    if (pendingApproval.value === null) {
        return;
    }
    useForm({}).post(pendingApproval.value.approve_url);
    pendingApproval.value = null;
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-2xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("mobile.title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ props.business.name }} · {{ $date(props.today) }}
                </p>
                <p class="mt-1 text-sm text-slate-500">{{ $t("mobile.install_hint") }}</p>
            </div>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("mobile.today") }}</h2>
                <dl class="mt-3 grid grid-cols-2 gap-3">
                    <div class="rounded-lg bg-slate-50 px-3 py-2">
                        <dt class="text-sm text-slate-500">{{ $t("mobile.net_sales") }}</dt>
                        <dd class="text-lg font-bold">{{ props.dashboard.sales.net_sales }}</dd>
                    </div>
                    <div class="rounded-lg bg-slate-50 px-3 py-2">
                        <dt class="text-sm text-slate-500">{{ $t("mobile.collections") }}</dt>
                        <dd class="text-lg font-bold">{{ props.dashboard.collections.total }}</dd>
                    </div>
                    <div class="rounded-lg bg-slate-50 px-3 py-2">
                        <dt class="text-sm text-slate-500">{{ $t("mobile.receivables") }}</dt>
                        <dd class="text-lg font-bold">{{ props.dashboard.receivables }}</dd>
                    </div>
                    <div class="rounded-lg bg-slate-50 px-3 py-2">
                        <dt class="text-sm text-slate-500">{{ $t("mobile.payables") }}</dt>
                        <dd class="text-lg font-bold">{{ props.dashboard.payables }}</dd>
                    </div>
                    <div class="rounded-lg bg-slate-50 px-3 py-2">
                        <dt class="text-sm text-slate-500">{{ $t("mobile.expenses") }}</dt>
                        <dd class="text-lg font-bold">{{ props.dashboard.expenses }}</dd>
                    </div>
                    <div class="rounded-lg bg-slate-50 px-3 py-2">
                        <dt class="text-sm text-slate-500">{{ $t("mobile.due_cheques") }}</dt>
                        <dd class="text-lg font-bold">
                            {{ props.dashboard.due_cheques.count }} ·
                            {{ props.dashboard.due_cheques.total }}
                        </dd>
                    </div>
                </dl>
                <Link
                    class="mt-3 inline-block text-sm font-medium text-cyan-700 hover:underline"
                    :href="`/businesses/${props.business.id}/dashboard`"
                >
                    {{ $t("mobile.view_dashboard") }}
                </Link>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("mobile.alerts") }}</h2>
                <p v-if="props.alerts.length === 0" class="mt-2 text-sm text-slate-500">
                    {{ $t("mobile.no_alerts") }}
                </p>
                <ul v-else class="mt-3 flex flex-col gap-2">
                    <li
                        v-for="alert in props.alerts"
                        :key="alert.id"
                        class="rounded-lg bg-slate-50 px-3 py-2 text-sm"
                    >
                        <a v-if="alert.url" :href="alert.url" class="underline">{{
                            alert.title
                        }}</a>
                        <span v-else>{{ alert.title }}</span>
                    </li>
                </ul>
                <Link
                    class="mt-3 inline-block text-sm font-medium text-cyan-700 hover:underline"
                    :href="`/businesses/${props.business.id}/alerts`"
                >
                    {{ $t("mobile.view_alerts") }}
                </Link>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("mobile.pending_approvals") }}</h2>
                <p v-if="props.pendingTransfers.length === 0" class="mt-2 text-sm text-slate-500">
                    {{ $t("mobile.no_pending") }}
                </p>
                <ul v-else class="mt-3 flex flex-col gap-2">
                    <li
                        v-for="transfer in props.pendingTransfers"
                        :key="transfer.id"
                        class="flex items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2 text-sm"
                    >
                        <span>
                            {{ transfer.transfer_number }} · {{ transfer.amount }}
                            {{ transfer.currency }} · {{ transfer.from_account }} ←
                            {{ transfer.to_account }}
                        </span>
                        <button
                            type="button"
                            class="rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-slate-800"
                            @click="pendingApproval = transfer"
                        >
                            {{ $t("mobile.approve") }}
                        </button>
                    </li>
                </ul>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("mobile.recent_overrides") }}</h2>
                <p v-if="props.recentOverrides.length === 0" class="mt-2 text-sm text-slate-500">
                    {{ $t("mobile.no_overrides") }}
                </p>
                <ul v-else class="mt-3 flex flex-col gap-1 text-sm">
                    <li v-for="override in props.recentOverrides" :key="override.id">
                        {{ override.amount }} · {{ $datetime(override.decided_at) }}
                    </li>
                </ul>
                <Link
                    class="mt-3 inline-block text-sm font-medium text-cyan-700 hover:underline"
                    :href="`/businesses/${props.business.id}/reports`"
                >
                    {{ $t("mobile.view_reports") }}
                </Link>
            </section>
        </div>

        <ConfirmDialog
            :open="pendingApproval !== null"
            :title="$t('mobile.approve_confirm_title')"
            :message="
                pendingApproval
                    ? trans('mobile.approve_confirm', {
                          number: pendingApproval.transfer_number,
                          amount: pendingApproval.amount,
                          currency: pendingApproval.currency,
                      })
                    : ''
            "
            :confirm-label="$t('mobile.approve')"
            @confirm="confirmApprove"
            @cancel="pendingApproval = null"
        />
    </AppLayout>
</template>
