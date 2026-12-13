<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Brands (F3.1).
interface BrandRow {
    id: number;
    name: string;
    is_active: boolean;
    products_count: number;
}

interface Paginator {
    data: BrandRow[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    brands: Paginator;
    filters: { q: string | null; status: string | null };
}>();

const form = useForm({ name: "" });
const archiveId = ref<number | null>(null);

function submit(): void {
    form.post(`/businesses/${props.business.id}/brands`, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}

function confirmArchive(): void {
    if (archiveId.value === null) {
        return;
    }
    router.post(
        `/businesses/${props.business.id}/brands/${archiveId.value}/archive`,
        {},
        { preserveScroll: true },
    );
    archiveId.value = null;
}
const restoreForm = useForm({ is_active: true });

function restore(id: number): void {
    if (restoreForm.processing) return;
    restoreForm.patch(`/businesses/${props.business.id}/brands/${id}`, { preserveScroll: true });
}
</script>

<template>
    <AppLayout :title="$t('catalog.brands')">
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <SalesFormErrors :errors="restoreForm.errors" />
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("catalog.brands") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                novalidate
                @submit.prevent="submit"
            >
                <div>
                    <label for="name" class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.name") }}
                    </label>
                    <input
                        id="name"
                        v-model="form.name"
                        type="text"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.name" class="mt-1 text-sm text-red-600">
                        {{ form.errors.name }}
                    </p>
                </div>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("catalog.create_brand") }}
                </button>
            </form>

            <form
                method="get"
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3 sm:flex-row sm:items-end"
            >
                <div class="w-full">
                    <label for="q" class="block text-sm font-medium text-slate-700">
                        {{ $t("app.actions.search") }}
                    </label>
                    <input
                        id="q"
                        name="q"
                        type="search"
                        :value="props.filters.q ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>
                <div class="w-full">
                    <label for="status" class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.status") }}
                    </label>
                    <select
                        id="status"
                        name="status"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="" :selected="!props.filters.status">
                            {{ $t("app.all") }}
                        </option>
                        <option value="active" :selected="props.filters.status === 'active'">
                            {{ $t("catalog.active") }}
                        </option>
                        <option value="archived" :selected="props.filters.status === 'archived'">
                            {{ $t("catalog.archived") }}
                        </option>
                    </select>
                </div>
                <button
                    type="submit"
                    class="shrink-0 rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("app.actions.filter") }}
                </button>
            </form>

            <EmptyState v-if="brands.data.length === 0" :title="$t('catalog.no_brands')" />

            <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("catalog.name") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("catalog.status") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("catalog.products") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="brand in brands.data"
                            :key="brand.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2 font-medium">{{ brand.name }}</td>
                            <td class="px-4 py-2">
                                <span
                                    v-if="brand.is_active"
                                    class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800"
                                >
                                    {{ $t("catalog.active") }}
                                </span>
                                <span
                                    v-else
                                    class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                                >
                                    {{ $t("catalog.archived") }}
                                </span>
                            </td>
                            <td class="px-4 py-2">{{ brand.products_count }}</td>
                            <td class="px-4 py-2">
                                <div class="flex items-center gap-2">
                                    <a
                                        :href="`/businesses/${business.id}/brands/${brand.id}/edit`"
                                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                    >
                                        {{ $t("app.edit") }}
                                    </a>
                                    <button
                                        v-if="brand.is_active"
                                        type="button"
                                        class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                                        @click="archiveId = brand.id"
                                    >
                                        {{ $t("catalog.archive_brand") }}
                                    </button>
                                    <button
                                        v-else
                                        type="button"
                                        :disabled="restoreForm.processing"
                                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium"
                                        @click="restore(brand.id)"
                                    >
                                        {{ $t("catalog.reactivate") }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="brands.last_page > 1" class="flex items-center gap-3 text-sm">
                <a
                    v-if="brands.prev_page_url"
                    :href="brands.prev_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("app.previous") }}
                </a>
                <span>{{ brands.current_page }} / {{ brands.last_page }}</span>
                <a
                    v-if="brands.next_page_url"
                    :href="brands.next_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("app.next") }}
                </a>
            </div>
        </div>

        <ConfirmDialog
            :open="archiveId !== null"
            :title="$t('catalog.archive_brand')"
            :message="$t('catalog.archive_brand_confirm')"
            @cancel="archiveId = null"
            @confirm="confirmArchive"
        />
    </AppLayout>
</template>
