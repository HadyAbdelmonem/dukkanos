<script setup lang="ts">
import { computed, ref } from "vue";

// Live-search picker (Batch D): a search box that filters the
// options of the select below it as the user types, so long
// party/supplier/category lists stay usable without a server
// round-trip. The select keeps the real value (and its id, for
// labels/tests); the search box only narrows what is shown.
const props = withDefaults(
    defineProps<{
        id?: string;
        modelValue: number | string | null;
        options: { id: number | string; label: string }[];
        disabled?: boolean;
        allowEmpty?: boolean;
    }>(),
    { id: undefined, disabled: false, allowEmpty: true },
);

const emit = defineEmits<{ "update:modelValue": [value: number | string] }>();

const query = ref("");

const filtered = computed(() => {
    const needle = query.value.trim().toLowerCase();
    if (needle === "") {
        return props.options;
    }
    return props.options.filter((option) => option.label.toLowerCase().includes(needle));
});

/**
 * Enter picks the first match (report defect 7). Typing a code and
 * pressing Enter used to fill the visible fields but leave the id
 * unset, so the save failed with "the selected value is invalid".
 * Choosing a result with the mouse always worked; the keyboard path
 * did not exist.
 */
function chooseFirst(): void {
    const first = filtered.value[0];

    if (first === undefined) {
        return;
    }

    emit("update:modelValue", first.id);
    query.value = first.label;
}

function onChange(event: Event): void {
    const raw = (event.target as HTMLSelectElement).value;
    const match = props.options.find((option) => String(option.id) === raw);
    emit("update:modelValue", match !== undefined ? match.id : "");
}
</script>

<template>
    <div class="flex flex-col gap-1">
        <input
            v-model="query"
            type="search"
            @keydown.enter.prevent="chooseFirst"
            :disabled="props.disabled"
            :placeholder="$t('app.actions.search')"
            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:opacity-50"
        />
        <select
            :id="props.id"
            :value="props.modelValue === null ? '' : String(props.modelValue)"
            :disabled="props.disabled"
            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:opacity-50"
            @change="onChange"
        >
            <option v-if="props.allowEmpty" value="">—</option>
            <option v-for="option in filtered" :key="option.id" :value="String(option.id)">
                {{ option.label }}
            </option>
        </select>
    </div>
</template>
