<script setup lang="ts">
// ERP template page header (Phase B2): title (+ optional subtitle and
// status badge slot) on one side, actions on the other.
// Visual redesign (Dec 2026): a plain header with a hairline under it
// instead of a card around the title, so the page starts with its data
// rather than another box.
defineProps<{
    title: string;
    subtitle?: string;
}>();
</script>

<template>
    <div class="border-line flex flex-wrap items-center justify-between gap-3 border-b pb-3">
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="text-ink text-xl font-bold sm:text-2xl">{{ title }}</h1>
            <slot name="badge" />
            <p v-if="subtitle" class="text-ink-muted w-full text-sm">{{ subtitle }}</p>
        </div>
        <div v-if="$slots.default" class="flex flex-wrap gap-2">
            <slot />
        </div>
    </div>
</template>
