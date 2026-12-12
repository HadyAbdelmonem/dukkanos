<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import { computed } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import FieldError from "../../../Components/FieldError.vue";
import Pagination from "../../../Components/Pagination.vue";

// Audit log viewer (F2.6). Read-only: filters + paginated list.
// All values render with text interpolation only — never v-html —
// so a change value containing markup is shown as literal text.
interface AuditRow {
    id: number;
    action: string;
    action_label: string;
    actor: { id: number; name: string; email: string } | null;
    entity_type: string | null;
    entity_id: number | null;
    created_at: string;
}

interface Paginator {
    data: AuditRow[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
}

interface UserOption {
    id: number;
    name: string;
    email: string;
}

interface EntityTypeOption {
    value: string;
    label: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    logs: Paginator;
    filters: {
        user_id: number | null;
        action: string | null;
        auditable_type: string | null;
        date_from: string | null;
        date_to: string | null;
    };
    users: UserOption[];
    actions: EntityTypeOption[];
    entityTypes: EntityTypeOption[];
    timezone: string;
}>();

const filterForm = useForm({
    user_id: props.filters.user_id ?? "",
    action: props.filters.action ?? "",
    auditable_type: props.filters.auditable_type ?? "",
    date_from: props.filters.date_from ?? "",
    date_to: props.filters.date_to ?? "",
});

function applyFilters(): void {
    filterForm.get(`/businesses/${props.business.id}/audit`, {
        preserveState: true,
        replace: true,
    });
}

// CSV export of the currently filtered log (capped server-side).
const exportUrl = computed(() => {
    const params = new URLSearchParams();
    for (const [key, value] of Object.entries(filterForm.data())) {
        if (value !== "" && value !== null) {
            params.set(key, String(value));
        }
    }
    const query = params.toString();
    return `/businesses/${props.business.id}/audit/export${query === "" ? "" : `?${query}`}`;
});

function clearFilters(): void {
    filterForm.user_id = "";
    filterForm.action = "";
    filterForm.auditable_type = "";
    filterForm.date_from = "";
    filterForm.date_to = "";
    applyFilters();
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div
                class="flex items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <div>
                    <h1 class="text-2xl font-bold">{{ $t("audit.title") }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ $t("audit.subtitle") }}</p>
                </div>
                <a
                    :href="`/businesses/${props.business.id}`"
                    class="shrink-0 rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ props.business.name }}
                </a>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="applyFilters"
            >
                <h2 class="text-base font-semibold">{{ $t("audit.filters") }}</h2>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="user_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("audit.filter_user") }}
                        </label>
                        <select
                            id="user_id"
                            v-model="filterForm.user_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("audit.all") }}</option>
                            <option v-for="user in props.users" :key="user.id" :value="user.id">
                                {{ user.name }} ({{ user.email }})
                            </option>
                        </select>
                        <FieldError :message="filterForm.errors.user_id" />
                    </div>
                    <div>
                        <label for="action" class="block text-sm font-medium text-slate-700">
                            {{ $t("audit.filter_action") }}
                        </label>
                        <select
                            id="action"
                            v-model="filterForm.action"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("audit.all") }}</option>
                            <option
                                v-for="action in props.actions"
                                :key="action.value"
                                :value="action.value"
                            >
                                {{ action.label }}
                            </option>
                        </select>
                        <FieldError :message="filterForm.errors.action" />
                    </div>
                    <div>
                        <label
                            for="auditable_type"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("audit.filter_entity") }}
                        </label>
                        <select
                            id="auditable_type"
                            v-model="filterForm.auditable_type"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("audit.all") }}</option>
                            <option
                                v-for="type in props.entityTypes"
                                :key="type.value"
                                :value="type.value"
                            >
                                {{ type.label }}
                            </option>
                        </select>
                        <FieldError :message="filterForm.errors.auditable_type" />
                    </div>
                    <div class="flex gap-4">
                        <div class="flex-1">
                            <label for="date_from" class="block text-sm font-medium text-slate-700">
                                {{ $t("audit.filter_date_from") }}
                            </label>
                            <input
                                id="date_from"
                                v-model="filterForm.date_from"
                                type="date"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                            <FieldError :message="filterForm.errors.date_from" />
                        </div>
                        <div class="flex-1">
                            <label for="date_to" class="block text-sm font-medium text-slate-700">
                                {{ $t("audit.filter_date_to") }}
                            </label>
                            <input
                                id="date_to"
                                v-model="filterForm.date_to"
                                type="date"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                            <FieldError :message="filterForm.errors.date_to" />
                        </div>
                    </div>
                </div>
                <div class="flex gap-2">
                    <button
                        type="submit"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        {{ $t("audit.apply") }}
                    </button>
                    <button
                        type="button"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="clearFilters"
                    >
                        {{ $t("audit.clear") }}
                    </button>
                    <a
                        :href="exportUrl"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("audit.export_csv") }}
                    </a>
                </div>
                <p class="text-xs text-slate-500">
                    {{ $t("audit.export_cap", { count: "5000" }) }}
                </p>
            </form>

            <p class="text-sm text-slate-500">
                {{ $t("audit.total") }}: {{ props.logs.total }} — {{ props.timezone }}
            </p>

            <EmptyState v-if="props.logs.data.length === 0" :title="$t('audit.no_entries')" />

            <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("audit.date") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("audit.actor") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("audit.action") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("audit.entity") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="log in props.logs.data"
                            :key="log.id"
                            class="border-b border-slate-100 last:border-0"
                        >
                            <td class="px-4 py-2 whitespace-nowrap text-slate-500">
                                {{ $datetime(log.created_at) }}
                            </td>
                            <td class="px-4 py-2">
                                {{ log.actor ? log.actor.name : $t("audit.system") }}
                            </td>
                            <td class="px-4 py-2">
                                <a
                                    :href="`/businesses/${props.business.id}/audit/${log.id}`"
                                    class="font-medium text-slate-900 hover:underline"
                                >
                                    {{ log.action_label }}
                                </a>
                            </td>
                            <td class="px-4 py-2 text-slate-500">
                                <template v-if="log.entity_type">
                                    {{ log.entity_type }} #{{ log.entity_id }}
                                </template>
                                <template v-else>—</template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Pagination :links="props.logs.links" />
        </div>
    </AppLayout>
</template>
