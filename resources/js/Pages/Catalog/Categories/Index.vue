<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Categories (F3.1). Hierarchical: a category may have a parent;
// archiving refuses while it has active children or products.
interface CategoryRow {
    id: number;
    parent_id: number | null;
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
</script>

<template>
    <AppLayout :title="$t('catalog.categories')">
        <h1>{{ $t("catalog.categories") }}</h1>

        <form @submit.prevent="submit">
            <label>
                {{ $t("catalog.name_ar") }}
                <input v-model="form.name_ar" type="text" required />
            </label>
            <div v-if="form.errors.name_ar">{{ form.errors.name_ar }}</div>
            <label>
                {{ $t("catalog.name_en") }}
                <input v-model="form.name_en" type="text" />
            </label>
            <div v-if="form.errors.name_en">{{ form.errors.name_en }}</div>
            <label>
                {{ $t("catalog.parent_category") }}
                <select v-model="form.parent_id">
                    <option value="">{{ $t("catalog.no_parent") }}</option>
                    <option v-for="parent in parents" :key="parent.id" :value="parent.id">
                        {{ parent.name_ar }}
                    </option>
                </select>
            </label>
            <div v-if="form.errors.parent_id">{{ form.errors.parent_id }}</div>
            <button type="submit" :disabled="form.processing">
                {{ $t("catalog.create_category") }}
            </button>
        </form>

        <EmptyState v-if="categories.data.length === 0" :title="$t('catalog.no_categories')" />

        <table v-else>
            <thead>
                <tr>
                    <th>{{ $t("catalog.name_ar") }}</th>
                    <th>{{ $t("catalog.status") }}</th>
                    <th>{{ $t("catalog.products") }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="category in categories.data" :key="category.id">
                    <td>{{ category.name_ar }}</td>
                    <td>{{ category.status }}</td>
                    <td>{{ category.products_count }}</td>
                    <td>
                        <a :href="`/businesses/${business.id}/categories/${category.id}/edit`">{{
                            $t("app.edit")
                        }}</a>
                        <button
                            v-if="category.status === 'active'"
                            type="button"
                            @click="archiveId = category.id"
                        >
                            {{ $t("catalog.archive_category") }}
                        </button>
                    </td>
                </tr>
            </tbody>
        </table>

        <div v-if="categories.last_page > 1">
            <a v-if="categories.prev_page_url" :href="categories.prev_page_url">{{
                $t("app.previous")
            }}</a>
            <span>{{ categories.current_page }} / {{ categories.last_page }}</span>
            <a v-if="categories.next_page_url" :href="categories.next_page_url">{{
                $t("app.next")
            }}</a>
        </div>

        <ConfirmDialog
            :open="archiveId !== null"
            :title="$t('catalog.archive_category')"
            :message="$t('catalog.archive_category')"
            @cancel="archiveId = null"
            @confirm="confirmArchive"
        />
    </AppLayout>
</template>
