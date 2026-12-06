<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// The aging report (F5.9, E5.12): every
// party with a non-zero outstanding and
// its buckets — current, 1–30, 31–60,
// 61–90, 90+. The buckets sum to the
// party's total outstanding.
interface AgingParty {
    party: { name: string; code: string };
    as_of: string;
    rows: Array<{
        type: string;
        number: string | null;
        due_at: string;
        total: string;
        outstanding: string;
        bucket: string;
    }>;
    buckets: {
        current: string;
        days_1_30: string;
        days_31_60: string;
        days_61_90: string;
        days_90_plus: string;
    };
    total_outstanding: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    partyType: string;
    asOf: string;
    parties: AgingParty[];
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("statements.aging") }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ props.asOf }}</p>
            </div>

            <EmptyState
                v-if="props.parties.length === 0"
                :title="$t('statements.aging')"
                message=""
            />

            <div
                v-for="party in props.parties"
                :key="party.party.code"
                class="rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <p class="font-semibold">{{ party.party.name }} ({{ party.party.code }})</p>
                <table class="mt-3 w-full border-collapse text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("statements.bucket_current") }}
                            </th>
                            <th class="px-4 py-2 text-end font-medium text-slate-500">
                                {{ $t("statements.bucket_days_1_30") }}
                            </th>
                            <th class="px-4 py-2 text-end font-medium text-slate-500">
                                {{ $t("statements.bucket_days_31_60") }}
                            </th>
                            <th class="px-4 py-2 text-end font-medium text-slate-500">
                                {{ $t("statements.bucket_days_61_90") }}
                            </th>
                            <th class="px-4 py-2 text-end font-medium text-slate-500">
                                {{ $t("statements.bucket_days_90_plus") }}
                            </th>
                            <th class="px-4 py-2 text-end font-medium text-slate-500">
                                {{ $t("statements.closing_balance") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="px-4 py-2">{{ party.buckets.current }}</td>
                            <td class="px-4 py-2 text-end">{{ party.buckets.days_1_30 }}</td>
                            <td class="px-4 py-2 text-end">{{ party.buckets.days_31_60 }}</td>
                            <td class="px-4 py-2 text-end">{{ party.buckets.days_61_90 }}</td>
                            <td class="px-4 py-2 text-end">{{ party.buckets.days_90_plus }}</td>
                            <td class="px-4 py-2 text-end font-semibold">
                                {{ party.total_outstanding }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
