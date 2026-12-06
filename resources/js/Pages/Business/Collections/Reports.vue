<script setup lang="ts">
// Collections (F9.6): the reports — overdue by age, collection
// effectiveness, and the kept/broken promise list. All computed
// from the ledger; nothing here is stored.
import AppLayout from "../../../Layouts/AppLayout.vue";

interface Bucket {
    total: string;
    customers: number;
    invoices: number;
}

interface PromiseRow {
    id: number;
    amount: string;
    promised_date: string;
    status: string;
    customer: { id: number; name: string } | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    overdueByAge: Record<string, Bucket>;
    effectiveness: {
        promises_kept: number;
        promises_kept_amount: string;
        promises_broken: number;
        promises_broken_amount: string;
        collected: string;
    };
    promises: PromiseRow[];
    filters: { from?: string; to?: string };
}>();

const bucketLabel = (bucket: string): string => {
    if (bucket === "1_30") return "collections.bucket_1_30";
    if (bucket === "31_60") return "collections.bucket_31_60";
    if (bucket === "61_90") return "collections.bucket_61_90";
    return "collections.bucket_90_plus";
};
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex items-center justify-between gap-4">
                    <h1 class="text-2xl font-bold">{{ $t("collections.reports") }}</h1>
                    <a
                        :href="`/businesses/${props.business.id}/collections`"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium"
                    >
                        {{ $t("collections.worklist") }}
                    </a>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="text-base font-semibold">{{ $t("collections.overdue_by_age") }}</h2>
                <div
                    v-for="bucket in ['1_30', '31_60', '61_90', '90_plus']"
                    :key="bucket"
                    class="mt-2 flex items-center justify-between gap-4 border-t border-slate-100 pt-2 text-sm"
                >
                    <span>{{ $t(bucketLabel(bucket)) }}</span>
                    <span class="text-slate-500">
                        {{ props.overdueByAge[bucket]?.customers ?? 0 }}
                        {{ $t("collections.customer") }} ·
                        {{ props.overdueByAge[bucket]?.invoices ?? 0 }}
                        {{ $t("collections.invoice_count") }}
                    </span>
                    <span class="font-bold">{{
                        props.overdueByAge[bucket]?.total ?? "0.0000"
                    }}</span>
                </div>
            </div>

            <form
                method="get"
                :action="`/businesses/${props.business.id}/collections/reports`"
                class="grid grid-cols-2 gap-3 rounded-xl border border-slate-200 bg-white p-4 text-sm shadow-sm"
            >
                <div>
                    <label class="block text-xs text-slate-500">{{ $t("collections.from") }}</label>
                    <input
                        type="date"
                        name="from"
                        :value="props.filters.from ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                    />
                </div>
                <div>
                    <label class="block text-xs text-slate-500">{{ $t("collections.to") }}</label>
                    <input
                        type="date"
                        name="to"
                        :value="props.filters.to ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                    />
                </div>
                <div class="col-span-2">
                    <button
                        type="submit"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white"
                    >
                        {{ $t("app.filter") }}
                    </button>
                </div>
            </form>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="text-base font-semibold">{{ $t("collections.effectiveness") }}</h2>
                <div class="mt-2 grid grid-cols-2 gap-3 text-sm">
                    <p>
                        {{ $t("collections.promises_kept") }}:
                        <strong>{{ props.effectiveness.promises_kept }}</strong>
                        ({{ props.effectiveness.promises_kept_amount }})
                    </p>
                    <p>
                        {{ $t("collections.promises_broken") }}:
                        <strong>{{ props.effectiveness.promises_broken }}</strong>
                        ({{ props.effectiveness.promises_broken_amount }})
                    </p>
                    <p class="col-span-2">
                        {{ $t("collections.collected") }}:
                        <strong>{{ props.effectiveness.collected }}</strong>
                    </p>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="text-base font-semibold">{{ $t("collections.promises") }}</h2>
                <div
                    v-for="promise in props.promises"
                    :key="promise.id"
                    class="mt-2 flex items-center justify-between gap-4 border-t border-slate-100 pt-2 text-sm"
                >
                    <span>{{ promise.customer?.name ?? "—" }}</span>
                    <span>
                        {{ promise.amount }} · {{ promise.promised_date }}
                        <span class="text-slate-500">
                            ({{ $t(`collections.${promise.status}`) }})
                        </span>
                    </span>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
