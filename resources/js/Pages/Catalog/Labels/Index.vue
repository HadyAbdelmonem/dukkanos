<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Label templates (F3.8): sizes in millimetres, labels
// per sheet row, and which fields a label shows.
interface LabelTemplateRow {
    id: number;
    name: string;
    width_mm: string;
    height_mm: string;
    columns: number;
    show_name: boolean;
    show_price: boolean;
    show_sku: boolean;
    is_default: boolean;
}

const props = defineProps<{
    business: { id: number; name: string };
    templates: LabelTemplateRow[];
}>();

const form = useForm({
    name: "",
    width_mm: "50.0",
    height_mm: "30.0",
    columns: 1,
    show_name: true,
    show_price: true,
    show_sku: true,
    is_default: false,
});

function submitCreate(): void {
    form.post(`/businesses/${props.business.id}/catalog/labels`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <AppLayout>
        <h1>{{ $t("catalog.label_templates") }}</h1>

        <form @submit.prevent="submitCreate">
            <label>
                {{ $t("catalog.name_ar") }}
                <input v-model="form.name" type="text" />
            </label>
            <label>
                {{ $t("catalog.label_template") }}
                <input v-model="form.width_mm" type="number" step="0.1" min="20" max="210" />
                ×
                <input v-model="form.height_mm" type="number" step="0.1" min="10" max="297" />
            </label>
            <label>
                <input v-model.number="form.columns" type="number" min="1" max="10" />
            </label>
            <button type="submit" :disabled="form.processing">
                {{ $t("app.create") }}
            </button>
        </form>

        <EmptyState v-if="templates.length === 0" :title="$t('catalog.label_templates')" />
        <ul v-else>
            <li v-for="template in templates" :key="template.id">
                {{ template.name }} — {{ template.width_mm }} × {{ template.height_mm }} —
                {{ template.columns }}
                <span v-if="template.is_default">{{ $t("app.default") }}</span>
            </li>
        </ul>
    </AppLayout>
</template>
