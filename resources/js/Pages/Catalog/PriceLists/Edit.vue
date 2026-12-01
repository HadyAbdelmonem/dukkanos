<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Edit a price list (F3.3).
const props = defineProps<{
    business: { id: number; name: string };
    priceList: { id: number; name: string; status: string };
}>();

const form = useForm({ name: props.priceList.name });

function submit(): void {
    form.put(`/businesses/${props.business.id}/price-lists/${props.priceList.id}`);
}
</script>

<template>
    <AppLayout :title="$t('pricing.edit')">
        <h1>{{ $t("pricing.edit") }}</h1>

        <form @submit.prevent="submit">
            <label>
                {{ $t("pricing.name") }}
                <input v-model="form.name" type="text" required />
            </label>
            <div v-if="form.errors.name">{{ form.errors.name }}</div>
            <button type="submit" :disabled="form.processing">
                {{ $t("pricing.save") }}
            </button>
        </form>
    </AppLayout>
</template>
