<script setup lang="ts">
import { computed, ref } from "vue";
import { Link, router, usePage } from "@inertiajs/vue3";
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

const page = usePage<{ permissions?: string[] }>();
const canManage = computed(
    () =>
        page.props.permissions === undefined ||
        page.props.permissions.includes("accounting.manage"),
);

const search = ref("");

function matches(role: (typeof props.roles)[number]): boolean {
    const needle = search.value.trim().toLowerCase();
    if (needle === "") {
        return true;
    }
    return (
        role.name_ar.toLowerCase().includes(needle) ||
        (role.name_en ?? "").toLowerCase().includes(needle) ||
        role.key.toLowerCase().includes(needle)
    );
}

const controlRoles = computed(() =>
    props.roles.filter((role) => role.group === "control" && matches(role)),
);
const cashAccountRoles = computed(() =>
    props.roles.filter((role) => role.group === "cash_account" && matches(role)),
);
const unmappedCount = computed(
    () => props.roles.filter((role) => role.gl_account_id === null).length,
);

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
                        v-if="canManage && unmappedCount > 0"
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

            <p
                class="rounded-xl border px-4 py-3 text-sm"
                :class="
                    unmappedCount > 0
                        ? 'border-amber-200 bg-amber-50 text-amber-800'
                        : 'border-emerald-200 bg-emerald-50 text-emerald-800'
                "
            >
                {{
                    unmappedCount > 0
                        ? $t("accounting.mapping_unmapped_count", { count: String(unmappedCount) })
                        : $t("accounting.mapping_all_mapped")
                }}
            </p>

            <label class="flex flex-col gap-1 text-sm">
                {{ $t("accounting.mapping_search") }}
                <input
                    v-model="search"
                    type="search"
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />
            </label>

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
