<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Edit a unit of measure (F3.2).
const props = defineProps<{
    business: { id: number; name: string };
    unit: {
        id: number;
        name_ar: string;
        name_en: string | null;
        symbol: string;
        precision: number;
    };
}>();

const form = useForm({
    name_ar: props.unit.name_ar,
    name_en: props.unit.name_en ?? "",
    symbol: props.unit.symbol,
    precision: props.unit.precision,
});

function submit(): void {
    form.put(`/businesses/${props.business.id}/units/${props.unit.id}`);
}
</script>

<template>
    <AppLayout :title="$t('units.edit')">
        <h1>{{ $t("units.edit") }}</h1>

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
                {{ $t("units.save") }}
            </button>
        </form>
    </AppLayout>
</template>
