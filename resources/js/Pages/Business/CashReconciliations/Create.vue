<script setup lang="ts">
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

function submit(): void {
    form.post(`/businesses/${props.business.id}/cash-accounts/${props.account.id}/reconciliations`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div>
                <h1 class="text-2xl font-bold">{{ $t("statements.reconciliation") }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ props.account.name_ar }} / {{ props.account.name_en }}
                </p>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t("statements.expected_closing") }}: {{ props.expectedClosing }}
                    {{ props.account.currency }}
                </p>
            </div>

            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("app.date") }}
                    <input
                        v-model="form.reconciliation_date"
                        type="date"
                        class="rounded border px-3 py-2"
                    />
                </label>

                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("statements.counted_closing") }}
                    <input
                        v-model="form.counted_closing"
                        type="text"
                        inputmode="decimal"
                        class="rounded border px-3 py-2"
                    />
                </label>

                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("app.notes") }}
                    <textarea v-model="form.notes" class="rounded border px-3 py-2" rows="3" />
                </label>

                <button
                    type="submit"
                    class="rounded bg-cyan-600 px-4 py-2 text-sm font-semibold text-white"
                    :disabled="form.processing"
                >
                    {{ $t("app.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
