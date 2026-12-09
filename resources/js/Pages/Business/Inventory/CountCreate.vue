<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Stock count create form (F6.6, Batch C): warehouse plus the
// optional category scope the backend already supported.
const props = defineProps<{
    business: { id: number; name: string };
    warehouses: { id: number; name: string }[];
    categories: { id: number; name_ar: string }[];
}>();

const form = useForm({
    warehouse_id: props.warehouses[0]?.id ?? 0,
    category_id: null as number | null,
    notes: "",
});

function submit(): void {
    form.post(`/businesses/${props.business.id}/inventory/counts`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("stock.count") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="submit"
            >
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("stock.warehouse") }}
                    <select
                        v-model="form.warehouse_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="warehouse in props.warehouses"
                            :key="warehouse.id"
                            :value="warehouse.id"
                        >
                            {{ warehouse.name }}
                        </option>
                    </select>
                    <span
                        v-if="form.errors.warehouse_id"
                        class="mt-1 block text-sm font-normal text-red-600"
                    >
                        {{ form.errors.warehouse_id }}
                    </span>
                </label>
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("stock.category") }}
                    <select
                        v-model="form.category_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option :value="null">{{ $t("stock.all_categories") }}</option>
                        <option
                            v-for="category in props.categories"
                            :key="category.id"
                            :value="category.id"
                        >
                            {{ category.name_ar }}
                        </option>
                    </select>
                    <span class="mt-1 block text-sm font-normal text-slate-500">
                        {{ $t("stock.category_hint") }}
                    </span>
                    <span
                        v-if="form.errors.category_id"
                        class="mt-1 block text-sm font-normal text-red-600"
                    >
                        {{ form.errors.category_id }}
                    </span>
                </label>
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("app.notes") }}
                    <textarea
                        v-model="form.notes"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span
                        v-if="form.errors.notes"
                        class="mt-1 block text-sm font-normal text-red-600"
                    >
                        {{ form.errors.notes }}
                    </span>
                </label>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("app.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
