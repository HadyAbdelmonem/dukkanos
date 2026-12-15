<script setup lang="ts">
import { computed, ref } from "vue";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../Layouts/AppLayout.vue";

// User manual (F12.7): Arabic-first help, content from the manual.*
// lang keys (ar+en) so the two locales stay in parity under the F12.1
// audit. Section order is the lang file's order. Batch C adds
// in-page search over the existing sections only — sections the
// lang files do not cover (purchasing/accounting/tax/projects/
// permissions) are not invented here.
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

const query = ref("");

const visibleSections = computed(() => {
    const needle = query.value.trim().toLowerCase();
    if (needle === "") {
        return sections;
    }
    return sections.filter((key) => {
        const title = trans(`manual.sections.${key}.title`).toLowerCase();
        const body = trans(`manual.sections.${key}.body`).toLowerCase();
        return title.includes(needle) || body.includes(needle);
    });
});
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("manual.title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $t("manual.intro") }}</p>
                <input
                    v-model="query"
                    type="search"
                    :placeholder="$t('manual.search')"
                    class="mt-3 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />
                <nav class="mt-3 flex flex-wrap gap-2">
                    <a
                        v-for="key in visibleSections"
                        :key="key"
                        :href="`#manual-${key}`"
                        class="rounded-full border border-slate-300 px-3 py-1 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t(`manual.sections.${key}.title`) }}
                    </a>
                </nav>
            </div>

            <p
                v-if="visibleSections.length === 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500"
            >
                {{ $t("manual.no_results") }}
            </p>

            <section
                v-for="key in visibleSections"
                :id="`manual-${key}`"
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
