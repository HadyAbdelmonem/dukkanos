<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { ref } from "vue";
import PlatformLayout from "../../Layouts/PlatformLayout.vue";

// Users list (Phase 17, F17.6): whitelisted metadata only.
interface UserRow {
    id: number;
    name: string;
    email: string;
    email_verified_at: string | null;
    is_platform_owner: boolean;
    created_at: string | null;
    last_activity_at: string | null;
    businesses: {
        id: number;
        name: string | null;
        status: string | null;
        member_status: string;
        roles: string[];
    }[];
}

const props = defineProps<{
    users: {
        data: UserRow[];
        current_page: number;
        last_page: number;
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: { q: string; business_id: number | null; role: string };
    businesses: { id: number; name: string }[];
}>();

const search = ref(props.filters.q);
const businessId = ref(props.filters.business_id === null ? "" : String(props.filters.business_id));
const role = ref(props.filters.role);

function applyFilters(): void {
    router.get(
        "/platform/users",
        {
            q: search.value || undefined,
            business_id: businessId.value || undefined,
            role: role.value || undefined,
        },
        { preserveState: true },
    );
}
</script>

<template>
    <PlatformLayout>
        <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
            <h1 class="text-2xl font-bold">{{ $t("platform.users") }}</h1>
        </div>

        <form
            class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            @submit.prevent="applyFilters"
        >
            <div class="min-w-56 flex-1">
                <label for="q" class="block text-sm font-medium text-slate-700">
                    {{ $t("platform.search_users") }}
                </label>
                <input
                    id="q"
                    v-model="search"
                    type="search"
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />
            </div>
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
                <label for="role" class="block text-sm font-medium text-slate-700">
                    {{ $t("platform.roles") }}
                </label>
                <select
                    id="role"
                    v-model="role"
                    class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                >
                    <option value="">{{ $t("platform.all_roles") }}</option>
                    <option value="owner">{{ $t("platform.role_owner") }}</option>
                    <option value="manager">{{ $t("platform.role_manager") }}</option>
                    <option value="cashier">{{ $t("platform.role_cashier") }}</option>
                    <option value="accountant">{{ $t("platform.role_accountant") }}</option>
                    <option value="warehouse">{{ $t("platform.role_warehouse") }}</option>
                </select>
            </div>
            <button
                type="submit"
                class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
            >
                {{ $t("platform.search") }}
            </button>
        </form>

        <div
            v-if="users.data.length === 0"
            class="rounded-xl border border-slate-200 bg-white px-4 py-8 text-center"
        >
            <p class="font-semibold">{{ $t("platform.no_users") }}</p>
        </div>

        <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-500">
                        <th class="px-4 py-3 text-start font-medium">{{ $t("platform.name") }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ $t("platform.email") }}</th>
                        <th class="px-4 py-3 text-start font-medium">
                            {{ $t("platform.businesses_and_roles") }}
                        </th>
                        <th class="px-4 py-3 text-start font-medium">
                            {{ $t("platform.created_at") }}
                        </th>
                        <th class="px-4 py-3 text-start font-medium">
                            {{ $t("platform.last_activity") }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="user in users.data"
                        :key="user.id"
                        class="border-b border-slate-100 last:border-0"
                    >
                        <td class="px-4 py-3">
                            <span class="font-semibold">{{ user.name }}</span>
                            <span
                                v-if="user.is_platform_owner"
                                class="ms-2 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800"
                            >
                                {{ $t("platform.platform_owner_badge") }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <span class="block" dir="ltr">{{ user.email }}</span>
                            <span class="block text-slate-500">
                                {{
                                    user.email_verified_at
                                        ? $t("platform.email_verified")
                                        : $t("platform.email_unverified")
                                }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <span
                                v-for="business in user.businesses"
                                :key="business.id"
                                class="block"
                            >
                                <a :href="`/platform/shops/${business.id}`" class="hover:underline">
                                    {{ business.name ?? "—" }}
                                </a>
                                <span class="text-slate-500">
                                    — {{ business.roles.join("، ") || "—" }} ·
                                    {{ $t(`platform.member_status_${business.member_status}`) }}
                                </span>
                            </span>
                            <span v-if="user.businesses.length === 0" class="text-slate-500"
                                >—</span
                            >
                        </td>
                        <td class="px-4 py-3">{{ $datetime(user.created_at) }}</td>
                        <td class="px-4 py-3">{{ $datetime(user.last_activity_at) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-if="users.last_page > 1" class="flex items-center justify-between text-sm">
            <a
                v-if="users.prev_page_url"
                :href="users.prev_page_url"
                class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 font-medium hover:bg-slate-50"
            >
                {{ $t("platform.previous") }}
            </a>
            <span v-else />
            <span class="text-slate-500">
                {{
                    $t("platform.page_of", {
                        current: String(users.current_page),
                        last: String(users.last_page),
                    })
                }}
            </span>
            <a
                v-if="users.next_page_url"
                :href="users.next_page_url"
                class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 font-medium hover:bg-slate-50"
            >
                {{ $t("platform.next") }}
            </a>
            <span v-else />
        </div>
    </PlatformLayout>
</template>
