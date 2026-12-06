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
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("accounting.account_mappings") }}</h1>
                <div class="flex gap-2">
                    <button
                        type="button"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="seed"
                    >
                        {{ $t("accounting.mapping_seed") }}
                    </button>
                    <Link
                        :href="`/businesses/${props.business.id}/accounting/chart`"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("accounting.chart_of_accounts") }}
                    </Link>
                </div>
            </div>

            <section
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">
                    {{ $t("accounting.mapping_group_control") }}
                </h2>
                <ul class="flex flex-col gap-3">
                    <li v-for="role in controlRoles" :key="role.key">
                        <RoleRow
                            :business-id="props.business.id"
                            :role="role"
                            :accounts="props.accounts"
                        />
                    </li>
                </ul>
            </section>

            <section
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">
                    {{ $t("accounting.mapping_group_cash_account") }}
                </h2>
                <ul class="flex flex-col gap-3">
                    <li v-for="role in cashAccountRoles" :key="role.key">
                        <RoleRow
                            :business-id="props.business.id"
                            :role="role"
                            :accounts="props.accounts"
                        />
                    </li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>
