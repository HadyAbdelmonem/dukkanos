<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Categories (F3.1). Hierarchical: a category may have a parent;
// archiving refuses while it has active children or products.
interface CategoryRow {
    id: number;
    parent_id: number | null;
    parent_name: string | null;
    depth: number;
    name_ar: string;
    name_en: string | null;
    status: string;
    children_count: number;
    products_count: number;
}

interface Paginator {
    data: CategoryRow[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    categories: Paginator;
    parents: { id: number; name_ar: string }[];
    filters: { q: string | null };
}>();

const form = useForm({
    name_ar: "",
    name_en: "",
    parent_id: "" as string | number,
});

const archiveId = ref<number | null>(null);

function submit(): void {
    form.post(`/businesses/${props.business.id}/categories`, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}

function confirmArchive(): void {
    if (archiveId.value === null) {
        return;
    }
    router.post(
        `/businesses/${props.business.id}/categories/${archiveId.value}/archive`,
        {},
        { preserveScroll: true },
    );
    archiveId.value = null;
}
const restoreForm = useForm({ status: "active" });

function restore(id: number): void {
    if (restoreForm.processing) return;
    restoreForm.patch(`/businesses/${props.business.id}/categories/${id}`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <AppLayout :title="$t('catalog.categories')">
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <SalesFormErrors :errors="restoreForm.errors" />
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("catalog.categories") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                novalidate
                @submit.prevent="submit"
            >
                <div>
                    <label for="name_ar" class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.name_ar") }}
                    </label>
                    <input
                        id="name_ar"
                        v-model="form.name_ar"
                        type="text"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.name_ar" class="mt-1 text-sm text-red-600">
                        {{ form.errors.name_ar }}
                    </p>
                </div>
                <div>
                    <label for="name_en" class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.name_en") }}
                    </label>
                    <input
                        id="name_en"
                        v-model="form.name_en"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.name_en" class="mt-1 text-sm text-red-600">
                        {{ form.errors.name_en }}
                    </p>
                </div>
                <div>
                    <label for="parent_id" class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.parent_category") }}
                    </label>
                    <select
                        id="parent_id"
                        v-model="form.parent_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("catalog.no_parent") }}</option>
                        <option v-for="parent in parents" :key="parent.id" :value="parent.id">
                            {{ parent.name_ar }}
                        </option>
                    </select>
                    <p v-if="form.errors.parent_id" class="mt-1 text-sm text-red-600">
                        {{ form.errors.parent_id }}
                    </p>
                </div>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("catalog.create_category") }}
                </button>
            </form>

            <form
                method="get"
                class="flex items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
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
                <button
                    type="submit"
                    class="shrink-0 rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("app.actions.search") }}
                </button>
            </form>

            <EmptyState
                v-if="categories.data.length === 0"
                :title="
                    $t(
                        props.filters.q?.trim()
                            ? 'catalog.no_categories_match'
                            : 'catalog.no_categories',
                    )
                "
            />

            <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("catalog.name_ar") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("catalog.parent_category") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("catalog.children_count") }}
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
                            v-for="category in categories.data"
                            :key="category.id"
                            class="border-t border-slate-200"
                        >
                            <td
                                class="px-4 py-2 font-medium"
                                :style="{ paddingInlineStart: `${1 + category.depth * 1.5}rem` }"
                            >
                                <span class="min-w-0 [overflow-wrap:anywhere]">{{
                                    category.name_ar
                                }}</span>
                            </td>
                            <td class="px-4 py-2">
                                <span class="min-w-0 [overflow-wrap:anywhere]">{{
                                    category.parent_name ?? "—"
                                }}</span>
                            </td>
                            <td class="px-4 py-2">{{ category.children_count }}</td>
                            <td class="px-4 py-2">
                                <span
                                    :class="
                                        category.status === 'active'
                                            ? 'rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800'
                                            : 'rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700'
                                    "
                                >
                                    {{
                                        category.status === "active"
                                            ? $t("catalog.active")
                                            : $t("catalog.archived")
                                    }}
                                </span>
                            </td>
                            <td class="px-4 py-2">{{ category.products_count }}</td>
                            <td class="px-4 py-2">
                                <div class="flex items-center gap-2">
                                    <a
                                        :href="`/businesses/${business.id}/categories/${category.id}/edit`"
                                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                    >
                                        {{ $t("app.edit") }}
                                    </a>
                                    <button
                                        v-if="category.status === 'active'"
                                        type="button"
                                        class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                                        @click="archiveId = category.id"
                                    >
                                        {{ $t("catalog.archive_category") }}
                                    </button>
                                    <button
                                        v-else
                                        type="button"
                                        :disabled="restoreForm.processing"
                                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium"
                                        @click="restore(category.id)"
                                    >
                                        {{ $t("catalog.reactivate") }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="categories.last_page > 1" class="flex items-center gap-3 text-sm">
                <a
                    v-if="categories.prev_page_url"
                    :href="categories.prev_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("app.previous") }}
                </a>
                <span>{{ categories.current_page }} / {{ categories.last_page }}</span>
                <a
                    v-if="categories.next_page_url"
                    :href="categories.next_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("app.next") }}
                </a>
            </div>
        </div>

        <ConfirmDialog
            :open="archiveId !== null"
            :title="$t('catalog.archive_category')"
            :message="$t('catalog.archive_category_confirm')"
            @cancel="archiveId = null"
            @confirm="confirmArchive"
        />
    </AppLayout>
</template>
