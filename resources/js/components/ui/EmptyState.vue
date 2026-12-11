<script setup lang="ts">
import { Inbox } from "lucide-vue-next";

defineProps<{
    title: string;
    message?: string;
}>();
</script>

<template>
    <div
        class="border-line-strong bg-surface-alt flex flex-col items-center justify-center rounded-xl border border-dashed px-6 py-12 text-center"
    >
        <Inbox class="text-ink-faint h-9 w-9" />
        <h3 class="text-ink mt-3 text-base font-semibold">{{ title }}</h3>
        <p v-if="message" class="text-ink-muted mt-1 max-w-sm text-sm">{{ message }}</p>
        <div v-if="$slots.action" class="mt-4">
            <slot name="action" />
        </div>
    </div>
</template>
