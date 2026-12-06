<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../../Layouts/AppLayout.vue";

interface Revaluation {
    id: number;
    revalued_at: string;
    currency: string;
    rate: string;
    status: string;
    journal_entry_id: number | null;
    journal_document_number: string | null;
    reversal_journal_entry_id: number | null;
    reversal_document_number: string | null;
    reversed_at: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    baseCurrency: string;
    revaluations: Revaluation[];
    today: string;
}>();

const form = useForm({
    revalued_at: props.today,
});

const reverseForm = useForm({});

function reverse(id: number): void {
    reverseForm.patch(`/businesses/${props.business.id}/fx-revaluations/${id}/reverse`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("fx.revaluations_title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $t("fx.revaluations_subtitle") }}</p>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t("fx.base_currency") }}: <strong>{{ props.baseCurrency }}</strong>
                </p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("fx.run_revaluation") }}</h2>
                <form
                    class="mt-4 flex flex-col gap-4"
                    @submit.prevent="form.post(`/businesses/${props.business.id}/fx-revaluations`)"
                >
                    <div>
                        <label
                            for="fx_revalued_at"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("fx.revaluation_date") }}
                        </label>
                        <input
                            id="fx_revalued_at"
                            v-model="form.revalued_at"
                            type="date"
                            :max="props.today"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("fx.run_revaluation") }}
                    </button>
                </form>
                <p v-if="form.errors.revalued_at" class="mt-2 text-sm text-red-600">
                    {{ form.errors.revalued_at }}
                </p>
            </div>

            <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("fx.revaluation_date") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("fx.currency") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("fx.rate") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("fx.journal") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("fx.reversal") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("fx.posted") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="revaluation in props.revaluations"
                            :key="revaluation.id"
                            class="border-b border-slate-100 last:border-0"
                        >
                            <td class="px-4 py-2">{{ revaluation.revalued_at }}</td>
                            <td class="px-4 py-2">{{ revaluation.currency }}</td>
                            <td class="px-4 py-2">{{ revaluation.rate }}</td>
                            <td class="px-4 py-2">
                                <a
                                    v-if="
                                        revaluation.journal_entry_id &&
                                        revaluation.journal_document_number
                                    "
                                    :href="`/businesses/${props.business.id}/accounting/journals/${revaluation.journal_entry_id}`"
                                    class="font-medium text-cyan-700 hover:underline"
                                >
                                    {{ revaluation.journal_document_number }}
                                </a>
                                <span v-else>—</span>
                            </td>
                            <td class="px-4 py-2">
                                <a
                                    v-if="
                                        revaluation.reversal_journal_entry_id &&
                                        revaluation.reversal_document_number
                                    "
                                    :href="`/businesses/${props.business.id}/accounting/journals/${revaluation.reversal_journal_entry_id}`"
                                    class="font-medium text-cyan-700 hover:underline"
                                >
                                    {{ revaluation.reversal_document_number }}
                                </a>
                                <span v-else>—</span>
                            </td>
                            <td class="px-4 py-2">
                                {{
                                    revaluation.status === "reversed"
                                        ? $t("fx.reversed")
                                        : $t("fx.posted")
                                }}
                                <span v-if="revaluation.reversed_at"
                                    >({{ revaluation.reversed_at }})</span
                                >
                            </td>
                            <td class="px-4 py-2">
                                <button
                                    v-if="revaluation.status === 'posted'"
                                    type="button"
                                    class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                                    @click="reverse(revaluation.id)"
                                >
                                    {{ $t("fx.reverse") }}
                                </button>
                            </td>
                        </tr>
                        <tr v-if="props.revaluations.length === 0">
                            <td class="px-4 py-2 text-slate-500" colspan="7">
                                {{ $t("fx.no_revaluations") }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
