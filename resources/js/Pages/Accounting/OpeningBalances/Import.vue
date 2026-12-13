<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Opening balances CSV import (F12.8), step 1: upload the file.
// Columns: gl_account_code, side, amount. Nothing is posted here —
// the next step previews the rows first.
const props = defineProps<{
    business: { id: number; name: string };
    sample: string;
}>();

const form = useForm({
    file: null as File | null,
    posted_at: new Date().toISOString().slice(0, 10),
});

function submit(): void {
    form.post(`/businesses/${props.business.id}/accounting/opening-balances/import/preview`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("opening_import.title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $t("opening_import.intro") }}</p>
                <p class="mt-1 text-sm font-medium text-slate-700">
                    {{ $t("opening_import.columns") }}
                </p>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                novalidate
                @submit.prevent="submit"
            >
                <div>
                    <label for="file" class="block text-sm font-medium text-slate-700">
                        {{ $t("opening_import.upload") }}
                    </label>
                    <input
                        id="file"
                        type="file"
                        accept=".csv,text/csv"
                        required
                        class="mt-1 w-full text-sm"
                        @change="form.file = ($event.target as HTMLInputElement).files?.[0] ?? null"
                    />
                    <p v-if="form.errors.file" class="mt-1 text-sm text-red-600">
                        {{ form.errors.file }}
                    </p>
                </div>

                <div>
                    <label for="posted_at" class="block text-sm font-medium text-slate-700">
                        {{ $t("opening_import.posted_at") }}
                    </label>
                    <input
                        id="posted_at"
                        v-model="form.posted_at"
                        type="date"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.posted_at" class="mt-1 text-sm text-red-600">
                        {{ $datetime(form.errors.posted_at) }}
                    </p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <a
                        :href="`/businesses/${props.business.id}/accounting/opening-balances/import/template`"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("opening_import.download_template") }}
                    </a>
                    <Link
                        :href="`/businesses/${props.business.id}/accounting/opening-balances`"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("opening_import.back_to_manual") }}
                    </Link>
                </div>

                <div>
                    <p class="text-sm font-medium text-slate-700">CSV</p>
                    <pre class="mt-1 overflow-auto rounded-lg bg-slate-100 px-3 py-2 text-xs">{{
                        props.sample
                    }}</pre>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-fit rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("opening_import.upload") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
