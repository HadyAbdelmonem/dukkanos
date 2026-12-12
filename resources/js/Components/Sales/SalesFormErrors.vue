<script setup lang="ts">
import { computed } from "vue";

// Form error summary (Phase B2): every server validation message in
// one place, next to the per-field messages the forms also render.
const props = defineProps<{
    errors: Record<string, string | undefined>;
}>();

const messages = computed(() =>
    Object.values(props.errors).filter((message): message is string => Boolean(message)),
);
</script>

<template>
    <div
        v-if="messages.length > 0"
        data-form-errors
        class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"
        role="alert"
    >
        <p class="font-semibold">{{ $t("sales_pages.form_errors_title") }}</p>
        <ul class="mt-1 list-inside list-disc">
            <li v-for="message in messages" :key="message">{{ message }}</li>
        </ul>
    </div>
</template>
