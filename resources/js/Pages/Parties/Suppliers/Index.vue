<script setup lang="ts">
import { Link, router } from "@inertiajs/vue3";
import { reactive } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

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
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("parties.suppliers") }}</h1>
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
                <button
                    type="submit"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("app.actions.search") }}
                </button>
            </form>

            <p class="text-sm text-slate-500">{{ props.suppliers.total }}</p>

            <EmptyState v-if="props.suppliers.data.length === 0" :title="$t('parties.suppliers')" />

            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="supplier in props.suppliers.data"
                    :key="supplier.id"
                    class="flex items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <Link
                        :href="`/businesses/${props.business.id}/parties/suppliers/${supplier.id}`"
                        class="text-sm font-medium text-slate-900 hover:underline"
                    >
                        {{ supplier.code }} — {{ supplier.name }}
                    </Link>
                    <span class="shrink-0 text-sm text-slate-500">
                        {{ supplier.phone }} — {{ supplier.status }}
                    </span>
                </li>
            </ul>

            <nav v-if="props.suppliers.links.length > 0" class="flex flex-wrap items-center gap-2">
                <Link
                    v-for="link in props.suppliers.links"
                    :key="link.label"
                    :href="link.url ?? ''"
                    :class="{ 'border-slate-900 bg-slate-900 text-white': link.active }"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ link.label }}
                </Link>
            </nav>
        </div>
    </AppLayout>
</template>
