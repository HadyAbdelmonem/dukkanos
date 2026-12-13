<script setup lang="ts">
// Phase 20 (F20.4): the one attribution block on a document
// screen — creator, poster and money confirmer together, with
// role and dd/mm/yyyy timestamp. A backfilled poster is labelled
// as inferred, never presented as observed (P17-ADR-07). This
// block is screen-only: it is never rendered into print/PDF
// templates (F20.8).
export interface AttributionEntry {
    key: string;
    column: string;
    user: { id: number; name: string; role: string | null } | null;
    at: string | null;
    backfilled: boolean;
    user_deleted?: boolean;
    document_number: string | null;
}

const props = withDefaults(
    defineProps<{
        entries?: AttributionEntry[];
        compact?: boolean;
    }>(),
    { entries: () => [], compact: false },
);
</script>

<template>
    <section
        v-if="props.entries.length"
        class="no-print rounded-xl border border-slate-200 bg-white px-4 py-3"
        data-attribution-block
    >
        <h2 v-if="!props.compact" class="mb-2 text-sm font-bold text-slate-700">
            {{ $t("attribution.title") }}
        </h2>
        <dl class="grid grid-cols-1 gap-2 text-sm sm:grid-cols-2 lg:grid-cols-3">
            <div v-for="(entry, index) in props.entries" :key="`${entry.key}-${index}`">
                <dt class="font-medium text-slate-500">
                    {{ $t(`attribution.${entry.key}`) }}
                    <span v-if="entry.document_number" class="text-xs text-slate-400">
                        ({{ entry.document_number }})
                    </span>
                </dt>
                <dd class="mt-0.5 font-semibold text-slate-800">
                    <template v-if="entry.user_deleted">{{
                        $t("attribution.creator_deleted")
                    }}</template>
                    <template v-else-if="entry.user">
                        {{ entry.user.name }}
                        <span v-if="entry.user.role" class="text-xs font-normal text-slate-500">
                            · {{ entry.user.role }}
                        </span>
                    </template>
                    <template v-else>{{ $t("attribution.not_posted_yet") }}</template>
                    <span
                        v-if="entry.backfilled"
                        class="ms-1 rounded bg-amber-100 px-1.5 py-0.5 text-xs font-medium text-amber-800"
                        :title="$t('attribution.backfilled')"
                    >
                        {{ $t("attribution.backfilled_short") }}
                    </span>
                </dd>
                <dd v-if="entry.at" class="text-xs text-slate-500">{{ $datetime(entry.at) }}</dd>
                <dd v-if="entry.backfilled" class="text-xs text-amber-700">
                    {{ $t("attribution.backfilled") }}
                </dd>
            </div>
        </dl>
    </section>
</template>
