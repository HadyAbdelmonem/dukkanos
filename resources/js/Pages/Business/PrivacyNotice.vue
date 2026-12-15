<script setup lang="ts">
import AppLayout from "../../Layouts/AppLayout.vue";

// The privacy notice (F12.10, PDPL). The text is pending legal
// review (E12.8) — the page says so until counsel has reviewed it.
defineProps<{
    business: { id: number; name: string };
    retentionYears: number;
    supportContact: { name: string | null; phone: string | null };
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("privacy.title") }}</h1>
            </div>

            <div class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3">
                <p class="text-sm text-slate-600">
                    {{ $t("privacy.intro", { business: business.name }) }}
                </p>
                <p class="text-sm text-slate-600">
                    <strong>{{ $t("privacy.legal_pending") }}</strong>
                </p>

                <section class="flex flex-col gap-1">
                    <h2 class="text-base font-semibold">{{ $t("privacy.what_we_collect") }}</h2>
                    <p class="text-sm text-slate-600">{{ $t("privacy.what_we_collect_body") }}</p>
                </section>

                <section class="flex flex-col gap-1">
                    <h2 class="text-base font-semibold">{{ $t("privacy.why_we_collect") }}</h2>
                    <p class="text-sm text-slate-600">{{ $t("privacy.why_we_collect_body") }}</p>
                </section>

                <section class="flex flex-col gap-1">
                    <h2 class="text-base font-semibold">{{ $t("privacy.your_rights") }}</h2>
                    <p class="text-sm text-slate-600">{{ $t("privacy.your_rights_body") }}</p>
                </section>

                <section class="flex flex-col gap-1">
                    <h2 class="text-base font-semibold">{{ $t("privacy.marketing") }}</h2>
                    <p class="text-sm text-slate-600">{{ $t("privacy.marketing_body") }}</p>
                </section>

                <section class="flex flex-col gap-1">
                    <h2 class="text-base font-semibold">{{ $t("privacy.retention") }}</h2>
                    <p class="text-sm text-slate-600">
                        {{
                            $t("privacy.retention_body", {
                                years: String(retentionYears),
                            })
                        }}
                    </p>
                </section>

                <section class="flex flex-col gap-1">
                    <h2 class="text-base font-semibold">{{ $t("privacy.contact") }}</h2>
                    <p class="text-sm text-slate-600">{{ $t("privacy.contact_body") }}</p>
                    <p
                        v-if="supportContact.name || supportContact.phone"
                        class="text-sm text-slate-600"
                    >
                        {{ supportContact.name }}
                        <a
                            v-if="supportContact.phone"
                            :href="`tel:${supportContact.phone}`"
                            class="font-medium text-cyan-700 hover:underline"
                            dir="ltr"
                        >
                            {{ supportContact.phone }}
                        </a>
                    </p>
                    <p class="text-sm">
                        <a
                            :href="`/businesses/${business.id}/support`"
                            class="font-medium text-cyan-700 hover:underline"
                        >
                            {{ $t("privacy.contact_via_support") }}
                        </a>
                    </p>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
