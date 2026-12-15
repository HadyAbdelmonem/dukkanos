<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { onBeforeUnmount, watch } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Catalogue search (F3.4, ADR-009).
interface ResultRow {
    id: number;
    name_ar: string;
    name_en: string | null;
    sku: string;
    barcode: string | null;
    status: string;
    category_name: string | null;
    stock_available: string | null;
    price: string | null;
}

interface Paginator {
    data: ResultRow[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    query: string;
    results: Paginator | null;
}>();

const form = useForm({ q: props.query });

function submit(): void {
    router.get(`/businesses/${props.business.id}/search`, form.data(), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

// Live search while typing (debounced).
let debounce: ReturnType<typeof setTimeout> | null = null;
watch(
    () => form.q,
    () => {
        if (debounce !== null) {
            clearTimeout(debounce);
        }
        debounce = setTimeout(submit, 350);
    },
);
onBeforeUnmount(() => {
    if (debounce !== null) {
        clearTimeout(debounce);
    }
});
</script>

<template>
    <AppLayout :title="$t('search.title')">
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("search.title") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="submit"
            >
                <div>
                    <label for="q" class="block text-sm font-medium text-slate-700">
                        {{ $t("search.query") }}
                    </label>
                    <input
                        id="q"
                        v-model="form.q"
                        type="text"
                        :placeholder="$t('search.placeholder')"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>
                <button
                    type="submit"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("search.button") }}
                </button>
            </form>

            <EmptyState v-if="results === null" :title="$t('search.empty_query')" />
            <EmptyState v-else-if="results.data.length === 0" :title="$t('search.no_results')" />

            <div v-else class="flex flex-col gap-4">
                <h2 class="text-base font-semibold">
                    {{ $t("search.results") }} ({{ results.total }})
                </h2>
                <ul class="flex flex-col gap-3">
                    <li
                        v-for="row in results.data"
                        :key="row.id"
                        class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                    >
                        <a
                            :href="`/businesses/${business.id}/products/${row.id}`"
                            class="font-medium text-slate-900 hover:underline"
                        >
                            {{ row.name_ar }}
                        </a>
                        <span class="text-slate-500">
                            — {{ $t("search.sku") }}: {{ row.sku }}
                            <span v-if="row.barcode">
                                — {{ $t("search.barcode") }}: {{ row.barcode }}
                            </span>
                            <span v-if="row.category_name">
                                — {{ $t("search.category") }}: {{ row.category_name }}
                            </span>
                            <span v-if="row.price !== null">
                                — {{ $t("search.price") }}: {{ row.price }}
                            </span>
                            <span v-if="row.stock_available !== null">
                                — {{ $t("search.stock_available") }}: {{ row.stock_available }}
                            </span>
                            —
                            <span
                                :class="
                                    row.status === 'active'
                                        ? 'rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800'
                                        : 'rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700'
                                "
                            >
                                {{ $t(`search.status_${row.status}`) }}
                            </span>
                        </span>
                    </li>
                </ul>
                <div v-if="results.last_page > 1" class="flex items-center gap-3 text-sm">
                    <a
                        v-if="results.prev_page_url"
                        :href="results.prev_page_url"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("app.previous") }}
                    </a>
                    <span>{{ results.current_page }} / {{ results.last_page }}</span>
                    <a
                        v-if="results.next_page_url"
                        :href="results.next_page_url"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("app.next") }}
                    </a>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
