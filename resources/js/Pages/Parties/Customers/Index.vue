<script setup lang="ts">
import { Link, router, useForm } from "@inertiajs/vue3";
import { reactive, ref } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";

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
            status: string;
            is_walk_in: boolean;
            group: { name_ar: string } | null;
        }[];
        links: { url: string | null; label: string; active: boolean }[];
        current_page: number;
        last_page: number;
        total: number;
    };
    groups: { id: number; name_ar: string; is_active: boolean }[];
    filters: { group_id?: string; status?: string; q?: string };
}>();

const filters = reactive({
    group_id: props.filters.group_id ?? "",
    status: props.filters.status ?? "",
    q: props.filters.q ?? "",
});

function applyFilters(): void {
    router.get(`/businesses/${props.business.id}/parties/customers`, filters, {
        preserveState: true,
        replace: true,
    });
}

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
        <h1>{{ $t("parties.customers") }}</h1>

        <form @submit.prevent="applyFilters">
            <label>
                {{ $t("parties.customer_group") }}
                <select v-model="filters.group_id">
                    <option value="">{{ $t("app.none") }}</option>
                    <option v-for="group in props.groups" :key="group.id" :value="group.id">
                        {{ group.name_ar }}
                    </option>
                </select>
            </label>
            <label>
                {{ $t("parties.customer_status") }}
                <select v-model="filters.status">
                    <option value="">{{ $t("app.none") }}</option>
                    <option value="active">{{ $t("parties.customer_active") }}</option>
                    <option value="blocked">{{ $t("parties.customer_blocked") }}</option>
                </select>
            </label>
            <label>
                {{ $t("parties.customer_search") }}
                <input v-model="filters.q" type="search" />
            </label>
            <button type="submit">{{ $t("app.actions.search") }}</button>
        </form>

        <p>{{ props.customers.total }}</p>

        <form
            v-if="selected.size > 0"
            class="my-4 flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            @submit.prevent="applyBulk"
        >
            <p class="text-sm font-medium">
                {{ $t("parties.bulk_edit") }} —
                {{ $t("parties.bulk_selected", { count: String(selected.size) }) }}
            </p>
            <label class="text-sm">
                {{ $t("parties.customer_group") }}
                <select v-model="bulkForm.group_id" class="ms-1 rounded border px-2 py-1">
                    <option value="">{{ $t("app.none") }}</option>
                    <option v-for="group in props.groups" :key="group.id" :value="group.id">
                        {{ group.name_ar }}
                    </option>
                </select>
            </label>
            <label class="text-sm">
                {{ $t("parties.customer_credit_limit") }}
                <input
                    v-model="bulkForm.credit_limit"
                    type="number"
                    min="0"
                    step="0.01"
                    class="ms-1 w-28 rounded border px-2 py-1"
                />
            </label>
            <label class="text-sm">
                {{ $t("parties.customer_payment_terms") }}
                <input
                    v-model="bulkForm.payment_terms_days"
                    type="number"
                    min="0"
                    max="365"
                    class="ms-1 w-20 rounded border px-2 py-1"
                />
            </label>
            <label class="text-sm">
                {{ $t("parties.customer_status") }}
                <select v-model="bulkForm.status" class="ms-1 rounded border px-2 py-1">
                    <option value="">{{ $t("app.none") }}</option>
                    <option value="active">{{ $t("parties.customer_active") }}</option>
                    <option value="blocked">{{ $t("parties.customer_blocked") }}</option>
                </select>
            </label>
            <button
                type="submit"
                :disabled="bulkForm.processing"
                class="rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-medium text-white disabled:opacity-50"
            >
                {{ $t("parties.bulk_apply") }}
            </button>
        </form>

        <ul>
            <li v-for="customer in props.customers.data" :key="customer.id">
                <input
                    type="checkbox"
                    :disabled="customer.is_walk_in"
                    :checked="selected.has(customer.id)"
                    @change="toggleSelect(customer.id, ($event.target as HTMLInputElement).checked)"
                />
                <Link :href="`/businesses/${props.business.id}/parties/customers/${customer.id}`">
                    {{ customer.code }} — {{ customer.name }}
                </Link>
                — {{ customer.phone }} — {{ customer.status }}
                <span v-if="customer.is_walk_in">({{ $t("parties.walk_in_customer") }})</span>
                <span v-if="customer.group">— {{ customer.group.name_ar }}</span>
            </li>
        </ul>

        <nav>
            <Link
                v-for="link in props.customers.links"
                :key="link.label"
                :href="link.url ?? ''"
                :class="{ active: link.active }"
            >
                {{ link.label }}
            </Link>
        </nav>
    </AppLayout>
</template>
