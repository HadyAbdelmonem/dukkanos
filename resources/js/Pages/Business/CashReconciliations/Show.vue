<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import LinkedRecords from "../../../components/LinkedRecords.vue";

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
    linkedRecords: LinkedRecordNode | null;
}>();

const matchForm = useForm({
    movement_id: 0,
    statement_reference: "",
});

function approve(): void {
    useForm({}).post(
        `/businesses/${props.business.id}/cash-accounts/${props.account.id}/reconciliations/${props.reconciliation.id}/approve`,
    );
}

function matchMovement(movementId: number): void {
    matchForm.movement_id = movementId;
    matchForm.post(
        `/businesses/${props.business.id}/cash-accounts/${props.account.id}/reconciliations/${props.reconciliation.id}/match`,
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div>
                <h1 class="text-2xl font-bold">{{ $t("statements.reconciliation") }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ props.reconciliation.reconciliation_date }}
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
                <p class="mt-1 text-sm text-slate-500">{{ props.reconciliation.status }}</p>
                <button
                    v-if="props.reconciliation.status === 'draft'"
                    type="button"
                    class="mt-3 rounded bg-cyan-600 px-4 py-2 text-sm font-semibold text-white"
                    @click="approve"
                >
                    {{ $t("statements.approve") }}
                </button>
            </div>

            <ul class="flex flex-col gap-3">
                <li
                    v-for="movement in props.movements"
                    :key="movement.id"
                    class="rounded border p-4"
                >
                    <p class="text-sm font-semibold">
                        {{ movement.movement_number }} — {{ movement.signed_amount }}
                        {{ props.account.currency }}
                    </p>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ movement.movement_type }} — {{ movement.transaction_at }}
                    </p>
                    <p v-if="props.matched[movement.id]" class="mt-1 text-sm text-emerald-700">
                        {{ $t("statements.match") }}: {{ props.matched[movement.id] }}
                    </p>
                    <form
                        v-else-if="props.reconciliation.status === 'draft'"
                        class="mt-2 flex gap-2"
                        @submit.prevent="matchMovement(movement.id)"
                    >
                        <input
                            v-model="matchForm.statement_reference"
                            type="text"
                            class="rounded border px-3 py-2 text-sm"
                            :placeholder="$t('statements.statement_reference')"
                        />
                        <button
                            type="submit"
                            class="rounded bg-cyan-600 px-3 py-2 text-sm font-semibold text-white"
                        >
                            {{ $t("statements.match") }}
                        </button>
                    </form>
                </li>
            </ul>
        </div>
        <LinkedRecords v-if="props.linkedRecords" :records="props.linkedRecords" />
    </AppLayout>
</template>
