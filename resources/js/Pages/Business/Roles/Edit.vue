<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Role edit (F2.4). Template roles: permissions editable, name
// fixed. Custom roles: name and permissions editable.
const props = defineProps<{
    business: { id: number; name: string };
    role: {
        id: number;
        name: string;
        template: string;
        is_template: boolean;
        permissions: string[];
    };
    catalog: Record<string, { scope: string; description: string }>;
}>();

const form = useForm({
    name: props.role.name,
    permissions: [...props.role.permissions],
});

function submit(): void {
    form.patch(`/businesses/${props.business.id}/roles/${props.role.id}`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-md flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("roles.edit_role") }}</h1>
            </div>
            <p v-if="props.role.is_template" class="text-sm text-slate-500">
                {{ $t("roles.template_note") }}
            </p>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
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
                        {{ $t("roles.permissions") }}
                    </legend>
                    <div class="mt-2 flex flex-col gap-2">
                        <label
                            v-for="(_definition, permission) in props.catalog"
                            :key="permission"
                            class="flex items-center gap-2 text-sm text-slate-700"
                        >
                            <input
                                v-model="form.permissions"
                                type="checkbox"
                                :value="permission"
                                class="rounded border-slate-300"
                            />
                            {{ permission }}
                        </label>
                    </div>
                    <p v-if="form.errors.permissions" class="mt-1 text-sm text-red-600">
                        {{ form.errors.permissions }}
                    </p>
                </fieldset>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("business.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
