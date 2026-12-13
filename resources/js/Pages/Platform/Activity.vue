<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { ref } from "vue";
import DateField from "../../Components/DateField.vue";
import PlatformLayout from "../../Layouts/PlatformLayout.vue";

// Cross-business activity feed (Phase 17, F17.7): read-only,
// filterable, change values never rendered.
interface ActivityRow {
    id: number;
    action: string;
    action_label: string;
    actor_name: string | null;
    actor_email: string | null;
    business_id: number | null;
    business_name: string | null;
    auditable_type: string | null;
    auditable_id: number | null;
    changed_fields: string[];
    created_at: string | null;
}

const props = defineProps<{
    activity: {
        data: ActivityRow[];
        current_page: number;
        last_page: number;
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: {
        business_id: number | null;
        user_id: number | null;
        action: string;
        from: string;
        to: string;
    };
    businesses: { id: number; name: string }[];
    users: { id: number; name: string; email: string }[];
}>();

const businessId = ref(props.filters.business_id === null ? "" : String(props.filters.business_id));
const userId = ref(props.filters.user_id === null ? "" : String(props.filters.user_id));
const action = ref(props.filters.action);
const from = ref(props.filters.from);
const to = ref(props.filters.to);

function applyFilters(): void {
    router.get(
        "/platform/activity",
        {
            business_id: businessId.value || undefined,
            user_id: userId.value || undefined,
            action: action.value || undefined,
            from: from.value || undefined,
            to: to.value || undefined,
        },
        { preserveState: true },
    );
}
</script>

<template>
    <PlatformLayout>
        <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
            <h1 class="text-2xl font-bold">{{ $t("platform.activity") }}</h1>
        </div>

        <form
            class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            @submit.prevent="applyFilters"
        >
            <div>
                <label for="business_id" class="block text-sm font-medium text-slate-700">
                    {{ $t("platform.business") }}
                </label>
                <select
                    id="business_id"
                    v-model="businessId"
                    class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                >
                    <option value="">{{ $t("platform.all_businesses") }}</option>
                    <option
                        v-for="business in businesses"
                        :key="business.id"
                        :value="String(business.id)"
                    >
                        {{ business.name }}
                    </option>
                </select>
            </div>
            <div>
                <label for="user_id" class="block text-sm font-medium text-slate-700">
                    {{ $t("platform.actor") }}
                </label>
                <select
                    id="user_id"
                    v-model="userId"
                    class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                >
                    <option value="">{{ $t("platform.users") }}</option>
                    <option v-for="user in users" :key="user.id" :value="String(user.id)">
                        {{ user.name }} — {{ user.email }}
                    </option>
                </select>
            </div>
            <div>
                <label for="action" class="block text-sm font-medium text-slate-700">
                    {{ $t("platform.action") }}
                </label>
                <input
                    id="action"
                    v-model="action"
                    type="search"
                    dir="ltr"
                    class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />
            </div>
            <div>
                <label for="from" class="block text-sm font-medium text-slate-700">
                    {{ $t("platform.date_from") }}
                </label>
                <DateField id="from" v-model="from" />
            </div>
            <div>
                <label for="to" class="block text-sm font-medium text-slate-700">
                    {{ $t("platform.date_to") }}
                </label>
                <DateField id="to" v-model="to" />
            </div>
            <button
                type="submit"
                class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
            >
                {{ $t("platform.search") }}
            </button>
        </form>

        <div
            v-if="activity.data.length === 0"
            class="rounded-xl border border-slate-200 bg-white px-4 py-8 text-center"
        >
            <p class="font-semibold">{{ $t("platform.no_activity") }}</p>
        </div>

        <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-500">
                        <th class="px-4 py-3 text-start font-medium">
                            {{ $t("platform.created_at") }}
                        </th>
                        <th class="px-4 py-3 text-start font-medium">
                            {{ $t("platform.action") }}
                        </th>
                        <th class="px-4 py-3 text-start font-medium">{{ $t("platform.actor") }}</th>
                        <th class="px-4 py-3 text-start font-medium">
                            {{ $t("platform.business") }}
                        </th>
                        <th class="px-4 py-3 text-start font-medium">
                            {{ $t("platform.target") }}
                        </th>
                        <th class="px-4 py-3 text-start font-medium">
                            {{ $t("platform.changed_fields") }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in activity.data"
                        :key="row.id"
                        class="border-b border-slate-100 last:border-0"
                    >
                        <td class="px-4 py-3">{{ $datetime(row.created_at) }}</td>
                        <td class="px-4 py-3">
                            <span class="block font-semibold">{{ row.action_label }}</span>
                            <span class="block text-slate-500" dir="ltr">{{ row.action }}</span>
                        </td>
                        <td class="px-4 py-3">
                            <span class="block">{{ row.actor_name ?? "—" }}</span>
                            <span class="block text-slate-500" dir="ltr">{{
                                row.actor_email ?? ""
                            }}</span>
                        </td>
                        <td class="px-4 py-3">
                            <a
                                v-if="row.business_id"
                                :href="`/platform/shops/${row.business_id}`"
                                class="hover:underline"
                            >
                                {{ row.business_name ?? `#${row.business_id}` }}
                            </a>
                            <span v-else>—</span>
                        </td>
                        <td class="px-4 py-3">
                            {{ row.auditable_type ?? "—" }}
                            <span v-if="row.auditable_id">#{{ row.auditable_id }}</span>
                        </td>
                        <td class="px-4 py-3" dir="ltr">
                            {{ row.changed_fields.join(", ") || "—" }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-if="activity.last_page > 1" class="flex items-center justify-between text-sm">
            <a
                v-if="activity.prev_page_url"
                :href="activity.prev_page_url"
                class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 font-medium hover:bg-slate-50"
            >
                {{ $t("platform.previous") }}
            </a>
            <span v-else />
            <span class="text-slate-500">
                {{
                    $t("platform.page_of", {
                        current: String(activity.current_page),
                        last: String(activity.last_page),
                    })
                }}
            </span>
            <a
                v-if="activity.next_page_url"
                :href="activity.next_page_url"
                class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 font-medium hover:bg-slate-50"
            >
                {{ $t("platform.next") }}
            </a>
            <span v-else />
        </div>
    </PlatformLayout>
</template>
