<script setup lang="ts">
defineProps<{
    lines?: number;
}>();
</script>

<template>
    <!-- Loading placeholder (F1.4). `lines` bars; the last one is shorter. -->
    <div class="flex flex-col gap-3" aria-hidden="true">
        <div
            v-for="n in lines ?? 3"
            :key="n"
            :class="[
                'h-4 animate-pulse rounded bg-slate-200',
                n === (lines ?? 3) ? 'w-2/3' : 'w-full',
            ]"
        />
    </div>
</template>
