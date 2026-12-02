<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Record a payment / receipt (F5.6): type,
// party, total, one split per method/account.
// The splits must sum to the total exactly;
// an overpayment stays as explicit
// unapplied credit (E5.4).
const props = defineProps<{
    business: { id: number; name: string };
    methods: {
        id: number;
        code: string;
        name_ar: string;
        name_en: string;
        requires_reference: boolean;
        split_eligible: boolean;
        is_manual_entry: boolean;
    }[];
    accounts: {
        id: number;
        name_ar: string;
        name_en: string;
        type: string;
        branch_id: number | null;
    }[];
}>();

interface SplitRow {
    payment_method_id: number | "";
    cash_account_id: number | "";
    amount: string;
    external_reference: string;
}

const form = useForm({
    payment_type: "receipt",
    party_type: "",
    party_id: "",
    total_amount: "",
    notes: "",
    idempotency_key: crypto.randomUUID(),
    splits: [
        { payment_method_id: "", cash_account_id: "", amount: "", external_reference: "" },
    ] as SplitRow[],
    allocations: [] as never[],
});

function addSplit(): void {
    form.splits.push({
        payment_method_id: "",
        cash_account_id: "",
        amount: "",
        external_reference: "",
    });
}

function removeSplit(index: number): void {
    form.splits.splice(index, 1);
}

function submit(): void {
    form.transform((data) => ({
        ...data,
        party_type: data.party_type === "" ? null : data.party_type,
        party_id: data.party_id === "" ? null : Number(data.party_id),
        splits: data.splits.map((split) => ({
            payment_method_id: Number(split.payment_method_id),
            cash_account_id: Number(split.cash_account_id),
            amount: split.amount,
            external_reference: split.external_reference === "" ? null : split.external_reference,
        })),
    })).post(`/businesses/${props.business.id}/payments`);
}
</script>

<template>
    <AppLayout>
        <h1>{{ $t("payments.create_payment") }}</h1>

        <form @submit.prevent="submit">
            <label>
                {{ $t("payments.payment_type") }}
                <select v-model="form.payment_type">
                    <option value="receipt">{{ $t("payments.receipt") }}</option>
                    <option value="payment">{{ $t("payments.payment") }}</option>
                </select>
            </label>

            <label>
                {{ $t("parties.customer") }}
                <input v-model="form.party_id" type="number" min="1" />
            </label>

            <label>
                {{ $t("payments.total_amount") }}
                <input v-model="form.total_amount" type="number" step="0.01" min="0.01" required />
            </label>
            <div v-if="form.errors.total_amount">{{ form.errors.total_amount }}</div>

            <fieldset>
                <legend>{{ $t("payments.splits") }}</legend>
                <div v-for="(split, index) in form.splits" :key="index">
                    <select v-model="split.payment_method_id">
                        <option value="">—</option>
                        <option v-for="method in props.methods" :key="method.id" :value="method.id">
                            {{ method.name_ar }} / {{ method.name_en }}
                        </option>
                    </select>
                    <select v-model="split.cash_account_id">
                        <option value="">—</option>
                        <option
                            v-for="account in props.accounts"
                            :key="account.id"
                            :value="account.id"
                        >
                            {{ account.name_ar }} / {{ account.name_en }}
                        </option>
                    </select>
                    <input v-model="split.amount" type="number" step="0.01" min="0.01" required />
                    <input v-model="split.external_reference" type="text" />
                    <button v-if="form.splits.length > 1" type="button" @click="removeSplit(index)">
                        {{ $t("app.actions.remove") }}
                    </button>
                </div>
                <button type="button" @click="addSplit">{{ $t("app.actions.add_line") }}</button>
            </fieldset>
            <div v-if="form.errors.splits">{{ form.errors.splits }}</div>

            <label>
                {{ $t("payments.notes") }}
                <input v-model="form.notes" type="text" />
            </label>

            <button type="submit" :disabled="form.processing">
                {{ $t("app.save") }}
            </button>
        </form>
    </AppLayout>
</template>
