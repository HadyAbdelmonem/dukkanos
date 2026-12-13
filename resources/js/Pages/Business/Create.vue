<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../Layouts/AppLayout.vue";

// Business creation (F2.3): name + activity preset. Currency and
// timezone default to EGP / Africa/Cairo and live in settings.
const props = defineProps<{
    activityPresets: string[];
}>();

const form = useForm({
    name: "",
    activity_preset: props.activityPresets[0] ?? "general",
    is_sandbox: false,
});

function submit(): void {
    form.post("/businesses");
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-md flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("business.create_business") }}</h1>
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

                <div
                    class="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2"
                >
                    <input
                        id="is_sandbox"
                        v-model="form.is_sandbox"
                        type="checkbox"
                        class="mt-0.5"
                    />
                    <label for="is_sandbox" class="text-sm text-slate-700">
                        <span class="font-medium">{{ $t("onboarding.create_sandbox") }}</span>
                        <span class="block text-slate-500">{{
                            $t("onboarding.create_sandbox_hint")
                        }}</span>
                    </label>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("business.create_business") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
