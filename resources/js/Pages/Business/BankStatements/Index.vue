<script setup lang="ts">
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
}>();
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
                    class="mt-3 inline-block rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    :href="`/businesses/${props.business.id}/cash-accounts/${props.account.id}/statements/create`"
                >
                    {{ $t("bank_statements.import") }}
                </a>
            </div>

            <EmptyState
                v-if="props.statements.data.length === 0"
                :title="$t('bank_statements.statements')"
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
