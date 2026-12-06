<script setup lang="ts">
import { computed } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Create an owner transaction (F9.4): the form asks for the kind,
// the cash account, the amount and the occurred date. Creating
// posts at once (movement + journal in one transaction). The
// income account is asked only for other income — and it can
// never be a sales account (the server refuses 4100/4200/4300/
// 4400/4000 even if the request is forged).
const props = defineProps<{
    business: { id: number; name: string; currency: string };
    kind: string;
    incomeAccounts: { id: number; code: string; name_ar: string; name_en: string }[];
    branches: { id: number; name_ar: string }[];
    cashAccounts: {
        id: number;
        name_ar: string;
        name_en: string;
        currency: string;
        type: string;
    }[];
}>();

const form = useForm({
    kind: props.kind,
    cash_account_id: "",
    gl_account_id: "",
    branch_id: "",
    amount: "",
    occurred_at: new Date().toISOString().slice(0, 10),
    notes: "",
});

const showIncomeAccount = computed(() => form.kind === "other_income");

function submit() {
    form.transform((data) => ({
        kind: data.kind,
        cash_account_id: Number(data.cash_account_id),
        gl_account_id:
            data.kind === "other_income" && data.gl_account_id !== ""
                ? Number(data.gl_account_id)
                : null,
        branch_id: data.branch_id === "" ? null : Number(data.branch_id),
        amount: data.amount,
        occurred_at: data.occurred_at,
        notes: data.notes === "" ? null : data.notes,
    })).post(`/businesses/${props.business.id}/owner-transactions`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("owner_transactions.new_record") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                @submit.prevent="submit"
            >
                <div>
                    <label for="kind" class="block text-sm font-medium text-slate-700">
                        {{ $t("owner_transactions.kind") }}
                    </label>
                    <select
                        id="kind"
                        v-model="form.kind"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="other_income">
                            {{ $t("owner_transactions.other_income") }}
                        </option>
                        <option value="owner_drawing">
                            {{ $t("owner_transactions.owner_drawing") }}
                        </option>
                        <option value="capital_injection">
                            {{ $t("owner_transactions.capital_injection") }}
                        </option>
                    </select>
                </div>

                <div>
                    <label for="cash_account_id" class="block text-sm font-medium text-slate-700">
                        {{ $t("owner_transactions.cash_account") }}
                    </label>
                    <select
                        id="cash_account_id"
                        v-model="form.cash_account_id"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="" disabled>—</option>
                        <option
                            v-for="account in props.cashAccounts"
                            :key="account.id"
                            :value="account.id"
                        >
                            {{ account.name_ar }} · {{ account.currency }}
                        </option>
                    </select>
                </div>

                <div v-if="showIncomeAccount">
                    <label for="gl_account_id" class="block text-sm font-medium text-slate-700">
                        {{ $t("owner_transactions.income_account") }}
                    </label>
                    <select
                        id="gl_account_id"
                        v-model="form.gl_account_id"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="" disabled>—</option>
                        <option
                            v-for="account in props.incomeAccounts"
                            :key="account.id"
                            :value="account.id"
                        >
                            {{ account.code }} · {{ account.name_ar }}
                        </option>
                    </select>
                </div>

                <div>
                    <label for="branch_id" class="block text-sm font-medium text-slate-700">
                        {{ $t("owner_transactions.branch") }}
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
                </div>

                <div>
                    <label for="amount" class="block text-sm font-medium text-slate-700">
                        {{ $t("owner_transactions.amount") }} ({{ props.business.currency }})
                    </label>
                    <input
                        id="amount"
                        v-model="form.amount"
                        type="number"
                        step="0.01"
                        min="0.01"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>

                <div>
                    <label for="occurred_at" class="block text-sm font-medium text-slate-700">
                        {{ $t("owner_transactions.occurred_at") }}
                    </label>
                    <input
                        id="occurred_at"
                        v-model="form.occurred_at"
                        type="date"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>

                <div>
                    <label for="notes" class="block text-sm font-medium text-slate-700">
                        {{ $t("owner_transactions.notes") }}
                    </label>
                    <textarea
                        id="notes"
                        v-model="form.notes"
                        rows="2"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>

                <p v-if="form.errors.cash_account_id" class="text-sm text-red-600">
                    {{ form.errors.cash_account_id }}
                </p>
                <p v-if="form.errors.gl_account_id" class="text-sm text-red-600">
                    {{ form.errors.gl_account_id }}
                </p>
                <p v-if="form.errors.amount" class="text-sm text-red-600">
                    {{ form.errors.amount }}
                </p>
                <p v-if="form.errors.occurred_at" class="text-sm text-red-600">
                    {{ form.errors.occurred_at }}
                </p>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                >
                    {{ $t("app.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
