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
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("catalog.label_templates") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="submitCreate"
            >
                <div>
                    <label for="name" class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.name_ar") }}
                    </label>
                    <input
                        id="name"
                        v-model="form.name"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>
                <div>
                    <label for="width_mm" class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.label_size") }}
                    </label>
                    <div class="mt-1 flex items-center gap-2">
                        <input
                            id="width_mm"
                            v-model="form.width_mm"
                            type="number"
                            step="0.1"
                            min="20"
                            max="210"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <span class="text-sm text-slate-500">×</span>
                        <input
                            id="height_mm"
                            v-model="form.height_mm"
                            type="number"
                            step="0.1"
                            min="10"
                            max="297"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                </div>
                <div>
                    <label for="columns" class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.label_columns") }}
                    </label>
                    <input
                        id="columns"
                        v-model.number="form.columns"
                        type="number"
                        min="1"
                        max="10"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("app.create") }}
                </button>
            </form>

            <EmptyState v-if="templates.length === 0" :title="$t('catalog.label_templates')" />
            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="template in templates"
                    :key="template.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >
                    {{ template.name }} — {{ template.width_mm }} × {{ template.height_mm }} —
                    {{ template.columns }}
                    <span v-if="template.is_default">{{ $t("app.default") }}</span>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
