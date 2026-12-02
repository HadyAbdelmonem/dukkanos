<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Create a payment method (F5.5): identity, routing, reference
// flags, split eligibility, branch restrictions.
const props = defineProps<{
    business: { id: number; name: string };
    accounts: { id: number; name_ar: string; name_en: string }[];
    branches: { id: number; name_ar: string }[];
    transactionTypes: string[];
}>();

const form = useForm({
    code: "",
    name_ar: "",
    name_en: "",
    icon: "",
    color: "",
    allowed_transaction_types: [] as string[],
    default_account_id: "",
    requires_reference: false,
    requires_attachment: false,
    split_eligible: true,
    is_manual_entry: false,
    branch_ids: [] as number[],
    allowed_account_ids: [] as number[],
});

function toggle(list: number[] | string[], value: number | string): void {
    const index = list.indexOf(value as never);

    if (index === -1) {
        list.push(value as never);
    } else {
        list.splice(index, 1);
    }
}

function submit(): void {
    form.transform((data) => ({
        ...data,
        icon: data.icon === "" ? null : data.icon,
        color: data.color === "" ? null : data.color,
        default_account_id: data.default_account_id === "" ? null : Number(data.default_account_id),
        branch_ids: data.branch_ids.length === 0 ? null : data.branch_ids,
        allowed_account_ids: data.allowed_account_ids.length === 0 ? [] : data.allowed_account_ids,
    })).post(`/businesses/${props.business.id}/payment-methods`);
}
</script>

<template>
    <AppLayout>
        <h1>{{ $t("payment_methods.create_method") }}</h1>

        <form @submit.prevent="submit">
            <label>
                {{ $t("payment_methods.code") }}
                <input v-model="form.code" type="text" required />
            </label>
            <div v-if="form.errors.code">{{ form.errors.code }}</div>

            <label>
                {{ $t("payment_methods.name") }} (AR)
                <input v-model="form.name_ar" type="text" required />
            </label>
            <div v-if="form.errors.name_ar">{{ form.errors.name_ar }}</div>

            <label>
                {{ $t("payment_methods.name") }} (EN)
                <input v-model="form.name_en" type="text" required />
            </label>
            <div v-if="form.errors.name_en">{{ form.errors.name_en }}</div>

            <label>
                {{ $t("payment_methods.icon") }}
                <input v-model="form.icon" type="text" />
            </label>

            <label>
                {{ $t("payment_methods.color") }}
                <input v-model="form.color" type="text" />
            </label>

            <fieldset>
                <legend>{{ $t("payment_methods.allowed_transaction_types") }}</legend>
                <label v-for="type in props.transactionTypes" :key="type">
                    <input
                        type="checkbox"
                        :checked="form.allowed_transaction_types.includes(type)"
                        @change="toggle(form.allowed_transaction_types, type)"
                    />
                    {{ $t(`payment_methods.transaction_types.${type}`) }}
                </label>
            </fieldset>

            <label>
                {{ $t("payment_methods.default_account") }}
                <select v-model="form.default_account_id">
                    <option value="">—</option>
                    <option v-for="account in props.accounts" :key="account.id" :value="account.id">
                        {{ account.name_ar }} / {{ account.name_en }}
                    </option>
                </select>
            </label>
            <div v-if="form.errors.default_account_id">{{ form.errors.default_account_id }}</div>

            <fieldset>
                <legend>{{ $t("payment_methods.allowed_accounts") }}</legend>
                <label v-for="account in props.accounts" :key="account.id">
                    <input
                        type="checkbox"
                        :checked="form.allowed_account_ids.includes(account.id)"
                        @change="toggle(form.allowed_account_ids, account.id)"
                    />
                    {{ account.name_ar }} / {{ account.name_en }}
                </label>
            </fieldset>

            <label>
                <input v-model="form.requires_reference" type="checkbox" />
                {{ $t("payment_methods.requires_reference") }}
            </label>

            <label>
                <input v-model="form.requires_attachment" type="checkbox" />
                {{ $t("payment_methods.requires_attachment") }}
            </label>

            <label>
                <input v-model="form.split_eligible" type="checkbox" />
                {{ $t("payment_methods.split_eligible") }}
            </label>

            <label>
                <input v-model="form.is_manual_entry" type="checkbox" />
                {{ $t("payment_methods.is_manual_entry") }}
            </label>

            <fieldset>
                <legend>{{ $t("payment_methods.branch_restrictions") }}</legend>
                <label v-for="branch in props.branches" :key="branch.id">
                    <input
                        type="checkbox"
                        :checked="form.branch_ids.includes(branch.id)"
                        @change="toggle(form.branch_ids, branch.id)"
                    />
                    {{ branch.name_ar }}
                </label>
            </fieldset>

            <button type="submit" :disabled="form.processing">
                {{ $t("app.save") }}
            </button>
        </form>
    </AppLayout>
</template>
