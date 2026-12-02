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
        <h1>{{ props.entry.document_number }}</h1>
        <p>
            {{ props.entry.status }} — {{ props.entry.currency }} @ {{ props.entry.exchange_rate }}
        </p>
        <p>
            {{ props.entry.period.fiscal_year }} — {{ props.entry.period.period_start }} →
            {{ props.entry.period.period_end }}
        </p>
        <p v-if="props.entry.reversed_by_id">
            {{ $t("accounting.journal_reversed_by") }} #{{ props.entry.reversed_by_id }}
        </p>
        <p v-if="props.sourceLink">
            <Link :href="props.sourceLink.url">{{ $t(props.sourceLink.label_key) }}</Link>
        </p>
        <p v-else>{{ $t("accounting.source_not_available") }}</p>

        <button v-if="props.entry.status === 'posted'" type="button" @click="reverse">
            {{ $t("accounting.journal_reverse") }}
        </button>

        <ul>
            <li v-for="line in props.entry.lines" :key="line.id">
                {{ line.account_code }} — {{ line.account_name }} — {{ $t("accounting.debit") }}
                {{ line.debit }} / {{ $t("accounting.credit") }} {{ line.credit }}
            </li>
        </ul>
        <LinkedRecords v-if="props.linkedRecords" :records="props.linkedRecords" />
    </AppLayout>
</template>
