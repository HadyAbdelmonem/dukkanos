<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Price history viewer (F3.3, E3.4). Read-only by design.
interface HistoryRow {
    id: number;
    change_type: string;
    old_value: string | null;
    new_value: string | null;
    reason: string | null;
    batch_id: string | null;
    created_at: string;
    changed_by: { id: number; name: string } | null;
}

interface Paginator {
    data: HistoryRow[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
}

defineProps<{
    business: { id: number; name: string };
    product: { id: number; name_ar: string };
    history: Paginator;
}>();
</script>

<template>
    <AppLayout :title="$t('pricing.history')">
        <h1>{{ $t("pricing.history") }} — {{ product.name_ar }}</h1>

        <EmptyState v-if="history.data.length === 0" :title="$t('pricing.empty_history')" />

        <table v-else>
            <thead>
                <tr>
                    <th>{{ $t("pricing.change_type") }}</th>
                    <th>{{ $t("pricing.old_value") }}</th>
                    <th>{{ $t("pricing.new_value") }}</th>
                    <th>{{ $t("pricing.reason") }}</th>
                    <th>{{ $t("pricing.changed_by") }}</th>
                    <th>{{ $t("pricing.changed_at") }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in history.data" :key="row.id">
                    <td>{{ row.change_type }}</td>
                    <td>{{ row.old_value ?? "—" }}</td>
                    <td>{{ row.new_value ?? "—" }}</td>
                    <td>{{ row.reason ?? "—" }}</td>
                    <td>{{ row.changed_by?.name ?? "—" }}</td>
                    <td>{{ row.created_at }}</td>
                </tr>
            </tbody>
        </table>

        <div v-if="history.last_page > 1">
            <a v-if="history.prev_page_url" :href="history.prev_page_url">{{
                $t("app.previous")
            }}</a>
            <span>{{ history.current_page }} / {{ history.last_page }}</span>
            <a v-if="history.next_page_url" :href="history.next_page_url">{{ $t("app.next") }}</a>
        </div>
    </AppLayout>
</template>
