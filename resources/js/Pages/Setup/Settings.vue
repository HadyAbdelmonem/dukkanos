<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../Layouts/AppLayout.vue";

// Wizard step 2 (F2.8): currency, timezone, fiscal year.
const props = defineProps<{
    business: { id: number; name: string };
    settings: { currency: string; timezone: string; fiscal_year_start: string };
    currencies: { code: string; name_ar: string; name_en: string; symbol: string }[];
}>();

const form = useForm({
    currency: props.settings.currency,
    timezone: props.settings.timezone,
    fiscal_year_start: props.settings.fiscal_year_start,
});
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-xl flex-col gap-6">
            <div>
                <h1 class="text-2xl font-bold">{{ $t("setup.title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t("setup.step", { current: "2", total: "4" }) }} — {{ props.business.name }}
                </p>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                novalidate
                @submit.prevent="form.post('/setup/settings')"
            >
                <h2 class="text-base font-semibold">{{ $t("setup.settings") }}</h2>
                <p class="text-sm text-slate-500">{{ $t("setup.settings_hint") }}</p>
                <div>
                    <label class="mb-1 block text-sm font-medium" for="currency">
                        {{ $t("setup.currency") }}
                    </label>
                    <select
                        id="currency"
                        v-model="form.currency"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="currency in props.currencies"
                            :key="currency.code"
                            :value="currency.code"
                        >
                            {{ currency.code }} — {{ currency.name_ar }}
                        </option>
                    </select>
                    <p v-if="form.errors.currency" class="mt-1 text-sm text-red-600">
                        {{ form.errors.currency }}
                    </p>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium" for="timezone">
                        {{ $t("setup.timezone") }}
                    </label>
                    <input
                        id="timezone"
                        v-model="form.timezone"
                        type="text"
                        required
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.timezone" class="mt-1 text-sm text-red-600">
                        {{ form.errors.timezone }}
                    </p>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium" for="fiscal_year_start">
                        {{ $t("setup.fiscal_year_start") }}
                    </label>
                    <input
                        id="fiscal_year_start"
                        v-model="form.fiscal_year_start"
                        type="text"
                        required
                        placeholder="01-01"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.fiscal_year_start" class="mt-1 text-sm text-red-600">
                        {{ form.errors.fiscal_year_start }}
                    </p>
                </div>
                <div class="flex items-center gap-3">
                    <a
                        href="/setup/business"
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
