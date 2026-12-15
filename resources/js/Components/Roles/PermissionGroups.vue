<script setup lang="ts">
import { computed, ref } from "vue";

// Grouped permission picker (2026-12-09): permissions are grouped by
// the sidebar groups (المبيعات، المشتريات، المخزون…) with Arabic
// labels from the backend catalog prop, so the owner reads the same
// names as the sidebar instead of raw permission keys.
export interface CatalogPermission {
    scope: string;
    description: string;
    label: string;
    group: string;
    group_label: string;
}

const props = defineProps<{
    catalog: Record<string, CatalogPermission>;
    modelValue: string[];
}>();

const emit = defineEmits<{
    "update:modelValue": [value: string[]];
}>();

const search = ref("");

interface PermissionGroup {
    key: string;
    label: string;
    permissions: { name: string; label: string; description: string }[];
}

const groups = computed<PermissionGroup[]>(() => {
    const byGroup = new Map<string, PermissionGroup>();
    const needle = search.value.trim().toLowerCase();

    for (const [name, definition] of Object.entries(props.catalog)) {
        if (
            needle !== "" &&
            !definition.label.toLowerCase().includes(needle) &&
            !definition.description.toLowerCase().includes(needle) &&
            !definition.group_label.toLowerCase().includes(needle)
        ) {
            continue;
        }
        let group = byGroup.get(definition.group);
        if (!group) {
            group = { key: definition.group, label: definition.group_label, permissions: [] };
            byGroup.set(definition.group, group);
        }
        group.permissions.push({
            name,
            label: definition.label,
            description: definition.description,
        });
    }

    return [...byGroup.values()];
});

const selected = computed(() => new Set(props.modelValue));

function toggle(name: string, checked: boolean): void {
    const next = new Set(props.modelValue);
    if (checked) {
        next.add(name);
    } else {
        next.delete(name);
    }
    emit("update:modelValue", [...next]);
}

function groupSelectedCount(group: PermissionGroup): number {
    return group.permissions.filter((permission) => selected.value.has(permission.name)).length;
}

function selectGroup(group: PermissionGroup): void {
    const next = new Set(props.modelValue);
    for (const permission of group.permissions) {
        next.add(permission.name);
    }
    emit("update:modelValue", [...next]);
}

function clearGroup(group: PermissionGroup): void {
    const remove = new Set(group.permissions.map((permission) => permission.name));
    emit(
        "update:modelValue",
        props.modelValue.filter((name) => !remove.has(name)),
    );
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <div class="flex flex-wrap items-center gap-3">
            <input
                v-model="search"
                type="search"
                :placeholder="$t('roles.search_permissions')"
                class="min-w-56 flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
            />
            <span class="text-sm text-slate-500">
                {{ props.modelValue.length }} {{ $t("roles.selected_count") }}
            </span>
        </div>

        <fieldset
            v-for="group in groups"
            :key="group.key"
            class="rounded-xl border border-slate-200 bg-slate-50/60 px-4 py-3"
        >
            <legend class="px-1 text-sm font-bold text-slate-900">
                {{ group.label }}
                <span class="font-normal text-slate-500">
                    ({{ groupSelectedCount(group) }}/{{ group.permissions.length }})
                </span>
            </legend>
            <div class="mb-2 flex gap-2">
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 bg-white px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    @click="selectGroup(group)"
                >
                    {{ $t("roles.select_all") }}
                </button>
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 bg-white px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    @click="clearGroup(group)"
                >
                    {{ $t("roles.clear_all") }}
                </button>
            </div>
            <div class="grid gap-2 sm:grid-cols-2">
                <label
                    v-for="permission in group.permissions"
                    :key="permission.name"
                    class="flex items-start gap-2 text-sm text-slate-700"
                >
                    <input
                        type="checkbox"
                        :checked="selected.has(permission.name)"
                        class="mt-0.5 rounded border-slate-300"
                        @change="
                            toggle(permission.name, ($event.target as HTMLInputElement).checked)
                        "
                    />
                    <span>
                        {{ permission.label }}
                        <span class="block text-xs text-slate-500">
                            {{ permission.description }}
                        </span>
                    </span>
                </label>
            </div>
        </fieldset>
    </div>
</template>
