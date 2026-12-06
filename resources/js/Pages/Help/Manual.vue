<script setup lang="ts">
import AppLayout from "../../Layouts/AppLayout.vue";

// User manual (F12.7): Arabic-first help, content from the manual.*
// lang keys (ar+en) so the two locales stay in parity under the F12.1
// audit. Section order is the lang file's order.
const sections = [
    "start",
    "pos",
    "invoices",
    "payments",
    "inventory",
    "reports",
    "settings",
    "backup",
];
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("manual.title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $t("manual.intro") }}</p>
            </div>

            <section
                v-for="key in sections"
                :key="key"
                class="rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h2 class="text-base font-semibold">{{ $t(`manual.sections.${key}.title`) }}</h2>
                <p class="mt-1 text-sm leading-6 text-slate-700">
                    {{ $t(`manual.sections.${key}.body`) }}
                </p>
            </section>
        </div>
    </AppLayout>
</template>
