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
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("units.edit") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                novalidate
                @submit.prevent="submit"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="name_ar" class="block text-sm font-medium text-slate-700">
                            {{ $t("units.name_ar") }}
                        </label>
                        <input
                            id="name_ar"
                            v-model="form.name_ar"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.name_ar" class="mt-1 text-sm text-red-600">
                            {{ form.errors.name_ar }}
                        </p>
                    </div>
                    <div>
                        <label for="name_en" class="block text-sm font-medium text-slate-700">
                            {{ $t("units.name_en") }}
                        </label>
                        <input
                            id="name_en"
                            v-model="form.name_en"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.name_en" class="mt-1 text-sm text-red-600">
                            {{ form.errors.name_en }}
                        </p>
                    </div>
                    <div>
                        <label for="symbol" class="block text-sm font-medium text-slate-700">
                            {{ $t("units.symbol") }}
                        </label>
                        <input
                            id="symbol"
                            v-model="form.symbol"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.symbol" class="mt-1 text-sm text-red-600">
                            {{ form.errors.symbol }}
                        </p>
                    </div>
                    <div>
                        <label for="precision" class="block text-sm font-medium text-slate-700">
                            {{ $t("units.precision") }}
                        </label>
                        <input
                            id="precision"
                            v-model.number="form.precision"
                            type="number"
                            min="0"
                            max="3"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.precision" class="mt-1 text-sm text-red-600">
                            {{ form.errors.precision }}
                        </p>
                    </div>
                </div>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("units.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
