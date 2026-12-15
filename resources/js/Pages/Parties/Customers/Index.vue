<script setup lang="ts">
import { Link, router, useForm } from "@inertiajs/vue3";
import { reactive, ref, watch } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import { money } from "../../../utils/format";
import Pagination from "../../../Components/Pagination.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import { usePage } from "@inertiajs/vue3";

const locale = (usePage().props.locale as string) ?? "ar";

// Customers list (F5.1): search + group/status
// filters, paginated.
const props = defineProps<{
    business: { id: number; name: string };
    customers: {
        data: {
            id: number;
            code: string;
            name: string;
            phone: string | null;
            email: string | null;
            status: string;
            is_walk_in: boolean;
            credit_limit: string;
            balance: string;
            overdue: string;
            group: { name_ar: string } | null;
        }[];
        links: { url: string | null; label: string; active: boolean }[];
        current_page: number;
        last_page: number;
        total: number;
    };
    groups: { id: number; name_ar: string; is_active: boolean }[];
    filters: { group_id?: string; status?: string; q?: string };
    canManage: boolean;
}>();

const filters = reactive({
    group_id: props.filters.group_id ?? "",
    status: props.filters.status ?? "",
    q: props.filters.q ?? "",
});

function applyFilters(): void {
    router.get(`/businesses/${props.business.id}/parties/customers`, filters, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

// Live search (Batch B): debounced typing, filters preserved.
let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(
    () => filters.q,
    () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(applyFilters, 300);
    },
);

// Bulk edit (F12.8): select customers (never the walk-in), set the
// fields to change, apply once. Empty fields are left unchanged.
const selected = ref(new Set<number>());

function toggleSelect(id: number, checked: boolean): void {
    if (checked) {
        selected.value.add(id);
    } else {
        selected.value.delete(id);
    }
}

const bulkForm = useForm({
    customer_ids: [] as number[],
    group_id: "",
    credit_limit: "",
    payment_terms_days: "",
    status: "",
});

function applyBulk(): void {
    bulkForm.customer_ids = [...selected.value];
    bulkForm.post(`/businesses/${props.business.id}/parties/customers/bulk-update`, {
        onSuccess: () => {
            selected.value = new Set<number>();
        },
    });
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("parties.customers") }}</h1>
                <Link
                    v-if="props.canManage"
                    :href="`/businesses/${props.business.id}/parties/customers/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("parties.create_customer") }}
                </Link>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="applyFilters"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <label for="group_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("parties.customer_group") }}
                        </label>
                        <select
                            id="group_id"
                            v-model="filters.group_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            @change="applyFilters"
                        >
                            <option value="">{{ $t("app.none") }}</option>
                            <option v-for="group in props.groups" :key="group.id" :value="group.id">
                                {{ group.name_ar }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label for="status" class="block text-sm font-medium text-slate-700">
                            {{ $t("parties.customer_status") }}
                        </label>
                        <select
                            id="status"
                            v-model="filters.status"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            @change="applyFilters"
                        >
                            <option value="">{{ $t("app.none") }}</option>
                            <option value="active">{{ $t("parties.customer_active") }}</option>
                            <option value="blocked">{{ $t("parties.customer_blocked") }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="q" class="block text-sm font-medium text-slate-700">
                            {{ $t("parties.customer_search") }}
                        </label>
                        <input
                            id="q"
                            v-model="filters.q"
                            type="search"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                </div>
            </form>

            <p class="text-sm text-slate-500">{{ props.customers.total }}</p>

            <form
                v-if="props.canManage && selected.size > 0"
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="applyBulk"
            >
                <p class="w-full text-sm font-medium">
                    {{ $t("parties.bulk_edit") }} —
                    {{ $t("parties.bulk_selected", { count: String(selected.size) }) }}
                </p>
                <div>
                    <label for="bulk_group_id" class="block text-sm font-medium text-slate-700">
                        {{ $t("parties.customer_group") }}
                    </label>
                    <select
                        id="bulk_group_id"
                        v-model="bulkForm.group_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm sm:w-40"
                    >
                        <option value="">{{ $t("app.none") }}</option>
                        <option v-for="group in props.groups" :key="group.id" :value="group.id">
                            {{ group.name_ar }}
                        </option>
                    </select>
                    <p v-if="bulkForm.errors.group_id" class="mt-1 text-sm text-red-600">
                        {{ bulkForm.errors.group_id }}
                    </p>
                </div>
                <div>
                    <label for="bulk_credit_limit" class="block text-sm font-medium text-slate-700">
                        {{ $t("parties.customer_credit_limit") }}
                    </label>
                    <input
                        id="bulk_credit_limit"
                        v-model="bulkForm.credit_limit"
                        type="number"
                        min="0"
                        step="0.01"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm sm:w-32"
                    />
                    <p v-if="bulkForm.errors.credit_limit" class="mt-1 text-sm text-red-600">
                        {{ bulkForm.errors.credit_limit }}
                    </p>
                </div>
                <div>
                    <label
                        for="bulk_payment_terms_days"
                        class="block text-sm font-medium text-slate-700"
                    >
                        {{ $t("parties.customer_payment_terms") }}
                    </label>
                    <input
                        id="bulk_payment_terms_days"
                        v-model="bulkForm.payment_terms_days"
                        type="number"
                        min="0"
                        max="365"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm sm:w-24"
                    />
                    <p v-if="bulkForm.errors.payment_terms_days" class="mt-1 text-sm text-red-600">
                        {{ bulkForm.errors.payment_terms_days }}
                    </p>
                </div>
                <div>
                    <label for="bulk_status" class="block text-sm font-medium text-slate-700">
                        {{ $t("parties.customer_status") }}
                    </label>
                    <select
                        id="bulk_status"
                        v-model="bulkForm.status"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm sm:w-32"
                    >
                        <option value="">{{ $t("app.none") }}</option>
                        <option value="active">{{ $t("parties.customer_active") }}</option>
                        <option value="blocked">{{ $t("parties.customer_blocked") }}</option>
                    </select>
                    <p v-if="bulkForm.errors.status" class="mt-1 text-sm text-red-600">
                        {{ bulkForm.errors.status }}
                    </p>
                </div>
                <p v-if="bulkForm.errors.customer_ids" class="w-full text-sm text-red-600">
                    {{ bulkForm.errors.customer_ids }}
                </p>
                <button
                    type="submit"
                    :disabled="bulkForm.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("parties.bulk_apply") }}
                </button>
            </form>

            <EmptyState
                v-if="props.customers.data.length === 0"
                :title="$t('parties.no_customers')"
            />

            <ul v-else class="flex flex-col gap-2">
                <li
                    v-for="customer in props.customers.data"
                    :key="customer.id"
                    class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >
                    <input
                        v-if="props.canManage"
                        type="checkbox"
                        :disabled="customer.is_walk_in"
                        :checked="selected.has(customer.id)"
                        @change="
                            toggleSelect(customer.id, ($event.target as HTMLInputElement).checked)
                        "
                    />
                    <Link
                        :href="`/businesses/${props.business.id}/parties/customers/${customer.id}`"
                        class="font-medium text-slate-900 hover:underline"
                    >
                        {{ customer.code }} — {{ customer.name }}
                    </Link>
                    <span class="text-slate-500">— {{ customer.phone }}</span>
                    <span
                        v-if="customer.status === 'active'"
                        class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800"
                    >
                        {{ $t("parties.customer_active") }}
                    </span>
                    <span
                        v-else-if="customer.status === 'archived'"
                        class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                    >
                        {{ $t("parties.customer_archived") }}
                    </span>
                    <span
                        v-else
                        class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800"
                    >
                        {{ $t("parties.customer_blocked") }}
                    </span>
                    <span class="text-slate-600">
                        {{ $t("parties.current_balance") }}:
                        {{ money(customer.balance, "EGP", locale) }}
                    </span>
                    <span class="text-slate-600">
                        {{ $t("parties.customer_credit_limit") }}:
                        {{ money(customer.credit_limit, "EGP", locale) }}
                    </span>
                    <span class="text-slate-600">
                        {{ $t("parties.overdue_amount") }}:
                        {{ money(customer.overdue, "EGP", locale) }}
                    </span>
                    <span v-if="customer.is_walk_in" class="text-slate-500">
                        ({{ $t("parties.walk_in_customer") }})
                    </span>
                    <span v-if="customer.group" class="text-slate-500">
                        — {{ customer.group.name_ar }}
                    </span>
                </li>
            </ul>

            <Pagination :links="props.customers.links" />
        </div>
    </AppLayout>
</template>
