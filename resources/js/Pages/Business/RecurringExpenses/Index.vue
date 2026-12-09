<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Recurring expense templates (F9.3, E9.6): one row per template
// with its next due date. Paused templates generate nothing;
// resuming never backfills the missed occurrences.
interface TemplateRow {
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
    category: { id: number; code: string; name_ar: string; name_en: string } | null;
    supplier: { id: number; name: string } | null;
    expenses_count: number;
}

interface Paginator {
    data: TemplateRow[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    templates: Paginator;
    canManage: boolean;
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex items-center justify-between gap-4">
                    <h1 class="text-2xl font-bold">{{ $t("expenses.recurring") }}</h1>
                    <a
                        v-if="props.canManage"
                        :href="`/businesses/${props.business.id}/recurring-expenses/create`"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white"
                    >
                        {{ $t("expenses.new_recurring") }}
                    </a>
                </div>
            </div>

            <EmptyState
                v-if="props.templates.data.length === 0"
                :title="$t('expenses.no_templates')"
            />

            <div v-else class="flex flex-col gap-3">
                <a
                    v-for="template in props.templates.data"
                    :key="template.id"
                    :href="`/businesses/${props.business.id}/recurring-expenses/${template.id}`"
                    class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                >
                    <div class="flex items-center justify-between gap-3">
                        <div class="font-semibold">{{ template.recurring_number }}</div>
                        <span
                            class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                        >
                            {{ $t(`expenses.${template.status}`) }}
                        </span>
                    </div>
                    <dl class="mt-3 grid grid-cols-3 gap-3 text-sm">
                        <div>
                            <dt class="text-xs text-slate-500">{{ $t("expenses.category") }}</dt>
                            <dd class="font-medium">{{ template.category?.name_ar ?? "—" }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">{{ $t("expenses.amount") }}</dt>
                            <dd class="font-medium">
                                {{ template.amount }} {{ template.currency }} /
                                {{ $t(`expenses.${template.frequency}`) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">{{ $t("expenses.next_due_at") }}</dt>
                            <dd class="font-medium">{{ template.next_due_at }}</dd>
                        </div>
                    </dl>
                    <p class="mt-2 text-xs text-slate-500">
                        {{ $t("expenses.generated") }}: {{ template.expenses_count }}
                    </p>
                </a>
            </div>

            <div
                v-if="props.templates.last_page > 1"
                class="flex items-center justify-between text-sm"
            >
                <a
                    v-if="props.templates.prev_page_url"
                    :href="props.templates.prev_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5"
                >
                    {{ $t("app.previous") }}
                </a>
                <span class="text-slate-500">
                    {{ props.templates.current_page }} / {{ props.templates.last_page }}
                </span>
                <a
                    v-if="props.templates.next_page_url"
                    :href="props.templates.next_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5"
                >
                    {{ $t("app.next") }}
                </a>
            </div>
        </div>
    </AppLayout>
</template>
