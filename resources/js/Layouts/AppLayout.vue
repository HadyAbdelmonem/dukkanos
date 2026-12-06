<script setup lang="ts">
import { router, usePage } from "@inertiajs/vue3";
import { computed, ref, watch } from "vue";
import { ChevronDown, Globe, LogOut, Menu } from "lucide-vue-next";
import Toast from "../components/ui/Toast.vue";
import ConnectivityBanner from "../Components/ConnectivityBanner.vue";
import { useToast } from "../composables/useToast";

// Application shell layout (F1.4). Sidebar navigation on the side
// (right in RTL) with grouped, collapsible sections; the header keeps
// only the menu toggle (mobile), the current business name and the
// locale switcher. All spacing/direction uses Tailwind logical
// properties (ms-/me-/ps-/pe-) so the layout mirrors in RTL.
// F2.1: the header shows auth state (login link for guests; profile /
// sessions / logout for users) and turns server flash messages into toasts.
interface AuthUser {
    id: number;
    name: string;
    email: string;
}

const page = usePage<{
    locale: string;
    dir: string;
    auth: { user: AuthUser | null };
    flash: { success?: string | null; error?: string | null };
    sandboxBusiness: boolean;
    business?: { id: number; name: string } | null;
}>();

const locale = computed(() => page.props.locale ?? "ar");
const otherLocale = computed(() => (locale.value === "ar" ? "en" : "ar"));
const user = computed(() => page.props.auth?.user ?? null);
const sandboxBusiness = computed(() => page.props.sandboxBusiness ?? false);

const { show } = useToast();

watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.success) show(flash.success, "success");
        if (flash?.error) show(flash.error, "error");
    },
    { immediate: true },
);

function switchLocale(): void {
    // The locale lives in the session, but the frontend translations
    // (laravel-vue-i18n) read the active language from <html lang>
    // ONCE, when the app mounts — an Inertia page swap never reloads
    // them, so switching locale through Inertia alone changes the
    // session and re-renders the same Arabic strings. The document
    // must reload for the new language to take effect.
    router.post(
        `/locale/${otherLocale.value}`,
        {},
        {
            preserveScroll: true,
            onSuccess: () => window.location.reload(),
        },
    );
}

function logout(): void {
    router.post("/logout");
}

// Sidebar navigation: the menus live on the side, grouped and
// collapsible, instead of one long row across the top (which overflowed
// on narrow screens). On mobile the sidebar is hidden behind the menu
// toggle; from md up it is always visible.
const sidebarOpen = ref(false);

// The page URL is read defensively: the unit test mounts this layout
// with a minimal usePage mock, and a missing url must not crash it.
const currentUrl = computed(() => page.url ?? "");

const businessId = computed<number | null>(() => {
    const match = currentUrl.value.match(/^\/businesses\/(\d+)/);
    return match ? Number(match[1]) : null;
});
const businessName = computed(() => page.props.business?.name ?? null);

interface NavItem {
    href: string;
    label: string;
}

interface NavGroup {
    title: string;
    items: NavItem[];
}

const businessGroups = computed<NavGroup[]>(() => {
    const id = businessId.value;
    if (id === null) {
        return [];
    }

    return [
        {
            title: "business.settings",
            items: [
                { href: `/businesses/${id}/setup`, label: "onboarding.setup_title" },
                { href: `/businesses/${id}/settings/edit`, label: "business.edit_settings" },
                { href: `/businesses/${id}/members`, label: "members.members" },
                { href: `/businesses/${id}/roles`, label: "roles.roles" },
                { href: `/businesses/${id}/audit`, label: "audit.title" },
                { href: `/businesses/${id}/privacy`, label: "privacy.title" },
                { href: `/businesses/${id}/attachments`, label: "attachments.title" },
            ],
        },
        {
            title: "catalog.catalog",
            items: [
                { href: `/businesses/${id}/products`, label: "catalog.products" },
                { href: `/businesses/${id}/categories`, label: "catalog.categories" },
                { href: `/businesses/${id}/brands`, label: "catalog.brands" },
                { href: `/businesses/${id}/units`, label: "units.title" },
                { href: `/businesses/${id}/price-lists`, label: "pricing.title" },
                { href: `/businesses/${id}/bulk-prices`, label: "pricing.bulk_title" },
                { href: `/businesses/${id}/search`, label: "search.title" },
            ],
        },
        {
            title: "business.nav_inventory",
            items: [
                { href: `/businesses/${id}/warehouses`, label: "warehouses.title" },
                {
                    href: `/businesses/${id}/inventory/opening-stock/create`,
                    label: "stock.opening_stock",
                },
            ],
        },
        {
            title: "business.nav_finance",
            items: [
                { href: `/businesses/${id}/cash-accounts`, label: "cash_accounts.title" },
                { href: `/businesses/${id}/approval-rules`, label: "approval.title" },
            ],
        },
    ];
});

const generalItems: NavItem[] = [
    { href: "/", label: "app.nav.home" },
    { href: "/businesses", label: "business.businesses" },
    { href: "/invites", label: "members.invites" },
    { href: "/help/manual", label: "onboarding.help_link" },
];

const accountItems: NavItem[] = [
    { href: "/sessions", label: "auth.sessions" },
    { href: "/two-factor", label: "two_factor.manage_title" },
];

// Collapsible groups: open by default, click the group title to fold it.
const openGroups = ref<Record<string, boolean>>({});

function isGroupOpen(key: string): boolean {
    return openGroups.value[key] ?? true;
}

function toggleGroup(key: string): void {
    openGroups.value[key] = !isGroupOpen(key);
}

