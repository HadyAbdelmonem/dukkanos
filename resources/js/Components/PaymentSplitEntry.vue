<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import { trans } from "laravel-vue-i18n";
import { money as formatMoneyValue } from "../utils/format";
import {
    accountTypeForMethodCode,
    isValidSplitAmount,
    matchingCashAccount,
} from "../utils/paymentAccounts";
import { localizedName } from "../utils/localizedName";

export interface PaymentSplit {
    payment_method_id: number;
    cash_account_id: number;
    amount: string;
    external_reference: string;
}

const props = defineProps<{
    splits: PaymentSplit[];
    remaining: number;
    paymentMethods: { id: number; name: string; code?: string; requires_reference?: boolean }[];
    cashAccounts: { id: number; name_ar: string; name_en?: string | null; type?: string }[];
    error?: string | null;
}>();

const emit = defineEmits<{
    "update:splits": [splits: PaymentSplit[]];
    "update:method": [method: { payment_method_id: number | null; cash_account_id: number | null }];
}>();

// Cash is the method a shop reaches for first: defaulting to the first
// method in the list picked a bank transfer, which then demanded a
// reference the cash UI never shows.
const defaultMethod =
    props.paymentMethods.find((method) => method.code === "cash") ?? props.paymentMethods[0];

const entry = ref({
    payment_method_id: defaultMethod?.id ?? (null as number | null),
    // Start on the account that matches the default method's type;
    // the first account overall may be a bank/InstaPay account.
    cash_account_id:
        matchingCashAccount(props.cashAccounts, defaultMethod?.code)?.id ?? (null as number | null),
    amount: "",
    external_reference: "",
});
const entryError = ref<string | null>(null);

const selectedMethod = computed(
    () =>
        props.paymentMethods.find((method) => method.id === entry.value.payment_method_id) ?? null,
);
// No account of the chosen method's type exists: say so loudly and
// block adding, instead of silently keeping the previous account
// (InstaPay money landing in the drawer).
const accountMismatch = computed(
    () =>
        selectedMethod.value !== null &&
        accountTypeForMethodCode(selectedMethod.value.code) !== undefined &&
        matchingCashAccount(props.cashAccounts, selectedMethod.value.code) === null &&
        entry.value.cash_account_id === null,
);
const entryAmount = computed(() =>
    entry.value.amount === "" ? Math.max(0, props.remaining) : Number(entry.value.amount || 0),
);

function money(value: string | number): string {
    return formatMoneyValue(value || 0, null);
}

function reportMethod(): void {
    emit("update:method", {
        payment_method_id: entry.value.payment_method_id,
        cash_account_id: entry.value.cash_account_id,
    });
}

// The invoice's own single-split fallback reads the method from the form,
// so the entry tells the parent which method is actually chosen — not
// only when "add split" is pressed.
onMounted(reportMethod);

function pickMethod(method: { id: number; code?: string }): void {
    entry.value.payment_method_id = method.id;
    entryError.value = null;
    const account = matchingCashAccount(props.cashAccounts, method.code);
    // No matching account: clear the choice so the mismatch warning
    // shows and the user picks deliberately — never keep the old one.
    entry.value.cash_account_id = account?.id ?? null;
    reportMethod();
}

function addSplit(): void {
    if (entry.value.payment_method_id === null || entry.value.cash_account_id === null) {
        entryError.value = trans("sales.split_account_mismatch");
        return;
    }
    // NaN (non-numeric typing) and over-remaining amounts never
    // become a split: they poisoned the form totals / showed
    // "fully paid" with a negative remainder.
    if (!isValidSplitAmount(entryAmount.value, props.remaining)) {
        entryError.value = trans("sales.split_amount_invalid");
        return;
    }
    if (selectedMethod.value?.requires_reference && entry.value.external_reference.trim() === "") {
        entryError.value = trans("payments.reference_required");
        return;
    }
    entryError.value = null;
    emit("update:splits", [
        ...props.splits,
        {
            payment_method_id: entry.value.payment_method_id,
            cash_account_id: entry.value.cash_account_id,
            amount: String(entryAmount.value),
            external_reference: entry.value.external_reference.trim(),
        },
    ]);
    entry.value.amount = "";
    entry.value.external_reference = "";
}

function removeSplit(index: number): void {
    emit(
        "update:splits",
        props.splits.filter((_, i) => i !== index),
    );
}

