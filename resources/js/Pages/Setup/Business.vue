<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../Layouts/AppLayout.vue";

// Wizard step 1 (F2.8): the business itself.
const props = defineProps<{
    activityPresets: string[];
}>();

const form = useForm({
    name: "",
    activity_preset: props.activityPresets[0] ?? "",
});
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-xl flex-col gap-6">
            <div>
                <h1 class="text-2xl font-bold">{{ $t("setup.title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t("setup.step", { current: "1", total: "4" }) }}
                </p>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                novalidate
                @submit.prevent="form.post('/setup/business')"
            >
                <h2 class="text-base font-semibold">{{ $t("setup.business") }}</h2>
                <p class="text-sm text-slate-500">{{ $t("setup.business_hint") }}</p>
                <div>
                    <label class="mb-1 block text-sm font-medium" for="name">
                        {{ $t("setup.name") }}
                    </label>
                    <input
                        id="name"
                        v-model="form.name"
                        type="text"
                        required
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.name" class="mt-1 text-sm text-red-600">
                        {{ form.errors.name }}
                    </p>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium" for="activity_preset">
                        {{ $t("setup.activity_preset") }}
                    </label>
                    <select
                        id="activity_preset"
                        v-model="form.activity_preset"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="preset in props.activityPresets"
                            :key="preset"
                            :value="preset"
                        >
                            {{ $t(`setup.activity_presets.${preset}`) }}
                        </option>
                    </select>
                    <p v-if="form.errors.activity_preset" class="mt-1 text-sm text-red-600">
                        {{ form.errors.activity_preset }}
                    </p>
                </div>
                <div>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("setup.next") }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
