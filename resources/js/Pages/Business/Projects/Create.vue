<script setup lang="ts">
import { computed } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import FieldError from "../../../Components/FieldError.vue";
import SearchSelect from "../../../Components/SearchSelect.vue";

interface CustomerOption {
    id: number;
    name: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    customers: CustomerOption[];
}>();

const form = useForm({
    customer_id: "",
    name: "",
    site_address: "",
    start_date: "",
    expected_end_date: "",
    notes: "",
});

// Date sanity shown inline before submitting (the server
// enforces the same rule and its error renders below too).
const datesInvalid = computed(
    () =>
        form.start_date !== "" &&
        form.expected_end_date !== "" &&
        form.expected_end_date < form.start_date,
);

function submit(): void {
    form.post(`/businesses/${props.business.id}/projects`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("projects.create") }}</h1>
            </div>

            <form
                class="space-y-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="submit"
            >
                <div>
                    <label class="block text-sm font-medium text-slate-700">{{
                        $t("projects.customer")
                    }}</label>
                    <SearchSelect
                        v-model="form.customer_id"
                        :options="props.customers.map((c) => ({ id: c.id, label: c.name }))"
                    />
                    <FieldError :message="form.errors.customer_id" />
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">{{
                        $t("projects.name")
                    }}</label>
                    <input
                        v-model="form.name"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <FieldError :message="form.errors.name" />
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">{{
                        $t("projects.site_address")
                    }}</label>
                    <input
                        v-model="form.site_address"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <FieldError :message="form.errors.site_address" />
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-sm font-medium text-slate-700">{{
                            $t("projects.start_date")
                        }}</label>
                        <input
                            v-model="form.start_date"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <FieldError :message="form.errors.start_date" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">{{
                            $t("projects.expected_end_date")
                        }}</label>
                        <input
                            v-model="form.expected_end_date"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <FieldError :message="form.errors.expected_end_date" />
                        <p v-if="datesInvalid" class="mt-1 text-sm text-red-600">
                            {{ $t("projects.dates_invalid") }}
                        </p>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">{{
                        $t("projects.notes")
                    }}</label>
                    <textarea
                        v-model="form.notes"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <FieldError :message="form.errors.notes" />
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("projects.create") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
