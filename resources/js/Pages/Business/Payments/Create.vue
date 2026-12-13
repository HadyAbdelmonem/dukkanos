<script setup lang="ts">
import { computed, watch } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import FieldError from "../../../Components/FieldError.vue";
import SearchSelect from "../../../Components/SearchSelect.vue";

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
    customers: { id: number; name: string }[];
    suppliers: { id: number; name: string }[];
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
    branches?: { id: number; name_ar: string }[];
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
function methodRequiresReference(id: number | ""): boolean {
    return props.methods.find((item) => item.id === id)?.requires_reference === true;
}

const form = useForm({
    payment_type: props.prefill.payment_type,
    party_type: props.prefill.party_type ?? "",
    party_id: props.prefill.party_id !== null ? String(props.prefill.party_id) : "",
    total_amount: "",
    payment_date: new Date().toISOString().slice(0, 10),
    branch_id: "" as number | "",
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

// The party is picked from a list, not typed by id: the
// options follow the chosen party type (customers or
// suppliers). Changing the type clears the picked party.
const partyOptions = computed(() =>
    (form.party_type === "supplier" ? props.suppliers : props.customers).map((party) => ({
        id: String(party.id),
        label: party.name,
    })),
);

function onPartyTypeChange(): void {
    form.party_id = "";
    form.allocations = [];
}

// Batch D: changing the party reloads that party's outstanding
// documents server-side, so allocations always match the party.
function onPartyChange(): void {
    if (form.party_type === "" || form.party_id === "") {
        form.allocations = [];
        return;
    }
    router.get(
        `/businesses/${props.business.id}/payments/create`,
        { party_type: form.party_type, party_id: form.party_id, payment_type: form.payment_type },
        { only: ["allocatableDocuments"], preserveState: true, preserveScroll: true },
    );
}

watch(
    () => props.allocatableDocuments,
    (documents) => {
        const entered = new Map(
            form.allocations.map((row) => [
                `${row.allocatable_type}-${row.allocatable_id}`,
                row.allocated_amount,
            ]),
        );
        form.allocations = documents.map((document) => ({
            allocatable_type: document.type,
            allocatable_id: document.id,
            allocated_amount: entered.get(`${document.type}-${document.id}`) ?? "",
        }));
    },
);

// Explained live totals: splits vs total, allocated vs the
// unallocated remainder that stays as party credit.
const splitsTotal = computed(() =>
    form.splits.reduce((sum, split) => sum + (Number(split.amount) || 0), 0),
);
const splitsDifference = computed(() => (Number(form.total_amount) || 0) - splitsTotal.value);
const allocatedTotal = computed(() =>
    form.allocations.reduce((sum, row) => sum + (Number(row.allocated_amount) || 0), 0),
);
const unallocatedTotal = computed(() => (Number(form.total_amount) || 0) - allocatedTotal.value);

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
        branch_id: data.branch_id === "" ? null : Number(data.branch_id),
        payment_date: data.payment_date === "" ? null : data.payment_date,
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
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("payments.create_payment") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                novalidate
                @submit.prevent="submit"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="payment_type" class="block text-sm font-medium text-slate-700">
                            {{ $t("payments.payment_type") }}
                        </label>
                        <select
                            id="payment_type"
                            v-model="form.payment_type"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="receipt">{{ $t("payments.receipt") }}</option>
                            <option value="payment">{{ $t("payments.payment") }}</option>
                        </select>
                        <FieldError :message="form.errors.payment_type" />
                    </div>

                    <div>
                        <label for="party_type" class="block text-sm font-medium text-slate-700">
                            {{ $t("withholding.party") }}
                        </label>
                        <select
                            id="party_type"
                            v-model="form.party_type"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            @change="onPartyTypeChange"
                        >
                            <option value="">—</option>
                            <option value="customer">{{ $t("parties.customer") }}</option>
                            <option value="supplier">{{ $t("parties.supplier") }}</option>
                        </select>
                        <FieldError :message="form.errors.party_type" />
                    </div>

                    <div>
                        <label for="party_id" class="block text-sm font-medium text-slate-700">
                            {{
                                form.party_type === "supplier"
                                    ? $t("parties.supplier")
                                    : $t("parties.customer")
                            }}
                        </label>
                        <SearchSelect
                            id="party_id"
                            v-model="form.party_id"
                            :options="partyOptions"
                            :disabled="form.party_type === ''"
                            class="mt-1"
                            @update:model-value="onPartyChange"
                        />
                        <FieldError :message="form.errors.party_id" />
                    </div>

                    <div>
                        <label for="payment_date" class="block text-sm font-medium text-slate-700">
                            {{ $t("payments.payment_date") }}
                        </label>
                        <input
                            id="payment_date"
                            v-model="form.payment_date"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <FieldError :message="form.errors.payment_date" />
                    </div>

                    <div v-if="(props.branches ?? []).length > 0">
                        <label for="branch_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("payments.branch") }}
                        </label>
                        <select
                            id="branch_id"
                            v-model="form.branch_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">—</option>
                            <option
                                v-for="branch in props.branches"
                                :key="branch.id"
                                :value="branch.id"
                            >
                                {{ branch.name_ar }}
                            </option>
                        </select>
                        <FieldError :message="form.errors.branch_id" />
                    </div>

                    <div>
                        <label for="total_amount" class="block text-sm font-medium text-slate-700">
                            {{ $t("payments.total_amount") }}
                        </label>
                        <input
                            id="total_amount"
                            v-model="form.total_amount"
                            type="number"
                            step="0.01"
                            min="0.01"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <div v-if="form.errors.total_amount" class="mt-1 text-sm text-red-600">
                            {{ form.errors.total_amount }}
                        </div>
                    </div>

                    <div>
                        <label for="currency" class="block text-sm font-medium text-slate-700">
                            {{ $t("payments.currency") }}
                        </label>
                        <select
                            id="currency"
                            v-model="form.currency"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option
                                v-for="currency in props.currencies"
                                :key="currency.code"
                                :value="currency.code"
                            >
                                {{ currency.code }} — {{ currency.name_ar }}
                            </option>
                        </select>
                        <div v-if="form.errors.currency" class="mt-1 text-sm text-red-600">
                            {{ form.errors.currency }}
                        </div>
                    </div>
                </div>

                <fieldset class="flex flex-col gap-3 rounded-xl border border-slate-200 px-4 py-3">
                    <legend class="text-sm font-medium text-slate-700">
                        {{ $t("payments.splits") }}
                    </legend>
                    <div
                        v-for="(split, index) in form.splits"
                        :key="index"
                        class="flex flex-col gap-3 rounded-xl border border-slate-200 px-4 py-3"
                    >
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label class="block text-sm font-medium text-slate-700">
                                    {{ $t("payment_methods.method") }}
                                </label>
                                <select
                                    v-model="split.payment_method_id"
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                >
                                    <option value="">—</option>
                                    <option
                                        v-for="method in props.methods"
                                        :key="method.id"
                                        :value="method.id"
                                    >
                                        {{ method.name_ar }} / {{ method.name_en }}
                                    </option>
                                </select>
                                <FieldError
                                    :message="form.errors[`splits.${index}.payment_method_id`]"
                                />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700">
                                    {{ $t("expenses.cash_account") }}
                                </label>
                                <select
                                    v-model="split.cash_account_id"
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                >
                                    <option value="">—</option>
                                    <option
                                        v-for="account in props.accounts"
                                        :key="account.id"
                                        :value="account.id"
                                    >
                                        {{ account.name_ar }} / {{ account.name_en }} ({{
                                            account.currency
                                        }})
                                    </option>
                                </select>
                                <FieldError
                                    :message="form.errors[`splits.${index}.cash_account_id`]"
                                />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700">
                                    {{ $t("expenses.amount") }}
                                </label>
                                <input
                                    v-model="split.amount"
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    required
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                                <FieldError :message="form.errors[`splits.${index}.amount`]" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700">
                                    {{ $t("sales.operation_reference")
                                    }}<span v-if="methodRequiresReference(split.payment_method_id)">
                                        *</span
                                    >
                                </label>
                                <input
                                    v-model="split.external_reference"
                                    type="text"
                                    :required="methodRequiresReference(split.payment_method_id)"
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                                <FieldError
                                    :message="form.errors[`splits.${index}.external_reference`]"
                                />
                            </div>
                        </div>
                        <button
                            v-if="form.splits.length > 1"
                            type="button"
                            class="self-start rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                            @click="removeSplit(index)"
                        >
                            {{ $t("app.actions.remove") }}
                        </button>
                    </div>
                    <p class="text-sm text-slate-600">
                        {{ $t("payments.splits_total") }}: {{ splitsTotal.toFixed(2) }} ·
                        {{ $t("payments.total_amount") }}: {{ form.total_amount || "0" }} ·
                        {{ $t("payments.splits_difference") }}:
                        <span :class="splitsDifference !== 0 ? 'font-semibold text-red-600' : ''">
                            {{ splitsDifference.toFixed(2) }}
                        </span>
                    </p>
                    <button
                        type="button"
                        class="self-start rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="addSplit"
                    >
                        {{ $t("app.actions.add_line") }}
                    </button>
                </fieldset>

                <fieldset
                    v-if="props.allocatableDocuments.length > 0"
                    class="flex flex-col gap-3 rounded-xl border border-slate-200 px-4 py-3"
                >
                    <legend class="text-sm font-medium text-slate-700">
                        {{ $t("payments.allocations") }}
                    </legend>
                    <div
                        v-for="(document, index) in props.allocatableDocuments"
                        :key="`${document.type}-${document.id}`"
                        class="flex flex-col gap-2 border-b border-slate-100 pb-3 last:border-0 last:pb-0 sm:flex-row sm:items-center"
                    >
                        <span class="text-sm font-medium">{{ document.document_number }}</span>
                        <span class="text-sm text-slate-500">
                            {{ $t("payments.outstanding_amount") }}: {{ document.outstanding }}
                        </span>
                        <input
                            v-model="form.allocations[index].allocated_amount"
                            type="number"
                            step="0.01"
                            min="0"
                            :placeholder="$t('payments.allocated_amount')"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm sm:flex-1"
                        />
                        <FieldError
                            :message="form.errors[`allocations.${index}.allocated_amount`]"
                        />
                    </div>
                    <p class="text-sm text-slate-600">
                        {{ $t("payments.allocated_total") }}: {{ allocatedTotal.toFixed(2) }} ·
                        {{ $t("payments.unallocated_total") }}: {{ unallocatedTotal.toFixed(2) }}
                    </p>
                    <FieldError :message="form.errors.allocations" />
                </fieldset>
                <div v-if="form.errors.splits" class="text-sm text-red-600">
                    {{ form.errors.splits }}
                </div>

                <fieldset
                    v-if="props.withholdingRules.length > 0"
                    class="flex flex-col gap-4 rounded-xl border border-slate-200 px-4 py-3"
                >
                    <legend class="text-sm font-medium text-slate-700">
                        {{ $t("withholding.title") }}
                    </legend>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label
                                for="withholding_rule_id"
                                class="block text-sm font-medium text-slate-700"
                            >
                                {{ $t("withholding.rules") }}
                            </label>
                            <select
                                id="withholding_rule_id"
                                v-model="form.withholding.rule_id"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option value="">—</option>
                                <option
                                    v-for="rule in props.withholdingRules"
                                    :key="rule.id"
                                    :value="rule.id"
                                >
                                    {{ $t(`withholding.category_${rule.category}`) }} —
                                    {{ rule.rate }}% ({{ rule.effective_from }})
                                </option>
                            </select>
                            <FieldError :message="form.errors['withholding.rule_id']" />
                        </div>
                        <div>
                            <label
                                for="withholding_base_amount"
                                class="block text-sm font-medium text-slate-700"
                            >
                                {{ $t("withholding.base_amount") }}
                            </label>
                            <input
                                id="withholding_base_amount"
                                v-model="form.withholding.base_amount"
                                type="number"
                                step="0.01"
                                min="0"
                                :placeholder="$t('withholding.base_amount')"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                            <FieldError :message="form.errors['withholding.base_amount']" />
                        </div>
                    </div>
                    <div v-if="form.errors.withholding" class="text-sm text-red-600">
                        {{ form.errors.withholding }}
                    </div>
                </fieldset>

                <div>
                    <label for="notes" class="block text-sm font-medium text-slate-700">
                        {{ $t("payments.notes") }}
                    </label>
                    <input
                        id="notes"
                        v-model="form.notes"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <FieldError :message="form.errors.notes" />
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("app.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