function methodName(id: number): string {
    return props.paymentMethods.find((method) => method.id === id)?.name ?? "";
}

function accountName(id: number): string {
    const account = props.cashAccounts.find((account) => account.id === id);
    return account ? `${localizedName(account)} (#${account.id})` : "";
}
</script>

<template>
    <div class="min-w-0">
        <div class="flex min-w-0 flex-wrap gap-2" role="group">
            <button
                v-for="method in props.paymentMethods"
                :key="method.id"
                type="button"
                class="rounded-lg border px-3 py-2 text-sm font-medium"
                :aria-pressed="entry.payment_method_id === method.id"
                :class="
                    entry.payment_method_id === method.id
                        ? 'border-brand-700 bg-brand-700 text-white'
                        : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
                "
                @click="pickMethod(method)"
            >
                {{ method.name }}
            </button>
        </div>
        <div class="mt-3 grid min-w-0 gap-3 sm:grid-cols-3">
            <label class="flex flex-col gap-1 text-sm font-medium text-slate-700">
                {{ $t("sales.cash_account") }}
                <select
                    v-model="entry.cash_account_id"
                    class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    @change="reportMethod"
                >
                    <option
                        v-for="account in props.cashAccounts"
                        :key="account.id"
                        :value="account.id"
                    >
                        {{ localizedName(account) }} (#{{ account.id }})
                    </option>
                </select>
            </label>
            <label class="flex flex-col gap-1 text-sm font-medium text-slate-700">
                {{ $t("sales.split_amount") }}
                <input
                    v-model="entry.amount"
                    type="text"
                    inputmode="decimal"
                    :placeholder="money(Math.max(0, props.remaining))"
                    class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    @keydown.enter.prevent="addSplit"
                />
            </label>
            <label
                v-if="selectedMethod?.requires_reference"
                class="flex flex-col gap-1 text-sm font-medium text-slate-700"
            >
                {{ $t("sales.operation_reference") }} *
                <input
                    v-model="entry.external_reference"
                    type="text"
                    required
                    class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    @keydown.enter.prevent="addSplit"
                />
            </label>
            <div class="flex items-end">
                <button
                    type="button"
                    class="bg-brand-700 w-full rounded-lg px-3 py-2 text-sm font-medium text-white disabled:opacity-40"
                    :disabled="
                        props.remaining <= 0 ||
                        entry.cash_account_id === null ||
                        !isValidSplitAmount(entryAmount, props.remaining)
                    "
                    @click="addSplit"
                >
                    {{ $t("sales.add_payment_split") }}
                </button>
            </div>
        </div>
        <p v-if="accountMismatch" class="mt-2 text-sm font-medium text-amber-700" role="alert">
            {{ $t("sales.split_account_mismatch") }}
        </p>
        <p v-if="entryError" class="mt-1 text-sm text-red-700" role="alert">{{ entryError }}</p>
        <ul v-if="props.splits.length > 0" class="mt-3 flex flex-col gap-1.5">
            <li
                v-for="(split, index) in props.splits"
                :key="index"
                class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2 text-sm"
            >
                <span>
                    {{ methodName(split.payment_method_id) }} ·
                    {{ accountName(split.cash_account_id) }}
                    <template v-if="split.external_reference">
                        · {{ split.external_reference }}
                    </template>
                </span>
                <span class="flex items-center gap-3">
                    <strong>{{ money(split.amount) }}</strong>
                    <button
                        type="button"
                        class="text-red-700"
                        :aria-label="$t('sales.delete_split')"
                        @click="removeSplit(index)"
                    >
                        ✕
                    </button>
                </span>
            </li>
        </ul>
        <p
            class="mt-2 text-sm font-semibold"
            :class="props.remaining > 0 ? 'text-red-700' : 'text-emerald-700'"
        >
            <template v-if="props.remaining > 0">
                {{ $t("sales.remaining_after_splits") }}: {{ money(props.remaining) }}
            </template>
            <template v-else-if="props.remaining < -0.005">
                {{ $t("sales.splits_over_total") }}: {{ money(-props.remaining) }}
            </template>
            <template v-else>{{ $t("sales.fully_paid") }}</template>
        </p>
        <p v-if="props.error" class="mt-1 text-sm text-red-700">{{ props.error }}</p>
    </div>
</template>
