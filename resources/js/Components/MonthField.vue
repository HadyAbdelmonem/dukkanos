<script setup lang="ts">
import { ref, watch } from "vue";

// Month counterpart of DateField: visible mm/yyyy, stored/submitted
// value stays ISO yyyy-mm (payroll/depreciation period keys unchanged).
const props = withDefaults(
    defineProps<{
        modelValue?: string | null;
        name?: string;
        id?: string;
        max?: string;
        ariaLabel?: string;
    }>(),
    { modelValue: "" },
);

const emit = defineEmits<{ "update:modelValue": [string] }>();

function display(value: string | null | undefined): string {
    const parts = /^(\d{4})-(\d{2})$/.exec(value ?? "");
    return parts ? `${parts[2]}/${parts[1]}` : "";
}

const text = ref(display(props.modelValue));
const iso = ref(props.modelValue ?? "");
const picker = ref<HTMLInputElement | null>(null);

watch(
    () => props.modelValue,
    (value) => {
        text.value = display(value);
        iso.value = value ?? "";
    },
);

function parse(value: string): string | null {
    const clean = value.replace(/[٠-٩]/g, (digit) => String("٠١٢٣٤٥٦٧٨٩".indexOf(digit))).trim();
    if (clean === "") return "";
    const local = /^(\d{1,2})[-/.](\d{4})$/.exec(clean);
    const isoMatch = /^(\d{4})[-/.](\d{1,2})$/.exec(clean);
    const month = local ? Number(local[1]) : isoMatch ? Number(isoMatch[2]) : 0;
    const year = local ? local[2] : isoMatch ? isoMatch[1] : "";
    if (month < 1 || month > 12) return null;
    return `${year}-${String(month).padStart(2, "0")}`;
}

function onInput(event: Event): void {
    text.value = (event.target as HTMLInputElement).value;
    iso.value = parse(text.value) ?? "";
    emit("update:modelValue", iso.value);
}

function onBlur(): void {
    const parsed = parse(text.value);
    iso.value = parsed ?? "";
    text.value = display(iso.value);
    emit("update:modelValue", iso.value);
}

function onPick(event: Event): void {
    iso.value = (event.target as HTMLInputElement).value;
    text.value = display(iso.value);
    emit("update:modelValue", iso.value);
}

function openPicker(): void {
    const input = picker.value;
    if (!input) return;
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
            placeholder="شهر/سنة"
            :aria-label="props.ariaLabel"
            class="w-full rounded-lg border border-slate-300 px-3 py-2 ps-10 text-start text-sm"
            @input="onInput"
            @blur="onBlur"
        />
        <button
            type="button"
            class="absolute inset-y-0 end-0 flex w-9 items-center justify-center rounded-e-lg border-s border-slate-300 bg-slate-50 text-slate-600 hover:bg-slate-100"
            aria-label="شهر/سنة"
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
            type="month"
            :value="iso"
            :max="props.max"
            class="pointer-events-none absolute h-0 w-0 opacity-0"
            tabindex="-1"
            aria-hidden="true"
            @change="onPick"
        />
        <input v-if="props.name" type="hidden" :name="props.name" :value="iso" />
    </span>
</template>
