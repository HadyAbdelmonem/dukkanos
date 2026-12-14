<script setup lang="ts">
import { computed, onBeforeUnmount, ref, useId, watch } from "vue";
import { isComboboxNavKey, nextActiveIndex } from "../../utils/combobox";

// Live entity search combobox (Batch E): type to filter the
// already-loaded options by label/sublabel (name, code, phone,
// document number) instead of scrolling a plain select with
// every record — the same pattern as the invoice form's
// customer search. Emits the picked id (or null when cleared
// / allowClear). With `name` set it also renders a hidden
// input so plain GET filter forms submit the picked id.
//
// With `searchUrl` set the list comes from the server instead
// (the invoice list's customer filter): a shop can hold 30,000
// customers, and shipping them all to fill a dropdown made the
// page 2.7 MB heavier. The server matches the same fields the
// local filter did; `options` then only carries the record the
// box is already on, so its label still shows.
export type EntityOption = {
    id: number;
    label: string;
    sublabel?: string | null;
};

const props = withDefaults(
    defineProps<{
        modelValue: number | null;
        options: EntityOption[];
        placeholder?: string;
        allowClear?: boolean;
        disabled?: boolean;
        name?: string;
        searchUrl?: string;
    }>(),
    { placeholder: "", allowClear: false, disabled: false, name: undefined, searchUrl: undefined },
);

const emit = defineEmits<{
    "update:modelValue": [value: number | null];
}>();

const query = ref("");
const open = ref(false);
const active = ref(-1);
const listboxId = useId();

// Server-side results (searchUrl mode only).
const remoteOptions = ref<EntityOption[]>([]);
let searchTimer: ReturnType<typeof setTimeout> | null = null;
let searchSeq = 0;

onBeforeUnmount(() => {
    if (searchTimer !== null) {
        clearTimeout(searchTimer);
    }
});

function searchRemote(term: string): void {
    if (props.searchUrl === undefined) {
        return;
    }

    if (searchTimer !== null) {
        clearTimeout(searchTimer);
    }

    if (term.trim() === "") {
        remoteOptions.value = [];
        return;
    }

    const seq = ++searchSeq;

    searchTimer = setTimeout(() => {
        void fetch(`${props.searchUrl}?q=${encodeURIComponent(term.trim())}`, {
            headers: { Accept: "application/json" },
        })
            .then((response) => (response.ok ? response.json() : {}))
            // The sales lists answer with `customers`, the purchasing
            // and cost lists with `suppliers`; same row shape.
            .then(
                (data: {
                    customers?: {
                        id: number;
                        name: string;
                        code: string | null;
                        phone: string | null;
                    }[];
                    suppliers?: {
                        id: number;
                        name: string;
                        code: string | null;
                        phone: string | null;
                    }[];
                }) => {
                    // A slower answer for an older term must not replace
                    // the results for what is typed now.
                    if (seq !== searchSeq) {
                        return;
                    }
                    remoteOptions.value = (data.customers ?? data.suppliers ?? []).map((row) => ({
                        id: row.id,
                        label: row.name,
                        sublabel: row.phone ?? row.code,
                    }));
                },
            )
            .catch(() => {
                if (seq === searchSeq) {
                    remoteOptions.value = [];
                }
            });
    }, 200);
}

const selected = computed(
    () => props.options.find((option) => option.id === props.modelValue) ?? null,
);

watch(
    selected,
    (option) => {
        if (!open.value) {
            query.value = option?.label ?? "";
        }
    },
    { immediate: true },
);

const filtered = computed(() => {
    if (props.searchUrl !== undefined) {
        return remoteOptions.value.slice(0, 30);
    }

    const q = query.value.trim().toLowerCase();
    const rows =
        q === "" || (selected.value !== null && query.value === selected.value.label)
            ? props.options
            : props.options.filter(
                  (option) =>
                      option.label.toLowerCase().includes(q) ||
                      (option.sublabel ?? "").toLowerCase().includes(q),
              );
    return rows.slice(0, 30);
});

function pick(option: EntityOption): void {
    emit("update:modelValue", option.id);
    query.value = option.label;
    open.value = false;
    active.value = -1;
    searchSeq++;
    remoteOptions.value = [];
}

function onKeydown(event: KeyboardEvent): void {
    if (isComboboxNavKey(event.key)) {
        event.preventDefault();
        open.value = true;
        active.value = nextActiveIndex(active.value, filtered.value.length, event.key);
    } else if (event.key === "Enter" && open.value && active.value >= 0) {
        event.preventDefault();
        const option = filtered.value[active.value];
        if (option) {
            pick(option);
        }
    } else if (event.key === "Escape") {
        open.value = false;
    }
}

function clear(): void {
    emit("update:modelValue", null);
    query.value = "";
    open.value = false;
}

function onBlur(): void {
    // Let a click on a result land first.
    setTimeout(() => {
        open.value = false;
        query.value = selected.value?.label ?? "";
    }, 150);
}
</script>

<template>
    <div class="relative flex w-full flex-col gap-1">
        <input v-if="props.name" type="hidden" :name="props.name" :value="props.modelValue ?? ''" />
        <input
            v-model="query"
            type="text"
            role="combobox"
            aria-autocomplete="list"
            :aria-controls="listboxId"
            :aria-expanded="open"
            :aria-activedescendant="
                active >= 0 && filtered[active] ? `${listboxId}-${filtered[active].id}` : undefined
            "
            :aria-label="props.placeholder || undefined"
            :placeholder="props.placeholder"
            :disabled="props.disabled"
            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:opacity-50"
            @focus="open = true"
            @input="
                open = true;
                active = -1;
                searchRemote(query);
            "
            @keydown="onKeydown"
            @blur="onBlur"
        />
        <ul
            v-if="open && !props.disabled && filtered.length > 0"
            :id="listboxId"
            role="listbox"
            class="absolute inset-x-0 top-full z-20 mt-1 max-h-64 overflow-y-auto rounded-lg border border-slate-200 bg-white shadow-lg"
        >
            <li v-if="props.allowClear">
                <button
                    type="button"
                    class="w-full px-3 py-2 text-start text-sm text-slate-500 hover:bg-slate-50"
                    @mousedown.prevent="clear"
                >
                    —
                </button>
            </li>
            <li
                v-for="(option, index) in filtered"
                :id="`${listboxId}-${option.id}`"
                :key="option.id"
                role="option"
                :aria-selected="index === active"
            >
                <button
                    type="button"
                    tabindex="-1"
                    class="w-full px-3 py-2 text-start text-sm hover:bg-slate-50"
                    :class="index === active ? 'bg-brand-soft' : ''"
                    @mousedown.prevent="pick(option)"
                >
                    {{ option.label }}
                    <span v-if="option.sublabel" class="text-slate-500">
                        · {{ option.sublabel }}
                    </span>
                </button>
            </li>
        </ul>
    </div>
</template>
