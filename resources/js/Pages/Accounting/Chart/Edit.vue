<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Edit a chart account (F4.1): names and parent
// only — the code and the type are immutable.
const props = defineProps<{
    business: { id: number; name: string };
    account: {
        id: number;
        parent_id: number | null;
        code: string;
        name_ar: string;
        name_en: string | null;
        account_type: string;
        normal_balance: string;
        is_system: boolean;
        is_active: boolean;
    };
    accounts: { id: number; code: string; name_ar: string; account_type: string }[];
}>();

const form = useForm({
    name_ar: props.account.name_ar,
    name_en: props.account.name_en ?? "",
    parent_id: props.account.parent_id === null ? "" : String(props.account.parent_id),
});

function submit(): void {
    form.transform((data) => ({
        ...data,
        parent_id: data.parent_id === "" ? null : Number(data.parent_id),
    })).patch(`/businesses/${props.business.id}/accounting/chart/${props.account.id}`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <AppLayout>
        <h1>{{ props.account.code }} — {{ props.account.name_ar }}</h1>

        <form @submit.prevent="submit">
            <label>
                {{ $t("accounting.chart_name") }}
                <input v-model="form.name_ar" type="text" required />
            </label>
            <div v-if="form.errors.name_ar">{{ form.errors.name_ar }}</div>
            <label>
                {{ $t("accounting.chart_account") }}
                <select v-model="form.parent_id">
                    <option value="">{{ $t("accounting.chart_no_parent") }}</option>
                    <option v-for="option in props.accounts" :key="option.id" :value="option.id">
                        {{ option.code }} — {{ option.name_ar }}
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
