<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Role list + custom-role creation (F2.4). Templates show their
// permissions and link to edit; custom roles can be deleted behind
// a confirmation dialog.
interface RoleRow {
    id: number;
    name: string;
    template: string;
    is_template: boolean;
    permissions: string[];
}

const props = defineProps<{
    business: { id: number; name: string };
    roles: RoleRow[];
    catalog: Record<string, { scope: string; description: string }>;
}>();

const createForm = useForm({
    name: "",
    permissions: [] as string[],
});

function submitCreate(): void {
    createForm.post(`/businesses/${props.business.id}/roles`, {
        preserveScroll: true,
        onSuccess: () => createForm.reset(),
    });
}

const deleteId = ref<number | null>(null);

function confirmDelete(): void {
    if (deleteId.value === null) {
        return;
    }
    router.delete(`/businesses/${props.business.id}/roles/${deleteId.value}`, {
        preserveScroll: true,
    });
    deleteId.value = null;
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div
                class="flex items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("roles.roles") }}</h1>
                <a
                    :href="`/businesses/${props.business.id}`"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ props.business.name }}
                </a>
            </div>

            <p class="text-sm text-slate-500">{{ $t("roles.template_note") }}</p>

            <EmptyState v-if="props.roles.length === 0" :title="$t('roles.no_roles')" message="" />

            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="role in props.roles"
                    :key="role.id"
                    class="flex items-start justify-between gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <div>
                        <p class="text-base font-semibold text-slate-900">
                            {{ role.name }}
                            <span class="text-sm font-normal text-slate-500">
                                ({{ role.is_template ? $t("roles.template") : $t("roles.custom") }})
                            </span>
                        </p>
                        <p class="mt-1 text-sm text-slate-500">
                            {{ role.permissions.join(" · ") }}
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        <a
                            :href="`/businesses/${props.business.id}/roles/${role.id}/edit`"
                            class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        >
                            {{ $t("business.edit") }}
                        </a>
                        <button
                            v-if="!role.is_template"
                            type="button"
                            class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                            @click="deleteId = role.id"
                        >
                            {{ $t("roles.delete") }}
                        </button>
                    </div>
                </li>
            </ul>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="submitCreate"
            >
                <h2 class="text-base font-semibold">{{ $t("roles.create_role") }}</h2>

                <div>
                    <label for="name" class="block text-sm font-medium text-slate-700">
                        {{ $t("roles.name") }}
                    </label>
                    <input
                        id="name"
                        v-model="createForm.name"
                        type="text"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="createForm.errors.name" class="mt-1 text-sm text-red-600">
                        {{ createForm.errors.name }}
                    </p>
                </div>

                <fieldset>
                    <legend class="text-sm font-medium text-slate-700">
                        {{ $t("roles.permissions") }}
                    </legend>
                    <div class="mt-2 flex flex-col gap-2">
                        <label
                            v-for="(_definition, permission) in props.catalog"
                            :key="permission"
                            class="flex items-center gap-2 text-sm text-slate-700"
                        >
                            <input
                                v-model="createForm.permissions"
                                type="checkbox"
                                :value="permission"
                                class="rounded border-slate-300"
                            />
                            {{ permission }}
                        </label>
                    </div>
                    <p v-if="createForm.errors.permissions" class="mt-1 text-sm text-red-600">
                        {{ createForm.errors.permissions }}
                    </p>
                </fieldset>

                <button
                    type="submit"
                    :disabled="createForm.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("roles.create_role") }}
                </button>
            </form>
        </div>

        <ConfirmDialog
            :open="deleteId !== null"
            :title="$t('roles.delete')"
            :message="$t('roles.delete_confirm')"
            :confirm-label="$t('roles.delete')"
            @confirm="confirmDelete"
            @cancel="deleteId = null"
        />
    </AppLayout>
</template>
