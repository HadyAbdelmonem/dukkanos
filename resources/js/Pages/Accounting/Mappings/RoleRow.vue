<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";

// One system-role mapping row (F4.2): a dropdown
// of the business's active accounts and a save
// button. Clearing the dropdown removes the
// mapping.
const props = defineProps<{
    businessId: number;
    role: {
        key: string;
        group: string;
        name_ar: string;
        name_en: string | null;
        allowed_types: string[];
        gl_account_id: number | null;
    };
    accounts: {
        id: number;
        code: string;
        name_ar: string;
        account_type: string;
        is_active: boolean;
    }[];
}>();

const form = useForm({
    gl_account_id: props.role.gl_account_id === null ? "" : String(props.role.gl_account_id),
});

function submit(): void {
    form.transform((data) => ({
        gl_account_id: data.gl_account_id === "" ? null : Number(data.gl_account_id),
    })).patch(`/businesses/${props.businessId}/accounting/mappings/${props.role.key}`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <form @submit.prevent="submit">
        <span>{{ props.role.name_ar }}</span>
        <select v-model="form.gl_account_id">
            <option value="">{{ $t("accounting.mapping_unmapped") }}</option>
            <option
                v-for="account in props.accounts.filter((a) => a.is_active)"
                :key="account.id"
                :value="account.id"
            >
                {{ account.code }} — {{ account.name_ar }}
            </option>
        </select>
        <div v-if="form.errors.gl_account_id">{{ form.errors.gl_account_id }}</div>
        <button type="submit" :disabled="form.processing">
            {{ $t("app.actions.save") }}
        </button>
    </form>
</template>
