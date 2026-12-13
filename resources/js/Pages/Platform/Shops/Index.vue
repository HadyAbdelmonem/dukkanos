<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { ref } from "vue";
import PlatformLayout from "../../../Layouts/PlatformLayout.vue";

// Shops list (Phase 17, F17.3): metadata columns, paginated and
// searchable. Dates render dd/mm/yyyy via the global $datetime.
interface ShopRow {
    id: number;
    name: string;
    subdomain: string | null;
    shop_address: string | null;
    status: string;
    activity_preset: string;
    is_sandbox: boolean;
    owner_name: string | null;
    owner_email: string | null;
    member_count: number;
    created_at: string | null;
    last_activity_at: string | null;
}

const props = defineProps<{
    shops: {
        data: ShopRow[];
        current_page: number;
        last_page: number;
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: { q: string; status: string };
}>();

const search = ref(props.filters.q);
const status = ref(props.filters.status);

function applyFilters(): void {
    router.get(
        "/platform/shops",
        { q: search.value || undefined, status: status.value || undefined },
        { preserveState: true },
    );
}
</script>

<template>
    <PlatformLayout>
        <div
            class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
        >
            <h1 class="text-2xl font-bold">{{ $t("platform.shops") }}</h1>
            <a
                href="/platform/shops/create"
                class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
            >
                {{ $t("platform.create_shop") }}
            </a>
        </div>

        <form
            class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            @submit.prevent="applyFilters"
        >
            <div class="min-w-56 flex-1">
                <label for="q" class="block text-sm font-medium text-slate-700">
                    {{ $t("platform.search_shops") }}
                </label>
                <input
                    id="q"
                    v-model="search"
                    type="search"
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />
            </div>
            <div>
                <label for="status" class="block text-sm font-medium text-slate-700">
                    {{ $t("platform.status") }}
                </label>
                <select
                    id="status"
                    v-model="status"
                    class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                >
                    <option value="">{{ $t("platform.all_statuses") }}</option>
                    <option value="active">{{ $t("platform.status_active") }}</option>
                    <option value="suspended">{{ $t("platform.status_suspended") }}</option>
                    <option value="archived">{{ $t("platform.status_archived") }}</option>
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
            v-if="shops.data.length === 0"
            class="rounded-xl border border-slate-200 bg-white px-4 py-8 text-center"
        >
            <p class="font-semibold">{{ $t("platform.no_shops") }}</p>
            <p class="mt-1 text-sm text-slate-500">{{ $t("platform.no_shops_hint") }}</p>
        </div>

        <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-slate-200 text-start text-slate-500">
                        <th class="px-4 py-3 text-start font-medium">
                            {{ $t("platform.shop_name") }}
                        </th>
                        <th class="px-4 py-3 text-start font-medium">
                            {{ $t("platform.subdomain") }}
                        </th>
                        <th class="px-4 py-3 text-start font-medium">
                            {{ $t("platform.status") }}
                        </th>
                        <th class="px-4 py-3 text-start font-medium">{{ $t("platform.owner") }}</th>
                        <th class="px-4 py-3 text-start font-medium">
                            {{ $t("platform.member_count") }}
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
                        v-for="shop in shops.data"
                        :key="shop.id"
                        class="border-b border-slate-100 last:border-0"
                    >
                        <td class="px-4 py-3">
                            <a
                                :href="`/platform/shops/${shop.id}`"
                                class="font-semibold hover:underline"
                            >
                                {{ shop.name }}
                            </a>
                            <span
                                v-if="shop.is_sandbox"
                                class="ms-2 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800"
                            >
                                {{ $t("platform.sandbox") }}
                            </span>
                        </td>
                        <td class="px-4 py-3" dir="ltr">
                            {{ shop.shop_address ?? shop.subdomain ?? "—" }}
                        </td>
                        <td class="px-4 py-3">
                            <span
                                class="rounded-full px-2 py-0.5 text-xs font-semibold"
                                :class="
                                    shop.status === 'active'
                                        ? 'bg-emerald-100 text-emerald-800'
                                        : shop.status === 'suspended'
                                          ? 'bg-red-100 text-red-800'
                                          : 'bg-slate-200 text-slate-700'
                                "
                            >
                                {{ $t(`platform.status_${shop.status}`) }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <span class="block">{{ shop.owner_name ?? "—" }}</span>
                            <span class="block text-slate-500" dir="ltr">{{
                                shop.owner_email ?? ""
                            }}</span>
                        </td>
                        <td class="px-4 py-3">{{ shop.member_count }}</td>
                        <td class="px-4 py-3">{{ $datetime(shop.created_at) }}</td>
                        <td class="px-4 py-3">{{ $datetime(shop.last_activity_at) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-if="shops.last_page > 1" class="flex items-center justify-between text-sm">
            <a
                v-if="shops.prev_page_url"
                :href="shops.prev_page_url"
                class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 font-medium hover:bg-slate-50"
            >
                {{ $t("platform.previous") }}
            </a>
            <span v-else />
            <span class="text-slate-500">
                {{
                    $t("platform.page_of", {
                        current: String(shops.current_page),
                        last: String(shops.last_page),
                    })
                }}
            </span>
            <a
                v-if="shops.next_page_url"
                :href="shops.next_page_url"
                class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 font-medium hover:bg-slate-50"
            >
                {{ $t("platform.next") }}
            </a>
            <span v-else />
        </div>
    </PlatformLayout>
</template>
