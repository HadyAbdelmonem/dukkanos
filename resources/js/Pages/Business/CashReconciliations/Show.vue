<script setup lang="ts">
import { reactive } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import LinkedRecords from "../../../components/LinkedRecords.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// A reconciliation (F5.9, E5.17): the
// expected vs counted closing, the
// variance, the movements with their
// manual match state, and the approve
// button. Matching is manual, one
// movement at a time, by reference.
interface MovementRow {
    id: number;
    movement_number: string;
    direction: string;
    signed_amount: string;
    movement_type: string;
    source_number: string | null;
    transaction_at: string;
}

interface LinkedRecordLink {
    type: string;
    id: number | string;
    label: string;
    number: string | null;
    status: string;
    url: string | null;
    amount: string | null;
}

interface LinkedRecordNode extends LinkedRecordLink {
    links: LinkedRecordLink[];
}

const props = defineProps<{
    business: { id: number; name: string };
    account: { id: number; name_ar: string; name_en: string; currency: string };
    reconciliation: {
        id: number;
        reconciliation_date: string;
        expected_closing: string;
        counted_closing: string;
        variance: string;
        status: string;
    };
    movements: MovementRow[];
    matched: Record<number, string>;
    canReconcile: boolean;
    linkedRecords: LinkedRecordNode | null;
}>();

// One statement reference PER movement (Batch C) — the backend
// stores a reference per match, so the form state does too.
const references = reactive<Record<number, string>>({});
const matchForm = useForm({
    movement_id: 0,
    statement_reference: "",
});
const approveForm = useForm({});

function approve(): void {
    approveForm.post(
        `/businesses/${props.business.id}/cash-accounts/${props.account.id}/reconciliations/${props.reconciliation.id}/approve`,
    );
}

function matchMovement(movementId: number): void {
    matchForm.movement_id = movementId;
    matchForm.statement_reference = references[movementId] ?? "";
    matchForm.post(
        `/businesses/${props.business.id}/cash-accounts/${props.account.id}/reconciliations/${props.reconciliation.id}/match`,
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("statements.reconciliation") }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $date(props.reconciliation.reconciliation_date) }}
                </p>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t("statements.expected_closing") }}:
                    {{ props.reconciliation.expected_closing }}
                </p>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t("statements.counted_closing") }}:
                    {{ props.reconciliation.counted_closing }}
                </p>
                <p class="mt-1 text-sm font-semibold">
                    {{ $t("statements.variance") }}: {{ props.reconciliation.variance }}
                </p>
                <p class="mt-1">
                    <span
                        class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                    >
                        {{ $t(`statements.statuses.${props.reconciliation.status}`) }}
                    </span>
                </p>
                <button
                    v-if="props.reconciliation.status === 'draft' && props.canReconcile"
                    type="button"
                    :disabled="approveForm.processing"
                    class="mt-3 rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    @click="approve"
                >
                    {{ $t("statements.approve") }}
                </button>
                <p
                    v-for="(error, key) in approveForm.errors"
                    :key="key"
                    class="mt-1 text-sm text-red-600"
                >
                    {{ error }}
                </p>
            </div>

            <EmptyState
                v-if="props.movements.length === 0"
                :title="$t('statements.no_movements')"
                message=""
            />
            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="movement in props.movements"
                    :key="movement.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <p class="text-sm font-semibold">
                        {{ movement.movement_number }} — {{ movement.signed_amount }}
                        {{ props.account.currency }}
                    </p>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ movement.movement_type }} — {{ $datetime(movement.transaction_at) }}
                    </p>
                    <p v-if="props.matched[movement.id]" class="mt-1 text-sm text-emerald-700">
                        {{ $t("statements.match") }}: {{ props.matched[movement.id] }}
                    </p>
                    <form
                        v-else-if="props.reconciliation.status === 'draft' && props.canReconcile"
                        class="mt-2 flex flex-wrap items-end gap-2"
                        @submit.prevent="matchMovement(movement.id)"
                    >
                        <label class="block min-w-44 flex-1 text-sm font-medium text-slate-700">
                            {{ $t("statements.statement_reference") }}
                            <input
                                v-model="references[movement.id]"
                                type="text"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                :placeholder="$t('statements.statement_reference')"
                            />
                        </label>
                        <button
                            type="submit"
                            :disabled="matchForm.processing"
                            class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                        >
                            {{ $t("statements.match") }}
                        </button>
                        <span
                            v-if="
                                matchForm.movement_id === movement.id &&
                                matchForm.errors.statement_reference
                            "
                            class="w-full text-sm text-red-600"
                        >
                            {{ matchForm.errors.statement_reference }}
                        </span>
                        <span
                            v-if="
                                matchForm.movement_id === movement.id &&
                                matchForm.errors.movement_id
                            "
                            class="w-full text-sm text-red-600"
                        >
                            {{ matchForm.errors.movement_id }}
                        </span>
                    </form>
                </li>
            </ul>
        </div>
        <LinkedRecords v-if="props.linkedRecords" :records="props.linkedRecords" />
    </AppLayout>
</template>
