<script setup lang="ts">
// Day close detail (F9.8, E9.13/E9.14): per-account opening,
// per-category totals (each drilling down to the filtered
// movement ledger), expected close, the counted/statement
// actual with its variance, the lock, and the drift banner
// when the ledger moved after locking.
import { computed } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

interface CategoryRow {
    category: string;
    total: string;
    drill_down_url: string;
}

interface LineRow {
    id: number;
    cash_account: {
        id: number;
        name_ar: string | null;
        name_en: string | null;
        currency: string | null;
        type: string | null;
    };
    opening_balance: string;
    expected_close: string;
    actual_close: string | null;
    variance: string | null;
    categories: CategoryRow[];
}

interface DriftRow {
    account_id: number;
    stored_expected: string;
    fresh_expected: string;
    drift: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    close: {
        id: number;
        date: string;
        status: string;
        locked_by: string | null;
        locked_at: string | null;
        note: string | null;
    };
    canLock: boolean;
    hasDrift: boolean;
    drift: Record<string, DriftRow>;
    lines: LineRow[];
}>();

const isLocked = computed(() => props.close.status === "locked");

const actualsForm = useForm<{
    actuals: { cash_account_id: number; actual_close: string }[];
}>({
    actuals: props.lines.map((line) => ({
        cash_account_id: line.cash_account.id,
        actual_close: line.actual_close ?? "",
    })),
});

const lockForm = useForm({
    note: "",
});

const saveActuals = (): void => {
    actualsForm.patch(`/businesses/${props.business.id}/day-closes/${props.close.id}/actuals`);
};

const lockDay = (): void => {
    lockForm.post(`/businesses/${props.business.id}/day-closes/${props.close.id}/lock`);
};

const varianceClass = (variance: string | null): string => {
    if (variance === null) {
        return "text-slate-500";
    }

    return variance === "0.0000" ? "text-green-700" : "text-red-700 font-bold";
};

const driftFor = (accountId: number): DriftRow | null => props.drift[String(accountId)] ?? null;
</script>

<template>
    <AppLayout :title="$t('day_close.title')">
        <h1 class="text-xl font-bold">{{ $t("day_close.title") }} — {{ props.close.date }}</h1>
        <p class="text-sm text-slate-500">{{ props.business.name }}</p>
        <p class="mt-1 text-sm">
            <span v-if="isLocked" class="rounded bg-red-100 px-2 py-0.5 text-red-800">{{
                $t("day_close.locked")
            }}</span>
            <span v-else class="rounded bg-slate-100 px-2 py-0.5 text-slate-700">{{
                $t("day_close.open")
            }}</span>
            <span v-if="props.close.locked_by" class="ms-2"
                >{{ $t("day_close.locked_by") }}: {{ props.close.locked_by }}</span
            >
            <span v-if="props.close.locked_at" class="ms-2">{{ props.close.locked_at }}</span>
        </p>
        <p v-if="props.close.note" class="mt-1 text-sm">
            {{ $t("day_close.note") }}: {{ props.close.note }}
        </p>

        <div class="mt-4 flex gap-2">
            <a
                :href="`/businesses/${props.business.id}/day-closes/${props.close.id}/print`"
                target="_blank"
                class="rounded border px-3 py-1.5 text-sm"
            >
                {{ $t("day_close.print") }}
            </a>
            <a
                :href="`/businesses/${props.business.id}/day-closes/${props.close.id}/export`"
                class="rounded border px-3 py-1.5 text-sm"
            >
                {{ $t("day_close.export") }}
            </a>
        </div>

        <div
            v-if="props.hasDrift"
            class="mt-4 rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900"
        >
            {{ $t("day_close.drift_warning") }}
        </div>

        <p class="mt-4 text-xs text-slate-500">{{ $t("day_close.transfers_note") }}</p>

        <div v-for="line in props.lines" :key="line.id" class="mt-4 rounded border p-4">
            <h2 class="font-bold">
                {{ line.cash_account.name_ar ?? line.cash_account.name_en ?? line.cash_account.id }}
                <span class="text-sm font-normal text-slate-500"
                    >({{ line.cash_account.currency }} — {{ line.cash_account.type }})</span
                >
            </h2>

            <dl class="mt-2 text-sm">
                <div class="flex justify-between py-0.5">
                    <dt>{{ $t("day_close.opening_balance") }}</dt>
                    <dd>{{ line.opening_balance }}</dd>
                </div>
                <div
                    v-for="category in line.categories"
                    :key="category.category"
                    class="flex justify-between py-0.5"
                >
                    <dt>
                        <a :href="category.drill_down_url" class="text-sky-700 underline">
                            {{ $t("day_close.category_" + category.category) }}
                        </a>
                    </dt>
                    <dd>{{ category.total }}</dd>
                </div>
                <div class="flex justify-between border-t py-0.5 font-bold">
                    <dt>{{ $t("day_close.expected_close") }}</dt>
                    <dd>{{ line.expected_close }}</dd>
                </div>
                <div class="flex justify-between py-0.5">
                    <dt>{{ $t("day_close.actual_close") }}</dt>
                    <dd>{{ line.actual_close ?? $t("day_close.unmeasured") }}</dd>
                </div>
                <div class="flex justify-between py-0.5">
                    <dt>{{ $t("day_close.variance") }}</dt>
                    <dd :class="varianceClass(line.variance)">{{ line.variance ?? "—" }}</dd>
                </div>
                <div
                    v-if="props.hasDrift && driftFor(line.cash_account.id)"
                    class="flex justify-between py-0.5 text-amber-800"
                >
                    <dt>{{ $t("day_close.drift") }}</dt>
                    <dd>{{ (driftFor(line.cash_account.id) as DriftRow).drift }}</dd>
                </div>
            </dl>
        </div>

        <form
            v-if="!isLocked && props.canLock"
            class="mt-6 rounded border p-4"
            @submit.prevent="saveActuals"
        >
            <h2 class="font-bold">{{ $t("day_close.record_actuals") }}</h2>
            <div
                v-for="(row, index) in actualsForm.actuals"
                :key="row.cash_account_id"
                class="mt-2 flex items-center gap-2 text-sm"
            >
                <label class="w-64">{{
                    props.lines[index]?.cash_account.name_ar ?? row.cash_account_id
                }}</label>
                <input
                    v-model="actualsForm.actuals[index].actual_close"
                    type="number"
                    step="0.0001"
                    class="rounded border px-2 py-1"
                />
            </div>
            <button
                type="submit"
                class="mt-3 rounded bg-sky-700 px-3 py-1.5 text-sm text-white"
                :disabled="actualsForm.processing"
            >
                {{ $t("day_close.record_actuals") }}
            </button>
        </form>

        <form
            v-if="!isLocked && props.canLock"
            class="mt-4 flex items-end gap-2"
            @submit.prevent="lockDay"
        >
            <label class="text-sm">
                {{ $t("day_close.note") }}
                <input
                    v-model="lockForm.note"
                    type="text"
                    class="mt-1 block rounded border px-2 py-1"
                />
            </label>
            <button
                type="submit"
                class="rounded bg-red-700 px-3 py-1.5 text-sm text-white"
                :disabled="lockForm.processing"
            >
                {{ $t("day_close.lock") }}
            </button>
        </form>
    </AppLayout>
</template>
