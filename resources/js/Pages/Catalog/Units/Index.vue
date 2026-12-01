<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Units of measure (F3.2).
interface UnitRow {
    id: number;
    name_ar: string;
    name_en: string | null;
    symbol: string;
    precision: number;
    product_units_count: number;
}

interface Paginator {
    data: UnitRow[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    units: Paginator;
}>();

const form = useForm({ name_ar: "", name_en: "", symbol: "", precision: 0 });
const deleteId = ref<number | null>(null);

function submit(): void {
    form.post(`/businesses/${props.business.id}/units`, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}

function confirmDelete(): void {
    if (deleteId.value === null) {
        return;
    }
    router.delete(`/businesses/${props.business.id}/units/${deleteId.value}`, {
        preserveScroll: true,
    });
    deleteId.value = null;
}
</script>

<template>
    <AppLayout :title="$t('units.title')">
        <h1>{{ $t("units.title") }}</h1>

        <form @submit.prevent="submit">
            <label>
                {{ $t("units.name_ar") }}
                <input v-model="form.name_ar" type="text" required />
            </label>
            <div v-if="form.errors.name_ar">{{ form.errors.name_ar }}</div>
            <label>
                {{ $t("units.name_en") }}
                <input v-model="form.name_en" type="text" />
            </label>
            <div v-if="form.errors.name_en">{{ form.errors.name_en }}</div>
            <label>
                {{ $t("units.symbol") }}
                <input v-model="form.symbol" type="text" required />
            </label>
            <div v-if="form.errors.symbol">{{ form.errors.symbol }}</div>
            <label>
                {{ $t("units.precision") }}
                <input v-model.number="form.precision" type="number" min="0" max="3" required />
            </label>
            <div v-if="form.errors.precision">{{ form.errors.precision }}</div>
            <button type="submit" :disabled="form.processing">
                {{ $t("units.create") }}
            </button>
        </form>

        <EmptyState v-if="units.data.length === 0" :title="$t('units.empty_units')" />

        <table v-else>
            <thead>
                <tr>
                    <th>{{ $t("units.name_ar") }}</th>
                    <th>{{ $t("units.symbol") }}</th>
                    <th>{{ $t("units.precision") }}</th>
                    <th>{{ $t("units.products_using") }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="unit in units.data" :key="unit.id">
                    <td>{{ unit.name_ar }}</td>
                    <td>{{ unit.symbol }}</td>
                    <td>{{ unit.precision }}</td>
                    <td>{{ unit.product_units_count }}</td>
                    <td>
                        <a :href="`/businesses/${business.id}/units/${unit.id}/edit`">{{
                            $t("app.edit")
                        }}</a>
                        <button
                            v-if="unit.product_units_count === 0"
                            type="button"
                            @click="deleteId = unit.id"
                        >
                            {{ $t("units.delete") }}
                        </button>
                    </td>
                </tr>
            </tbody>
        </table>

        <div v-if="units.last_page > 1">
            <a v-if="units.prev_page_url" :href="units.prev_page_url">{{ $t("app.previous") }}</a>
            <span>{{ units.current_page }} / {{ units.last_page }}</span>
            <a v-if="units.next_page_url" :href="units.next_page_url">{{ $t("app.next") }}</a>
        </div>

        <ConfirmDialog
            :open="deleteId !== null"
            :title="$t('units.delete')"
            :message="$t('units.confirm_delete')"
            @cancel="deleteId = null"
            @confirm="confirmDelete"
        />
    </AppLayout>
</template>
