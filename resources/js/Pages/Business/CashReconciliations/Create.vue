<script setup lang="ts">
import { computed } from "vue";
import { money } from "../../../utils/format";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Create a reconciliation (F5.9, E5.17):
// the expected closing is the ledger
// balance (shown, read-only); the user
// enters the counted closing.
const props = defineProps<{
    business: { id: number; name: string };
    account: { id: number; name_ar: string; name_en: string; currency: string };
    expectedClosing: string;
}>();

const form = useForm({
    reconciliation_date: new Date().toISOString().slice(0, 10),
    counted_closing: "",
    notes: "",
});

// Live difference (Batch C): counted − expected, before saving.
const liveVariance = computed<number | null>(() =>
    form.counted_closing === "" || Number.isNaN(Number(form.counted_closing))
        ? null
        : Number(form.counted_closing) - Number(props.expectedClosing),
);

function submit(): void {
    form.post(`/businesses/${props.business.id}/cash-accounts/${props.account.id}/reconciliations`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("statements.reconciliation") }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ props.account.name_ar }} / {{ props.account.name_en }}
                </p>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t("statements.expected_closing") }}: {{ props.expectedClosing }}
                    {{ props.account.currency }}
                </p>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="submit"
            >
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("app.date") }}
                    <input
                        v-model="form.reconciliation_date"
                        type="date"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span
                        v-if="form.errors.reconciliation_date"
                        class="mt-1 block text-sm text-red-600"
                    >
                        {{ $date(form.errors.reconciliation_date) }}
                    </span>
                </label>

                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("statements.counted_closing") }}
                    <input
                        v-model="form.counted_closing"
                        type="text"
                        inputmode="decimal"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span
                        v-if="form.errors.counted_closing"
                        class="mt-1 block text-sm text-red-600"
                    >
                        {{ form.errors.counted_closing }}
                    </span>
                </label>

                <p v-if="liveVariance !== null" class="text-sm font-semibold">
                    {{ $t("statements.live_variance") }}:
                    {{ money(liveVariance, props.account.currency) }}
                </p>

                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("app.notes") }}
                    <textarea
                        v-model="form.notes"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        rows="3"
                    />
                    <span v-if="form.errors.notes" class="mt-1 block text-sm text-red-600">
                        {{ form.errors.notes }}
                    </span>
                </label>

                <button
                    type="submit"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    :disabled="form.processing"
                >
                    {{ $t("app.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
