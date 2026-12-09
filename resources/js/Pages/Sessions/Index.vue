<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { ref } from "vue";
import AppLayout from "../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../components/ui/EmptyState.vue";

// Session management (F2.1): list the user's sessions and revoke any
// session except the current one (which is ended by logging out).
interface Session {
    id: string;
    ip_address: string | null;
    user_agent: string | null;
    last_activity: string;
    is_current: boolean;
}

const props = defineProps<{
    sessions: Session[];
}>();

const confirmOpen = ref(false);
const sessionToRevoke = ref<Session | null>(null);

function askRevoke(session: Session): void {
    sessionToRevoke.value = session;
    confirmOpen.value = true;
}

const revokeOthersOpen = ref(false);

function revokeOthers(): void {
    router.post("/sessions/revoke-others", {}, { preserveScroll: true });
    revokeOthersOpen.value = false;
}

function revoke(): void {
    if (!sessionToRevoke.value) return;
    router.delete(`/sessions/${sessionToRevoke.value.id}`);
    confirmOpen.value = false;
    sessionToRevoke.value = null;
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-2xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("auth.sessions") }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t("auth.sessions_description") }}
                </p>
            </div>

            <button
                v-if="props.sessions.some((session) => !session.is_current)"
                type="button"
                class="self-start rounded-lg border border-red-300 bg-white px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                @click="revokeOthersOpen = true"
            >
                {{ $t("auth.revoke_other_sessions") }}
            </button>

            <EmptyState
                v-if="sessions.length === 0"
                :title="$t('auth.no_sessions')"
                :message="''"
            />

            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="session in sessions"
                    :key="session.id"
                    class="flex items-start justify-between gap-4 rounded-xl border border-slate-200 bg-white p-4"
                >
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-slate-900">
                            {{ session.ip_address ?? $t("auth.unknown_device") }}
                            <span
                                v-if="session.is_current"
                                class="ms-2 rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800"
                            >
                                {{ $t("auth.current_session") }}
                            </span>
                        </p>
                        <p
                            class="mt-1 max-w-md truncate text-sm text-slate-500"
                            :title="session.user_agent ?? undefined"
                        >
                            {{ session.user_agent ?? $t("auth.unknown_device") }}
                        </p>
                        <p class="mt-1 text-xs text-slate-500">
                            {{ $t("auth.last_activity") }}: {{ session.last_activity }}
                        </p>
                    </div>
                    <button
                        v-if="!session.is_current"
                        type="button"
                        class="shrink-0 rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                        @click="askRevoke(session)"
                    >
                        {{ $t("auth.revoke") }}
                    </button>
                </li>
            </ul>
        </div>

        <ConfirmDialog
            :open="revokeOthersOpen"
            :title="$t('auth.revoke_other_sessions')"
            :message="$t('auth.revoke_other_sessions_confirm')"
            :confirm-label="$t('auth.revoke_other_sessions')"
            @confirm="revokeOthers"
            @cancel="revokeOthersOpen = false"
        />
        <ConfirmDialog
            :open="confirmOpen"
            :title="$t('auth.revoke')"
            :message="$t('auth.revoke_session_confirm')"
            @confirm="revoke"
            @cancel="confirmOpen = false"
        />
    </AppLayout>
</template>
