<script setup lang="ts">
import { router, usePage } from "@inertiajs/vue3";
import { computed, watch } from "vue";
import { Globe, LogOut } from "lucide-vue-next";
import Toast from "../components/ui/Toast.vue";
import ConnectivityBanner from "../Components/ConnectivityBanner.vue";
import { useToast } from "../composables/useToast";

// Application shell layout (F1.4). Header with the locale switcher, main
// content slot, toast container, footer. All spacing/direction uses Tailwind
// logical properties (ms-/me-/ps-/pe-) so the layout mirrors in RTL.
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
    router.post(`/locale/${otherLocale.value}`, {}, { preserveScroll: true });
}

function logout(): void {
    router.post("/logout");
}
</script>

<template>
    <div class="flex min-h-screen flex-col bg-slate-50 text-slate-900">
        <ConnectivityBanner />
        <div
            v-if="sandboxBusiness"
            class="bg-amber-500 px-4 py-2 text-center text-sm font-semibold text-white"
            role="alert"
        >
            {{ $t("onboarding.sandbox_banner") }}
        </div>
        <header class="border-b border-slate-200 bg-white">
            <div class="mx-auto flex max-w-5xl items-center justify-between gap-4 px-4 py-3">
                <a href="/" class="text-lg font-bold tracking-tight">
                    {{ $t("app.name") }}
                </a>
                <nav class="flex items-center gap-4">
                    <a href="/" class="text-sm font-medium text-slate-700 hover:text-slate-900">
                        {{ $t("app.nav.home") }}
                    </a>
                    <template v-if="user">
                        <a
                            href="/businesses"
                            class="text-sm font-medium text-slate-700 hover:text-slate-900"
                        >
                            {{ $t("business.businesses") }}
                        </a>
                        <a
                            href="/invites"
                            class="text-sm font-medium text-slate-700 hover:text-slate-900"
                        >
                            {{ $t("members.invites") }}
                        </a>
                        <a
                            href="/profile"
                            class="text-sm font-medium text-slate-700 hover:text-slate-900"
                        >
                            {{ user.name }}
                        </a>
                        <a
                            href="/sessions"
                            class="text-sm font-medium text-slate-700 hover:text-slate-900"
                        >
                            {{ $t("auth.sessions") }}
                        </a>
                        <a
                            href="/two-factor"
                            class="text-sm font-medium text-slate-700 hover:text-slate-900"
                        >
                            {{ $t("two_factor.manage_title") }}
                        </a>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="logout"
                        >
                            <LogOut class="h-4 w-4" />
                            {{ $t("auth.logout") }}
                        </button>
                    </template>
                    <a
                        v-else
                        href="/login"
                        class="text-sm font-medium text-slate-700 hover:text-slate-900"
                    >
                        {{ $t("auth.login") }}
                    </a>
                    <a
                        href="/help/manual"
                        class="text-sm font-medium text-slate-700 hover:text-slate-900"
                    >
                        {{ $t("onboarding.help_link") }}
                    </a>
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
                </nav>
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
</template>
