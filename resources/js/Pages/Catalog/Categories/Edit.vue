<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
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

function reactivate(): void {
    router.patch(
        `/businesses/${props.business.id}/categories/${props.category.id}`,
        { status: "active" },
        { preserveScroll: true },
    );
}
</script>

<template>
    <AppLayout :title="$t('catalog.edit_category')">
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("catalog.edit_category") }}</h1>
                <p class="mt-2 flex items-center gap-3 text-sm">
                    <span
                        :class="
                            props.category.status === 'active'
                                ? 'rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800'
                                : 'rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700'
                        "
                    >
                        {{
                            props.category.status === "active"
                                ? $t("catalog.active")
                                : $t("catalog.archived")
                        }}
                    </span>
                    <button
                        v-if="props.category.status !== 'active'"
                        type="button"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="reactivate"
                    >
                        {{ $t("catalog.reactivate") }}
                    </button>
                </p>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                novalidate
                @submit.prevent="submit"
            >
                <div>
                    <label for="name_ar" class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.name_ar") }}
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
                        {{ $t("catalog.name_en") }}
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
                    <label for="parent_id" class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.parent_category") }}
                    </label>
                    <select
                        id="parent_id"
                        v-model="form.parent_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("catalog.no_parent") }}</option>
                        <option v-for="parent in parents" :key="parent.id" :value="parent.id">
                            {{ parent.name_ar }}
                        </option>
                    </select>
                    <p v-if="form.errors.parent_id" class="mt-1 text-sm text-red-600">
                        {{ form.errors.parent_id }}
                    </p>
                </div>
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
