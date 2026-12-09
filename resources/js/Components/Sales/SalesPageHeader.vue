<script setup lang="ts">
// ERP template page header (Phase B2): title (+ optional subtitle and
// status badge slot) on one side, actions on the other.
defineProps<{
    title: string;
    subtitle?: string;
}>();
</script>

<template>
    <div
        class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
    >
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="text-2xl font-bold">{{ title }}</h1>
            <slot name="badge" />
            <p v-if="subtitle" class="w-full text-sm text-slate-600">{{ subtitle }}</p>
        </div>
        <div v-if="$slots.default" class="flex flex-wrap gap-2">
            <slot />
        </div>
    </div>
</template>
