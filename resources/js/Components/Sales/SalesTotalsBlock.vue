<script setup lang="ts">
import { money } from "./salesFormat";

// Explained totals (Phase B2): قبل الخصم / الخصم / الصافي / الضريبة /
// الإجمالي / المدفوع / المتبقي — the caller supplies whichever rows
// apply, already translated, so the arithmetic stays server-owned.
defineProps<{
    rows: {
        label: string;
        value: string | number | null;
        strong?: boolean;
        tone?: "default" | "danger" | "success";
    }[];
    currency?: string | null;
    note?: string;
}>();
</script>

<template>
    <div class="flex flex-col gap-1 rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm">
        <div
            v-for="row in rows"
            :key="row.label"
            class="flex items-center justify-between gap-4"
            :class="row.strong ? 'border-t border-slate-200 pt-2 text-base font-bold' : ''"
        >
            <span class="text-slate-600">{{ row.label }}</span>
            <span
                :class="
                    row.tone === 'danger'
                        ? 'font-bold text-red-700'
                        : row.tone === 'success'
                          ? 'font-bold text-emerald-700'
                          : ''
                "
            >
                {{ money(row.value, currency) }}
            </span>
        </div>
        <p v-if="note" class="mt-1 text-xs text-slate-500">{{ note }}</p>
    </div>
</template>
