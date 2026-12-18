<script setup lang="ts">
import { Link } from "@inertiajs/vue3";

// Legal links for the signed-out screens (18 Dec 2026). Terms and
// privacy have to be reachable before someone ticks the consent box
// on sign-up, and from every page a visitor can land on without an
// account. Kept deliberately quiet: two links, no box.
</script>

<template>
    <p
        class="mt-6 flex flex-wrap items-center justify-center gap-x-2 gap-y-1 text-center text-[0.72rem] leading-5"
    >
        <Link
            href="/terms"
            class="text-slate-500 underline decoration-slate-300 underline-offset-2 hover:text-slate-800 dark:text-slate-400 dark:hover:text-slate-200"
        >
            {{ $t("app.footer.terms") }}
        </Link>
        <span class="text-slate-400" aria-hidden="true">·</span>
        <Link
            href="/privacy"
            class="text-slate-500 underline decoration-slate-300 underline-offset-2 hover:text-slate-800 dark:text-slate-400 dark:hover:text-slate-200"
        >
            {{ $t("app.footer.privacy") }}
        </Link>
    </p>
</template>
