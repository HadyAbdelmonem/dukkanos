<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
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
</script>

<template>
    <AppLayout :title="$t('catalog.brands')">
        <h1>{{ $t("catalog.brands") }}</h1>

        <form @submit.prevent="submit">
            <label>
                {{ $t("catalog.name") }}
                <input v-model="form.name" type="text" required />
            </label>
            <div v-if="form.errors.name">{{ form.errors.name }}</div>
            <button type="submit" :disabled="form.processing">
                {{ $t("catalog.create_brand") }}
            </button>
        </form>

        <EmptyState v-if="brands.data.length === 0" :title="$t('catalog.no_brands')" />

        <table v-else>
            <thead>
                <tr>
                    <th>{{ $t("catalog.name") }}</th>
                    <th>{{ $t("catalog.status") }}</th>
                    <th>{{ $t("catalog.products") }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="brand in brands.data" :key="brand.id">
                    <td>{{ brand.name }}</td>
                    <td>
                        {{ brand.is_active ? $t("catalog.active") : $t("catalog.archived") }}
                    </td>
                    <td>{{ brand.products_count }}</td>
                    <td>
                        <a :href="`/businesses/${business.id}/brands/${brand.id}/edit`">{{
                            $t("app.edit")
                        }}</a>
                        <button v-if="brand.is_active" type="button" @click="archiveId = brand.id">
                            {{ $t("catalog.archive_brand") }}
                        </button>
                    </td>
                </tr>
            </tbody>
        </table>

        <div v-if="brands.last_page > 1">
            <a v-if="brands.prev_page_url" :href="brands.prev_page_url">{{ $t("app.previous") }}</a>
            <span>{{ brands.current_page }} / {{ brands.last_page }}</span>
            <a v-if="brands.next_page_url" :href="brands.next_page_url">{{ $t("app.next") }}</a>
        </div>

        <ConfirmDialog
            :open="archiveId !== null"
            :title="$t('catalog.archive_brand')"
            :message="$t('catalog.archive_brand')"
            @cancel="archiveId = null"
            @confirm="confirmArchive"
        />
    </AppLayout>
</template>
