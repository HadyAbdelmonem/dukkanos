<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { reactive } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// The bank/wallet statement list for one
// cash account (F11.4).
interface StatementRow {
    id: number;
    period_from: string;
    period_to: string;
    opening_balance: string;
    closing_balance: string;
    status: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    account: { id: number; name_ar: string; name_en: string; currency: string };
    statements: {
        data: StatementRow[];
        current_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: { status: string | null; date_from: string | null; date_to: string | null };
    canManage: boolean;
}>();

const filters = reactive({
    status: props.filters.status ?? "",
    date_from: props.filters.date_from ?? "",
    date_to: props.filters.date_to ?? "",
});

function applyFilters(): void {
    router.get(
        `/businesses/${props.business.id}/cash-accounts/${props.account.id}/statements`,
        filters,
        { preserveState: true, preserveScroll: true, replace: true },
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("bank_statements.title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ props.account.name_ar }} / {{ props.account.name_en }}
                </p>
                <a
                    v-if="props.canManage"
                    class="mt-3 inline-block rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    :href="`/businesses/${props.business.id}/cash-accounts/${props.account.id}/statements/create`"
                >
                    {{ $t("bank_statements.import") }}
                </a>
            </div>

            <form
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="applyFilters"
            >
                <label class="flex flex-col gap-1 text-sm text-slate-600">
                    {{ $t("bank_statements.status") }}
                    <select
                        v-model="filters.status"
                        class="rounded-lg border border-slate-300 px-2 py-1.5"
                        @change="applyFilters"
                    >
                        <option value="">{{ $t("bank_statements.all_statuses") }}</option>
                        <option value="draft">{{ $t("bank_statements.draft") }}</option>
                        <option value="completed">{{ $t("bank_statements.completed") }}</option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm text-slate-600">
                    {{ $t("bank_statements.period_from") }}
                    <input
                        v-model="filters.date_from"
                        type="date"
                        class="rounded-lg border border-slate-300 px-2 py-1.5"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm text-slate-600">
                    {{ $t("bank_statements.period_to") }}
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
                v-if="props.statements.data.length === 0"
                :title="$t('bank_statements.no_statements')"
                message=""
            />

            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="statement in props.statements.data"
                    :key="statement.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <a
                        :href="`/businesses/${props.business.id}/cash-accounts/${props.account.id}/statements/${statement.id}`"
                        class="font-semibold text-cyan-700"
                    >
                        {{ statement.period_from }} — {{ statement.period_to }}
                    </a>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $t("bank_statements.opening_balance") }}:
                        {{ statement.opening_balance }} ·
                        {{ $t("bank_statements.closing_balance") }}:
                        {{ statement.closing_balance }} · {{ $t("bank_statements.status") }}:
                        {{ $t(`bank_statements.${statement.status}`) }}
                    </p>
                </li>
            </ul>

            <div class="flex items-center justify-between text-sm text-slate-500">
                <a
                    v-if="props.statements.prev_page_url"
                    :href="props.statements.prev_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 hover:bg-slate-50"
                >
                    {{ $t("app.previous") }}
                </a>
                <span v-else />
                <a
                    v-if="props.statements.next_page_url"
                    :href="props.statements.next_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 hover:bg-slate-50"
                >
                    {{ $t("app.next") }}
                </a>
                <span v-else />
            </div>
        </div>
    </AppLayout>
</template>
