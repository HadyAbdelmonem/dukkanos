<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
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
    });
}
</script>

<template>
    <AppLayout :title="$t('search.title')">
        <h1>{{ $t("search.title") }}</h1>

        <form @submit.prevent="submit">
            <label>
                {{ $t("search.query") }}
                <input v-model="form.q" type="text" :placeholder="$t('search.placeholder')" />
            </label>
            <button type="submit">{{ $t("search.button") }}</button>
        </form>

        <EmptyState v-if="results === null" :title="$t('search.empty_query')" />
        <EmptyState v-else-if="results.data.length === 0" :title="$t('search.no_results')" />

        <div v-else>
            <h2>{{ $t("search.results") }} ({{ results.total }})</h2>
            <ul>
                <li v-for="row in results.data" :key="row.id">
                    <a :href="`/businesses/${business.id}/products/${row.id}`">
                        {{ row.name_ar }}
                    </a>
                    — {{ $t("search.sku") }}: {{ row.sku }}
                    <span v-if="row.barcode"> — {{ $t("search.barcode") }}: {{ row.barcode }}</span>
                </li>
            </ul>
            <div v-if="results.last_page > 1">
                <a v-if="results.prev_page_url" :href="results.prev_page_url">{{
                    $t("app.previous")
                }}</a>
                <span>{{ results.current_page }} / {{ results.last_page }}</span>
                <a v-if="results.next_page_url" :href="results.next_page_url">{{
                    $t("app.next")
                }}</a>
            </div>
        </div>
    </AppLayout>
</template>
