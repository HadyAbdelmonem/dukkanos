<script setup lang="ts">
import { Link, router } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import LinkedRecords from "../../../components/LinkedRecords.vue";

// One journal entry (F4.5): its lines, its
// period, and the reverse button while posted.
// F4.7 adds the source link (traceability).
interface LinkedRecordLink {
    type: string;
    id: number | string;
    label: string;
    number: string | null;
    status: string;
    url: string | null;
    amount: string | null;
}

interface LinkedRecordNode extends LinkedRecordLink {
    links: LinkedRecordLink[];
}

const props = defineProps<{
    business: { id: number; name: string };
    sourceLink: { label_key: string; url: string } | null;
    entry: {
        id: number;
        document_number: string;
        source_type: string;
        source_id: number;
        currency: string;
        exchange_rate: string;
        status: string;
        reversed_by_id: number | null;
        period: { fiscal_year: string; period_start: string; period_end: string };
        created_at: string;
        lines: {
            id: number;
            account_code: string;
            account_name: string;
            debit: string;
            credit: string;
            base_debit: string;
            base_credit: string;
        }[];
    };
    linkedRecords: LinkedRecordNode | null;
}>();

function reverse(): void {
    router.post(
        `/businesses/${props.business.id}/accounting/journals/${props.entry.id}/reverse`,
        {},
        { preserveScroll: true },
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div
                class="flex flex-wrap items-start justify-between gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <div>
                    <h1 class="text-2xl font-bold">{{ props.entry.document_number }}</h1>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ props.entry.status }} — {{ props.entry.currency }} @
                        {{ props.entry.exchange_rate }}
                    </p>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ props.entry.period.fiscal_year }} —
                        {{ props.entry.period.period_start }} →
                        {{ props.entry.period.period_end }}
                    </p>
                    <p v-if="props.entry.reversed_by_id" class="mt-1 text-sm text-slate-500">
                        {{ $t("accounting.journal_reversed_by") }} #{{ props.entry.reversed_by_id }}
                    </p>
                    <p v-if="props.sourceLink" class="mt-1 text-sm">
                        <Link
                            :href="props.sourceLink.url"
                            class="font-medium text-slate-900 hover:underline"
                        >
                            {{ $t(props.sourceLink.label_key) }}
                        </Link>
                    </p>
                    <p v-else class="mt-1 text-sm text-slate-500">
                        {{ $t("accounting.source_not_available") }}
                    </p>
                </div>
                <button
                    v-if="props.entry.status === 'posted'"
                    type="button"
                    class="shrink-0 rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50"
                    @click="reverse"
                >
                    {{ $t("accounting.journal_reverse") }}
                </button>
            </div>

            <ul class="flex flex-col gap-2">
                <li
                    v-for="line in props.entry.lines"
                    :key="line.id"
                    class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >
                    <span class="font-medium">
                        {{ line.account_code }} — {{ line.account_name }}
                    </span>
                    <span class="text-slate-500">
                        {{ $t("accounting.debit") }} {{ line.debit }} /
                        {{ $t("accounting.credit") }} {{ line.credit }}
                    </span>
                </li>
            </ul>
            <LinkedRecords v-if="props.linkedRecords" :records="props.linkedRecords" />
        </div>
    </AppLayout>
</template>
