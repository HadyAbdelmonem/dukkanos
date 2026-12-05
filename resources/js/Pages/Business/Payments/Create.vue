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
        currency: string;
    }[];
    currencies: { code: string; name_ar: string; name_en: string; symbol: string }[];
    baseCurrency: string;
    prefill: {
        payment_type: string;
        party_type: string | null;
        party_id: number | null;
        allocatable_type: string | null;
        allocatable_id: number | null;
    };
    allocatableDocuments: {
        type: string;
        id: number | string;
        document_number: string;
        total: string;
        outstanding: string;
    }[];
    withholdingRules: {
        id: number;
        category: string;
        rate: string;
        effective_from: string;
        effective_to: string | null;
        minimum_amount: string;
    }[];
}>();

interface SplitRow {
    payment_method_id: number | "";
    cash_account_id: number | "";
    amount: string;
    external_reference: string;
}

// F7.4: the invoice show page opens this
// form pre-filled (a supplier payment
// against one invoice). Each outstanding
// document gets an allocation row; the
// prefilled one defaults to its full
// outstanding amount.
const form = useForm({
    payment_type: props.prefill.payment_type,
    party_type: props.prefill.party_type ?? "",
    party_id: props.prefill.party_id !== null ? String(props.prefill.party_id) : "",
    total_amount: "",
    currency: props.baseCurrency,
    notes: "",
    idempotency_key: crypto.randomUUID(),
    splits: [
        { payment_method_id: "", cash_account_id: "", amount: "", external_reference: "" },
    ] as SplitRow[],
    allocations: props.allocatableDocuments.map((document) => ({
        allocatable_type: document.type,
        allocatable_id: document.id,
        allocated_amount:
            props.prefill.allocatable_type === document.type &&
            props.prefill.allocatable_id !== null &&
            String(props.prefill.allocatable_id) === String(document.id)
                ? document.outstanding
                : "",
    })),
    withholding: {
        rule_id: "" as number | "",
        base_amount: "",
    },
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
        allocations: data.allocations.filter(
            (allocation) =>
                allocation.allocated_amount !== "" && Number(allocation.allocated_amount) > 0,
        ),
        withholding:
            data.withholding.rule_id === ""
                ? null
                : {
                      rule_id: Number(data.withholding.rule_id),
                      base_amount:
                          data.withholding.base_amount === "" ? null : data.withholding.base_amount,
                  },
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

            <label>
                {{ $t("payments.currency") }}
                <select v-model="form.currency">
                    <option
                        v-for="currency in props.currencies"
                        :key="currency.code"
                        :value="currency.code"
                    >
                        {{ currency.code }} — {{ currency.name_ar }}
                    </option>
                </select>
            </label>
            <div v-if="form.errors.currency">{{ form.errors.currency }}</div>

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
                            {{ account.name_ar }} / {{ account.name_en }} ({{ account.currency }})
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

            <fieldset v-if="props.allocatableDocuments.length > 0">
                <legend>{{ $t("payments.allocations") }}</legend>
                <div
                    v-for="(document, index) in props.allocatableDocuments"
                    :key="`${document.type}-${document.id}`"
                >
                    <span>{{ document.document_number }}</span>
                    <span>{{ $t("payments.outstanding_amount") }}: {{ document.outstanding }}</span>
                    <input
                        v-model="form.allocations[index].allocated_amount"
                        type="number"
                        step="0.01"
                        min="0"
                        :placeholder="$t('payments.allocated_amount')"
                    />
                </div>
            </fieldset>
            <div v-if="form.errors.splits">{{ form.errors.splits }}</div>

            <fieldset v-if="props.withholdingRules.length > 0">
                <legend>{{ $t("withholding.title") }}</legend>
                <label>
                    {{ $t("withholding.rules") }}
                    <select v-model="form.withholding.rule_id">
                        <option value="">—</option>
                        <option
                            v-for="rule in props.withholdingRules"
                            :key="rule.id"
                            :value="rule.id"
                        >
                            {{ $t(`withholding.category_${rule.category}`) }} — {{ rule.rate }}% ({{
                                rule.effective_from
                            }})
                        </option>
                    </select>
                </label>
                <label>
                    {{ $t("withholding.base_amount") }}
                    <input
                        v-model="form.withholding.base_amount"
                        type="number"
                        step="0.01"
                        min="0"
                        :placeholder="$t('withholding.base_amount')"
                    />
                </label>
                <div v-if="form.errors.withholding">{{ form.errors.withholding }}</div>
            </fieldset>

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
