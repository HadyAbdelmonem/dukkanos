<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import { useFocusFirstError } from "../../../composables/useFocusFirstError";

// Create a cash account (F5.4): identity, type, scope, opening
// balance, reconciliation and overdraft policies, assigned users.
const props = defineProps<{
    business: { id: number; name: string };
    branches: { id: number; name_ar: string }[];
    members: { id: number; name: string }[];
    types: string[];
    reconciliationPolicies: string[];
    paymentMethods: { code: string; name_ar: string; name_en: string; is_active: boolean }[];
    currencies: { code: string; name_ar: string; name_en: string; symbol: string }[];
    baseCurrency: string;
}>();

const form = useForm({
    name_ar: "",
    name_en: "",
    type: "cashbox",
    branch_id: "",
    currency: props.baseCurrency,
    masked_identifier: "",
    opening_balance: "",
    opening_date: "",
    reconciliation_policy: "none",
    overdraft_allowed: false,
    allowed_methods: [] as string[],
    assigned_user_ids: [] as number[],
});

function toggleMethod(code: string): void {
    const index = form.allowed_methods.indexOf(code);

    if (index === -1) {
        form.allowed_methods.push(code);
    } else {
        form.allowed_methods.splice(index, 1);
    }
}

function toggleMember(id: number): void {
    const index = form.assigned_user_ids.indexOf(id);

    if (index === -1) {
        form.assigned_user_ids.push(id);
    } else {
        form.assigned_user_ids.splice(index, 1);
    }
}

const { focusFirstError } = useFocusFirstError();

