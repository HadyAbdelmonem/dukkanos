<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Import a bank/wallet statement from CSV
// (F11.4, D1): header date,reference,
// description,amount; the stated closing
// must equal opening + the lines.
const props = defineProps<{
    business: { id: number; name: string };
    account: { id: number; name_ar: string; name_en: string; currency: string };
}>();

const form = useForm({
    period_from: "",
    period_to: "",
    opening_balance: "",
    closing_balance: "",
    file: null as File | null,
});

function submit(): void {
    form.post(`/businesses/${props.business.id}/cash-accounts/${props.account.id}/statements`, {
        forceFormData: true,
    });
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("bank_statements.import") }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ props.account.name_ar }} / {{ props.account.name_en }}
                </p>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="submit"
            >
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("bank_statements.period_from") }}
                    <input
                        v-model="form.period_from"
                        type="date"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span v-if="form.errors.period_from" class="mt-1 block text-sm text-red-600">
                        {{ form.errors.period_from }}
                    </span>
                </label>

                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("bank_statements.period_to") }}
                    <input
                        v-model="form.period_to"
                        type="date"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span v-if="form.errors.period_to" class="mt-1 block text-sm text-red-600">
                        {{ form.errors.period_to }}
                    </span>
                </label>

                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("bank_statements.opening_balance") }}
                    <input
                        v-model="form.opening_balance"
                        type="number"
                        step="0.0001"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span
                        v-if="form.errors.opening_balance"
                        class="mt-1 block text-sm text-red-600"
                    >
                        {{ form.errors.opening_balance }}
                    </span>
                </label>

                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("bank_statements.closing_balance") }}
                    <input
                        v-model="form.closing_balance"
                        type="number"
                        step="0.0001"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span
                        v-if="form.errors.closing_balance"
                        class="mt-1 block text-sm text-red-600"
                    >
                        {{ form.errors.closing_balance }}
                    </span>
                </label>

                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("bank_statements.file") }}
                    <input
                        type="file"
                        accept=".csv,text/csv,text/plain"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        @change="
                            (event) => {
                                const target = event.target as HTMLInputElement;
                                form.file = target.files?.[0] ?? null;
                            }
                        "
                    />
                    <span v-if="form.errors.file" class="mt-1 block text-sm text-red-600">
                        {{ form.errors.file }}
                    </span>
                </label>

                <button
                    type="submit"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    :disabled="form.processing"
                >
                    {{ $t("bank_statements.upload") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
