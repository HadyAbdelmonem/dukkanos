<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import { ref } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import { roleDisplayName } from "../../../Components/Roles/roleName";

// Member list + invite form (F2.4). Suspend/reactivate/remove go
// through confirmation dialogs; the last active Owner is refused
// server-side with a validation error.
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
    invited_at: string | null;
    joined_at: string | null;
    roles: MemberRoleRow[];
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
    members: MemberRow[];
    roles: RoleOption[];
    branches: BranchOption[];
    cashAccounts: CashAccountOption[];
}>();

const inviteForm = useForm({
    email: "",
    role_id: props.roles[0]?.id ?? 0,
    branch_id: "",
    cash_account_id: "",
});

function submitInvite(): void {
    inviteForm.post(`/businesses/${props.business.id}/members`, {
        preserveScroll: true,
        onSuccess: () => inviteForm.reset(),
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
                @submit.prevent="submitInvite"
            >
                <h2 class="text-base font-semibold">{{ $t("members.invite_member") }}</h2>
                <p class="text-sm text-slate-500">{{ $t("members.invite_hint") }}</p>

                <div>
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
                        <p class="mt-1 text-xs text-slate-500">
                            {{ $t("members.cash_account_scope_hint") }}
                        </p>
                    </div>
                </div>

                <button
                    type="submit"
                    :disabled="inviteForm.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("members.invite_member") }}
                </button>
            </form>

            <EmptyState
                v-if="props.members.length === 0"
                :title="$t('members.no_members')"
                message=""
            />

            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="member in props.members"
                    :key="member.id"
                    class="flex items-start justify-between gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <div>
                        <p class="text-base font-semibold text-slate-900">
                            {{ member.user.name }}
                        </p>
                        <p class="mt-0.5 text-sm text-slate-500">{{ member.user.email }}</p>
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
                            <span v-if="member.status !== 'active'"> · {{ member.status }} </span>
                        </p>
                        <p
                            v-for="role in member.roles"
                            :key="`${member.id}-${role.role_id}-${role.branch_id}`"
                            class="text-xs text-slate-400"
                        >
                            <span v-if="role.branch_name"> {{ role.branch_name }} · </span>
                            <span v-if="role.warehouse_id">
                                warehouse {{ role.warehouse_id }} ·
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
                </li>
            </ul>
        </div>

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
    </AppLayout>
</template>
