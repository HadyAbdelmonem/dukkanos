<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import PlatformLayout from "../../../Layouts/PlatformLayout.vue";

// Plans (18 Dec 2026): the tier catalogue. Every number here is data
// the platform owner types — name, branch ceiling, employee ceiling
// (owner excluded) and the monthly price. Nothing is charged or
// invoiced by the app.
interface Plan {
    id: number;
    name: string;
    max_branches: number | null;
    max_employees: number | null;
    monthly_price: string | null;
    is_active: boolean;
    sort_order: number;
    shops_count: number;
}

const props = defineProps<{ plans: Plan[] }>();

function emptyFields() {
    return {
        name: "",
        max_branches: "",
        max_employees: "",
        monthly_price: "",
        is_active: true,
        sort_order: 0,
    };
}

const createForm = useForm(emptyFields());

function create(): void {
    createForm.post("/platform/plans", {
        preserveScroll: true,
        onSuccess: () => createForm.reset(),
    });
}

const rows = props.plans.map((plan) => ({
    plan,
    form: useForm({
        name: plan.name,
        max_branches: plan.max_branches ?? "",
        max_employees: plan.max_employees ?? "",
        monthly_price: plan.monthly_price ?? "",
        is_active: plan.is_active,
        sort_order: plan.sort_order,
    }),
}));

function save(row: (typeof rows)[number]): void {
    row.form.post(`/platform/plans/${row.plan.id}`, { preserveScroll: true });
}

function priceLabel(price: string | null): string {
    return price === null || price === "" ? "" : price;
}
</script>

<template>
    <PlatformLayout>
        <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
            <h1 class="text-2xl font-bold">{{ $t("plans.title") }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $t("plans.subtitle") }}</p>
        </div>

        <p v-if="props.plans.length === 0" class="rounded-xl border border-slate-200 bg-white px-4 py-6 text-sm text-slate-500">
            {{ $t("plans.empty") }}
        </p>

        <div
            v-for="row in rows"
            :key="row.plan.id"
            class="rounded-xl border border-slate-200 bg-white px-4 py-4"
        >
            <form class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6" novalidate @submit.prevent="save(row)">
                <div class="lg:col-span-2">
                    <label :for="`name_${row.plan.id}`" class="block text-sm font-medium text-slate-700">
                        {{ $t("plans.name") }}
                    </label>
                    <input
                        :id="`name_${row.plan.id}`"
                        v-model="row.form.name"
                        type="text"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="row.form.errors.name" class="mt-1 text-sm text-red-600">
                        {{ row.form.errors.name }}
                    </p>
                </div>
                <div>
                    <label :for="`branches_${row.plan.id}`" class="block text-sm font-medium text-slate-700">
                        {{ $t("plans.max_branches") }}
                    </label>
                    <input
                        :id="`branches_${row.plan.id}`"
                        v-model="row.form.max_branches"
                        type="number"
                        min="1"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p class="mt-1 text-xs text-slate-500">{{ $t("plans.max_branches_hint") }}</p>
                    <p v-if="row.form.errors.max_branches" class="mt-1 text-sm text-red-600">
                        {{ row.form.errors.max_branches }}
                    </p>
                </div>
                <div>
                    <label :for="`employees_${row.plan.id}`" class="block text-sm font-medium text-slate-700">
                        {{ $t("plans.max_employees") }}
                    </label>
                    <input
                        :id="`employees_${row.plan.id}`"
                        v-model="row.form.max_employees"
                        type="number"
                        min="1"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p class="mt-1 text-xs text-slate-500">{{ $t("plans.max_employees_hint") }}</p>
                    <p v-if="row.form.errors.max_employees" class="mt-1 text-sm text-red-600">
                        {{ row.form.errors.max_employees }}
                    </p>
                </div>
                <div>
                    <label :for="`price_${row.plan.id}`" class="block text-sm font-medium text-slate-700">
                        {{ $t("plans.monthly_price") }}
                    </label>
                    <input
                        :id="`price_${row.plan.id}`"
                        v-model="row.form.monthly_price"
                        type="number"
                        min="0"
                        step="0.01"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="row.form.errors.monthly_price" class="mt-1 text-sm text-red-600">
                        {{ row.form.errors.monthly_price }}
                    </p>
                </div>
                <div class="flex flex-col justify-end gap-2">
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input v-model="row.form.is_active" type="checkbox" />
                        {{ row.form.is_active ? $t("plans.active") : $t("plans.inactive") }}
                    </label>
                    <button
                        type="submit"
                        :disabled="row.form.processing"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("plans.save") }}
                    </button>
                </div>
            </form>
            <p class="mt-3 text-sm text-slate-500">
                {{ $t("plans.shops_count") }}: {{ row.plan.shops_count }}
                <span v-if="priceLabel(row.plan.monthly_price)">
                    · {{ row.plan.monthly_price }} {{ $t("plans.per_month") }}
                </span>
            </p>
        </div>

        <form
            class="rounded-xl border border-slate-200 bg-white px-4 py-4"
            novalidate
            @submit.prevent="create"
        >
            <h2 class="font-bold">{{ $t("plans.add_plan") }}</h2>
            <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
                <div class="lg:col-span-2">
                    <label for="new_plan_name" class="block text-sm font-medium text-slate-700">
                        {{ $t("plans.name") }}
                    </label>
                    <input
                        id="new_plan_name"
                        v-model="createForm.name"
                        type="text"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="createForm.errors.name" class="mt-1 text-sm text-red-600">
                        {{ createForm.errors.name }}
                    </p>
                </div>
                <div>
                    <label for="new_plan_branches" class="block text-sm font-medium text-slate-700">
                        {{ $t("plans.max_branches") }}
                    </label>
                    <input
                        id="new_plan_branches"
                        v-model="createForm.max_branches"
                        type="number"
                        min="1"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p class="mt-1 text-xs text-slate-500">{{ $t("plans.max_branches_hint") }}</p>
                </div>
                <div>
                    <label for="new_plan_employees" class="block text-sm font-medium text-slate-700">
                        {{ $t("plans.max_employees") }}
                    </label>
                    <input
                        id="new_plan_employees"
                        v-model="createForm.max_employees"
                        type="number"
                        min="1"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>
                <div>
                    <label for="new_plan_price" class="block text-sm font-medium text-slate-700">
                        {{ $t("plans.monthly_price") }}
                    </label>
                    <input
                        id="new_plan_price"
                        v-model="createForm.monthly_price"
                        type="number"
                        min="0"
                        step="0.01"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>
                <div class="flex items-end">
                    <button
                        type="submit"
                        :disabled="createForm.processing"
                        class="w-full rounded-lg bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 disabled:opacity-50"
                    >
                        {{ $t("plans.create") }}
                    </button>
                </div>
            </div>
        </form>
    </PlatformLayout>
</template>
