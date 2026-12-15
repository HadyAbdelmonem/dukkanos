<script setup lang="ts">
import { Link, router } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import { ref } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import { roleDisplayName } from "../../../Components/Roles/roleName";

// Owner team sessions & devices (Phase 21, F21.1/F21.2). Shows
// only sessions/history attributed to this shop; the server sends
// an opaque reference and parsed device, never the raw session id
// or user agent (P21-ADR-01).
interface SessionRow {
    reference: string;
    ip_address: string | null;
    device_type: string;
    browser: string;
    os: string;
    started_at: string | null;
    last_activity_at: string;
    is_current: boolean;
    is_new_device: boolean;
    two_factor_pending: boolean;
}

interface HistoryRow {
    id: number;
    reference: string;
    ip_address: string | null;
    device_type: string;
    browser: string;
    os: string;
    is_new_device: boolean;
    two_factor_required: boolean;
    two_factor_pending: boolean;
    logged_in_at: string | null;
    logged_out_at: string | null;
    ended_reason: string | null;
    revoked_by_name: string | null;
    is_active: boolean;
}

const props = defineProps<{
    business: { id: number; name: string };
    member: {
        id: number;
        status: string;
        is_self: boolean;
        user: { id: number; name: string; email: string };
        roles: { role_name: string; template: string }[];
    };
    canRevoke: boolean;
    sessions: SessionRow[];
    history: HistoryRow[];
    retentionDays: number;
}>();

const reason = ref("");
const revokeReference = ref<string | null>(null);
const revokeAllOpen = ref(false);

function deviceLabel(row: { device_type: string; browser: string; os: string }): string {
    return [
        trans(`members.device_${row.device_type}`),
        trans(`members.browser_${row.browser}`),
        trans(`members.os_${row.os}`),
    ].join(" · ");
}

function endedLabel(row: HistoryRow): string {
    if (row.is_active) {
        return trans("members.session_active_now");
    }
    if (row.ended_reason) {
        return trans(`members.ended_${row.ended_reason}`);
    }
    return trans("members.session_expired");
}

function confirmRevoke(): void {
    if (revokeReference.value === null) {
        return;
    }
    router.delete(
        `/businesses/${props.business.id}/members/${props.member.id}/sessions/${revokeReference.value}`,
        { data: { reason: reason.value }, preserveScroll: true },
    );
    revokeReference.value = null;
}

