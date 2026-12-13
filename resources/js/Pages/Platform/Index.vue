<script setup lang="ts">
import PlatformLayout from "../../Layouts/PlatformLayout.vue";

// Platform console overview (Phase 17, F17.2): header counts
// only — metadata, never shop financial data.
defineProps<{
    counts: {
        shops_total: number;
        shops_active: number;
        shops_suspended: number;
        shops_archived: number;
        users: number;
        memberships: number;
        active_sessions: number;
        actions_24h: number;
    };
}>();

const cards = [
    { key: "shops_total", label: "platform.shops_total", href: "/platform/shops" },
    { key: "shops_active", label: "platform.shops_active", href: "/platform/shops?status=active" },
    {
        key: "shops_suspended",
        label: "platform.shops_suspended",
        href: "/platform/shops?status=suspended",
    },
    {
        key: "shops_archived",
        label: "platform.shops_archived",
        href: "/platform/shops?status=archived",
    },
    { key: "users", label: "platform.users_total", href: "/platform/users" },
    { key: "memberships", label: "platform.memberships_total", href: "/platform/users" },
    { key: "active_sessions", label: "platform.active_sessions", href: "/platform/users" },
    { key: "actions_24h", label: "platform.actions_24h", href: "/platform/activity" },
] as const;
</script>

<template>
    <PlatformLayout>
        <div
            class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
        >
            <div>
                <h1 class="text-2xl font-bold">{{ $t("platform.console") }}</h1>
                <p class="mt-0.5 text-sm text-slate-500">{{ $t("platform.console_hint") }}</p>
            </div>
            <a
                href="/platform/shops/create"
                class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
            >
                {{ $t("platform.create_shop") }}
            </a>
        </div>

        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <a
                v-for="card in cards"
                :key="card.key"
                :href="card.href"
                class="rounded-xl border border-slate-200 bg-white px-4 py-4 hover:border-slate-300"
            >
                <span class="block text-3xl font-bold">{{ counts[card.key] }}</span>
                <span class="mt-1 block text-sm text-slate-500">{{ $t(card.label) }}</span>
            </a>
        </div>
    </PlatformLayout>
</template>
