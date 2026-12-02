<script setup lang="ts">
import { Link, router } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import RoleRow from "./RoleRow.vue";

// Account mappings (F4.2): every system role and
// cash-account type with the GL account it maps
// to. Roles are grouped; unmapped roles show the
// "unmapped" option.
const props = defineProps<{
    business: { id: number; name: string };
    roles: {
        key: string;
        group: string;
        name_ar: string;
        name_en: string | null;
        allowed_types: string[];
        gl_account_id: number | null;
    }[];
    accounts: {
        id: number;
        code: string;
        name_ar: string;
        account_type: string;
        is_active: boolean;
    }[];
}>();

const controlRoles = props.roles.filter((role) => role.group === "control");
const cashAccountRoles = props.roles.filter((role) => role.group === "cash_account");

function seed(): void {
    router.post(
        `/businesses/${props.business.id}/accounting/mappings/seed`,
        {},
        { preserveScroll: true },
    );
}
</script>

<template>
    <AppLayout>
        <h1>{{ $t("accounting.account_mappings") }}</h1>

        <button type="button" @click="seed">
            {{ $t("accounting.mapping_seed") }}
        </button>
        <Link :href="`/businesses/${props.business.id}/accounting/chart`">
            {{ $t("accounting.chart_of_accounts") }}
        </Link>

        <h2>{{ $t("accounting.mapping_group_control") }}</h2>
        <ul>
            <li v-for="role in controlRoles" :key="role.key">
                <RoleRow :business-id="props.business.id" :role="role" :accounts="props.accounts" />
            </li>
        </ul>

        <h2>{{ $t("accounting.mapping_group_cash_account") }}</h2>
        <ul>
            <li v-for="role in cashAccountRoles" :key="role.key">
                <RoleRow :business-id="props.business.id" :role="role" :accounts="props.accounts" />
            </li>
        </ul>
    </AppLayout>
</template>
