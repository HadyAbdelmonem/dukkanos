<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Edit a cash account (F5.4). The opening balance is never edited
// here — a balance is corrected through an adjustment (F5.7/F6.4).
const props = defineProps<{
    business: { id: number; name: string };
    account: {
        id: number;
        name_ar: string;
        name_en: string;
        type: string;
        branch_id: number | null;
        currency: string;
        status: string;
        masked_identifier: string | null;
        opening_balance: string;
        opening_date: string | null;
        reconciliation_policy: string;
        overdraft_allowed: boolean;
        allowed_methods: string[] | null;
        assigned_user_ids: number[];
    };
    branches: { id: number; name_ar: string }[];
    members: { id: number; name: string }[];
    types: string[];
    reconciliationPolicies: string[];
}>();

const form = useForm({
    name_ar: props.account.name_ar,
    name_en: props.account.name_en,
    type: props.account.type,
    branch_id: props.account.branch_id === null ? "" : String(props.account.branch_id),
    currency: props.account.currency,
    masked_identifier: props.account.masked_identifier ?? "",
    reconciliation_policy: props.account.reconciliation_policy,
    overdraft_allowed: props.account.overdraft_allowed,
    allowed_methods: (props.account.allowed_methods ?? []).join(", "),
    assigned_user_ids: [...props.account.assigned_user_ids],
});

function toggleMember(id: number): void {
    const index = form.assigned_user_ids.indexOf(id);

    if (index === -1) {
        form.assigned_user_ids.push(id);
    } else {
        form.assigned_user_ids.splice(index, 1);
    }
}

function submit(): void {
    form.transform((data) => ({
        ...data,
        branch_id: data.branch_id === "" ? null : Number(data.branch_id),
        masked_identifier: data.masked_identifier === "" ? null : data.masked_identifier,
        allowed_methods:
            data.allowed_methods === ""
                ? null
                : data.allowed_methods
                      .split(",")
                      .map((method) => method.trim())
                      .filter(Boolean),
    })).put(`/businesses/${props.business.id}/cash-accounts/${props.account.id}`);
}
</script>

<template>
    <AppLayout>
        <h1>{{ $t("cash_accounts.edit_account") }}</h1>

        <form @submit.prevent="submit">
            <label>
                {{ $t("cash_accounts.name") }} (AR)
                <input v-model="form.name_ar" type="text" required />
            </label>
            <div v-if="form.errors.name_ar">{{ form.errors.name_ar }}</div>

            <label>
                {{ $t("cash_accounts.name") }} (EN)
                <input v-model="form.name_en" type="text" required />
            </label>
            <div v-if="form.errors.name_en">{{ form.errors.name_en }}</div>

            <label>
                {{ $t("cash_accounts.type") }}
                <select v-model="form.type" required>
                    <option v-for="type in props.types" :key="type" :value="type">
                        {{ $t(`cash_accounts.types.${type}`) }}
                    </option>
                </select>
            </label>
            <div v-if="form.errors.type">{{ form.errors.type }}</div>

            <label>
                {{ $t("cash_accounts.branch") }}
                <select v-model="form.branch_id">
                    <option value="">—</option>
                    <option v-for="branch in props.branches" :key="branch.id" :value="branch.id">
                        {{ branch.name_ar }}
                    </option>
                </select>
            </label>
            <div v-if="form.errors.branch_id">{{ form.errors.branch_id }}</div>

            <label>
                {{ $t("cash_accounts.currency") }}
                <input v-model="form.currency" type="text" required maxlength="3" />
            </label>
            <div v-if="form.errors.currency">{{ form.errors.currency }}</div>

            <label>
                {{ $t("cash_accounts.masked_identifier") }}
                <input v-model="form.masked_identifier" type="text" />
            </label>
            <div v-if="form.errors.masked_identifier">{{ form.errors.masked_identifier }}</div>

            <label>
                {{ $t("cash_accounts.reconciliation_policy") }}
                <select v-model="form.reconciliation_policy">
                    <option
                        v-for="policy in props.reconciliationPolicies"
                        :key="policy"
                        :value="policy"
                    >
                        {{ $t(`cash_accounts.reconciliation_policies.${policy}`) }}
                    </option>
                </select>
            </label>
            <div v-if="form.errors.reconciliation_policy">
                {{ form.errors.reconciliation_policy }}
            </div>

            <label>
                <input v-model="form.overdraft_allowed" type="checkbox" />
                {{ $t("cash_accounts.overdraft_allowed") }}
            </label>

            <label>
                {{ $t("cash_accounts.allowed_methods") }}
                <input v-model="form.allowed_methods" type="text" />
            </label>
            <div v-if="form.errors.allowed_methods">{{ form.errors.allowed_methods }}</div>

            <fieldset>
                <legend>{{ $t("cash_accounts.assigned_users") }}</legend>
                <label v-for="member in props.members" :key="member.id">
                    <input
                        type="checkbox"
                        :checked="form.assigned_user_ids.includes(member.id)"
                        @change="toggleMember(member.id)"
                    />
                    {{ member.name }}
                </label>
            </fieldset>
            <div v-if="form.errors.assigned_user_ids">{{ form.errors.assigned_user_ids }}</div>

            <button type="submit" :disabled="form.processing">
                {{ $t("app.save") }}
            </button>
        </form>
    </AppLayout>
</template>
