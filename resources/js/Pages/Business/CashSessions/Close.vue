<script setup lang="ts">
import { computed } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import { money } from "../../../utils/format";

// Close a cash session (F9.2): the counted closing is entered
// directly or derived from a denomination count. In blind mode
// the server never sends the expected amount — the form has no
// way to show it.
const props = defineProps<{
    business: { id: number; name: string };
    account: { id: number; name_ar: string; name_en: string; currency: string; type: string };
    session: { id: number; session_number: string; float_amount: string };
    blind: boolean;
    expectedClosing: string | null;
    denominations: string[];
}>();

const form = useForm({
    counted_closing: "",
    denominations: {} as Record<string, number>,
    variance_reason: "",
});

// Live difference before submit (Batch C). In blind mode the
// expected amount never reaches this page, so no difference is
// shown — only the denomination total.
const denominationsTotal = computed(() =>
    props.denominations.reduce(
        (sum, face) => sum + Number(face) * (Number(form.denominations[face]) || 0),
        0,
    ),
);
const hasDenominations = computed(() =>
    props.denominations.some((face) => Number(form.denominations[face]) > 0),
);
const counted = computed<number | null>(() => {
    if (form.counted_closing !== "") {
        return Number(form.counted_closing);
    }

    return hasDenominations.value ? denominationsTotal.value : null;
});
const liveVariance = computed<number | null>(() =>
    counted.value !== null && !props.blind && props.expectedClosing !== null
        ? counted.value - Number(props.expectedClosing)
        : null,
);

function submit() {
    const denominations: Record<string, number> = {};
    for (const face of props.denominations) {
        const count = form.denominations[face];
        if (count !== undefined && count !== null && Number(count) > 0) {
            denominations[face] = Number(count);
        }
    }
    form.transform((data) => ({
        counted_closing: data.counted_closing !== "" ? data.counted_closing : null,
        denominations: Object.keys(denominations).length > 0 ? denominations : null,
        variance_reason: data.variance_reason === "" ? null : data.variance_reason,
    })).post(
        `/businesses/${props.business.id}/cash-accounts/${props.account.id}/sessions/${props.session.id}/close`,
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-xl flex-col gap-6">
            <h1 class="text-2xl font-bold">{{ $t("cash_sessions.close_session") }}</h1>
            <p class="text-sm text-slate-500">
                {{ props.session.session_number }} · {{ $t("cash_sessions.float_amount") }}
                {{ props.session.float_amount }}
            </p>
            <p v-if="!props.blind && props.expectedClosing !== null" class="text-sm text-slate-500">
                {{ $t("cash_sessions.expected_closing") }}: {{ props.expectedClosing }}
            </p>

            <form
                @submit.prevent="submit"
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <div>
                    <label for="counted_closing" class="block text-sm font-medium text-slate-700">
                        {{ $t("cash_sessions.counted_closing") }}
                    </label>
                    <input
                        id="counted_closing"
                        v-model="form.counted_closing"
                        type="number"
                        step="0.0001"
                        min="0"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.counted_closing" class="mt-1 text-xs text-red-600">
                        {{ form.errors.counted_closing }}
                    </p>
                </div>

                <div>
                    <p class="text-sm font-medium text-slate-700">
                        {{ $t("cash_sessions.denominations") }}
                    </p>
                    <div class="mt-2 grid grid-cols-4 gap-2">
                        <label
                            v-for="face in props.denominations"
                            :key="face"
                            class="flex flex-col gap-1 text-xs text-slate-500"
                        >
                            {{ face }}
                            <input
                                v-model.number="form.denominations[face]"
                                type="number"
                                min="0"
                                step="1"
                                class="w-full rounded-lg border border-slate-300 px-2 py-1 text-sm"
                            />
                        </label>
                    </div>
                    <p v-if="form.errors.denominations" class="mt-1 text-xs text-red-600">
                        {{ form.errors.denominations }}
                    </p>
                    <p v-if="hasDenominations" class="mt-2 text-sm font-medium">
                        {{ $t("cash_sessions.counted_from_denominations") }}:
                        {{ money(denominationsTotal, props.account.currency) }}
                    </p>
                </div>

                <p v-if="liveVariance !== null" class="text-sm font-semibold">
                    {{ $t("cash_sessions.live_variance") }}: {{ money(liveVariance) }}
                    {{ props.account.currency }}
                </p>

                <div>
                    <label for="variance_reason" class="block text-sm font-medium text-slate-700">
                        {{ $t("cash_sessions.variance_reason") }}
                    </label>
                    <textarea
                        id="variance_reason"
                        v-model="form.variance_reason"
                        rows="2"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.variance_reason" class="mt-1 text-xs text-red-600">
                        {{ form.errors.variance_reason }}
                    </p>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                >
                    {{ $t("cash_sessions.close_session") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
