<script setup lang="ts">
import { router, usePage } from "@inertiajs/vue3";
import { computed } from "vue";

// Platform console shell (Phase 17, F17.2): its own layout, no
// business context, no shop sidebar. Dukkan branding, Arabic
// first; dates render dd/mm/yyyy through the global $datetime.
interface PlatformPageProps {
    auth?: {
        user?: { id: number; name: string; email: string; is_platform_owner?: boolean } | null;
    };
    flash?: { success?: string | null; error?: string | null; warning?: string | null };
    platformAlertsCount?: number;
    [key: string]: unknown;
}

const page = usePage<PlatformPageProps>();
const user = computed(() => page.props.auth?.user ?? null);
const flash = computed(() => page.props.flash ?? {});
const alertsCount = computed(() => page.props.platformAlertsCount ?? 0);

const nav = [
    { href: "/platform", label: "platform.dashboard" },
    { href: "/platform/shops", label: "platform.shops" },
    { href: "/platform/subscribers", label: "subscriptions.subscribers_title" },
    { href: "/platform/trials", label: "subscriptions.trials_title" },
    { href: "/platform/plans", label: "plans.title" },
    { href: "/platform/alerts", label: "subscriptions.alerts_nav" },
    { href: "/platform/users", label: "platform.users" },
    { href: "/platform/activity", label: "platform.activity" },
];

function isActive(href: string): boolean {
    const url = page.url.split("?")[0];
    return href === "/platform" ? url === "/platform" : url.startsWith(href);
}

function logout(): void {
    router.post("/logout");
}
</script>

<template>
    <div class="min-h-screen bg-slate-100 text-slate-900">
        <header class="border-b border-slate-200 bg-slate-900 text-white">
            <div class="mx-auto flex w-full max-w-6xl flex-wrap items-center gap-4 px-4 py-3">
                <a href="/platform" class="text-lg font-bold">Dukkan</a>
                <span
                    class="rounded-full bg-amber-400 px-2 py-0.5 text-xs font-semibold text-slate-900"
                >
                    {{ $t("platform.console") }}
                </span>
                <nav class="flex flex-wrap items-center gap-1">
                    <a
                        v-for="item in nav"
                        :key="item.href"
                        :href="item.href"
                        class="rounded-lg px-3 py-1.5 text-sm font-medium"
                        :class="
                            isActive(item.href)
                                ? 'bg-white text-slate-900'
                                : 'text-slate-200 hover:bg-slate-800'
                        "
                    >
                        {{ $t(item.label) }}
                        <span
                            v-if="item.href === '/platform/alerts' && alertsCount > 0"
                            class="ms-1 rounded-full bg-amber-400 px-1.5 py-0.5 text-xs font-bold text-slate-900"
                        >
                            {{ alertsCount }}
                        </span>
                    </a>
                </nav>
                <div class="ms-auto flex items-center gap-3 text-sm">
                    <span v-if="user" class="text-slate-300"
                        >{{ user.name }} · {{ user.email }}</span
                    >
                    <a href="/businesses" class="text-slate-200 hover:underline">
                        {{ $t("platform.back_to_businesses") }}
                    </a>
                    <button type="button" class="text-slate-200 hover:underline" @click="logout">
                        {{ $t("auth.logout") }}
                    </button>
                </div>
            </div>
        </header>

        <main class="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-6">
            <p
                v-if="flash.success"
                class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
            >
                {{ flash.success }}
            </p>
            <p
                v-if="flash.warning"
                class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
            >
                {{ flash.warning }}
            </p>
            <p
                v-if="flash.error"
                class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"
            >
                {{ flash.error }}
            </p>
            <slot />
        </main>
    </div>
</template>
