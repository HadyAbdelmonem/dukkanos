<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Edit a brand (F3.1).
const props = defineProps<{
    business: { id: number; name: string };
    brand: {
        id: number;
        name: string;
        logo_path: string | null;
        logo_url: string | null;
        is_active: boolean;
    };
}>();

const form = useForm({
    name: props.brand.name,
    is_active: props.brand.is_active,
    logo: null as File | null,
});

function submit(): void {
    form.patch(`/businesses/${props.business.id}/brands/${props.brand.id}`);
}
</script>

<template>
    <AppLayout :title="$t('catalog.edit_brand')">
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("catalog.edit_brand") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                novalidate
                @submit.prevent="submit"
            >
                <div>
                    <label for="name" class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.name") }}
                    </label>
                    <input
                        id="name"
                        v-model="form.name"
                        type="text"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.name" class="mt-1 text-sm text-red-600">
                        {{ form.errors.name }}
                    </p>
                </div>
                <div>
                    <label for="logo" class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.brand_logo") }}
                    </label>
                    <img
                        v-if="props.brand.logo_url"
                        :src="props.brand.logo_url"
                        :alt="props.brand.name"
                        class="mt-2 h-16 w-auto rounded-lg border border-slate-200 object-contain"
                    />
                    <input
                        id="logo"
                        type="file"
                        accept="image/png,image/jpeg"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        @change="
                            (event) => {
                                const target = event.target as HTMLInputElement;
                                form.logo = target.files?.[0] ?? null;
                            }
                        "
                    />
                    <p v-if="form.errors.logo" class="mt-1 text-sm text-red-600">
                        {{ form.errors.logo }}
                    </p>
                </div>
                <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                    <input
                        v-model="form.is_active"
                        type="checkbox"
                        class="h-4 w-4 rounded border-slate-300"
                    />
                    {{ $t("catalog.active") }}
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
