<script setup lang="ts">
import AppLayout from "../../Layouts/AppLayout.vue";

// The privacy notice (F12.10, PDPL). The text is pending legal
// review (E12.8) — the page says so until counsel has reviewed it.
defineProps<{
    business: { id: number; name: string };
    retentionYears: number;
}>();
</script>

<template>
    <AppLayout>
        <h1>{{ $t("privacy.title") }}</h1>
        <p>{{ $t("privacy.intro", { business: business.name }) }}</p>
        <p>
            <strong>{{ $t("privacy.legal_pending") }}</strong>
        </p>

        <section>
            <h2>{{ $t("privacy.what_we_collect") }}</h2>
            <p>{{ $t("privacy.what_we_collect_body") }}</p>
        </section>

        <section>
            <h2>{{ $t("privacy.why_we_collect") }}</h2>
            <p>{{ $t("privacy.why_we_collect_body") }}</p>
        </section>

        <section>
            <h2>{{ $t("privacy.your_rights") }}</h2>
            <p>{{ $t("privacy.your_rights_body") }}</p>
        </section>

        <section>
            <h2>{{ $t("privacy.marketing") }}</h2>
            <p>{{ $t("privacy.marketing_body") }}</p>
        </section>

        <section>
            <h2>{{ $t("privacy.retention") }}</h2>
            <p>
                {{
                    $t("privacy.retention_body", {
                        years: String(retentionYears),
                    })
                }}
            </p>
        </section>

        <section>
            <h2>{{ $t("privacy.contact") }}</h2>
            <p>{{ $t("privacy.contact_body") }}</p>
        </section>
    </AppLayout>
</template>
