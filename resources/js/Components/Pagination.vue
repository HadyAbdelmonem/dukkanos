<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import { paginationLabel } from "./pagination";

// Shared paginator for Laravel `links` arrays. Labels are mapped
// through paginationLabel (السابق/التالي instead of the raw
// "&laquo; Previous" / "Next &raquo;"), hrefs and query strings
// are preserved as sent, and the flex row follows the page
// direction — in RTL السابق sits at the right (start) and
// التالي at the left (end), matching reading order.
defineProps<{
    links: { url: string | null; label: string; active: boolean }[];
}>();

function label(raw: string): string {
    return paginationLabel(raw, trans("app.previous"), trans("app.next"));
}
</script>

<template>
    <nav
        v-if="links.some((link) => link.url !== null && !link.active)"
        class="flex flex-wrap items-center gap-2"
        aria-label="pagination"
    >
        <template v-for="(link, index) in links" :key="index">
            <Link
                v-if="link.url !== null"
                :href="link.url"
                class="rounded-lg border px-3 py-1.5 text-sm font-medium transition-colors"
                :class="
                    link.active
                        ? 'bg-solid border-solid text-white'
                        : 'border-line-strong bg-surface text-ink-soft hover:bg-surface-alt'
                "
                :aria-current="link.active ? 'page' : undefined"
            >
                {{ label(link.label) }}
            </Link>
            <span
                v-else
                class="border-line text-ink-faint rounded-lg border px-3 py-1.5 text-sm font-medium"
                aria-disabled="true"
            >
                {{ label(link.label) }}
            </span>
        </template>
    </nav>
</template>
