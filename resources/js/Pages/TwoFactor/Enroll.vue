<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import { onMounted, ref } from "vue";
import QRCode from "qrcode";
import AppLayout from "../../Layouts/AppLayout.vue";

// Enrollment (F2.2): render the otpauth:// URL as a QR code on a canvas
// (client-side only — the secret never leaves the machine), show the
// secret for manual entry, and confirm with a current 6-digit code.
const props = defineProps<{
    qrUrl: string;
    secret: string;
}>();

const canvasRef = ref<HTMLCanvasElement | null>(null);

onMounted(() => {
    if (canvasRef.value) {
        QRCode.toCanvas(canvasRef.value, props.qrUrl, { width: 200, margin: 1 }).catch(() => {
            // The secret below stays usable for manual entry.
        });
    }
});

const form = useForm({
    code: "",
});

function submit(): void {
    form.post("/two-factor/confirm");
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto max-w-md">
            <h1 class="text-2xl font-bold">{{ $t("two_factor.enroll_title") }}</h1>
            <p class="mt-2 text-sm text-slate-600">{{ $t("two_factor.enroll_help") }}</p>

            <div class="mt-6 flex justify-center rounded-xl border border-slate-200 bg-white p-4">
                <canvas ref="canvasRef" aria-label="QR code" />
            </div>

            <div class="mt-4 rounded-xl border border-slate-200 bg-white p-4">
                <p class="text-sm font-medium text-slate-700">
                    {{ $t("two_factor.secret_label") }}
                </p>
                <p class="mt-1 font-mono text-sm break-all text-slate-900">{{ secret }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ $t("two_factor.secret_help") }}</p>
            </div>

            <form class="mt-6 flex flex-col gap-4" novalidate @submit.prevent="submit">
                <div>
                    <label for="code" class="block text-sm font-medium text-slate-700">
                        {{ $t("two_factor.code_label") }}
                    </label>
                    <input
                        id="code"
                        v-model="form.code"
                        type="text"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        required
                        autofocus
                        maxlength="6"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm tracking-widest"
                    />
                    <p v-if="form.errors.code" class="mt-1 text-sm text-red-600">
                        {{ form.errors.code }}
                    </p>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("two_factor.confirm") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
