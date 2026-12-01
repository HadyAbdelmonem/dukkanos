<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Edit a category (F3.1). Changing the parent runs the cycle
// check in the Action.
const props = defineProps<{
    business: { id: number; name: string };
    category: {
        id: number;
        name_ar: string;
        name_en: string | null;
        parent_id: number | null;
        status: string;
    };
    parents: { id: number; name_ar: string }[];
}>();

const form = useForm({
    name_ar: props.category.name_ar,
    name_en: props.category.name_en ?? "",
    parent_id: (props.category.parent_id ?? "") as string | number,
});

function submit(): void {
    form.patch(`/businesses/${props.business.id}/categories/${props.category.id}`);
}
</script>

<template>
    <AppLayout :title="$t('catalog.edit_category')">
        <h1>{{ $t("catalog.edit_category") }}</h1>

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
                {{ $t("app.save") }}
            </button>
        </form>
    </AppLayout>
</template>
