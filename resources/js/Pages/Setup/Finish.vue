<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../Layouts/AppLayout.vue";

// Wizard step 4 (F2.8): the intended names of the first warehouse
// and the first cashbox. Stored as business settings until F6 /
// Phase 5 seed the real records from them.
const props = defineProps<{
    business: { id: number; name: string };
}>();

const form = useForm({
    first_warehouse_name: "",
    first_cashbox_name: "",
});
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-xl flex-col gap-6">
            <div>
                <h1 class="text-2xl font-bold">{{ $t("setup.title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t("setup.step", { current: "4", total: "4" }) }} — {{ props.business.name }}
                </p>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                novalidate
                @submit.prevent="form.post('/setup/finish')"
            >
                <h2 class="text-base font-semibold">{{ $t("setup.finish") }}</h2>
                <p class="text-sm text-slate-500">{{ $t("setup.finish_hint") }}</p>
                <div>
                    <label class="mb-1 block text-sm font-medium" for="first_warehouse_name">
                        {{ $t("setup.first_warehouse_name") }}
                    </label>
                    <input
                        id="first_warehouse_name"
                        v-model="form.first_warehouse_name"
                        type="text"
                        required
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.first_warehouse_name" class="mt-1 text-sm text-red-600">
                        {{ form.errors.first_warehouse_name }}
                    </p>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium" for="first_cashbox_name">
                        {{ $t("setup.first_cashbox_name") }}
                    </label>
                    <input
                        id="first_cashbox_name"
                        v-model="form.first_cashbox_name"
                        type="text"
                        required
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.first_cashbox_name" class="mt-1 text-sm text-red-600">
                        {{ form.errors.first_cashbox_name }}
                    </p>
                </div>
                <div class="flex items-center gap-3">
                    <a
                        href="/setup/branch"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("setup.back") }}
                    </a>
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
