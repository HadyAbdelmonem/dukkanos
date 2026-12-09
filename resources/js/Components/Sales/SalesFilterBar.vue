<script setup lang="ts">
// List filter bar (Phase B2): a plain GET form (the server re-applies
// the filters inside the business scope) with apply + clear actions.
defineProps<{
    clearHref: string;
}>();
</script>

<template>
    <form
        method="get"
        class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
    >
        <slot />
        <button
            type="submit"
            class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
        >
            {{ $t("sales.filters") }}
        </button>
        <a
            :href="clearHref"
            class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
        >
            {{ $t("sales_pages.clear_filters") }}
        </a>
    </form>
</template>
