<script setup lang="ts">
import { formatCalendarDate } from "../../../utils/format";
import WhatsAppButton from "../../../Components/WhatsAppButton.vue";
// Day close detail (F9.8, E9.13/E9.14): per-account opening,
// per-category totals (each drilling down to the filtered
// movement ledger), expected close, the counted/statement
// actual with its variance, the lock, and the drift banner
// when the ledger moved after locking.
import { computed } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import FieldError from "../../../Components/FieldError.vue";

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
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">
                    {{ $t("day_close.title") }} — {{ formatCalendarDate(props.close.date) }}
                </h1>
                <p class="mt-1 text-sm text-slate-500">{{ props.business.name }}</p>
                <p class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                    <span
                        v-if="isLocked"
                        class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800"
                        >{{ $t("day_close.locked") }}</span
                    >
                    <span
                        v-else
                        class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                        >{{ $t("day_close.open") }}</span
                    >
                    <span v-if="props.close.locked_by"
                        >{{ $t("day_close.locked_by") }}: {{ props.close.locked_by }}</span
                    >
                    <span v-if="props.close.locked_at">{{ $datetime(props.close.locked_at) }}</span>
                </p>
                <p v-if="props.close.note" class="mt-1 text-sm text-slate-500">
                    {{ $t("day_close.note") }}: {{ props.close.note }}
                </p>
            </div>

            <div class="flex flex-wrap gap-2">
                <WhatsAppButton
                    :business-id="props.business.id"
                    type="day_close"
                    :id="props.close.id"
                />
                <a
                    :href="`/businesses/${props.business.id}/day-closes/${props.close.id}/print`"
                    target="_blank"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("day_close.print") }}
                </a>
                <a
                    :href="`/businesses/${props.business.id}/day-closes/${props.close.id}/export`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("day_close.export") }}
                </a>
            </div>

            <div
                v-if="props.hasDrift"
                class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900"
            >
                {{ $t("day_close.drift_warning") }}
            </div>

            <p class="text-xs text-slate-500">{{ $t("day_close.transfers_note") }}</p>

            <div
                v-for="line in props.lines"
                :key="line.id"
                class="rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">
                    {{
                        line.cash_account.name_ar ??
                        line.cash_account.name_en ??
                        line.cash_account.id
                    }}
                    <span class="text-sm font-normal text-slate-500"
                        >({{ line.cash_account.currency }} —
                        {{ $t(`cash_accounts.types.${line.cash_account.type}`) }})</span
                    >
                </h2>

                <dl class="mt-3 text-sm">
                    <div class="flex justify-between gap-4 py-0.5">
                        <dt class="text-slate-500">{{ $t("day_close.opening_balance") }}</dt>
                        <dd class="font-medium">{{ line.opening_balance }}</dd>
                    </div>
                    <div
                        v-for="category in line.categories"
                        :key="category.category"
                        class="flex justify-between gap-4 py-0.5"
                    >
                        <dt>
                            <a
                                :href="category.drill_down_url"
                                class="font-medium text-cyan-700 underline"
                            >
                                {{ $t("day_close.category_" + category.category) }}
                            </a>
                        </dt>
                        <dd class="font-medium">{{ category.total }}</dd>
                    </div>
                    <div
                        class="flex justify-between gap-4 border-t border-slate-200 py-0.5 font-bold"
                    >
                        <dt>{{ $t("day_close.expected_close") }}</dt>
                        <dd>{{ line.expected_close }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-0.5">
                        <dt class="text-slate-500">{{ $t("day_close.actual_close") }}</dt>
                        <dd class="font-medium">
                            {{ line.actual_close ?? $t("day_close.unmeasured") }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4 py-0.5">
                        <dt class="text-slate-500">{{ $t("day_close.variance") }}</dt>
                        <dd :class="varianceClass(line.variance)">
                            {{ line.variance ?? "—" }}
                        </dd>
                    </div>
                    <div
                        v-if="props.hasDrift && driftFor(line.cash_account.id)"
                        class="flex justify-between gap-4 py-0.5 text-amber-800"
                    >
                        <dt>{{ $t("day_close.drift") }}</dt>
                        <dd class="font-medium">
                            {{ (driftFor(line.cash_account.id) as DriftRow).drift }}
                        </dd>
                    </div>
                </dl>
            </div>

            <form
                v-if="!isLocked && props.canLock"
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="saveActuals"
            >
                <h2 class="text-base font-semibold">{{ $t("day_close.record_actuals") }}</h2>
                <div
                    v-for="(row, index) in actualsForm.actuals"
                    :key="row.cash_account_id"
                    class="grid grid-cols-1 items-center gap-2 text-sm sm:grid-cols-[16rem_1fr]"
                >
                    <label
                        :for="`actual-close-${row.cash_account_id}`"
                        class="font-medium text-slate-700"
                    >
                        {{ props.lines[index]?.cash_account.name_ar ?? row.cash_account_id }}
                        <span class="sr-only">{{ $t("day_close.actual_close") }}</span>
                    </label>
                    <div>
                        <input
                            :id="`actual-close-${row.cash_account_id}`"
                            v-model="actualsForm.actuals[index].actual_close"
                            type="number"
                            step="0.0001"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <FieldError
                            :message="actualsForm.errors[`actuals.${index}.actual_close`]"
                        />
                    </div>
                </div>
                <FieldError :message="actualsForm.errors.actuals" />
                <button
                    type="submit"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    :disabled="actualsForm.processing"
                >
                    {{ $t("day_close.record_actuals") }}
                </button>
            </form>

            <form
                v-if="!isLocked && props.canLock"
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="lockDay"
            >
                <label class="block min-w-44 flex-1 text-sm font-medium text-slate-700">
                    {{ $t("day_close.note") }}
                    <input
                        v-model="lockForm.note"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <button
                    type="submit"
                    class="rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50 disabled:opacity-50"
                    :disabled="lockForm.processing"
                >
                    {{ $t("day_close.lock") }}
                </button>
                <FieldError :message="lockForm.errors.note" class="w-full" />
            </form>
        </div>
    </AppLayout>
</template>
