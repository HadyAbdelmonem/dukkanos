<script setup lang="ts">
import AppLayout from "../../Layouts/AppLayout.vue";

defineProps<{
    status: number;
    // The F12.13 request id, when the exception handler could
    // read it from the request — quoted to support so the exact
    // log lines can be found. Opaque id only, no internals.
    requestId?: string | null;
}>();
</script>

<template>
    <AppLayout>
        <div class="flex flex-col items-center py-16 text-center">
            <p class="text-6xl font-bold text-slate-300">{{ status }}</p>
            <h1 class="mt-4 text-2xl font-bold">{{ $t("errors.500.title") }}</h1>
            <p class="mt-2 max-w-md text-slate-600">{{ $t("errors.500.message") }}</p>
            <p v-if="requestId" class="mt-2 max-w-md text-sm text-slate-500" dir="ltr">
                {{ $t("errors.500.reference", { id: requestId }) }}
            </p>
            <a
                href="/"
                class="mt-6 rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
            >
                {{ $t("app.actions.back_home") }}
            </a>
        </div>
    </AppLayout>
</template>
