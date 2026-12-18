<script setup lang="ts">
import { computed } from "vue";
import { money } from "../../../utils/format";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import { useFocusFirstError } from "../../../composables/useFocusFirstError";
import DateField from "../../../Components/DateField.vue";
import { businessToday } from "../../../utils/today";

// Create an internal transfer (F5.8). The
// money moves at dispatch, not here.
interface AccountOption {
    id: number;
    name_ar: string;
    name_en: string;
    type: string;
    currency: string;
    balance: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    accounts: AccountOption[];
    branches: { id: number; name_ar: string }[];
    defaultBranchId?: number | null;
    currencies: { code: string; name_ar: string; name_en: string; symbol: string }[];
}>();

const form = useForm({
    from_account_id: props.accounts[0]?.id ?? 0,
    to_account_id: props.accounts[1]?.id ?? 0,
    amount: "",
    fee_amount: "",
    currency: props.accounts[0]?.currency ?? "",
    branch_id:
        props.defaultBranchId !== null && props.defaultBranchId !== undefined
            ? String(props.defaultBranchId)
            : "",
    transfer_date: businessToday(),
    in_transit: false,
    notes: "",
});

const fromAccount = computed(
    () => props.accounts.find((account) => account.id === form.from_account_id) ?? null,
);
const toAccount = computed(
    () => props.accounts.find((account) => account.id === form.to_account_id) ?? null,
);
const sameAccount = computed(
    () => form.from_account_id !== 0 && form.from_account_id === form.to_account_id,
);
// Explained total (Batch C): amount + fee leaves the source.
const totalWithFee = computed(() => (Number(form.amount) || 0) + (Number(form.fee_amount) || 0));

const { focusFirstError } = useFocusFirstError();

function submit(): void {
    form.transform((data) => ({
        ...data,
        fee_amount: data.fee_amount === "" ? null : data.fee_amount,
        currency: data.currency === "" ? null : data.currency,
        branch_id: data.branch_id === "" ? null : Number(data.branch_id),
        transfer_date: data.transfer_date === "" ? null : data.transfer_date,
        notes: data.notes === "" ? null : data.notes,
    })).post(`/businesses/${props.business.id}/internal-transfers`, { onError: focusFirstError });
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("internal_transfers.create") }}</h1>
            </div>

            <form
                novalidate
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="submit"
            >
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("internal_transfers.from_account") }}
                    <select
                        v-model="form.from_account_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="account in props.accounts"
                            :key="account.id"
                            :value="account.id"
                        >
                            {{ account.name_ar }} ({{ account.currency }})
                        </option>
                    </select>
                    <span v-if="fromAccount" class="mt-1 block text-xs text-slate-500">
                        {{ $t("internal_transfers.balance") }}:
                        <template v-if="fromAccount.balance !== null">
                            {{ fromAccount.balance }} {{ fromAccount.currency }}
                        </template>
                        <template v-else>{{ $t("internal_transfers.balance_hidden") }}</template>
                    </span>
                    <span
                        v-if="form.errors.from_account_id"
                        class="mt-1 block text-sm text-red-600"
                    >
                        {{ form.errors.from_account_id }}
                    </span>
                </label>

                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("internal_transfers.to_account") }}
                    <select
                        v-model="form.to_account_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="account in props.accounts"
                            :key="account.id"
                            :value="account.id"
                            :disabled="account.id === form.from_account_id"
                        >
                            {{ account.name_ar }} ({{ account.currency }})
                        </option>
                    </select>
                    <span v-if="toAccount" class="mt-1 block text-xs text-slate-500">
                        {{ $t("internal_transfers.balance") }}:
                        <template v-if="toAccount.balance !== null">
                            {{ toAccount.balance }} {{ toAccount.currency }}
                        </template>
                        <template v-else>{{ $t("internal_transfers.balance_hidden") }}</template>
                    </span>
                    <span v-if="sameAccount" class="mt-1 block text-sm text-red-600">
                        {{ $t("internal_transfers.same_account_hint") }}
                    </span>
                    <span v-if="form.errors.to_account_id" class="mt-1 block text-sm text-red-600">
                        {{ form.errors.to_account_id }}
                    </span>
                </label>

                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("internal_transfers.amount") }}
                    <input
                        v-model="form.amount"
                        type="number"
                        step="0.0001"
                        min="0"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span v-if="form.errors.amount" class="mt-1 block text-sm text-red-600">
                        {{ form.errors.amount }}
                    </span>
                </label>

                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("internal_transfers.fee_amount") }}
                    <input
                        v-model="form.fee_amount"
                        type="number"
                        step="0.0001"
                        min="0"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span v-if="form.errors.fee_amount" class="mt-1 block text-sm text-red-600">
                        {{ form.errors.fee_amount }}
                    </span>
                </label>

                <p class="text-sm font-semibold">
                    {{ $t("internal_transfers.total_with_fee") }}:
                    {{ money(totalWithFee, form.currency) }}
                </p>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("internal_transfers.currency") }}
                        <select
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
                        <span class="mt-1 block text-xs text-slate-500">
                            {{ $t("internal_transfers.currency_hint") }}
                        </span>
                        <span v-if="form.errors.currency" class="mt-1 block text-sm text-red-600">
                            {{ form.errors.currency }}
                        </span>
                    </label>

                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("internal_transfers.branch") }}
                        <select
                            v-model="form.branch_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">—</option>
                            <option
                                v-for="branch in props.branches"
                                :key="branch.id"
                                :value="String(branch.id)"
                            >
                                {{ branch.name_ar }}
                            </option>
                        </select>
                        <span v-if="form.errors.branch_id" class="mt-1 block text-sm text-red-600">
                            {{ form.errors.branch_id }}
                        </span>
                    </label>

                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("internal_transfers.transfer_date") }}
                        <DateField v-model="form.transfer_date" class="w-full" />
                        <span
                            v-if="form.errors.transfer_date"
                            class="mt-1 block text-sm text-red-600"
                        >
                            {{ form.errors.transfer_date }}
                        </span>
                    </label>
                </div>

                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("internal_transfers.notes") }}
                    <textarea
                        v-model="form.notes"
                        rows="2"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span v-if="form.errors.notes" class="mt-1 block text-sm text-red-600">
                        {{ form.errors.notes }}
                    </span>
                </label>

                <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                    <input v-model="form.in_transit" type="checkbox" class="size-4" />
                    {{ $t("internal_transfers.in_transit") }}
                </label>
                <span v-if="form.errors.in_transit" class="text-sm text-red-600">
                    {{ form.errors.in_transit }}
                </span>

                <button
                    type="submit"
                    :disabled="form.processing || sameAccount"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("internal_transfers.save_transfer") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
