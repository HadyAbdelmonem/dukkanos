<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../../Layouts/AppLayout.vue";
import PermissionGroups, {
    type CatalogPermission,
} from "../../../Components/Roles/PermissionGroups.vue";
import { roleDisplayName } from "../../../Components/Roles/roleName";

// Role edit. Template roles: Arabic template name shown, permissions
// editable, stored name fixed. Custom roles: name and permissions
// editable. Permissions grouped by sidebar group with Arabic labels.
const props = defineProps<{
    business: { id: number; name: string };
    role: {
        id: number;
        name: string;
        template: string;
        is_template: boolean;
        permissions: string[];
    };
    catalog: Record<string, CatalogPermission>;
}>();

const form = useForm({
    name: props.role.name,
    permissions: [...props.role.permissions],
});

function submit(): void {
    form.transform((data) =>
        props.role.is_template ? { permissions: data.permissions } : data,
    ).patch(`/businesses/${props.business.id}/roles/${props.role.id}`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">
                    {{ $t("roles.edit_role") }}: {{ roleDisplayName(props.role, trans) }}
                </h1>
            </div>
            <p v-if="props.role.is_template" class="text-sm text-slate-500">
                {{ $t("roles.template_note") }}
            </p>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                novalidate
                @submit.prevent="submit"
            >
                <div>
                    <label for="name" class="block text-sm font-medium text-slate-700">
                        {{ $t("roles.name") }}
                    </label>
                    <input
                        id="name"
                        v-model="form.name"
                        type="text"
                        :disabled="props.role.is_template"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:bg-slate-100"
                    />
                    <p v-if="form.errors.name" class="mt-1 text-sm text-red-600">
                        {{ form.errors.name }}
                    </p>
                </div>

                <fieldset>
                    <legend class="text-sm font-medium text-slate-700">
                        {{ $t("roles.permissions_title") }}
                    </legend>
                    <PermissionGroups
                        v-model="form.permissions"
                        :catalog="props.catalog"
                        class="mt-2"
                    />
                    <p v-if="form.errors.permissions" class="mt-1 text-sm text-red-600">
                        {{ form.errors.permissions }}
                    </p>
                </fieldset>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("business.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
