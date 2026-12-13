<script setup lang="ts">
import { computed } from "vue";
import { Link, router, usePage } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import PrintButton from "../../../Components/PrintButton.vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import AttributionBlock, { type AttributionEntry } from "../../../Components/AttributionBlock.vue";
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
    attribution?: AttributionEntry[];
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
        description: string | null;
        reversed_by_id: number | null;
        period: { fiscal_year: string; period_start: string; period_end: string };
        created_at: string;
        posted_at: string;
        debit_total: string;
        credit_total: string;
        base_debit_total: string;
        base_credit_total: string;
        lines: {
            id: number;
            account_code: string;
            account_name: string;
            debit: string;
            credit: string;
            base_debit: string;
            base_credit: string;
            description: string | null;
            party_id: number | null;
            party_type: string | null;
        }[];
    };
    linkedRecords: LinkedRecordNode | null;
}>();

const page = usePage<{ permissions?: string[] }>();
const canManage = computed(
    () =>
        page.props.permissions === undefined ||
        page.props.permissions.includes("accounting.manage"),
);

function reverse(): void {
    if (!confirm(trans("accounting.journal_reverse_confirm"))) {
        return;
    }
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
            <AttributionBlock :entries="props.attribution ?? []" />
            <div
                class="flex flex-wrap items-start justify-between gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <div>
                    <h1 class="text-2xl font-bold">{{ props.entry.document_number }}</h1>
                    <p class="mt-1 text-sm text-slate-500">
                        <span
                            class="rounded-full px-2 py-0.5 text-xs font-medium"
                            :class="
                                props.entry.status === 'posted'
                                    ? 'bg-emerald-100 text-emerald-800'
                                    : 'bg-red-100 text-red-800'
                            "
                        >
                            {{ $t(`accounting.journal_status_${props.entry.status}`) }}
                        </span>
                        — {{ props.entry.currency }} @ {{ props.entry.exchange_rate }}
                    </p>
                    <p v-if="props.entry.description" class="mt-1 text-sm text-slate-700">
                        {{ $t("accounting.journal_description") }}: {{ props.entry.description }}
                    </p>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $t("accounting.journal_posted_at") }}:
                        {{ $datetime(props.entry.posted_at) }} —
                        {{ $t("accounting.journal_created_at") }}:
                        {{ $datetime(props.entry.created_at) }}
                    </p>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $t("accounting.journal_filter_period") }}:
                        {{ props.entry.period.fiscal_year }} ·
                        {{ $date(props.entry.period.period_start) }} →
                        {{ $date(props.entry.period.period_end) }}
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
                <PrintButton />
                <button
                    v-if="props.entry.status === 'posted' && canManage"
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
                    <span v-if="line.description" class="w-full text-slate-500">
                        {{ line.description }}
                    </span>
                    <span class="text-slate-500">
                        {{ $t("accounting.debit") }} {{ line.debit }} /
                        {{ $t("accounting.credit") }} {{ line.credit }} —
                        {{ $t("accounting.journal_base_debit") }} {{ line.base_debit }} /
                        {{ $t("accounting.journal_base_credit") }} {{ line.base_credit }}
                    </span>
                </li>
            </ul>
            <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm">
                <p>
                    {{ $t("accounting.journal_total_debit") }}: {{ props.entry.debit_total }} /
                    {{ $t("accounting.journal_total_credit") }}: {{ props.entry.credit_total }}
                </p>
                <p class="mt-1">
                    {{ $t("accounting.journal_base_debit") }}: {{ props.entry.base_debit_total }} /
                    {{ $t("accounting.journal_base_credit") }}:
                    {{ props.entry.base_credit_total }}
                </p>
            </div>
            <LinkedRecords v-if="props.linkedRecords" :records="props.linkedRecords" />
        </div>
    </AppLayout>
</template>
