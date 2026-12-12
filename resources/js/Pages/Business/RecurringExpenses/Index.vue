<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import Pagination from "../../../Components/Pagination.vue";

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
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    templates: Paginator;
    filters?: { status?: string; gl_account_id?: string; due_from?: string; due_to?: string };
    categories?: { id: number; code: string; name_ar: string; name_en: string }[];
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

            <form
                method="get"
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("expenses.status") }}
                    <select
                        name="status"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("app.all") }}</option>
                        <option value="active" :selected="props.filters?.status === 'active'">
                            {{ $t("expenses.active") }}
                        </option>
                        <option value="paused" :selected="props.filters?.status === 'paused'">
                            {{ $t("expenses.paused") }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("expenses.category") }}
                    <select
                        name="gl_account_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("app.all") }}</option>
                        <option
                            v-for="category in props.categories ?? []"
                            :key="category.id"
                            :value="category.id"
                            :selected="
                                String(props.filters?.gl_account_id ?? '') === String(category.id)
                            "
                        >
                            {{ category.code }} · {{ category.name_ar }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("expenses.due_from") }}
                    <input
                        type="date"
                        name="due_from"
                        :value="props.filters?.due_from ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("expenses.due_to") }}
                    <input
                        type="date"
                        name="due_to"
                        :value="props.filters?.due_to ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("app.filter") }}
                </button>
                <a
                    :href="`/businesses/${props.business.id}/recurring-expenses`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("expenses.clear_filters") }}
                </a>
            </form>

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
                            <dd class="font-medium">{{ $datetime(template.next_due_at) }}</dd>
                        </div>
                    </dl>
                    <p class="mt-2 text-xs text-slate-500">
                        {{ $t("expenses.generated") }}: {{ template.expenses_count }}
                    </p>
                </a>
            </div>

            <Pagination :links="props.templates.links" />
        </div>
    </AppLayout>
</template>
