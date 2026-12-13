<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Owner transactions (F9.4): one row per document, newest first.
// The list is built from the owner_transactions table alone — a
// sale, an expense or a transfer can never appear here.
interface RecordRow {
    id: number;
    kind: string;
    document_number: string;
    occurred_at: string;
    amount: string;
    currency: string;
    status: string;
    notes: string | null;
    cash_account: { id: number; name_ar: string; name_en: string } | null;
    counter_account: {
        id: number;
        code: string;
        name_ar: string;
        name_en: string;
    } | null;
    branch: { id: number; name_ar: string } | null;
}

interface Paginator {
    data: RecordRow[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    records: Paginator;
    filters: {
        kind?: string;
        status?: string;
        branch_id?: string;
        date_from?: string;
        date_to?: string;
    };
    branches: { id: number; name_ar: string }[];
    canManage: boolean;
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex items-center justify-between gap-4">
                    <h1 class="text-2xl font-bold">{{ $t("owner_transactions.title") }}</h1>
                    <a
                        v-if="props.canManage"
                        :href="`/businesses/${props.business.id}/owner-transactions/create`"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white"
                    >
                        {{ $t("owner_transactions.new_record") }}
                    </a>
                </div>
            </div>

            <form
                method="get"
                :action="`/businesses/${props.business.id}/owner-transactions`"
                class="grid grid-cols-2 gap-3 rounded-xl border border-slate-200 bg-white p-4 text-sm shadow-sm md:grid-cols-3"
            >
                <div>
                    <label class="block text-xs text-slate-500">{{
                        $t("owner_transactions.kind")
                    }}</label>
                    <select
                        name="kind"
                        :value="props.filters.kind ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                    >
                        <option value="">—</option>
                        <option value="other_income">
                            {{ $t("owner_transactions.other_income") }}
                        </option>
                        <option value="owner_drawing">
                            {{ $t("owner_transactions.owner_drawing") }}
                        </option>
                        <option value="capital_injection">
                            {{ $t("owner_transactions.capital_injection") }}
                        </option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs text-slate-500">{{
                        $t("owner_transactions.status")
                    }}</label>
                    <select
                        name="status"
                        :value="props.filters.status ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                    >
                        <option value="">—</option>
                        <option value="posted">{{ $t("owner_transactions.posted") }}</option>
                        <option value="reversed">
                            {{ $t("owner_transactions.reversed") }}
                        </option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs text-slate-500">{{
                        $t("owner_transactions.branch")
                    }}</label>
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
                    <label class="block text-xs text-slate-500">
                        {{ $t("owner_transactions.from") }}
                    </label>
                    <input
                        name="date_from"
                        type="date"
                        :value="props.filters.date_from ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                    />
                </div>
                <div>
                    <label class="block text-xs text-slate-500">
                        {{ $t("owner_transactions.to") }}
                    </label>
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
                v-if="props.records.data.length === 0"
                :title="$t('owner_transactions.no_records')"
            />

            <div v-else class="flex flex-col gap-3">
                <a
                    v-for="record in props.records.data"
                    :key="record.id"
                    :href="`/businesses/${props.business.id}/owner-transactions/${record.id}`"
                    class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                >
                    <div class="flex items-center justify-between gap-3">
                        <div class="font-semibold">{{ record.document_number }}</div>
                        <span
                            class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                        >
                            {{ $t(`owner_transactions.${record.status}`) }}
                        </span>
                    </div>
                    <dl class="mt-3 grid grid-cols-3 gap-3 text-sm">
                        <div>
                            <dt class="text-xs text-slate-500">
                                {{ $t("owner_transactions.kind") }}
                            </dt>
                            <dd class="font-medium">
                                {{ $t(`owner_transactions.${record.kind}`) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">
                                {{ $t("owner_transactions.amount") }}
                            </dt>
                            <dd class="font-medium">{{ record.amount }} {{ record.currency }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">
                                {{ $t("owner_transactions.counter_account") }}
                            </dt>
                            <dd class="font-medium">
                                {{ record.counter_account?.name_ar ?? "—" }}
                            </dd>
                        </div>
                    </dl>
                    <p class="mt-2 text-xs text-slate-500">
                        {{ $datetime(record.occurred_at) }} ·
                        {{ record.cash_account?.name_ar ?? "—" }}
                    </p>
                </a>
            </div>

            <div
                v-if="props.records.last_page > 1"
                class="flex items-center justify-between text-sm"
            >
                <a
                    v-if="props.records.prev_page_url"
                    :href="props.records.prev_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5"
                >
                    {{ $t("app.previous") }}
                </a>
                <span class="text-slate-500">
                    {{ props.records.current_page }} / {{ props.records.last_page }}
                </span>
                <a
                    v-if="props.records.next_page_url"
                    :href="props.records.next_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5"
                >
                    {{ $t("app.next") }}
                </a>
            </div>
        </div>
    </AppLayout>
</template>
