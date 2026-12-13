<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// One bank/wallet statement (F11.4): its
// lines, their match state, the candidate
// movements for the picked line (listed,
// never pre-selected — D3), the manual
// line form, and completion.
interface StatementItem {
    id: number;
    occurred_on: string;
    reference: string | null;
    description: string | null;
    amount: string;
    match: { cash_account_movement_id: number; matched_at: string } | null;
}

interface Candidate {
    id: number;
    movement_number: string;
    signed_amount: string;
    transaction_at: string;
    movement_type: string;
    external_reference: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    account: { id: number; name_ar: string; name_en: string; currency: string };
    statement: {
        id: number;
        period_from: string;
        period_to: string;
        opening_balance: string;
        closing_balance: string;
        status: string;
        source_filename: string | null;
    };
    items: StatementItem[];
    unmatchedCount: number;
    computedClosing: string;
    candidates: Candidate[];
    selectedItemId: number | null;
    canManage: boolean;
}>();

const addForm = useForm({
    occurred_on: "",
    reference: "",
    description: "",
    amount: "",
});

const matchForm = useForm({
    item_id: 0,
    movement_id: 0,
});

function pickItem(itemId: number): void {
    router.get(
        `/businesses/${props.business.id}/cash-accounts/${props.account.id}/statements/${props.statement.id}`,
        { match_item: itemId },
        { preserveState: true },
    );
}

function matchLine(itemId: number, movementId: number): void {
    matchForm.item_id = itemId;
    matchForm.movement_id = movementId;
    matchForm.post(
        `/businesses/${props.business.id}/cash-accounts/${props.account.id}/statements/${props.statement.id}/match`,
    );
}

const unmatchForm = useForm({ item_id: 0 });
const completeForm = useForm({});

function unmatchLine(itemId: number): void {
    unmatchForm.item_id = itemId;
    unmatchForm.post(
        `/businesses/${props.business.id}/cash-accounts/${props.account.id}/statements/${props.statement.id}/unmatch`,
    );
}

function addLine(): void {
    addForm.post(
        `/businesses/${props.business.id}/cash-accounts/${props.account.id}/statements/${props.statement.id}/items`,
    );
}

