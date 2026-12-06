<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Recurring template show (F9.3, E9.6): the template, its
// generated expenses, and pause/resume. Resuming never
// backfills the occurrences missed while paused.
interface Template {
    id: number;
    recurring_number: string;
    amount: string;
    tax_amount: string;
    currency: string;
    frequency: string;
    interval: number;
    next_due_at: string;
    ends_at: string | null;
    status: string;
    notes: string | null;
    category: { id: number; code: string; name_ar: string; name_en: string } | null;
    supplier: { id: number; name: string } | null;
    branch: { id: number; name_ar: string } | null;
    creator: { id: number; name: string } | null;
}

interface GeneratedRow {
    id: number;
    expense_number: string;
    incurred_at: string;
    occurrence_date: string | null;
    total_amount: string;
    status: string;
    category: { id: number; code: string; name_ar: string; name_en: string } | null;
}

interface Paginator {
    data: GeneratedRow[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    template: Template;
    generated: Paginator;
    canManage: boolean;
}>();

const statusForm = useForm({
    status: "",
});

function setStatus(status: string) {
    statusForm
        .transform(() => ({ status }))
        .post(`/businesses/${props.business.id}/recurring-expenses/${props.template.id}/status`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex items-center justify-between gap-4">
                    <div>
                        <h1 class="text-2xl font-bold">{{ props.template.recurring_number }}</h1>
                        <p class="mt-1 text-sm text-slate-500">
                            {{ props.template.category?.name_ar ?? "—" }} ·
                            {{ props.template.amount }} {{ props.template.currency }} /
                            {{ $t(`expenses.${props.template.frequency}`) }}
                        </p>
                    </div>
                    <span
                        class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                    >
                        {{ $t(`expenses.${props.template.status}`) }}
                    </span>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 text-sm shadow-sm">
                <dl class="grid grid-cols-2 gap-3">
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t("expenses.next_due_at") }}</dt>
                        <dd class="font-medium">{{ props.template.next_due_at }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t("expenses.ends_at") }}</dt>
                        <dd class="font-medium">
                            {{ props.template.ends_at ?? $t("expenses.no_end") }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t("expenses.interval") }}</dt>
                        <dd class="font-medium">{{ props.template.interval }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t("expenses.supplier") }}</dt>
                        <dd class="font-medium">
                            {{ props.template.supplier?.name ?? $t("expenses.no_supplier") }}
                        </dd>
                    </div>
                </dl>
                <p v-if="props.template.notes" class="mt-3 text-slate-600">
                    {{ props.template.notes }}
                </p>
            </div>

            <div v-if="props.canManage" class="flex gap-2">
                <a
                    :href="`/businesses/${props.business.id}/recurring-expenses/${props.template.id}/edit`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium"
                >
                    {{ $t("app.edit") }}
                </a>
                <button
                    v-if="props.template.status === 'active'"
                    type="button"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium"
                    @click="setStatus('paused')"
                >
                    {{ $t("expenses.pause") }}
                </button>
                <button
                    v-if="props.template.status === 'paused'"
                    type="button"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white"
                    @click="setStatus('active')"
                >
                    {{ $t("expenses.resume") }}
                </button>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="text-base font-semibold">{{ $t("expenses.generated") }}</h2>
                <EmptyState
                    v-if="props.generated.data.length === 0"
                    :title="$t('expenses.no_expenses')"
                    class="mt-2"
                />
                <ul v-else class="mt-2 flex flex-col gap-2 text-sm">
                    <li
                        v-for="expense in props.generated.data"
                        :key="expense.id"
                        class="flex items-center justify-between gap-3 border-b border-slate-100 pb-2 last:border-0"
                    >
                        <a
                            :href="`/businesses/${props.business.id}/expenses/${expense.id}`"
                            class="text-cyan-700 underline"
                        >
                            {{ expense.expense_number }}
                        </a>
                        <span>{{ expense.occurrence_date ?? expense.incurred_at }}</span>
                        <span class="font-medium">{{ expense.total_amount }}</span>
                        <span
                            class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                        >
                            {{ $t(`expenses.${expense.status}`) }}
                        </span>
                    </li>
                </ul>
            </div>
        </div>
    </AppLayout>
</template>
