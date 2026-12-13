<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../Layouts/AppLayout.vue";

// Business edit (F2.3): name + activity preset. Currency/timezone
// live in settings, not here.
interface BusinessRow {
    id: number;
    name: string;
    activity_preset: string;
    subdomain: string | null;
    shop_address: string | null;
}

const props = defineProps<{
    business: BusinessRow;
    activityPresets: string[];
}>();

const form = useForm({
    name: props.business.name,
    activity_preset: props.business.activity_preset,
});

function submit(): void {
    form.patch(`/businesses/${props.business.id}`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-md flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("business.edit_business") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                novalidate
                @submit.prevent="submit"
            >
                <div>
                    <label for="name" class="block text-sm font-medium text-slate-700">
                        {{ $t("business.name") }}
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
                    <label for="activity_preset" class="block text-sm font-medium text-slate-700">
                        {{ $t("business.activity_preset") }}
                    </label>
                    <select
                        id="activity_preset"
                        v-model="form.activity_preset"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="preset in props.activityPresets"
                            :key="preset"
                            :value="preset"
                        >
                            {{ $t(`business.activity_${preset}`) }}
                        </option>
                    </select>
                    <p v-if="form.errors.activity_preset" class="mt-1 text-sm text-red-600">
                        {{ form.errors.activity_preset }}
                    </p>
                </div>

                <div v-if="business.shop_address">
                    <span class="block text-sm font-medium text-slate-700">
                        {{ $t("platform.shop_address") }}
                    </span>
                    <p class="mt-1 text-sm font-semibold" dir="ltr">
                        {{ business.shop_address }}
                    </p>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $t("platform.shop_address_hint") }}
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
                :href="`/businesses/${props.business.id}`"
                class="text-sm font-medium text-slate-700 hover:underline"
            >
                {{ $t("business.back_to_business") }}
            </a>
        </div>
    </AppLayout>
</template>
