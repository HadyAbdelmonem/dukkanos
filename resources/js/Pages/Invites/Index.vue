<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { ref } from "vue";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../components/ui/EmptyState.vue";
import { roleDisplayName } from "../../Components/Roles/roleName";

// My pending invites (F2.4 + Phase 19 token invitations).
// Accept takes the user into the business; decline records the
// refusal. `kind` selects the endpoint: legacy invited-member
// rows vs Phase 19 invitations addressed to my email.
interface InviteRow {
    kind: string;
    id: number;
    business: { id: number; name: string };
    roles: { role_name: string; template: string; branch_id: number | null }[];
    invited_at: string | null;
    invited_by: string | null;
    expires_at: string | null;
}

const props = defineProps<{
    invites: InviteRow[];
}>();

const acceptInvite = ref<InviteRow | null>(null);
const declineInvite = ref<InviteRow | null>(null);

function invitePath(invite: InviteRow, verb: string): string {
    return invite.kind === "invitation"
        ? `/invites/invitations/${invite.id}/${verb}`
        : `/invites/${invite.id}/${verb}`;
}

function confirmAccept(): void {
    if (acceptInvite.value === null) {
        return;
    }
    router.post(invitePath(acceptInvite.value, "accept"), {}, { preserveScroll: true });
    acceptInvite.value = null;
}

function confirmDecline(): void {
    if (declineInvite.value === null) {
        return;
    }
    router.post(invitePath(declineInvite.value, "decline"), {}, { preserveScroll: true });
    declineInvite.value = null;
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("members.invites") }}</h1>
            </div>

            <EmptyState
                v-if="props.invites.length === 0"
                :title="$t('members.no_invites')"
                message=""
            />

            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="invite in props.invites"
                    :key="`${invite.kind}-${invite.id}`"
                    class="flex items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <div>
                        <p class="text-base font-semibold text-slate-900">
                            {{ invite.business.name }}
                        </p>
                        <p class="mt-0.5 text-sm text-slate-500">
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
                        </p>
                        <p v-if="invite.invited_by" class="mt-0.5 text-xs text-slate-500">
                            {{ $t("members.invited_by") }}: {{ invite.invited_by }}
                        </p>
                        <p v-if="invite.invited_at" class="mt-0.5 text-xs text-slate-500">
                            {{ $t("members.invited_at") }}: {{ $datetime(invite.invited_at) }}
                        </p>
                        <p v-if="invite.expires_at" class="mt-0.5 text-xs text-slate-500">
                            {{ $t("members.expires_at") }}: {{ $datetime(invite.expires_at) }}
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        <button
                            type="button"
                            class="rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-slate-800"
                            @click="acceptInvite = invite"
                        >
                            {{ $t("members.accept") }}
                        </button>
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="declineInvite = invite"
                        >
                            {{ $t("members.decline") }}
                        </button>
                    </div>
                </li>
            </ul>
        </div>

        <ConfirmDialog
            :open="acceptInvite !== null"
            :title="$t('members.accept')"
            :message="$t('members.accept_confirm')"
            :confirm-label="$t('members.accept')"
            @confirm="confirmAccept"
            @cancel="acceptInvite = null"
        />
        <ConfirmDialog
            :open="declineInvite !== null"
            :title="$t('members.decline')"
            :message="$t('members.decline_confirm')"
            :confirm-label="$t('members.decline')"
            @confirm="confirmDecline"
            @cancel="declineInvite = null"
        />
    </AppLayout>
</template>
