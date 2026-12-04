<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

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

function unmatchLine(itemId: number): void {
    useForm({ item_id: itemId }).post(
        `/businesses/${props.business.id}/cash-accounts/${props.account.id}/statements/${props.statement.id}/unmatch`,
    );
}

function addLine(): void {
    addForm.post(
        `/businesses/${props.business.id}/cash-accounts/${props.account.id}/statements/${props.statement.id}/items`,
    );
}

function complete(): void {
    useForm({}).post(
        `/businesses/${props.business.id}/cash-accounts/${props.account.id}/statements/${props.statement.id}/complete`,
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-4xl flex-col gap-6">
            <div>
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

            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b text-start">
                        <th class="p-2 text-start">{{ $t("bank_statements.date") }}</th>
                        <th class="p-2 text-start">{{ $t("bank_statements.reference") }}</th>
                        <th class="p-2 text-start">{{ $t("bank_statements.description") }}</th>
                        <th class="p-2 text-end">{{ $t("bank_statements.amount") }}</th>
                        <th class="p-2 text-start">{{ $t("bank_statements.status") }}</th>
                        <th class="p-2 text-start"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="item in props.items" :key="item.id" class="border-b">
                        <td class="p-2">{{ item.occurred_on }}</td>
                        <td class="p-2">{{ item.reference ?? "—" }}</td>
                        <td class="p-2">{{ item.description ?? "—" }}</td>
                        <td class="p-2 text-end">{{ item.amount }}</td>
                        <td class="p-2">
                            {{
                                item.match
                                    ? $t("bank_statements.matched")
                                    : $t("bank_statements.unmatched")
                            }}
                        </td>
                        <td class="p-2">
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

            <div v-if="props.selectedItemId !== null && props.statement.status === 'draft'">
                <h2 class="font-semibold">{{ $t("bank_statements.candidates") }}</h2>
                <p v-if="props.candidates.length === 0" class="mt-1 text-sm text-slate-500">
                    {{ $t("bank_statements.no_candidates") }}
                </p>
                <ul v-else class="mt-2 flex flex-col gap-2">
                    <li
                        v-for="candidate in props.candidates"
                        :key="candidate.id"
                        class="flex items-center justify-between rounded border p-3 text-sm"
                    >
                        <span>
                            {{ candidate.movement_number }} · {{ candidate.transaction_at }} ·
                            {{ candidate.signed_amount }} ·
                            {{ candidate.external_reference ?? candidate.movement_type }}
                        </span>
                        <button
                            v-if="props.canManage"
                            type="button"
                            class="rounded bg-cyan-600 px-3 py-1 text-sm font-semibold text-white"
                            @click="matchLine(props.selectedItemId as number, candidate.id)"
                        >
                            {{ $t("bank_statements.match") }}
                        </button>
                    </li>
                </ul>
            </div>

            <form
                v-if="props.canManage && props.statement.status === 'draft'"
                class="flex flex-col gap-4 rounded border p-4"
                @submit.prevent="addLine"
            >
                <h2 class="font-semibold">{{ $t("bank_statements.add_line") }}</h2>
                <div class="flex flex-wrap gap-3">
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("bank_statements.date") }}
                        <input
                            v-model="addForm.occurred_on"
                            type="date"
                            class="rounded border px-3 py-2"
                        />
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("bank_statements.reference") }}
                        <input
                            v-model="addForm.reference"
                            type="text"
                            class="rounded border px-3 py-2"
                        />
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("bank_statements.description") }}
                        <input
                            v-model="addForm.description"
                            type="text"
                            class="rounded border px-3 py-2"
                        />
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("bank_statements.amount") }}
                        <input
                            v-model="addForm.amount"
                            type="number"
                            step="0.0001"
                            class="rounded border px-3 py-2"
                        />
                    </label>
                </div>
                <span v-if="addForm.errors.amount" class="text-sm text-red-600">
                    {{ addForm.errors.amount }}
                </span>
                <button
                    type="submit"
                    class="w-fit rounded bg-cyan-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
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
                    class="rounded bg-cyan-600 px-4 py-2 text-sm font-semibold text-white"
                    @click="complete"
                >
                    {{ $t("bank_statements.complete") }}
                </button>
            </div>
        </div>
    </AppLayout>
</template>
