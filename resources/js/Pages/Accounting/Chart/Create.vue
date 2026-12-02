<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Create a custom chart account (F4.1): the code
// is immutable once created, and a parent must
// have the same account type.
const props = defineProps<{
    business: { id: number; name: string };
    accounts: { id: number; code: string; name_ar: string; account_type: string }[];
    types: string[];
    normalBalances: string[];
}>();

const form = useForm({
    code: "",
    name_ar: "",
    name_en: "",
    account_type: "asset",
    normal_balance: "debit",
    parent_id: "",
});

function submit(): void {
    form.transform((data) => ({
        ...data,
        parent_id: data.parent_id === "" ? null : Number(data.parent_id),
    })).post(`/businesses/${props.business.id}/accounting/chart`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <AppLayout>
        <h1>{{ $t("accounting.chart_account") }}</h1>

        <form @submit.prevent="submit">
            <label>
                {{ $t("accounting.chart_code") }}
                <input v-model="form.code" type="text" required />
            </label>
            <div v-if="form.errors.code">{{ form.errors.code }}</div>
            <label>
                {{ $t("accounting.chart_name") }}
                <input v-model="form.name_ar" type="text" required />
            </label>
            <div v-if="form.errors.name_ar">{{ form.errors.name_ar }}</div>
            <label>
                {{ $t("accounting.chart_type") }}
                <select v-model="form.account_type">
                    <option v-for="type in props.types" :key="type" :value="type">
                        {{ $t(`accounting.chart_type_${type}`) }}
                    </option>
                </select>
            </label>
            <label>
                {{ $t("accounting.chart_normal_balance") }}
                <select v-model="form.normal_balance">
                    <option v-for="balance in props.normalBalances" :key="balance" :value="balance">
                        {{ $t(`accounting.chart_normal_${balance}`) }}
                    </option>
                </select>
            </label>
            <label>
                {{ $t("accounting.chart_account") }}
                <select v-model="form.parent_id">
                    <option value="">{{ $t("accounting.chart_no_parent") }}</option>
                    <option v-for="account in props.accounts" :key="account.id" :value="account.id">
                        {{ account.code }} — {{ account.name_ar }}
                    </option>
                </select>
            </label>
            <div v-if="form.errors.parent_id">{{ form.errors.parent_id }}</div>
            <button type="submit" :disabled="form.processing">
                {{ $t("app.actions.save") }}
            </button>
        </form>
    </AppLayout>
</template>
