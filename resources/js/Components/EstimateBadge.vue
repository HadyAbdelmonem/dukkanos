<script setup lang="ts">
// Estimate badge (F11.6): a small amber badge marking a figure
// whose data is incomplete — unposted drafts in the period, a
// current-only sub-ledger row, or a live-computed suggestion.
// The badge never appears on its own: callers render it only
// when they have a reason, and pass the reason as the tooltip.
defineProps<{
    reason: string;
}>();
</script>

<template>
    <span
        :title="reason"
        class="inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800 dark:bg-amber-900/40 dark:text-amber-200"
    >
        {{ $t("estimates.badge") }}
    </span>
</template>
