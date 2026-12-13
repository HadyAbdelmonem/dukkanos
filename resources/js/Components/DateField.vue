<script setup lang="ts">
import { ref, watch } from "vue";
import { formatCalendarDate } from "../utils/format";

// A date field the owner reads the Arabic way (Dec 2026): the visible
// input shows dd/mm/yyyy and accepts dd/mm/yyyy, d/m/yyyy, dd-mm-yyyy or
// yyyy-mm-dd (Arabic-Indic digits too), while the value the app stores and
// submits stays ISO yyyy-mm-dd — so every server-side date filter keeps
// working unchanged. The calendar button opens the browser's picker.
const props = withDefaults(
    defineProps<{
        modelValue?: string | null;
        name?: string;
        id?: string;
        placeholder?: string;
        ariaLabel?: string;
        disabled?: boolean;
        min?: string;
        max?: string;
    }>(),
    { modelValue: "", placeholder: "يوم/شهر/سنة" },
);

const emit = defineEmits<{ "update:modelValue": [string] }>();

const text = ref(formatCalendarDate(props.modelValue));
// The ISO value the field itself holds: the hidden input (plain GET filter
// forms) submits this, and every keystroke keeps it in step with the text.
const iso = ref(props.modelValue ?? "");
const picker = ref<HTMLInputElement | null>(null);

watch(
    () => props.modelValue,
    (value) => {
        const next = formatCalendarDate(value);
        if (next !== text.value) {
            text.value = next;
        }
        iso.value = value ?? "";
    },
);

function latinDigits(value: string): string {
    return value
        .replace(/[٠-٩]/g, (digit) => String("٠١٢٣٤٥٦٧٨٩".indexOf(digit)))
        .replace(/[۰-۹]/g, (digit) => String("۰۱۲۳۴۵۶۷۸۹".indexOf(digit)));
}

// "" = empty (clear), null = not a date.
function parse(value: string): string | null {
    const clean = latinDigits(value).trim();
    if (clean === "") {
        return "";
    }
    let day: string;
    let month: string;
    let year: string;
    const iso = /^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})$/.exec(clean);
    if (iso !== null) {
        year = iso[1];
        month = iso[2];
        day = iso[3];
    } else {
        const local = /^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})$/.exec(clean);
        if (local === null) {
            return null;
        }
        day = local[1];
        month = local[2];
        year = local[3];
    }
    const d = Number(day);
    const m = Number(month);
    const y = Number(year);
    if (m < 1 || m > 12 || d < 1 || d > 31 || y < 1900 || y > 2200) {
        return null;
    }
    const date = new Date(Date.UTC(y, m - 1, d));
    if (date.getUTCFullYear() !== y || date.getUTCMonth() !== m - 1 || date.getUTCDate() !== d) {
        return null;
    }
    return `${year}-${String(m).padStart(2, "0")}-${String(d).padStart(2, "0")}`;
}

function onInput(event: Event): void {
    text.value = (event.target as HTMLInputElement).value;
    const parsed = parse(text.value);
    iso.value = parsed ?? "";
    emit("update:modelValue", iso.value);
}

function onBlur(): void {
    const parsed = parse(text.value);
    if (parsed === null) {
        text.value = "";
        iso.value = "";
        emit("update:modelValue", "");
        return;
    }
    text.value = formatCalendarDate(parsed);
    iso.value = parsed;
    emit("update:modelValue", parsed);
}

function onPick(event: Event): void {
    const picked = (event.target as HTMLInputElement).value;
    text.value = formatCalendarDate(picked);
    iso.value = picked;
    emit("update:modelValue", picked);
}

function openPicker(): void {
    const input = picker.value;
    if (input === null) {
        return;
    }
    input.value = iso.value;
    try {
        input.showPicker();
    } catch {
        input.click();
    }
}
</script>

<template>
    <span class="relative mt-1 flex w-full items-stretch">
        <input
            :id="props.id"
            type="text"
            inputmode="numeric"
            dir="ltr"
            :value="text"
            :placeholder="props.placeholder"
            :aria-label="props.ariaLabel"
            :disabled="props.disabled"
            class="w-full rounded-lg border border-slate-300 px-3 py-2 ps-10 text-start text-sm"
            @input="onInput"
            @blur="onBlur"
        />
        <button
            type="button"
            class="absolute inset-y-0 end-0 flex w-9 items-center justify-center rounded-e-lg border-s border-slate-300 bg-slate-50 text-slate-600 hover:bg-slate-100"
            :aria-label="props.placeholder"
            :disabled="props.disabled"
            @click="openPicker"
        >
            <svg
                class="h-4 w-4"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                aria-hidden="true"
            >
                <rect x="3" y="5" width="18" height="16" rx="2" />
                <path d="M3 10h18M8 3v4M16 3v4" />
            </svg>
        </button>
        <input
            ref="picker"
            type="date"
            :value="iso"
            :min="props.min"
            :max="props.max"
            class="pointer-events-none absolute h-0 w-0 opacity-0"
            tabindex="-1"
            aria-hidden="true"
            @change="onPick"
        />
        <input v-if="props.name" type="hidden" :name="props.name" :value="iso" />
    </span>
</template>
