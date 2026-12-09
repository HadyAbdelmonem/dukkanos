<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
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
        onSuccess: () => form.reset(),
    });
}

const editingId = ref<number | null>(null);
const deleteId = ref<number | null>(null);
const deleteError = ref<string | null>(null);
const editForm = useForm({
    name: "",
    width_mm: "",
    height_mm: "",
    columns: 1,
    show_name: true,
    show_price: true,
    show_sku: true,
    is_default: false,
});

function startEdit(template: LabelTemplateRow): void {
    editingId.value = template.id;
    editForm.name = template.name;
    editForm.width_mm = template.width_mm;
    editForm.height_mm = template.height_mm;
    editForm.columns = template.columns;
    editForm.show_name = template.show_name;
    editForm.show_price = template.show_price;
    editForm.show_sku = template.show_sku;
    editForm.is_default = template.is_default;
    editForm.clearErrors();
}

function submitEdit(): void {
    if (editingId.value === null) {
        return;
    }
    editForm.patch(`/businesses/${props.business.id}/catalog/labels/${editingId.value}`, {
        preserveScroll: true,
        onSuccess: () => {
            editingId.value = null;
        },
    });
}

function confirmDelete(): void {
    if (deleteId.value === null) {
        return;
    }
    deleteError.value = null;
    router.delete(`/businesses/${props.business.id}/catalog/labels/${deleteId.value}`, {
        preserveScroll: true,
        onError: (errors) => {
            deleteError.value = errors.template ?? null;
        },
    });
    deleteId.value = null;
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
                <div class="flex flex-wrap gap-4">
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input
                            v-model="form.show_name"
                            type="checkbox"
                            class="h-4 w-4 rounded border-slate-300"
                        />
                        {{ $t("catalog.label_show_name") }}
                    </label>
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input
                            v-model="form.show_price"
                            type="checkbox"
                            class="h-4 w-4 rounded border-slate-300"
                        />
                        {{ $t("catalog.label_show_price") }}
                    </label>
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input
                            v-model="form.show_sku"
                            type="checkbox"
                            class="h-4 w-4 rounded border-slate-300"
                        />
                        {{ $t("catalog.label_show_sku") }}
                    </label>
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input
                            v-model="form.is_default"
                            type="checkbox"
                            class="h-4 w-4 rounded border-slate-300"
                        />
                        {{ $t("catalog.label_is_default") }}
                    </label>
                </div>
                <p v-if="form.errors.name" class="text-sm text-red-600">{{ form.errors.name }}</p>
                <p v-if="form.errors.width_mm" class="text-sm text-red-600">
                    {{ form.errors.width_mm }}
                </p>
                <p v-if="form.errors.height_mm" class="text-sm text-red-600">
                    {{ form.errors.height_mm }}
                </p>
                <p v-if="form.errors.columns" class="text-sm text-red-600">
                    {{ form.errors.columns }}
                </p>
                <p v-if="form.errors.show_name" class="text-sm text-red-600">
                    {{ form.errors.show_name }}
                </p>
                <p v-if="form.errors.show_price" class="text-sm text-red-600">
                    {{ form.errors.show_price }}
                </p>
                <p v-if="form.errors.show_sku" class="text-sm text-red-600">
                    {{ form.errors.show_sku }}
                </p>
                <p v-if="form.errors.is_default" class="text-sm text-red-600">
                    {{ form.errors.is_default }}
                </p>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("app.create") }}
                </button>
            </form>

            <p v-if="deleteError" class="text-sm text-red-600">{{ deleteError }}</p>
            <EmptyState v-if="templates.length === 0" :title="$t('catalog.no_label_templates')" />
            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="template in templates"
                    :key="template.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >
                    <div class="flex items-center justify-between gap-4">
                        <span>
                            {{ template.name }} — {{ template.width_mm }} ×
                            {{ template.height_mm }} — {{ template.columns }}
                            <span v-if="template.is_default">{{ $t("app.default") }}</span>
                        </span>
                        <span class="flex shrink-0 gap-2">
                            <button
                                type="button"
                                class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="startEdit(template)"
                            >
                                {{ $t("app.edit") }}
                            </button>
                            <button
                                type="button"
                                class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                                @click="deleteId = template.id"
                            >
                                {{ $t("app.delete") }}
                            </button>
                        </span>
                    </div>
                    <form
                        v-if="editingId === template.id"
                        class="mt-3 flex flex-col gap-3"
                        @submit.prevent="submitEdit"
                    >
                        <input
                            v-model="editForm.name"
                            type="text"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="editForm.errors.name" class="text-sm text-red-600">
                            {{ editForm.errors.name }}
                        </p>
                        <div class="flex items-center gap-2">
                            <input
                                v-model="editForm.width_mm"
                                type="number"
                                step="0.1"
                                min="20"
                                max="210"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                            <span class="text-sm text-slate-500">×</span>
                            <input
                                v-model="editForm.height_mm"
                                type="number"
                                step="0.1"
                                min="10"
                                max="297"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                            <input
                                v-model.number="editForm.columns"
                                type="number"
                                min="1"
                                max="10"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </div>
                        <p v-if="editForm.errors.width_mm" class="text-sm text-red-600">
                            {{ editForm.errors.width_mm }}
                        </p>
                        <p v-if="editForm.errors.height_mm" class="text-sm text-red-600">
                            {{ editForm.errors.height_mm }}
                        </p>
                        <p v-if="editForm.errors.columns" class="text-sm text-red-600">
                            {{ editForm.errors.columns }}
                        </p>
                        <div class="flex flex-wrap gap-4">
                            <label
                                class="flex items-center gap-2 text-sm font-medium text-slate-700"
                            >
                                <input
                                    v-model="editForm.show_name"
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-slate-300"
                                />
                                {{ $t("catalog.label_show_name") }}
                            </label>
                            <label
                                class="flex items-center gap-2 text-sm font-medium text-slate-700"
                            >
                                <input
                                    v-model="editForm.show_price"
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-slate-300"
                                />
                                {{ $t("catalog.label_show_price") }}
                            </label>
                            <label
                                class="flex items-center gap-2 text-sm font-medium text-slate-700"
                            >
                                <input
                                    v-model="editForm.show_sku"
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-slate-300"
                                />
                                {{ $t("catalog.label_show_sku") }}
                            </label>
                            <label
                                class="flex items-center gap-2 text-sm font-medium text-slate-700"
                            >
                                <input
                                    v-model="editForm.is_default"
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-slate-300"
                                />
                                {{ $t("catalog.label_is_default") }}
                            </label>
                        </div>
                        <p v-if="editForm.errors.show_name" class="text-sm text-red-600">
                            {{ editForm.errors.show_name }}
                        </p>
                        <p v-if="editForm.errors.show_price" class="text-sm text-red-600">
                            {{ editForm.errors.show_price }}
                        </p>
                        <p v-if="editForm.errors.show_sku" class="text-sm text-red-600">
                            {{ editForm.errors.show_sku }}
                        </p>
                        <p v-if="editForm.errors.is_default" class="text-sm text-red-600">
                            {{ editForm.errors.is_default }}
                        </p>
                        <button
                            type="submit"
                            :disabled="editForm.processing"
                            class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                        >
                            {{ $t("app.save") }}
                        </button>
                    </form>
                </li>
            </ul>
        </div>
        <ConfirmDialog
            :open="deleteId !== null"
            :title="$t('app.delete')"
            :message="$t('catalog.label_template')"
            @cancel="deleteId = null"
            @confirm="confirmDelete"
        />
    </AppLayout>
</template>
