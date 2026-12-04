<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../../Layouts/AppLayout.vue";

// The restore preview (F12.11, E12.19): what the point carries and
// the RPO gap, before the owner confirms.
const props = defineProps<{
    business: { id: number; name: string };
    point: {
        id: number;
        intended_at: string;
        size_bytes: number | null;
        checksum: string | null;
    };
    preview: {
        point_id: number;
        intended_at: string;
        rpo_gap_minutes: number;
        tables: Record<string, number>;
        total_rows: number;
        attachments: number;
        size_bytes: number | null;
        checksum: string | null;
    };
}>();

const form = useForm({});

function confirmRestore(): void {
    if (!confirm(trans("backups.restore_warning"))) {
        return;
    }

    form.post(`/businesses/${props.business.id}/backups/${props.point.id}/restore`);
}
</script>

<template>
    <AppLayout>
        <h1>{{ $t("backups.restore_preview") }}</h1>
        <p>{{ $t("backups.restore_warning") }}</p>
        <p>{{ $t("backups.intended_at") }}: {{ point.intended_at }}</p>
        <p>{{ $t("backups.rpo_gap") }}: {{ preview.rpo_gap_minutes }}</p>
        <p>{{ $t("backups.total_rows") }}: {{ preview.total_rows }}</p>
        <p>{{ $t("backups.attachments") }}: {{ preview.attachments }}</p>
        <p>{{ $t("backups.size") }}: {{ preview.size_bytes ?? "—" }}</p>

        <h2>{{ $t("backups.tables") }}</h2>
        <ul>
            <li v-for="(rows, table) in preview.tables" :key="table">{{ table }}: {{ rows }}</li>
        </ul>

        <button type="button" :disabled="form.processing" @click="confirmRestore">
            {{ $t("backups.restore_confirm") }}
        </button>
    </AppLayout>
</template>
