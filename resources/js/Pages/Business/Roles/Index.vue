<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import { computed, ref } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import PermissionGroups, {
    type CatalogPermission,
} from "../../../Components/Roles/PermissionGroups.vue";
import { roleDisplayName } from "../../../Components/Roles/roleName";

// Role list + custom-role creation. Template roles show their Arabic
// name (المالك / المدير / الكاشير / المحاسب / أمين المخزن) and every
// role summarises its permissions by sidebar group instead of raw
// English permission keys (2026-12-09).
interface RoleRow {
    id: number;
    name: string;
    template: string;
    is_template: boolean;
    permissions: string[];
    member_count: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    roles: RoleRow[];
    catalog: Record<string, CatalogPermission>;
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

const catalogCount = computed(() => Object.keys(props.catalog).length);

const search = ref("");
const typeFilter = ref("");

const filteredRoles = computed<RoleRow[]>(() => {
    const needle = search.value.trim().toLowerCase();

    return props.roles.filter((role) => {
        if (typeFilter.value === "template" && !role.is_template) {
            return false;
        }
        if (typeFilter.value === "custom" && role.is_template) {
            return false;
        }
        if (needle === "") {
            return true;
        }
        return (
            role.name.toLowerCase().includes(needle) ||
            roleDisplayName(role, trans).toLowerCase().includes(needle)
        );
    });
});

// Per-role grouped summary: "المبيعات (14/14) · المخزون (4/4)".
function groupedSummary(role: RoleRow): { label: string; count: number; total: number }[] {
    const held = new Set(role.permissions);
    const byGroup = new Map<string, { label: string; count: number; total: number }>();

    for (const [name, definition] of Object.entries(props.catalog)) {
        let entry = byGroup.get(definition.group);
        if (!entry) {
            entry = { label: definition.group_label, count: 0, total: 0 };
            byGroup.set(definition.group, entry);
        }
        entry.total += 1;
        if (held.has(name)) {
            entry.count += 1;
        }
    }

    return [...byGroup.values()].filter((entry) => entry.count > 0);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-6">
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

            <p class="text-sm text-slate-500">{{ $t("roles.roles_intro") }}</p>
            <p class="text-sm text-slate-500">{{ $t("roles.template_note") }}</p>

            <div class="flex flex-wrap gap-3">
                <input
                    v-model="search"
                    type="search"
                    :placeholder="$t('roles.search_roles')"
                    class="min-w-56 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                />
                <select
                    v-model="typeFilter"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                >
                    <option value="">{{ $t("roles.all_roles") }}</option>
                    <option value="template">{{ $t("roles.template") }}</option>
                    <option value="custom">{{ $t("roles.custom") }}</option>
                </select>
            </div>

            <EmptyState v-if="props.roles.length === 0" :title="$t('roles.no_roles')" message="" />
            <EmptyState
                v-else-if="filteredRoles.length === 0"
                :title="$t('roles.no_matching_roles')"
                message=""
            />

            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="role in filteredRoles"
                    :key="role.id"
                    class="flex items-start justify-between gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <div class="min-w-0">
                        <p class="text-base font-semibold text-slate-900">
                            {{ roleDisplayName(role, trans) }}
                            <span class="text-sm font-normal text-slate-500">
                                ({{ role.is_template ? $t("roles.template") : $t("roles.custom") }})
                            </span>
                        </p>
                        <p class="mt-1 text-sm text-slate-500">
                            {{ $t("roles.member_count") }}: {{ role.member_count }}
                        </p>
                        <p class="mt-1 text-sm text-slate-500">
                            {{ $t("roles.permission_count") }}: {{ role.permissions.length }}/{{
                                catalogCount
                            }}
                            <span v-if="role.permissions.length === catalogCount">
                                — {{ $t("roles.all_permissions") }}
                            </span>
                            <span v-else-if="role.permissions.length === 0">
                                — {{ $t("roles.no_permissions") }}
                            </span>
                        </p>
                        <div
                            v-if="
                                role.permissions.length > 0 &&
                                role.permissions.length < catalogCount
                            "
                            class="mt-2 flex flex-wrap gap-1.5"
                        >
                            <span
                                v-for="entry in groupedSummary(role)"
                                :key="entry.label"
                                class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700"
                            >
                                {{ entry.label }} ({{ entry.count }}/{{ entry.total }})
                            </span>
                        </div>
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
                        {{ $t("roles.permissions_title") }}
                    </legend>
                    <PermissionGroups
                        v-model="createForm.permissions"
                        :catalog="props.catalog"
                        class="mt-2"
                    />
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
