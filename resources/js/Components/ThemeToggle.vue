<script setup lang="ts">
import { Moon, Sun } from "lucide-vue-next";
import { useTheme } from "../composables/useTheme";

// Night-mode switch (visual redesign, Dec 2026). One button, two
// states, persisted in the dukkanos_theme cookie so the server can
// paint the right theme before the first frame.
const { isDark, toggleTheme } = useTheme();

withDefaults(
    defineProps<{
        variant?: "header" | "sidebar";
    }>(),
    { variant: "header" },
);
</script>

<template>
    <button
        v-if="variant === 'sidebar'"
        type="button"
        class="flex w-full items-center justify-between gap-2 rounded-lg px-2 py-1.5 text-xs font-semibold text-[var(--sidebar-ink)] hover:bg-white/10"
        :aria-pressed="isDark"
        :aria-label="$t('app.theme.toggle')"
        :title="$t(isDark ? 'app.theme.light' : 'app.theme.dark')"
        @click="toggleTheme"
    >
        <span class="inline-flex items-center gap-2" aria-hidden="true">
            <Moon v-if="!isDark" class="h-4 w-4" />
            <Sun v-else class="h-4 w-4" />
            {{ $t(isDark ? "app.theme.light" : "app.theme.dark") }}
        </span>
        <span
            class="relative inline-flex h-4 w-8 shrink-0 items-center rounded-full transition-colors"
            :class="isDark ? 'bg-[#63bce6]' : 'bg-white/25'"
        >
            <span
                class="absolute h-3 w-3 rounded-full bg-white transition-all"
                :class="isDark ? 'start-4' : 'start-0.5'"
            />
        </span>
    </button>

    <button
        v-else
        type="button"
        class="icon-btn"
        :aria-pressed="isDark"
        :aria-label="$t('app.theme.toggle')"
        :title="$t(isDark ? 'app.theme.light' : 'app.theme.dark')"
        @click="toggleTheme"
    >
        <Sun v-if="isDark" class="h-4 w-4" />
        <Moon v-else class="h-4 w-4" />
    </button>
</template>
