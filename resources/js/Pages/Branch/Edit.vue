<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../Layouts/AppLayout.vue";

// Branch edit (F2.3): bilingual names.
interface BusinessRow {
    id: number;
    name: string;
}

interface BranchRow {
    id: number;
    name_ar: string;
    name_en: string;
    status: string;
}

const props = defineProps<{
    business: BusinessRow;
    branch: BranchRow;
}>();

const form = useForm({
    name_ar: props.branch.name_ar,
    name_en: props.branch.name_en,
});

function submit(): void {
    form.patch(`/businesses/${props.business.id}/branches/${props.branch.id}`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-md flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("business.edit_branch") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                novalidate
                @submit.prevent="submit"
            >
                <div>
                    <label for="name_ar" class="block text-sm font-medium text-slate-700">
                        {{ $t("business.name_ar") }}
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
                        {{ $t("business.name_en") }}
                    </label>
                    <input
                        id="name_en"
                        v-model="form.name_en"
                        type="text"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.name_en" class="mt-1 text-sm text-red-600">
                        {{ form.errors.name_en }}
                    </p>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("business.save") }}
                </button>
            </form>

            <a
                :href="`/businesses/${props.business.id}/branches/${props.branch.id}`"
                class="text-sm font-medium text-slate-700 hover:underline"
            >
                {{ $t("business.back_to_business") }}
            </a>
        </div>
    </AppLayout>
</template>
