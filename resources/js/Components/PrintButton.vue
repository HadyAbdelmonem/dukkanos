<script setup lang="ts">
// Print the current voucher/statement page (Batch D). Uses the
// browser print dialog; hidden from the printed output itself.
withDefaults(defineProps<{ labelKey?: string }>(), { labelKey: "app.print" });

function printPage(): void {
    window.print();
}
</script>

<template>
    <button
        type="button"
        class="w-fit rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 print:hidden"
        @click="printPage"
    >
        {{ $t(labelKey) }}
    </button>
</template>
