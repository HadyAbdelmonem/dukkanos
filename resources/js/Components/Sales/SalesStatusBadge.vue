<script setup lang="ts">
import { computed } from "vue";

// Colour-coded status pill (Phase B2). The caller passes the already
// translated label (sales.*, warranty.*, payments.*) so this stays
// usable across document types; colour follows the raw status.
const props = defineProps<{
    status: string;
    label: string;
}>();

const tone = computed(() => {
    switch (props.status) {
        case "posted":
        case "accepted":
        case "fulfilled":
        case "active":
        case "approved":
        case "resolved":
            return "bg-emerald-100 text-emerald-800";
        case "sent":
        case "confirmed":
        case "in_review":
            return "bg-cyan-100 text-cyan-800";
        case "partially_fulfilled":
        case "expired":
        case "filed":
            return "bg-amber-100 text-amber-800";
        case "cancelled":
        case "rejected":
        case "voided":
        case "reversed":
            return "bg-red-100 text-red-800";
        default:
            return "bg-slate-100 text-slate-700";
    }
});
</script>

<template>
    <span :class="`rounded-full px-2 py-0.5 text-xs font-medium ${tone}`">{{ label }}</span>
</template>