function isActive(href: string, exact = false): boolean {
    const url = currentUrl.value.split("?")[0];
    if (href === "/") {
        return url === "/";
    }
    return exact ? url === href : url === href || url.startsWith(`${href}/`);
}
</script>

<template>
    <div class="flex min-h-screen flex-col bg-slate-50 text-slate-900 md:flex-row">
        <aside
            :class="sidebarOpen ? 'flex' : 'hidden'"
            class="w-full shrink-0 flex-col border-b border-slate-200 bg-white md:flex md:w-64 md:border-e md:border-b-0"
        >
            <div class="flex items-center justify-between px-4 py-3">
                <a href="/" class="text-lg font-bold tracking-tight">
                    {{ $t("app.name") }}
                </a>
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 px-2 py-1 text-sm font-medium text-slate-700 hover:bg-slate-50 md:hidden"
                    :aria-label="$t('app.actions.close')"
                    @click="sidebarOpen = false"
                >
                    ✕
                </button>
            </div>

            <nav class="flex flex-col gap-5 px-3 pb-4">
                <div v-if="businessId !== null">
                    <a
                        :href="`/businesses/${businessId}`"
                        class="block rounded-lg px-3 py-2 text-base font-bold text-slate-900 hover:bg-slate-50"
                    >
                        {{ businessName ?? $t("business.businesses") }}
                    </a>
                    <div v-for="group in businessGroups" :key="group.title" class="mt-2">
                        <button
                            type="button"
                            class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-sm font-bold text-slate-900 hover:bg-slate-50"
                            :aria-expanded="isGroupOpen(group.title)"
                            @click="toggleGroup(group.title)"
                        >
                            {{ $t(group.title) }}
                            <ChevronDown
                                class="h-4 w-4 shrink-0 text-slate-500 transition-transform"
                                :class="isGroupOpen(group.title) ? '' : 'rotate-90'"
                            />
                        </button>
                        <div v-show="isGroupOpen(group.title)" class="mt-1 flex flex-col">
                            <a
                                v-for="item in group.items"
                                :key="item.href"
                                :href="item.href"
                                class="rounded-lg px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50"
                                :class="isActive(item.href) ? 'bg-slate-100 font-semibold' : ''"
                            >
                                {{ $t(item.label) }}
                            </a>
                        </div>
                    </div>
                </div>

                <div>
                    <p class="px-3 text-xs font-bold tracking-wide text-slate-500 uppercase">
                        {{ $t("app.nav.general") }}
                    </p>
                    <div class="mt-1 flex flex-col">
                        <template v-for="item in generalItems" :key="item.href">
                            <a
                                v-if="item.href === '/' || item.href === '/help/manual' || user"
                                :href="item.href"
                                class="rounded-lg px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50"
                                :class="
                                    isActive(item.href, true) ? 'bg-slate-100 font-semibold' : ''
                                "
                            >
                                {{ $t(item.label) }}
                            </a>
                        </template>
                    </div>
                </div>

                <div v-if="user">
                    <p class="px-3 text-xs font-bold tracking-wide text-slate-500 uppercase">
                        {{ $t("app.nav.account") }}
                    </p>
                    <div class="mt-1 flex flex-col">
                        <a
                            href="/profile"
                            class="rounded-lg px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50"
                            :class="isActive('/profile', true) ? 'bg-slate-100 font-semibold' : ''"
                        >
                            {{ user.name }}
                        </a>
                        <a
                            v-for="item in accountItems"
                            :key="item.href"
                            :href="item.href"
                            class="rounded-lg px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50"
                            :class="isActive(item.href, true) ? 'bg-slate-100 font-semibold' : ''"
                        >
                            {{ $t(item.label) }}
                        </a>
                        <button
                            type="button"
                            class="mt-1 inline-flex items-center gap-1.5 rounded-lg border border-slate-300 px-3 py-1.5 text-start text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="logout"
                        >
                            <LogOut class="h-4 w-4" />
                            {{ $t("auth.logout") }}
                        </button>
                    </div>
                </div>

                <a
                    v-else
                    href="/login"
                    class="rounded-lg px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("auth.login") }}
                </a>
            </nav>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <ConnectivityBanner />
            <div
                v-if="sandboxBusiness"
                class="bg-amber-500 px-4 py-2 text-center text-sm font-semibold text-white"
                role="alert"
            >
                {{ $t("onboarding.sandbox_banner") }}
            </div>

            <header class="border-b border-slate-200 bg-white">
                <div class="flex items-center justify-between gap-4 px-4 py-3">
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 md:hidden"
                            :aria-label="$t('app.nav.menu')"
                            @click="sidebarOpen = !sidebarOpen"
                        >
                            <Menu class="h-4 w-4" />
                            {{ $t("app.nav.menu") }}
                        </button>
                        <span class="text-sm font-medium text-slate-500">
                            {{ businessName ?? $t("app.name") }}
                        </span>
                    </div>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        :aria-label="$t('app.actions.language')"
                        @click="switchLocale"
                    >
                        <Globe class="h-4 w-4" />
                        {{
                            otherLocale === "ar"
                                ? $t("app.actions.switch_to_arabic")
                                : $t("app.actions.switch_to_english")
                        }}
                    </button>
                </div>
            </header>

            <main class="mx-auto w-full max-w-5xl flex-1 px-4 py-8">
                <slot />
            </main>

            <footer class="border-t border-slate-200 bg-white">
                <p class="mx-auto max-w-5xl px-4 py-4 text-center text-sm text-slate-500">
                    {{ $t("app.footer.tagline") }}
                </p>
            </footer>

            <Toast />
        </div>
    </div>
</template>
