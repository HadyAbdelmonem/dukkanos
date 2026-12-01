<script setup lang="ts">
import { Inbox } from "lucide-vue-next";

defineProps<{
    title: string;
    message?: string;
}>();
</script>

<template>
    <div
        class="flex flex-col items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-50 px-6 py-12 text-center"
    >
        <Inbox class="h-10 w-10 text-slate-400" />
        <h3 class="mt-4 text-base font-semibold text-slate-900">{{ title }}</h3>
        <p v-if="message" class="mt-1 text-sm text-slate-600">{{ message }}</p>
        <div v-if="$slots.action" class="mt-4">
            <slot name="action" />
        </div>
    </div>
</template>
