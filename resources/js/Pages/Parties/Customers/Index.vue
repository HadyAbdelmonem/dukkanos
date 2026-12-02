<script setup lang="ts">
import { Link, router } from "@inertiajs/vue3";
import { reactive } from "vue";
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

        <ul>
            <li v-for="customer in props.customers.data" :key="customer.id">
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
