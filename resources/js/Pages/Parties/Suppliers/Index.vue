<script setup lang="ts">
import { Link, router } from "@inertiajs/vue3";
import { reactive, watch } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import Pagination from "../../../Components/Pagination.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Suppliers list (F5.2): search + status
// filter, paginated.
const props = defineProps<{
    business: { id: number; name: string };
    suppliers: {
        data: {
            id: number;
            code: string;
            name: string;
            phone: string | null;
            status: string;
            group_name: string | null;
            balance: string;
            overdue: string;
            last_payment_at: string | null;
        }[];
        links: { url: string | null; label: string; active: boolean }[];
        current_page: number;
        last_page: number;
        total: number;
    };
    filters: { status?: string; q?: string };
    canManage: boolean;
}>();

const filters = reactive({
    status: props.filters.status ?? "",
    q: props.filters.q ?? "",
});

function applyFilters(): void {
    router.get(`/businesses/${props.business.id}/parties/suppliers`, filters, {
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
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("parties.suppliers") }}</h1>
                <Link
                    v-if="props.canManage"
                    :href="`/businesses/${props.business.id}/parties/suppliers/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("parties.create_supplier") }}
                </Link>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="applyFilters"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="status" class="block text-sm font-medium text-slate-700">
                            {{ $t("parties.supplier_status") }}
                        </label>
                        <select
                            id="status"
                            v-model="filters.status"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            @change="applyFilters"
                        >
                            <option value="">{{ $t("app.none") }}</option>
                            <option value="active">{{ $t("parties.supplier_active") }}</option>
                            <option value="blocked">{{ $t("parties.supplier_blocked") }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="q" class="block text-sm font-medium text-slate-700">
                            {{ $t("parties.supplier_search") }}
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

            <p class="text-sm text-slate-500">{{ props.suppliers.total }}</p>

            <EmptyState
                v-if="props.suppliers.data.length === 0"
                :title="$t('parties.no_suppliers')"
            />

            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="supplier in props.suppliers.data"
                    :key="supplier.id"
                    class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >
                    <Link
                        :href="`/businesses/${props.business.id}/parties/suppliers/${supplier.id}`"
                        class="text-sm font-medium text-slate-900 hover:underline"
                    >
                        {{ supplier.code }} — {{ supplier.name }}
                    </Link>
                    <span class="text-slate-500">{{ supplier.phone }}</span>
                    <span
                        v-if="supplier.status === 'active'"
                        class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800"
                    >
                        {{ $t("parties.supplier_active") }}
                    </span>
                    <span
                        v-else
                        class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800"
                    >
                        {{ $t("parties.supplier_blocked") }}
                    </span>
                    <span v-if="supplier.group_name" class="text-slate-500">
                        — {{ supplier.group_name }}
                    </span>
                    <span class="text-slate-600">
                        {{ $t("parties.current_balance") }}: {{ supplier.balance }}
                    </span>
                    <span class="text-slate-600">
                        {{ $t("parties.due_amount") }}: {{ supplier.overdue }}
                    </span>
                    <span class="text-slate-600">
                        {{ $t("parties.last_payment") }}:
                        {{ $datetime(supplier.last_payment_at ?? "—") }}
                    </span>
                </li>
            </ul>

            <Pagination :links="props.suppliers.links" />
        </div>
    </AppLayout>
</template>
