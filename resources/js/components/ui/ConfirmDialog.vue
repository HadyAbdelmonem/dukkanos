<script setup lang="ts">
import { ref, watch } from "vue";

// Confirmation dialog (F1.4). Native <dialog> + showModal(): focus trap,
// Escape-to-close and aria labelling come from the browser — no dialog
// library is needed for this component (see F1.4 plan, Reka UI deferred).
const props = defineProps<{
    open: boolean;
    title: string;
    message: string;
    confirmLabel?: string;
    cancelLabel?: string;
}>();

const emit = defineEmits<{
    confirm: [];
    cancel: [];
}>();

const dialog = ref<HTMLDialogElement | null>(null);

watch(
    () => props.open,
    (isOpen) => {
        if (!dialog.value) {
            return;
        }
        if (isOpen && !dialog.value.open) {
            dialog.value.showModal();
        } else if (!isOpen && dialog.value.open) {
            dialog.value.close();
        }
    },
);

// Escape (or any other native close) counts as cancel.
function onClose(): void {
    if (props.open) {
        emit("cancel");
    }
}
</script>

<template>
    <dialog
        ref="dialog"
        class="m-auto w-full max-w-md rounded-xl border border-slate-200 bg-white p-0 shadow-xl backdrop:bg-slate-900/50"
        @close="onClose"
    >
        <div class="p-6">
            <h2 class="text-lg font-semibold text-slate-900">{{ title }}</h2>
            <p class="mt-2 text-sm text-slate-600">{{ message }}</p>
            <div class="mt-6 flex justify-end gap-3">
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="emit('cancel')"
                >
                    {{ cancelLabel ?? $t("app.actions.cancel") }}
                </button>
                <button
                    type="button"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    @click="emit('confirm')"
                >
                    {{ confirmLabel ?? $t("app.actions.confirm") }}
                </button>
            </div>
        </div>
    </dialog>
</template>
