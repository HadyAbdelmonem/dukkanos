<script setup lang="ts">
import { Link, router } from "@inertiajs/vue3";
import { reactive } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Suppliers list (F5.2): search + status
// filter, paginated.
const props = defineProps<{
    business: { id: number; name: string };
    suppliers: {
        data: { id: number; code: string; name: string; phone: string | null; status: string }[];
        links: { url: string | null; label: string; active: boolean }[];
        current_page: number;
        last_page: number;
        total: number;
    };
    filters: { status?: string; q?: string };
}>();

const filters = reactive({
    status: props.filters.status ?? "",
    q: props.filters.q ?? "",
});

function applyFilters(): void {
    router.get(`/businesses/${props.business.id}/parties/suppliers`, filters, {
        preserveState: true,
        replace: true,
    });
}
</script>

<template>
    <AppLayout>
        <h1>{{ $t("parties.suppliers") }}</h1>

        <form @submit.prevent="applyFilters">
            <label>
                {{ $t("parties.supplier_status") }}
                <select v-model="filters.status">
                    <option value="">{{ $t("app.none") }}</option>
                    <option value="active">{{ $t("parties.supplier_active") }}</option>
                    <option value="blocked">{{ $t("parties.supplier_blocked") }}</option>
                </select>
            </label>
            <label>
                {{ $t("parties.supplier_search") }}
                <input v-model="filters.q" type="search" />
            </label>
            <button type="submit">{{ $t("app.actions.search") }}</button>
        </form>

        <p>{{ props.suppliers.total }}</p>

        <ul>
            <li v-for="supplier in props.suppliers.data" :key="supplier.id">
                <Link :href="`/businesses/${props.business.id}/parties/suppliers/${supplier.id}`">
                    {{ supplier.code }} — {{ supplier.name }}
                </Link>
                — {{ supplier.phone }} — {{ supplier.status }}
            </li>
        </ul>

        <nav>
            <Link
                v-for="link in props.suppliers.links"
                :key="link.label"
                :href="link.url ?? ''"
                :class="{ active: link.active }"
            >
                {{ link.label }}
            </Link>
        </nav>
    </AppLayout>
</template>
