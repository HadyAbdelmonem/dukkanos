<script setup lang="ts">
import { X } from "lucide-vue-next";
import { useToast } from "../../composables/useToast";

const { toasts, dismiss } = useToast();

const typeClasses: Record<string, string> = {
    success: "border-[var(--in-line)] bg-[var(--in-bg)] text-[var(--in)]",
    error: "border-[var(--out-line)] bg-[var(--out-bg)] text-[var(--out)]",
    info: "border-line bg-surface text-ink",
};
</script>

<template>
    <!-- Toasts stack at the bottom-end corner (logical property: mirrors in RTL). -->
    <div class="pointer-events-none fixed end-4 bottom-4 z-50 flex w-80 flex-col gap-2">
        <div
            v-for="toast in toasts"
            :key="toast.id"
            role="status"
            :class="[
                'pointer-events-auto flex items-start justify-between gap-3 rounded-lg border px-4 py-3 shadow-[var(--shadow-panel)]',
                typeClasses[toast.type],
            ]"
        >
            <p class="text-sm">{{ toast.message }}</p>
            <button
                type="button"
                :aria-label="$t('app.actions.close')"
                class="shrink-0 rounded p-0.5 hover:bg-black/5"
                @click="dismiss(toast.id)"
            >
                <X class="h-4 w-4" />
            </button>
        </div>
    </div>
</template>
