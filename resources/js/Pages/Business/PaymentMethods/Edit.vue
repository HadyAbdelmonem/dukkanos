<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Edit a payment method (F5.5). The code is immutable — it is the
// stable key the cash-account allowed_methods and the payments
// engine join on.
const props = defineProps<{
    business: { id: number; name: string };
    method: {
        id: number;
        code: string;
        name_ar: string;
        name_en: string;
        icon: string | null;
        color: string | null;
        is_active: boolean;
        allowed_transaction_types: string[] | null;
        default_account_id: number | null;
        requires_reference: boolean;
        requires_attachment: boolean;
        split_eligible: boolean;
        is_manual_entry: boolean;
        branch_ids: number[] | null;
        allowed_account_ids: number[];
    };
    accounts: { id: number; name_ar: string; name_en: string }[];
    branches: { id: number; name_ar: string }[];
    transactionTypes: string[];
}>();

const form = useForm({
    name_ar: props.method.name_ar,
    name_en: props.method.name_en,
    icon: props.method.icon ?? "",
    color: props.method.color ?? "",
    allowed_transaction_types: [...(props.method.allowed_transaction_types ?? [])],
    default_account_id:
        props.method.default_account_id === null ? "" : String(props.method.default_account_id),
    requires_reference: props.method.requires_reference,
    requires_attachment: props.method.requires_attachment,
    split_eligible: props.method.split_eligible,
    is_manual_entry: props.method.is_manual_entry,
    branch_ids: [...(props.method.branch_ids ?? [])],
    allowed_account_ids: [...props.method.allowed_account_ids],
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
    })).put(`/businesses/${props.business.id}/payment-methods/${props.method.id}`);
}
</script>

<template>
    <AppLayout>
        <h1>{{ $t("payment_methods.edit_method") }} — {{ props.method.code }}</h1>

        <form @submit.prevent="submit">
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