function complete(): void {
    completeForm.post(
        `/businesses/${props.business.id}/cash-accounts/${props.account.id}/statements/${props.statement.id}/complete`,
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("bank_statements.title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ props.account.name_ar }} · {{ props.statement.period_from }} —
                    {{ props.statement.period_to }} · {{ $t("bank_statements.status") }}:
                    {{ $t(`bank_statements.${props.statement.status}`) }}
                </p>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t("bank_statements.opening_balance") }}:
                    {{ props.statement.opening_balance }} ·
                    {{ $t("bank_statements.closing_balance") }}:
                    {{ props.statement.closing_balance }} ·
                    {{ $t("bank_statements.computed_closing") }}: {{ props.computedClosing }} ·
                    {{ $t("bank_statements.unmatched") }}: {{ props.unmatchedCount }}
                </p>
            </div>

            <EmptyState
                v-if="props.items.length === 0"
                :title="$t('bank_statements.no_lines')"
                message=""
            />
            <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("bank_statements.date") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("bank_statements.reference") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("bank_statements.description") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("bank_statements.amount") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("bank_statements.status") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="item in props.items"
                            :key="item.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">{{ item.occurred_on }}</td>
                            <td class="px-4 py-2">{{ item.reference ?? "—" }}</td>
                            <td class="px-4 py-2">{{ item.description ?? "—" }}</td>
                            <td class="px-4 py-2">{{ item.amount }}</td>
                            <td class="px-4 py-2">
                                {{
                                    item.match
                                        ? $t("bank_statements.matched")
                                        : $t("bank_statements.unmatched")
                                }}
                            </td>
                            <td class="px-4 py-2">
                                <button
                                    v-if="
                                        props.canManage &&
                                        props.statement.status === 'draft' &&
                                        !item.match
                                    "
                                    type="button"
                                    class="text-sm text-cyan-700"
                                    @click="pickItem(item.id)"
                                >
                                    {{ $t("bank_statements.match") }}
                                </button>
                                <button
                                    v-if="
                                        props.canManage &&
                                        props.statement.status === 'draft' &&
                                        item.match
                                    "
                                    type="button"
                                    class="text-sm text-red-600"
                                    @click="unmatchLine(item.id)"
                                >
                                    {{ $t("bank_statements.unmatch") }}
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div
                v-if="props.selectedItemId !== null && props.statement.status === 'draft'"
                class="rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">{{ $t("bank_statements.candidates") }}</h2>
                <p v-if="props.candidates.length === 0" class="mt-3 text-sm text-slate-500">
                    {{ $t("bank_statements.no_candidates") }}
                </p>
                <ul v-else class="mt-3 flex flex-col gap-2">
                    <li
                        v-for="candidate in props.candidates"
                        :key="candidate.id"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2 text-sm"
                    >
                        <span>
                            {{ candidate.movement_number }} ·
                            {{ $datetime(candidate.transaction_at) }} ·
                            {{ candidate.signed_amount }} ·
                            {{ candidate.external_reference ?? candidate.movement_type }}
                        </span>
                        <button
                            v-if="props.canManage"
                            type="button"
                            class="rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-slate-800"
                            @click="matchLine(props.selectedItemId as number, candidate.id)"
                        >
                            {{ $t("bank_statements.match") }}
                        </button>
                    </li>
                </ul>
                <p
                    v-for="(error, key) in matchForm.errors"
                    :key="key"
                    class="mt-2 text-sm text-red-600"
                >
                    {{ error }}
                </p>
            </div>

            <p v-for="(error, key) in unmatchForm.errors" :key="key" class="text-sm text-red-600">
                {{ error }}
            </p>

            <form
                v-if="props.canManage && props.statement.status === 'draft'"
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="addLine"
            >
                <h2 class="text-base font-semibold">{{ $t("bank_statements.add_line") }}</h2>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("bank_statements.date") }}
                        <input
                            v-model="addForm.occurred_on"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <span
                            v-if="addForm.errors.occurred_on"
                            class="mt-1 block text-sm text-red-600"
                        >
                            {{ addForm.errors.occurred_on }}
                        </span>
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("bank_statements.reference") }}
                        <input
                            v-model="addForm.reference"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <span
                            v-if="addForm.errors.reference"
                            class="mt-1 block text-sm text-red-600"
                        >
                            {{ addForm.errors.reference }}
                        </span>
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("bank_statements.description") }}
                        <input
                            v-model="addForm.description"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <span
                            v-if="addForm.errors.description"
                            class="mt-1 block text-sm text-red-600"
                        >
                            {{ addForm.errors.description }}
                        </span>
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("bank_statements.amount") }}
                        <input
                            v-model="addForm.amount"
                            type="number"
                            step="0.0001"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <span v-if="addForm.errors.amount" class="mt-1 block text-sm text-red-600">
                            {{ addForm.errors.amount }}
                        </span>
                    </label>
                </div>
                <button
                    type="submit"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    :disabled="addForm.processing"
                >
                    {{ $t("bank_statements.add_line") }}
                </button>
            </form>

            <div v-if="props.canManage && props.statement.status === 'draft'">
                <p v-if="props.unmatchedCount > 0" class="text-sm text-slate-500">
                    {{ $t("bank_statements.complete_blocked_unmatched") }}
                </p>
                <p
                    v-else-if="props.computedClosing !== props.statement.closing_balance"
                    class="text-sm text-slate-500"
                >
                    {{ $t("bank_statements.complete_blocked_closing") }}
                </p>
                <button
                    v-else
                    type="button"
                    :disabled="completeForm.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    @click="complete"
                >
                    {{ $t("bank_statements.complete") }}
                </button>
                <p
                    v-for="(error, key) in completeForm.errors"
                    :key="key"
                    class="mt-1 text-sm text-red-600"
                >
                    {{ error }}
                </p>
            </div>
        </div>
    </AppLayout>
</template>
