<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../../Layouts/AppLayout.vue";

interface Rate {
    id: number;
    currency: string;
    rate: string;
    effective_from: string;
    effective_to: string | null;
    is_active: boolean;
}

const props = defineProps<{
    business: { id: number; name: string };
    baseCurrency: string;
    currencies: Record<string, { name_ar: string; name_en: string; symbol: string }>;
    rates: Rate[];
}>();

const currencyCodes = Object.keys(props.currencies).filter((code) => code !== props.baseCurrency);

const form = useForm({
    currency: currencyCodes[0] ?? "USD",
    rate: "",
    effective_from: new Date().toISOString().slice(0, 10),
});

const deactivateForm = useForm({});
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("fx.title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $t("fx.subtitle") }}</p>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t("fx.base_currency") }}: <strong>{{ props.baseCurrency }}</strong>
                </p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("fx.record_rate") }}</h2>
                <form
                    class="mt-4 flex flex-col gap-4"
                    @submit.prevent="form.post(`/businesses/${props.business.id}/exchange-rates`)"
                >
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div>
                            <label
                                for="fx_currency"
                                class="block text-sm font-medium text-slate-700"
                            >
                                {{ $t("fx.currency") }}
                            </label>
                            <select
                                id="fx_currency"
                                v-model="form.currency"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option v-for="code in currencyCodes" :key="code" :value="code">
                                    {{ code }} — {{ props.currencies[code]?.name_ar }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <label for="fx_rate" class="block text-sm font-medium text-slate-700">
                                {{ $t("fx.rate") }}
                            </label>
                            <input
                                id="fx_rate"
                                v-model="form.rate"
                                type="number"
                                step="0.00000001"
                                min="0"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </div>
                        <div>
                            <label
                                for="fx_effective_from"
                                class="block text-sm font-medium text-slate-700"
                            >
                                {{ $t("fx.effective_from") }}
                            </label>
                            <input
                                id="fx_effective_from"
                                v-model="form.effective_from"
                                type="date"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </div>
                    </div>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("fx.record_rate") }}
                    </button>
                </form>
                <p class="mt-2 text-sm text-slate-500">{{ $t("fx.rate_hint") }}</p>
                <p v-if="form.errors.rate" class="mt-2 text-sm text-red-600">
                    {{ form.errors.rate }}
                </p>
                <p v-if="form.errors.currency" class="mt-2 text-sm text-red-600">
                    {{ form.errors.currency }}
                </p>
                <p v-if="form.errors.effective_from" class="mt-2 text-sm text-red-600">
                    {{ form.errors.effective_from }}
                </p>
            </div>

            <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("fx.currency") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("fx.rate") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("fx.effective_from") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("fx.effective_to") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("fx.is_active") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="rate in props.rates"
                            :key="rate.id"
                            class="border-b border-slate-100 last:border-0"
                        >
                            <td class="px-4 py-2">{{ rate.currency }}</td>
                            <td class="px-4 py-2">{{ rate.rate }}</td>
                            <td class="px-4 py-2">{{ rate.effective_from }}</td>
                            <td class="px-4 py-2">{{ rate.effective_to ?? "—" }}</td>
                            <td class="px-4 py-2">{{ rate.is_active ? "✓" : "—" }}</td>
                            <td class="px-4 py-2">
                                <form
                                    v-if="rate.is_active"
                                    @submit.prevent="
                                        deactivateForm.patch(
                                            `/businesses/${props.business.id}/exchange-rates/${rate.id}/deactivate`,
                                        )
                                    "
                                >
                                    <button
                                        type="submit"
                                        class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                                    >
                                        ✕
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <tr v-if="props.rates.length === 0">
                            <td class="px-4 py-2 text-slate-500" colspan="6">
                                {{ $t("fx.no_rates") }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
