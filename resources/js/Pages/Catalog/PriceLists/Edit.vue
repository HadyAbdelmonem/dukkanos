<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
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

function reactivate(): void {
    router.put(
        `/businesses/${props.business.id}/price-lists/${props.priceList.id}`,
        { status: "active" },
        { preserveScroll: true },
    );
}
</script>

<template>
    <AppLayout :title="$t('pricing.edit')">
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("pricing.edit") }}</h1>
                <p class="mt-2 flex items-center gap-3 text-sm">
                    <span
                        :class="
                            props.priceList.status === 'active'
                                ? 'rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800'
                                : 'rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700'
                        "
                    >
                        {{
                            props.priceList.status === "active"
                                ? $t("catalog.active")
                                : $t("catalog.archived")
                        }}
                    </span>
                    <button
                        v-if="props.priceList.status !== 'active'"
                        type="button"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="reactivate"
                    >
                        {{ $t("pricing.reactivate") }}
                    </button>
                </p>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                novalidate
                @submit.prevent="submit"
            >
                <div>
                    <label for="name" class="block text-sm font-medium text-slate-700">
                        {{ $t("pricing.name") }}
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
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("pricing.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
