<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { ref } from "vue";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../components/ui/EmptyState.vue";
import { roleDisplayName } from "../../Components/Roles/roleName";

// My pending invites (F2.4). Accept takes the user into the
// business; decline records the refusal.
interface InviteRow {
    id: number;
    business: { id: number; name: string };
    roles: { role_name: string; template: string; branch_id: number | null }[];
    invited_at: string | null;
    invited_by: string | null;
}

const props = defineProps<{
    invites: InviteRow[];
}>();

const acceptId = ref<number | null>(null);
const declineId = ref<number | null>(null);

function confirmAccept(): void {
    if (acceptId.value === null) {
        return;
    }
    router.post(`/invites/${acceptId.value}/accept`, {}, { preserveScroll: true });
    acceptId.value = null;
}

function confirmDecline(): void {
    if (declineId.value === null) {
        return;
    }
    router.post(`/invites/${declineId.value}/decline`, {}, { preserveScroll: true });
    declineId.value = null;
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
                    :key="invite.id"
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
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        <button
                            type="button"
                            class="rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-slate-800"
                            @click="acceptId = invite.id"
                        >
                            {{ $t("members.accept") }}
                        </button>
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="declineId = invite.id"
                        >
                            {{ $t("members.decline") }}
                        </button>
                    </div>
                </li>
            </ul>
        </div>

        <ConfirmDialog
            :open="acceptId !== null"
            :title="$t('members.accept')"
            :message="$t('members.accept_confirm')"
            :confirm-label="$t('members.accept')"
            @confirm="confirmAccept"
            @cancel="acceptId = null"
        />
        <ConfirmDialog
            :open="declineId !== null"
            :title="$t('members.decline')"
            :message="$t('members.decline_confirm')"
            :confirm-label="$t('members.decline')"
            @confirm="confirmDecline"
            @cancel="declineId = null"
        />
    </AppLayout>
</template>
