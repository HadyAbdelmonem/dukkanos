<script setup lang="ts">
import { computed, ref, watch } from "vue";
import DateField from "./DateField.vue";

// Datetime counterpart of DateField: date shown dd/mm/yyyy, value
// stored/submitted stays ISO yyyy-mm-ddTHH:mm (datetime-local shape).
const props = withDefaults(defineProps<{ modelValue?: string | null; id?: string }>(), {
    modelValue: "",
});

const emit = defineEmits<{ "update:modelValue": [string] }>();

const datePart = ref((props.modelValue ?? "").slice(0, 10));
const timePart = ref((props.modelValue ?? "").slice(11, 16));

watch(
    () => props.modelValue,
    (value) => {
        datePart.value = (value ?? "").slice(0, 10);
        timePart.value = (value ?? "").slice(11, 16);
    },
);

const combined = computed(() =>
    datePart.value ? `${datePart.value}T${timePart.value || "00:00"}` : "",
);

function onDate(value: string): void {
    datePart.value = value;
    emit("update:modelValue", combined.value);
}

function onTime(event: Event): void {
    timePart.value = (event.target as HTMLInputElement).value;
    emit("update:modelValue", combined.value);
}
</script>

<template>
    <span class="flex w-full items-start gap-2">
        <DateField
            :id="props.id"
            :model-value="datePart"
            class="flex-1"
            @update:model-value="onDate"
        />
        <input
            type="time"
            dir="ltr"
            :value="timePart"
            class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
            @input="onTime"
        />
    </span>
</template>
