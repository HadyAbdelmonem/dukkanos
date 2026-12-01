<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Price lists (F3.3).
interface PriceListRow {
    id: number;
    name: string;
    status: string;
    prices_count: number;
}

interface Paginator {
    data: PriceListRow[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    priceLists: Paginator;
}>();

const form = useForm({ name: "" });
const archiveId = ref<number | null>(null);

function submit(): void {
    form.post(`/businesses/${props.business.id}/price-lists`, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}

function confirmArchive(): void {
    if (archiveId.value === null) {
        return;
    }
    router.post(
        `/businesses/${props.business.id}/price-lists/${archiveId.value}/archive`,
        {},
        { preserveScroll: true },
    );
    archiveId.value = null;
}
</script>

<template>
    <AppLayout :title="$t('pricing.title')">
        <h1>{{ $t("pricing.title") }}</h1>

        <form @submit.prevent="submit">
            <label>
                {{ $t("pricing.name") }}
                <input v-model="form.name" type="text" required />
            </label>
            <div v-if="form.errors.name">{{ form.errors.name }}</div>
            <button type="submit" :disabled="form.processing">
                {{ $t("pricing.create") }}
            </button>
        </form>

        <EmptyState v-if="priceLists.data.length === 0" :title="$t('pricing.title')" />

        <table v-else>
            <thead>
                <tr>
                    <th>{{ $t("pricing.name") }}</th>
                    <th>{{ $t("pricing.status") }}</th>
                    <th>{{ $t("pricing.prices_count") }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="list in priceLists.data" :key="list.id">
                    <td>{{ list.name }}</td>
                    <td>{{ list.status }}</td>
                    <td>{{ list.prices_count }}</td>
                    <td>
                        <a :href="`/businesses/${business.id}/price-lists/${list.id}/edit`">{{
                            $t("app.edit")
                        }}</a>
                        <button
                            v-if="list.status === 'active'"
                            type="button"
                            @click="archiveId = list.id"
                        >
                            {{ $t("pricing.archive") }}
                        </button>
                    </td>
                </tr>
            </tbody>
        </table>

        <div v-if="priceLists.last_page > 1">
            <a v-if="priceLists.prev_page_url" :href="priceLists.prev_page_url">{{
                $t("app.previous")
            }}</a>
            <span>{{ priceLists.current_page }} / {{ priceLists.last_page }}</span>
            <a v-if="priceLists.next_page_url" :href="priceLists.next_page_url">{{
                $t("app.next")
            }}</a>
        </div>

        <ConfirmDialog
            :open="archiveId !== null"
            :title="$t('pricing.archive')"
            :message="$t('pricing.archive')"
            @cancel="archiveId = null"
            @confirm="confirmArchive"
        />
    </AppLayout>
</template>
