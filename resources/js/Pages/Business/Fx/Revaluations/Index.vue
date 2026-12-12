<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../../Layouts/AppLayout.vue";
import EmptyState from "../../../../components/ui/EmptyState.vue";
import FieldError from "../../../../Components/FieldError.vue";
import Pagination from "../../../../Components/Pagination.vue";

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
    revaluations: {
        data: Revaluation[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    filters?: {
        currency: string | null;
        status: string | null;
        date_from: string | null;
        date_to: string | null;
    };
    preview?: {
        date: string;
        rows: {
            currency: string;
            rate: string;
            already_run: boolean;
            lines: { role: string; side: string; amount: string }[];
            total_debit: string;
        }[];
    } | null;
    canManage?: boolean;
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

            <div
                v-if="props.canManage"
                class="rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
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
                        <FieldError :message="form.errors.revalued_at" />
                    </div>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("fx.run_revaluation") }}
                    </button>
                </form>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("fx.preview") }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $t("fx.preview_hint") }}</p>
                <form method="get" class="mt-3 flex flex-wrap items-end gap-3">
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("fx.revaluation_date") }}
                        <input
                            type="date"
                            name="preview_date"
                            :value="props.preview?.date ?? props.today"
                            :max="props.today"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <button
                        type="submit"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("fx.preview") }}
                    </button>
                </form>
                <div v-if="props.preview" class="mt-4 flex flex-col gap-3">
                    <p v-if="props.preview.rows.length === 0" class="text-sm text-slate-500">
                        {{ $t("fx.no_preview_rows") }}
                    </p>
                    <div
                        v-for="row in props.preview.rows"
                        :key="row.currency"
                        class="rounded-lg border border-slate-200 px-3 py-2 text-sm"
                    >
                        <p class="font-medium">
                            {{ row.currency }} · {{ $t("fx.rate") }} {{ row.rate }} ·
                            {{ $t("fx.total_debit") }} {{ row.total_debit }}
                            {{ props.baseCurrency }}
                            <span v-if="row.already_run" class="text-amber-600">
                                ({{ $t("fx.already_run") }})
                            </span>
                        </p>
                        <ul class="mt-1 flex flex-col gap-1 text-slate-600">
                            <li v-for="(line, index) in row.lines" :key="index">
                                {{ line.role }} · {{ $t(`fx.${line.side}`) }} {{ line.amount }}
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

            <form
                method="get"
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("fx.currency") }}
                    <input
                        type="text"
                        name="currency"
                        :value="props.filters?.currency ?? ''"
                        maxlength="3"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("fx.status") }}
                    <select
                        name="status"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("app.all") }}</option>
                        <option value="posted" :selected="props.filters?.status === 'posted'">
                            {{ $t("fx.posted") }}
                        </option>
                        <option value="reversed" :selected="props.filters?.status === 'reversed'">
                            {{ $t("fx.reversed") }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("fx.date_from") }}
                    <input
                        type="date"
                        name="date_from"
                        :value="props.filters?.date_from ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("fx.date_to") }}
                    <input
                        type="date"
                        name="date_to"
                        :value="props.filters?.date_to ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("app.filter") }}
                </button>
                <a
                    :href="`/businesses/${props.business.id}/fx-revaluations`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("fx.clear_filters") }}
                </a>
            </form>

            <EmptyState
                v-if="props.revaluations.data.length === 0"
                :title="$t('fx.no_revaluations')"
            />

            <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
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
                            v-for="revaluation in props.revaluations.data"
                            :key="revaluation.id"
                            class="border-b border-slate-100 last:border-0"
                        >
                            <td class="px-4 py-2">{{ $datetime(revaluation.revalued_at) }}</td>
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
                                    >({{ $datetime(revaluation.reversed_at) }})</span
                                >
                            </td>
                            <td class="px-4 py-2">
                                <button
                                    v-if="revaluation.status === 'posted' && props.canManage"
                                    type="button"
                                    class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                                    @click="reverse(revaluation.id)"
                                >
                                    {{ $t("fx.reverse") }}
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Pagination :links="props.revaluations.links" />
        </div>
    </AppLayout>
</template>
