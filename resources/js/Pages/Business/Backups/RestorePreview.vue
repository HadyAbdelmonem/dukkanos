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
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("backups.restore_preview") }}</h1>
            </div>
            <p
                class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
            >
                {{ $t("backups.restore_warning") }}
            </p>

            <dl class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm">
                <div
                    class="flex items-center justify-between gap-4 border-b border-slate-100 py-2 first:pt-0 last:border-0 last:pb-0"
                >
                    <dt class="font-medium text-slate-500">{{ $t("backups.intended_at") }}</dt>
                    <dd>{{ $datetime(point.intended_at) }}</dd>
                </div>
                <div
                    class="flex items-center justify-between gap-4 border-b border-slate-100 py-2 first:pt-0 last:border-0 last:pb-0"
                >
                    <dt class="font-medium text-slate-500">{{ $t("backups.rpo_gap") }}</dt>
                    <dd>{{ preview.rpo_gap_minutes }}</dd>
                </div>
                <div
                    class="flex items-center justify-between gap-4 border-b border-slate-100 py-2 first:pt-0 last:border-0 last:pb-0"
                >
                    <dt class="font-medium text-slate-500">{{ $t("backups.total_rows") }}</dt>
                    <dd>{{ preview.total_rows }}</dd>
                </div>
                <div
                    class="flex items-center justify-between gap-4 border-b border-slate-100 py-2 first:pt-0 last:border-0 last:pb-0"
                >
                    <dt class="font-medium text-slate-500">{{ $t("backups.attachments") }}</dt>
                    <dd>{{ preview.attachments }}</dd>
                </div>
                <div
                    class="flex items-center justify-between gap-4 border-b border-slate-100 py-2 first:pt-0 last:border-0 last:pb-0"
                >
                    <dt class="font-medium text-slate-500">{{ $t("backups.size") }}</dt>
                    <dd>{{ preview.size_bytes ?? "—" }}</dd>
                </div>
            </dl>

            <section
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h2 class="text-base font-semibold">{{ $t("backups.tables") }}</h2>
                <ul class="flex flex-col gap-2 text-sm">
                    <li
                        v-for="(rows, table) in preview.tables"
                        :key="table"
                        class="flex items-center justify-between gap-4"
                    >
                        <span>{{ table }}</span>
                        <span class="text-slate-500">{{ rows }}</span>
                    </li>
                </ul>
            </section>

            <button
                type="button"
                :disabled="form.processing"
                class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                @click="confirmRestore"
            >
                {{ $t("backups.restore_confirm") }}
            </button>
        </div>
    </AppLayout>
</template>