function submit(): void {
    form.transform((data) => ({
        ...data,
        branch_id: data.branch_id === "" ? null : Number(data.branch_id),
        masked_identifier: data.masked_identifier === "" ? null : data.masked_identifier,
        opening_balance: data.opening_balance === "" ? null : data.opening_balance,
        opening_date: data.opening_date === "" ? null : data.opening_date,
        allowed_methods: data.allowed_methods.length === 0 ? null : data.allowed_methods,
    })).post(`/businesses/${props.business.id}/cash-accounts`, { onError: focusFirstError });
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <h1 class="text-2xl font-bold">{{ $t("cash_accounts.create_account") }}</h1>

            <form
                novalidate
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="submit"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="name_ar" class="block text-sm font-medium text-slate-700">
                            {{ $t("cash_accounts.name") }} (AR)
                        </label>
                        <input
                            id="name_ar"
                            v-model="form.name_ar"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <div v-if="form.errors.name_ar" class="mt-1 text-sm text-red-600">
                            {{ form.errors.name_ar }}
                        </div>
                    </div>

                    <div>
                        <label for="name_en" class="block text-sm font-medium text-slate-700">
                            {{ $t("cash_accounts.name") }} (EN)
                        </label>
                        <input
                            id="name_en"
                            v-model="form.name_en"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <div v-if="form.errors.name_en" class="mt-1 text-sm text-red-600">
                            {{ form.errors.name_en }}
                        </div>
                    </div>

                    <div>
                        <label for="type" class="block text-sm font-medium text-slate-700">
                            {{ $t("cash_accounts.type") }}
                        </label>
                        <select
                            id="type"
                            v-model="form.type"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option v-for="type in props.types" :key="type" :value="type">
                                {{ $t(`cash_accounts.types.${type}`) }}
                            </option>
                        </select>
                        <div v-if="form.errors.type" class="mt-1 text-sm text-red-600">
                            {{ form.errors.type }}
                        </div>
                    </div>

                    <div>
                        <label for="branch_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("cash_accounts.branch") }}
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
                        <div v-if="form.errors.branch_id" class="mt-1 text-sm text-red-600">
                            {{ form.errors.branch_id }}
                        </div>
                    </div>

                    <div>
                        <label for="currency" class="block text-sm font-medium text-slate-700">
                            {{ $t("cash_accounts.currency") }}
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

                    <div>
                        <label
                            for="masked_identifier"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("cash_accounts.masked_identifier") }}
                        </label>
                        <input
                            id="masked_identifier"
                            v-model="form.masked_identifier"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <div v-if="form.errors.masked_identifier" class="mt-1 text-sm text-red-600">
                            {{ form.errors.masked_identifier }}
                        </div>
                    </div>

                    <div>
                        <label
                            for="opening_balance"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("cash_accounts.opening_balance") }}
                        </label>
                        <input
                            id="opening_balance"
                            v-model="form.opening_balance"
                            type="number"
                            step="0.0001"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <div v-if="form.errors.opening_balance" class="mt-1 text-sm text-red-600">
                            {{ form.errors.opening_balance }}
                        </div>
                    </div>

                    <div>
                        <label for="opening_date" class="block text-sm font-medium text-slate-700">
                            {{ $t("cash_accounts.opening_date") }}
                        </label>
                        <input
                            id="opening_date"
                            v-model="form.opening_date"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <div v-if="form.errors.opening_date" class="mt-1 text-sm text-red-600">
                            {{ $date(form.errors.opening_date) }}
                        </div>
                    </div>

                    <div>
                        <label
                            for="reconciliation_policy"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("cash_accounts.reconciliation_policy") }}
                        </label>
                        <select
                            id="reconciliation_policy"
                            v-model="form.reconciliation_policy"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option
                                v-for="policy in props.reconciliationPolicies"
                                :key="policy"
                                :value="policy"
                            >
                                {{ $t(`cash_accounts.reconciliation_policies.${policy}`) }}
                            </option>
                        </select>
                        <div
                            v-if="form.errors.reconciliation_policy"
                            class="mt-1 text-sm text-red-600"
                        >
                            {{ form.errors.reconciliation_policy }}
                        </div>
                    </div>

                    <fieldset class="rounded-xl border border-slate-200 px-4 py-3">
                        <legend class="text-sm font-medium text-slate-700">
                            {{ $t("cash_accounts.allowed_methods") }}
                        </legend>
                        <p class="text-xs text-slate-500">
                            {{ $t("cash_accounts.allowed_methods_hint") }}
                        </p>
                        <p
                            v-if="props.paymentMethods.length === 0"
                            class="mt-2 text-sm text-slate-500"
                        >
                            {{ $t("cash_accounts.no_payment_methods") }}
                        </p>
                        <div v-else class="mt-2 flex flex-col gap-2">
                            <label
                                v-for="method in props.paymentMethods"
                                :key="method.code"
                                class="flex items-center gap-2 text-sm text-slate-700"
                            >
                                <input
                                    type="checkbox"
                                    :checked="form.allowed_methods.includes(method.code)"
                                    class="h-4 w-4 rounded border-slate-300"
                                    @change="toggleMethod(method.code)"
                                />
                                {{ method.name_ar }} ({{ method.code }})
                            </label>
                        </div>
                        <div v-if="form.errors.allowed_methods" class="mt-1 text-sm text-red-600">
                            {{ form.errors.allowed_methods }}
                        </div>
                    </fieldset>
                </div>

                <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                    <input
                        v-model="form.overdraft_allowed"
                        type="checkbox"
                        class="h-4 w-4 rounded border-slate-300"
                    />
                    {{ $t("cash_accounts.overdraft_allowed") }}
                </label>

                <fieldset class="rounded-xl border border-slate-200 px-4 py-3">
                    <legend class="text-sm font-medium text-slate-700">
                        {{ $t("cash_accounts.assigned_users") }}
                    </legend>
                    <div class="flex flex-col gap-2">
                        <label
                            v-for="member in props.members"
                            :key="member.id"
                            class="flex items-center gap-2 text-sm text-slate-700"
                        >
                            <input
                                type="checkbox"
                                :checked="form.assigned_user_ids.includes(member.id)"
                                class="h-4 w-4 rounded border-slate-300"
                                @change="toggleMember(member.id)"
                            />
                            {{ member.name }}
                        </label>
                    </div>
                </fieldset>
                <div v-if="form.errors.assigned_user_ids" class="text-sm text-red-600">
                    {{ form.errors.assigned_user_ids }}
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
