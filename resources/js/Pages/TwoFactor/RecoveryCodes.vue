<script setup lang="ts">
import { ref } from "vue";
import AppLayout from "../../Layouts/AppLayout.vue";

// Recovery codes (F2.2): rendered ONCE after enrollment confirmation or
// regeneration. They are never stored in plaintext and no later page
// shows them again — the user must store them now.
const props = defineProps<{
    recoveryCodes: string[];
}>();

const copied = ref(false);

async function copyCodes(): Promise<void> {
    try {
        await navigator.clipboard.writeText(props.recoveryCodes.join("\n"));
        copied.value = true;
    } catch {
        copied.value = false;
    }
}

function downloadCodes(): void {
    const blob = new Blob([props.recoveryCodes.join("\n") + "\n"], {
        type: "text/plain;charset=utf-8",
    });
    const url = URL.createObjectURL(blob);
    const link = document.createElement("a");
    link.href = url;
    link.download = "dukkanos-recovery-codes.txt";
    link.click();
    URL.revokeObjectURL(url);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto max-w-md">
            <h1 class="text-2xl font-bold">{{ $t("two_factor.recovery_codes_title") }}</h1>
            <p class="mt-2 text-sm text-slate-600">
                {{ $t("two_factor.recovery_codes_warning") }}
            </p>

            <ul class="mt-6 flex flex-col gap-2">
                <li
                    v-for="code in recoveryCodes"
                    :key="code"
                    class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-center font-mono text-sm tracking-widest text-slate-900"
                >
                    {{ code }}
                </li>
            </ul>

            <div class="mt-6 flex gap-2">
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="copyCodes"
                >
                    {{ copied ? $t("two_factor.codes_copied") : $t("two_factor.copy_codes") }}
                </button>
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="downloadCodes"
                >
                    {{ $t("two_factor.download_codes") }}
                </button>
            </div>

            <a
                href="/two-factor"
                class="mt-6 inline-block rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
            >
                {{ $t("two_factor.done") }}
            </a>
        </div>
    </AppLayout>
</template>