function confirmRevokeAll(): void {
    router.post(
        `/businesses/${props.business.id}/members/${props.member.id}/sessions/revoke-all`,
        { reason: reason.value },
        { preserveScroll: true },
    );
    revokeAllOpen.value = false;
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <Link
                    :href="`/businesses/${props.business.id}/members`"
                    class="text-sm text-slate-500 hover:text-slate-700"
                >
                    {{ $t("members.back_to_members") }}
                </Link>
                <h1 class="mt-1 text-2xl font-bold">
                    {{ $t("members.team_sessions") }} — {{ props.member.user.name }}
                </h1>
                <p class="mt-0.5 text-sm text-slate-500">
                    {{ props.member.user.email }} ·
                    {{
                        props.member.roles
                            .map((r) =>
                                roleDisplayName(
                                    {
                                        name: r.role_name,
                                        template: r.template,
                                        is_template: r.template !== "custom",
                                    },
                                    trans,
                                ),
                            )
                            .join(" · ")
                    }}
                </p>
                <p class="mt-1 text-sm text-slate-500">{{ $t("members.team_sessions_hint") }}</p>
            </div>

            <section class="flex flex-col gap-3">
                <div class="flex items-center justify-between gap-4">
                    <h2 class="text-base font-semibold">{{ $t("members.active_sessions") }}</h2>
                    <button
                        v-if="props.canRevoke && props.sessions.length > 0"
                        type="button"
                        class="rounded-lg border border-red-300 bg-white px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                        @click="revokeAllOpen = true"
                    >
                        {{ $t("members.revoke_all_sessions") }}
                    </button>
                </div>

                <label v-if="props.canRevoke" class="flex flex-col gap-1 text-sm">
                    <span class="font-medium text-slate-700">{{
                        $t("members.revoke_reason")
                    }}</span>
                    <input
                        v-model="reason"
                        type="text"
                        maxlength="255"
                        :placeholder="$t('members.revoke_reason_placeholder')"
                        class="rounded-lg border border-slate-300 px-3 py-2"
                    />
                </label>

                <EmptyState
                    v-if="props.sessions.length === 0"
                    :title="$t('members.no_active_sessions')"
                    message=""
                />

                <ul v-else class="flex flex-col gap-3">
                    <li
                        v-for="session in props.sessions"
                        :key="session.reference"
                        class="flex items-start justify-between gap-4 rounded-xl border border-slate-200 bg-white p-4"
                    >
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-slate-900">
                                {{ deviceLabel(session) }}
                                <span
                                    v-if="session.is_current"
                                    class="ms-2 rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800"
                                >
                                    {{ $t("members.current_session") }}
                                </span>
                                <span
                                    v-if="session.is_new_device"
                                    class="ms-2 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800"
                                >
                                    {{ $t("members.new_device") }}
                                </span>
                                <span
                                    v-if="session.two_factor_pending"
                                    class="ms-2 rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800"
                                >
                                    {{ $t("members.two_factor_pending") }}
                                </span>
                            </p>
                            <p class="mt-1 text-sm text-slate-500" dir="ltr">
                                {{ session.ip_address ?? "—" }}
                            </p>
                            <p v-if="session.started_at" class="mt-1 text-xs text-slate-500">
                                {{ $t("members.session_started") }}:
                                {{ $datetime(session.started_at) }}
                            </p>
                            <p class="mt-1 text-xs text-slate-500">
                                {{ $t("members.last_activity") }}:
                                {{ $datetime(session.last_activity_at) }}
                            </p>
                        </div>
                        <button
                            v-if="props.canRevoke && !(props.member.is_self && session.is_current)"
                            type="button"
                            class="shrink-0 rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                            @click="revokeReference = session.reference"
                        >
                            {{ $t("members.revoke_session") }}
                        </button>
                    </li>
                </ul>
            </section>

            <section class="flex flex-col gap-3">
                <div>
                    <h2 class="text-base font-semibold">{{ $t("members.login_history") }}</h2>
                    <p class="text-sm text-slate-500">
                        {{
                            $t("members.login_history_hint", { days: String(props.retentionDays) })
                        }}
                    </p>
                </div>

                <EmptyState
                    v-if="props.history.length === 0"
                    :title="$t('members.no_login_history')"
                    message=""
                />

                <ul v-else class="flex flex-col gap-3">
                    <li
                        v-for="row in props.history"
                        :key="row.id"
                        class="rounded-xl border border-slate-200 bg-white p-4"
                    >
                        <p class="text-sm font-medium text-slate-900">
                            {{ deviceLabel(row) }}
                            <span
                                v-if="row.is_new_device"
                                class="ms-2 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800"
                            >
                                {{ $t("members.new_device") }}
                            </span>
                            <span
                                v-if="row.two_factor_pending"
                                class="ms-2 rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800"
                            >
                                {{ $t("members.two_factor_pending") }}
                            </span>
                            <span
                                class="ms-2 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                            >
                                {{ endedLabel(row) }}
                            </span>
                        </p>
                        <p class="mt-1 text-sm text-slate-500" dir="ltr">
                            {{ row.ip_address ?? "—" }}
                        </p>
                        <p class="mt-1 text-xs text-slate-500">
                            {{ $t("members.logged_in_at") }}: {{ $datetime(row.logged_in_at) }}
                            <template v-if="row.logged_out_at">
                                · {{ $t("members.logged_out_at") }}:
                                {{ $datetime(row.logged_out_at) }}
                            </template>
                            <template v-if="row.revoked_by_name">
                                ·
                                {{ $t("members.revoked_by", { name: row.revoked_by_name }) }}
                            </template>
                        </p>
                    </li>
                </ul>
            </section>
        </div>

        <ConfirmDialog
            :open="revokeReference !== null"
            :title="$t('members.revoke_session')"
            :message="$t('members.revoke_session_confirm')"
            :confirm-label="$t('members.revoke_session')"
            @confirm="confirmRevoke"
            @cancel="revokeReference = null"
        />
        <ConfirmDialog
            :open="revokeAllOpen"
            :title="$t('members.revoke_all_sessions')"
            :message="$t('members.revoke_all_sessions_confirm')"
            :confirm-label="$t('members.revoke_all_sessions')"
            @confirm="confirmRevokeAll"
            @cancel="revokeAllOpen = false"
        />
    </AppLayout>
</template>
