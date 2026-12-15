<script setup lang="ts">
import { Link, router, useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import { computed, ref } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import { roleDisplayName } from "../../../Components/Roles/roleName";

// Member list + invite form (F2.4). Suspend/reactivate/remove go
// through confirmation dialogs; the last active Owner is refused
// server-side with a validation error. Settings/rest Batch A adds
// editing an existing member's role/scopes (confirmed before save,
// refused server-side for self-edit and last-owner demotion),
// search + status filter, Arabic status badges, inline scope
// errors, and the pending outgoing invitations section.
interface MemberRoleRow {
    role_id: number;
    role_name: string;
    template: string;
    branch_id: number | null;
    branch_name: string | null;
    warehouse_id: number | null;
    cash_account_id: number | null;
    cash_account_name: string | null;
}

interface MemberRow {
    id: number;
    user: { id: number; name: string; email: string };
    status: string;
    is_self: boolean;
    active_sessions: number;
    last_activity_at: string | null;
    can_view_sessions: boolean;
    invited_at: string | null;
    joined_at: string | null;
    roles: MemberRoleRow[];
}

interface PendingInvitationRow {
    id: number;
    user: { id: number; name: string; email: string };
    invited_at: string | null;
    roles: { role_name: string; template: string }[];
}

// Phase 19 token invitation, with the honest mail state.
interface InvitationRow {
    id: number;
    name: string | null;
    email: string;
    role_name: string | null;
    role_template: string | null;
    state: string;
    expires_at: string;
    created_at: string | null;
    invited_by: string | null;
    mail_status: string | null;
    last_sent_at: string | null;
}

interface WarehouseOption {
    id: number;
    name: string;
}

interface RoleOption {
    id: number;
    name: string;
    template: string;
}

interface BranchOption {
    id: number;
    name_ar: string;
    name_en: string;
}

interface CashAccountOption {
    id: number;
    name_ar: string;
    name_en: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    isOwner: boolean;
    members: MemberRow[];
    pendingInvitations: PendingInvitationRow[];
    invitations: InvitationRow[];
    roles: RoleOption[];
    branches: BranchOption[];
    warehouses: WarehouseOption[];
    cashAccounts: CashAccountOption[];
}>();

const inviteForm = useForm({
    email: "",
    name: "",
    role_id: props.roles[0]?.id ?? 0,
    branch_id: "",
    warehouse_id: "",
    cash_account_id: "",
    confirm_owner: false,
});

// Inviting the Owner role needs the explicit confirmation (and
// only an owner may do it — the server enforces both).
const inviteRoleIsOwner = computed(
    () => props.roles.find((role) => role.id === inviteForm.role_id)?.template === "owner",
);
const inviteOwnerError = computed<string | undefined>(
    () => (inviteForm.errors as Record<string, string | undefined>).confirm_owner,
);

function submitInvite(): void {
    inviteForm.post(`/businesses/${props.business.id}/members`, {
        preserveScroll: true,
        onSuccess: () => inviteForm.reset(),
    });
}

const revokeInvitationId = ref<number | null>(null);

function resendInvitation(id: number): void {
    router.post(
        `/businesses/${props.business.id}/invitations/${id}/resend`,
        {},
        { preserveScroll: true },
    );
}

function confirmRevokeInvitation(): void {
    if (revokeInvitationId.value === null) {
        return;
    }
    router.post(
        `/businesses/${props.business.id}/invitations/${revokeInvitationId.value}/revoke`,
        {},
        { preserveScroll: true },
    );
    revokeInvitationId.value = null;
}

function mailStatusLabel(status: string | null): string {
    return trans(`members.mail_status_${status ?? "none"}`);
}

const search = ref("");
const statusFilter = ref("");

const filteredMembers = computed<MemberRow[]>(() => {
    const needle = search.value.trim().toLowerCase();

    return props.members.filter((member) => {
        if (statusFilter.value !== "" && member.status !== statusFilter.value) {
            return false;
        }
        if (needle === "") {
            return true;
        }
        return (
            member.user.name.toLowerCase().includes(needle) ||
            member.user.email.toLowerCase().includes(needle)
        );
    });
});

function statusLabel(status: string): string {
    return trans(`members.status_${status}`);
}

function statusBadgeClass(status: string): string {
    switch (status) {
        case "active":
            return "bg-emerald-100 text-emerald-800";
        case "invited":
            return "bg-amber-100 text-amber-800";
        case "suspended":
            return "bg-red-100 text-red-800";
        default:
            return "bg-slate-100 text-slate-700";
    }
}

// Edit an existing member: one role + branch/cash-account scope,
// prefilled from the member's first assignment (the invite flow
// creates exactly one). Saving asks for confirmation first.
const editingId = ref<number | null>(null);
const editConfirmOpen = ref(false);

const editForm = useForm({
    role_id: 0,
    branch_id: "" as string | number,
    cash_account_id: "" as string | number,
    confirm_owner: false,
});

const editRoleIsOwner = computed(
    () => props.roles.find((role) => role.id === editForm.role_id)?.template === "owner",
);

function startEdit(member: MemberRow): void {
    const assignment = member.roles[0];
    editForm.clearErrors();
    editForm.role_id = assignment?.role_id ?? props.roles[0]?.id ?? 0;
    editForm.branch_id = assignment?.branch_id ?? "";
    editForm.cash_account_id = assignment?.cash_account_id ?? "";
    editingId.value = member.id;
}

function cancelEdit(): void {
    editingId.value = null;
    editForm.clearErrors();
}

// Server guards that are not tied to one field (self-edit) come
// back on the `member` key, which is not a form field.
const editMemberError = computed<string | undefined>(
    () => (editForm.errors as Record<string, string | undefined>).member,
);

function askSaveEdit(): void {
    editConfirmOpen.value = true;
}

function confirmSaveEdit(): void {
    editConfirmOpen.value = false;
    if (editingId.value === null) {
        return;
    }
    editForm.patch(`/businesses/${props.business.id}/members/${editingId.value}`, {
        preserveScroll: true,
        onSuccess: () => {
            editingId.value = null;
        },
    });
}

const suspendId = ref<number | null>(null);
const removeId = ref<number | null>(null);

function confirmSuspend(): void {
    if (suspendId.value === null) {
        return;
    }
    router.post(
        `/businesses/${props.business.id}/members/${suspendId.value}/suspend`,
        {},
        { preserveScroll: true },
    );
    suspendId.value = null;
}

function confirmRemove(): void {
    if (removeId.value === null) {
        return;
    }
    router.delete(`/businesses/${props.business.id}/members/${removeId.value}`, {
        preserveScroll: true,
    });
    removeId.value = null;
}

function reactivate(id: number): void {
    router.post(
        `/businesses/${props.business.id}/members/${id}/reactivate`,
        {},
        { preserveScroll: true },
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div
                class="flex items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("members.members") }}</h1>
                <a
                    :href="`/businesses/${props.business.id}`"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ props.business.name }}
                </a>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                novalidate
                @submit.prevent="submitInvite"
            >
                <h2 class="text-base font-semibold">{{ $t("members.invite_member") }}</h2>
                <p class="text-sm text-slate-500">{{ $t("members.invite_hint_new") }}</p>

                <div class="flex gap-4">
                    <div class="flex-1">
                        <label for="email" class="block text-sm font-medium text-slate-700">
                            {{ $t("members.email") }}
                        </label>
                        <input
                            id="email"
                            v-model="inviteForm.email"
                            type="email"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="inviteForm.errors.email" class="mt-1 text-sm text-red-600">
                            {{ inviteForm.errors.email }}
                        </p>
                    </div>

                    <div class="flex-1">
                        <label for="name" class="block text-sm font-medium text-slate-700">
                            {{ $t("members.invitee_name") }}
                        </label>
                        <input
                            id="name"
                            v-model="inviteForm.name"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p class="mt-1 text-xs text-slate-500">
                            {{ $t("members.invitee_name_hint") }}
                        </p>
                    </div>
                </div>

                <div class="flex gap-4">
                    <div class="flex-1">
                        <label for="role_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("members.role") }}
                        </label>
                        <select
                            id="role_id"
                            v-model="inviteForm.role_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option v-for="role in props.roles" :key="role.id" :value="role.id">
                                {{
                                    roleDisplayName(
                                        {
                                            name: role.name,
                                            template: role.template,
                                            is_template: role.template !== "custom",
                                        },
                                        trans,
                                    )
                                }}
                            </option>
                        </select>
                        <p v-if="inviteForm.errors.role_id" class="mt-1 text-sm text-red-600">
                            {{ inviteForm.errors.role_id }}
                        </p>
                    </div>

                    <div class="flex-1">
                        <label for="branch_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("members.branch_scope") }}
                        </label>
                        <select
                            id="branch_id"
                            v-model="inviteForm.branch_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("members.all_branches") }}</option>
                            <option
                                v-for="branch in props.branches"
                                :key="branch.id"
                                :value="branch.id"
                            >
                                {{ branch.name_ar }} / {{ branch.name_en }}
                            </option>
                        </select>
                        <p v-if="inviteForm.errors.branch_id" class="mt-1 text-sm text-red-600">
                            {{ inviteForm.errors.branch_id }}
                        </p>
                        <p class="mt-1 text-xs text-slate-500">
                            {{ $t("members.branch_scope_hint") }}
                        </p>
                    </div>

                    <div class="flex-1">
                        <label
                            for="cash_account_id"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("members.cash_account_scope") }}
                        </label>
                        <select
                            id="cash_account_id"
                            v-model="inviteForm.cash_account_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("members.all_cash_accounts") }}</option>
                            <option
                                v-for="account in props.cashAccounts"
                                :key="account.id"
                                :value="account.id"
                            >
                                {{ account.name_ar }} / {{ account.name_en }}
                            </option>
                        </select>
                        <p
                            v-if="inviteForm.errors.cash_account_id"
                            class="mt-1 text-sm text-red-600"
                        >
                            {{ inviteForm.errors.cash_account_id }}
                        </p>
                        <p class="mt-1 text-xs text-slate-500">
                            {{ $t("members.cash_account_scope_hint") }}
                        </p>
                    </div>

                    <div class="flex-1">
                        <label for="warehouse_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("members.warehouse_scope") }}
                        </label>
                        <select
                            id="warehouse_id"
                            v-model="inviteForm.warehouse_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("members.all_warehouses") }}</option>
                            <option
                                v-for="warehouse in props.warehouses"
                                :key="warehouse.id"
                                :value="warehouse.id"
                            >
                                {{ warehouse.name }}
                            </option>
                        </select>
                        <p v-if="inviteForm.errors.warehouse_id" class="mt-1 text-sm text-red-600">
                            {{ inviteForm.errors.warehouse_id }}
                        </p>
                        <p class="mt-1 text-xs text-slate-500">
                            {{ $t("members.warehouse_scope_hint") }}
                        </p>
                    </div>
                </div>

                <div
                    v-if="inviteRoleIsOwner"
                    class="rounded-lg border border-red-200 bg-red-50 px-3 py-3"
                >
                    <label class="flex items-start gap-2 text-sm font-medium text-red-900">
                        <input v-model="inviteForm.confirm_owner" type="checkbox" class="mt-0.5" />
                        {{ $t("members.confirm_owner") }}
                    </label>
                    <p class="mt-1 text-xs text-red-700">
                        {{ $t("members.confirm_owner_hint") }}
                    </p>
                    <p v-if="inviteOwnerError" class="mt-1 text-sm text-red-600">
                        {{ inviteOwnerError }}
                    </p>
                </div>

                <button
                    type="submit"
                    :disabled="inviteForm.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("members.invite_member") }}
                </button>
            </form>

            <section
                v-if="props.invitations.length > 0"
                class="flex flex-col gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3"
            >
                <h2 class="text-base font-semibold">{{ $t("members.pending_invitations") }}</h2>
                <ul class="flex flex-col gap-2">
                    <li
                        v-for="invitation in props.invitations"
                        :key="invitation.id"
                        class="flex flex-wrap items-center justify-between gap-3 text-sm"
                    >
                        <span>
                            <span class="font-medium text-slate-900">
                                {{ invitation.name ?? invitation.email }}
                            </span>
                            <span class="text-slate-500" dir="ltr">
                                · {{ invitation.email }} ·
                            </span>
                            {{
                                roleDisplayName(
                                    {
                                        name: invitation.role_name ?? "",
                                        template: invitation.role_template ?? "custom",
                                        is_template: invitation.role_template !== "custom",
                                    },
                                    trans,
                                )
                            }}
                            <span class="block text-xs text-slate-500">
                                {{ $t(`members.invitation_state_${invitation.state}`) }} ·
                                {{ mailStatusLabel(invitation.mail_status) }} ·
                                {{ $t("members.expires_at") }}:
                                {{ $datetime(invitation.expires_at) }}
                            </span>
                        </span>
                        <span class="flex shrink-0 items-center gap-2">
                            <button
                                type="button"
                                class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="resendInvitation(invitation.id)"
                            >
                                {{ $t("members.resend") }}
                            </button>
                            <button
                                type="button"
                                class="rounded-lg border border-red-300 bg-white px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                                @click="revokeInvitationId = invitation.id"
                            >
                                {{ $t("members.revoke") }}
                            </button>
                        </span>
                    </li>
                </ul>
            </section>

            <section
                v-if="props.pendingInvitations.length > 0"
                class="flex flex-col gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3"
            >
                <h2 class="text-base font-semibold">{{ $t("members.pending_invitations") }}</h2>
                <ul class="flex flex-col gap-2">
                    <li
                        v-for="invite in props.pendingInvitations"
                        :key="invite.id"
                        class="flex items-center justify-between gap-4 text-sm"
                    >
                        <span>
                            <span class="font-medium text-slate-900">{{ invite.user.name }}</span>
                            <span class="text-slate-500"> · {{ invite.user.email }} · </span>
                            {{
                                invite.roles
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
                        </span>
                        <span v-if="invite.invited_at" class="shrink-0 text-xs text-slate-500">
                            {{ $t("members.invited_at") }}: {{ $datetime(invite.invited_at) }}
                        </span>
                    </li>
                </ul>
            </section>

            <div class="flex flex-wrap gap-3">
                <input
                    v-model="search"
                    type="search"
                    :placeholder="$t('members.search_members')"
                    class="min-w-56 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                />
                <select
                    v-model="statusFilter"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                >
                    <option value="">{{ $t("members.all_statuses") }}</option>
                    <option value="active">{{ $t("members.status_active") }}</option>
                    <option value="invited">{{ $t("members.status_invited") }}</option>
                    <option value="suspended">{{ $t("members.status_suspended") }}</option>
                    <option value="declined">{{ $t("members.status_declined") }}</option>
                </select>
            </div>

            <EmptyState
                v-if="props.members.length === 0"
                :title="$t('members.no_members')"
                message=""
            />
            <EmptyState
                v-else-if="filteredMembers.length === 0"
                :title="$t('members.no_matching_members')"
                message=""
            />

            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="member in filteredMembers"
                    :key="member.id"
                    class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-base font-semibold text-slate-900">
                                {{ member.user.name }}
                                <span
                                    class="ms-2 rounded-full px-2 py-0.5 text-xs font-medium"
                                    :class="statusBadgeClass(member.status)"
                                >
                                    {{ statusLabel(member.status) }}
                                </span>
                            </p>
                            <p class="mt-0.5 text-sm text-slate-500">{{ member.user.email }}</p>
                            <p class="mt-1 text-xs text-slate-500">
                                {{
                                    $t("members.active_sessions_count", {
                                        count: String(member.active_sessions),
                                    })
                                }}
                                <template v-if="member.last_activity_at">
                                    · {{ $t("members.last_activity") }}:
                                    {{ $datetime(member.last_activity_at) }}
                                </template>
                            </p>
                            <p class="mt-1 text-sm text-slate-500">
                                {{
                                    member.roles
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
                            <p
                                v-for="role in member.roles"
                                :key="`${member.id}-${role.role_id}-${role.branch_id}`"
                                class="text-xs text-slate-400"
                            >
                                <span v-if="role.branch_name"> {{ role.branch_name }} · </span>
                                <span v-if="role.warehouse_id">
                                    {{ $t("members.warehouse_scope") }} {{ role.warehouse_id }} ·
                                </span>
                                <span v-if="role.cash_account_name">
                                    {{ role.cash_account_name }} ·
                                </span>
                                {{
                                    roleDisplayName(
                                        {
                                            name: role.role_name,
                                            template: role.template,
                                            is_template: role.template !== "custom",
                                        },
                                        trans,
                                    )
                                }}
                            </p>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <Link
                                v-if="member.can_view_sessions"
                                :href="`/businesses/${props.business.id}/members/${member.id}/sessions`"
                                class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            >
                                {{ $t("members.team_sessions") }}
                            </Link>
                            <button
                                v-if="!member.is_self && editingId !== member.id"
                                type="button"
                                class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="startEdit(member)"
                            >
                                {{ $t("members.edit_member") }}
                            </button>
                            <button
                                v-if="member.status === 'suspended'"
                                type="button"
                                class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="reactivate(member.id)"
                            >
                                {{ $t("members.reactivate") }}
                            </button>
                            <button
                                v-if="member.status === 'active'"
                                type="button"
                                class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                                @click="suspendId = member.id"
                            >
                                {{ $t("members.suspend") }}
                            </button>
                            <button
                                v-if="member.status !== 'active'"
                                type="button"
                                class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                                @click="removeId = member.id"
                            >
                                {{ $t("members.remove") }}
                            </button>
                        </div>
                    </div>

                    <form
                        v-if="editingId === member.id"
                        class="flex flex-col gap-3 border-t border-slate-100 pt-3"
                        @submit.prevent="askSaveEdit"
                    >
                        <div class="flex gap-4">
                            <div class="flex-1">
                                <label
                                    :for="`edit-role-${member.id}`"
                                    class="block text-sm font-medium text-slate-700"
                                >
                                    {{ $t("members.role") }}
                                </label>
                                <select
                                    :id="`edit-role-${member.id}`"
                                    v-model="editForm.role_id"
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                >
                                    <option
                                        v-for="role in props.roles"
                                        :key="role.id"
                                        :value="role.id"
                                    >
                                        {{
                                            roleDisplayName(
                                                {
                                                    name: role.name,
                                                    template: role.template,
                                                    is_template: role.template !== "custom",
                                                },
                                                trans,
                                            )
                                        }}
                                    </option>
                                </select>
                                <p v-if="editForm.errors.role_id" class="mt-1 text-sm text-red-600">
                                    {{ editForm.errors.role_id }}
                                </p>
                            </div>

                            <div class="flex-1">
                                <label
                                    :for="`edit-branch-${member.id}`"
                                    class="block text-sm font-medium text-slate-700"
                                >
                                    {{ $t("members.branch_scope") }}
                                </label>
                                <select
                                    :id="`edit-branch-${member.id}`"
                                    v-model="editForm.branch_id"
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                >
                                    <option value="">{{ $t("members.all_branches") }}</option>
                                    <option
                                        v-for="branch in props.branches"
                                        :key="branch.id"
                                        :value="branch.id"
                                    >
                                        {{ branch.name_ar }} / {{ branch.name_en }}
                                    </option>
                                </select>
                                <p
                                    v-if="editForm.errors.branch_id"
                                    class="mt-1 text-sm text-red-600"
                                >
                                    {{ editForm.errors.branch_id }}
                                </p>
                            </div>

                            <div class="flex-1">
                                <label
                                    :for="`edit-cash-${member.id}`"
                                    class="block text-sm font-medium text-slate-700"
                                >
                                    {{ $t("members.cash_account_scope") }}
                                </label>
                                <select
                                    :id="`edit-cash-${member.id}`"
                                    v-model="editForm.cash_account_id"
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                >
                                    <option value="">{{ $t("members.all_cash_accounts") }}</option>
                                    <option
                                        v-for="account in props.cashAccounts"
                                        :key="account.id"
                                        :value="account.id"
                                    >
                                        {{ account.name_ar }} / {{ account.name_en }}
                                    </option>
                                </select>
                                <p
                                    v-if="editForm.errors.cash_account_id"
                                    class="mt-1 text-sm text-red-600"
                                >
                                    {{ editForm.errors.cash_account_id }}
                                </p>
                            </div>
                        </div>

                        <div
                            v-if="editRoleIsOwner"
                            class="rounded-lg border border-red-200 bg-red-50 px-3 py-3"
                        >
                            <label class="flex items-start gap-2 text-sm font-medium text-red-900">
                                <input
                                    v-model="editForm.confirm_owner"
                                    type="checkbox"
                                    class="mt-0.5"
                                />
                                {{ $t("members.confirm_owner") }}
                            </label>
                            <p class="mt-1 text-xs text-red-700">
                                {{ $t("members.confirm_owner_hint") }}
                            </p>
                        </div>

                        <p v-if="editMemberError" class="text-sm text-red-600">
                            {{ editMemberError }}
                        </p>
                        <div class="flex items-center gap-2">
                            <button
                                type="submit"
                                :disabled="editForm.processing"
                                class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                            >
                                {{ $t("business.save") }}
                            </button>
                            <button
                                type="button"
                                class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="cancelEdit"
                            >
                                {{ $t("app.actions.cancel") }}
                            </button>
                        </div>
                    </form>
                </li>
            </ul>
        </div>

        <ConfirmDialog
            :open="editConfirmOpen"
            :title="$t('members.edit_member')"
            :message="$t('members.edit_member_confirm')"
            :confirm-label="$t('business.save')"
            @confirm="confirmSaveEdit"
            @cancel="editConfirmOpen = false"
        />
        <ConfirmDialog
            :open="suspendId !== null"
            :title="$t('members.suspend')"
            :message="$t('members.suspend_confirm')"
            :confirm-label="$t('members.suspend')"
            @confirm="confirmSuspend"
            @cancel="suspendId = null"
        />
        <ConfirmDialog
            :open="removeId !== null"
            :title="$t('members.remove')"
            :message="$t('members.remove_confirm')"
            :confirm-label="$t('members.remove')"
            @confirm="confirmRemove"
            @cancel="removeId = null"
        />
        <ConfirmDialog
            :open="revokeInvitationId !== null"
            :title="$t('members.revoke')"
            :message="$t('members.revoke_confirm')"
            :confirm-label="$t('members.revoke')"
            @confirm="confirmRevokeInvitation"
            @cancel="revokeInvitationId = null"
        />
    </AppLayout>
</template>
