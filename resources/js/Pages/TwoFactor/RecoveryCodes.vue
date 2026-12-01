<script setup lang="ts">
import AppLayout from "../../Layouts/AppLayout.vue";

// Recovery codes (F2.2): rendered ONCE after enrollment confirmation or
// regeneration. They are never stored in plaintext and no later page
// shows them again — the user must store them now.
defineProps<{
    recoveryCodes: string[];
}>();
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

            <a
                href="/two-factor"
                class="mt-6 inline-block rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
            >
                {{ $t("two_factor.done") }}
            </a>
        </div>
    </AppLayout>
</template>
