<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { reactive } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Cash sessions (F9.2): one row per drawer shift on this
// cashbox, newest first. The variance is counted minus expected;
// a locked session's numbers cannot drift because its window is
// frozen at the close submission.
interface SessionRow {
    id: number;
    session_number: string;
    status: string;
    float_amount: string;
    counted_closing: string | null;
    expected_closing: string | null;
    variance: string | null;
    opened_at: string;
    opener: { name: string } | null;
    holder: { name: string } | null;
    reviewer: { name: string } | null;
}

interface Paginator {
    data: SessionRow[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    account: { id: number; name_ar: string; name_en: string; currency: string; type: string };
    sessions: Paginator;
    filters: {
        status: string | null;
        cashier_id: number | null;
        date_from: string | null;
        date_to: string | null;
    };
    statuses: string[];
    cashiers: { id: number; name: string }[];
    canManage: boolean;
}>();

const filters = reactive({
    status: props.filters.status ?? "",
    cashier_id: props.filters.cashier_id === null ? "" : String(props.filters.cashier_id),
    date_from: props.filters.date_from ?? "",
    date_to: props.filters.date_to ?? "",
});

function applyFilters(): void {
    router.get(
        `/businesses/${props.business.id}/cash-accounts/${props.account.id}/sessions`,
        filters,
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

const accountName = props.account.name_ar || props.account.name_en;
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold">{{ $t("cash_sessions.title") }}</h1>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ accountName }} · {{ props.account.currency }}
                    </p>
                </div>
                <a
                    v-if="props.canManage"
                    :href="`/businesses/${props.business.id}/cash-accounts/${props.account.id}/sessions/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white"
                >
                    {{ $t("cash_sessions.open_session") }}
                </a>
            </div>

            <form
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="applyFilters"
            >
                <label class="flex flex-col gap-1 text-sm text-slate-600">
                    {{ $t("cash_sessions.status") }}
                    <select
                        v-model="filters.status"
                        class="rounded-lg border border-slate-300 px-2 py-1.5"
                        @change="applyFilters"
                    >
                        <option value="">{{ $t("cash_sessions.all_statuses") }}</option>
                        <option v-for="status in props.statuses" :key="status" :value="status">
                            {{ $t(`cash_sessions.${status}`) }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm text-slate-600">
                    {{ $t("cash_sessions.cashier") }}
                    <select
                        v-model="filters.cashier_id"
                        class="rounded-lg border border-slate-300 px-2 py-1.5"
                        @change="applyFilters"
                    >
                        <option value="">{{ $t("cash_sessions.all_cashiers") }}</option>
                        <option
                            v-for="cashier in props.cashiers"
                            :key="cashier.id"
                            :value="String(cashier.id)"
                        >
                            {{ cashier.name }}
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
                    {{ $t("app.filter") }}
                </button>
            </form>

            <EmptyState
                v-if="props.sessions.data.length === 0"
                :title="$t('cash_sessions.no_sessions')"
            />

            <div v-else class="flex flex-col gap-3">
                <a
                    v-for="session in props.sessions.data"
                    :key="session.id"
                    :href="`/businesses/${props.business.id}/cash-accounts/${props.account.id}/sessions/${session.id}`"
                    class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                >
                    <div class="flex items-center justify-between gap-3">
                        <div class="font-semibold">{{ session.session_number }}</div>
                        <span
                            class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                        >
                            {{ $t(`cash_sessions.${session.status}`) }}
                        </span>
                    </div>
                    <dl class="mt-3 grid grid-cols-3 gap-3 text-sm">
                        <div>
                            <dt class="text-xs text-slate-500">
                                {{ $t("cash_sessions.float_amount") }}
                            </dt>
                            <dd class="font-medium">{{ session.float_amount }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">
                                {{ $t("cash_sessions.expected_closing") }}
                            </dt>
                            <dd class="font-medium">{{ session.expected_closing ?? "—" }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">
                                {{ $t("cash_sessions.variance") }}
                            </dt>
                            <dd class="font-medium">{{ session.variance ?? "—" }}</dd>
                        </div>
                    </dl>
                    <p class="mt-2 text-xs text-slate-500">
                        {{ session.opener?.name ?? "" }} · {{ $datetime(session.opened_at) }}
                    </p>
                </a>
            </div>

            <div
                v-if="props.sessions.last_page > 1"
                class="flex items-center justify-between text-sm"
            >
                <a
                    v-if="props.sessions.prev_page_url"
                    :href="props.sessions.prev_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5"
                >
                    {{ $t("app.previous") }}
                </a>
                <span class="text-slate-500">
                    {{ props.sessions.current_page }} / {{ props.sessions.last_page }}
                </span>
                <a
                    v-if="props.sessions.next_page_url"
                    :href="props.sessions.next_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5"
                >
                    {{ $t("app.next") }}
                </a>
            </div>
        </div>
    </AppLayout>
</template>
