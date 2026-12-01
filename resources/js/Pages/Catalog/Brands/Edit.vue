<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Edit a brand (F3.1).
const props = defineProps<{
    business: { id: number; name: string };
    brand: { id: number; name: string; logo_path: string | null; is_active: boolean };
}>();

const form = useForm({
    name: props.brand.name,
    is_active: props.brand.is_active,
});

function submit(): void {
    form.patch(`/businesses/${props.business.id}/brands/${props.brand.id}`);
}
</script>

<template>
    <AppLayout :title="$t('catalog.edit_brand')">
        <h1>{{ $t("catalog.edit_brand") }}</h1>

        <form @submit.prevent="submit">
            <label>
                {{ $t("catalog.name") }}
                <input v-model="form.name" type="text" required />
            </label>
            <div v-if="form.errors.name">{{ form.errors.name }}</div>
            <label>
                <input v-model="form.is_active" type="checkbox" />
                {{ $t("catalog.active") }}
            </label>
            <button type="submit" :disabled="form.processing">
                {{ $t("app.save") }}
            </button>
        </form>
    </AppLayout>
</template>
