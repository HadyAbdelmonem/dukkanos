<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";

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
    <div class="space-y-6 p-6">
        <div>
            <h1 class="text-2xl font-bold">{{ $t("fx.title") }}</h1>
            <p class="text-sm text-slate-500">{{ $t("fx.subtitle") }}</p>
            <p class="mt-1 text-sm text-slate-500">
                {{ $t("fx.base_currency") }}: <strong>{{ props.baseCurrency }}</strong>
            </p>
        </div>

        <div class="rounded border p-4">
            <h2 class="mb-2 font-semibold">{{ $t("fx.record_rate") }}</h2>
            <form
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="form.post(`/businesses/${props.business.id}/exchange-rates`)"
            >
                <label class="text-sm">
                    <span class="block text-slate-500">{{ $t("fx.currency") }}</span>
                    <select v-model="form.currency" class="rounded border px-2 py-1">
                        <option v-for="code in currencyCodes" :key="code" :value="code">
                            {{ code }} — {{ props.currencies[code]?.name_ar }}
                        </option>
                    </select>
                </label>
                <label class="text-sm">
                    <span class="block text-slate-500">{{ $t("fx.rate") }}</span>
                    <input
                        v-model="form.rate"
                        type="number"
                        step="0.00000001"
                        min="0"
                        class="rounded border px-2 py-1"
                    />
                </label>
                <label class="text-sm">
                    <span class="block text-slate-500">{{ $t("fx.effective_from") }}</span>
                    <input
                        v-model="form.effective_from"
                        type="date"
                        class="rounded border px-2 py-1"
                    />
                </label>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded bg-slate-900 px-3 py-2 text-sm text-white disabled:opacity-50"
                >
                    {{ $t("fx.record_rate") }}
                </button>
            </form>
            <p class="mt-2 text-sm text-slate-500">{{ $t("fx.rate_hint") }}</p>
            <p v-if="form.errors.rate" class="mt-2 text-sm text-red-700">{{ form.errors.rate }}</p>
            <p v-if="form.errors.currency" class="mt-2 text-sm text-red-700">
                {{ form.errors.currency }}
            </p>
            <p v-if="form.errors.effective_from" class="mt-2 text-sm text-red-700">
                {{ form.errors.effective_from }}
            </p>
        </div>

        <div class="rounded border p-4">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-start text-slate-500">
                        <th class="py-1 text-start">{{ $t("fx.currency") }}</th>
                        <th class="py-1 text-start">{{ $t("fx.rate") }}</th>
                        <th class="py-1 text-start">{{ $t("fx.effective_from") }}</th>
                        <th class="py-1 text-start">{{ $t("fx.effective_to") }}</th>
                        <th class="py-1 text-start">{{ $t("fx.is_active") }}</th>
                        <th class="py-1 text-start"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="rate in props.rates" :key="rate.id" class="border-t">
                        <td class="py-1">{{ rate.currency }}</td>
                        <td class="py-1">{{ rate.rate }}</td>
                        <td class="py-1">{{ rate.effective_from }}</td>
                        <td class="py-1">{{ rate.effective_to ?? "—" }}</td>
                        <td class="py-1">{{ rate.is_active ? "✓" : "—" }}</td>
                        <td class="py-1">
                            <form
                                v-if="rate.is_active"
                                @submit.prevent="
                                    deactivateForm.patch(
                                        `/businesses/${props.business.id}/exchange-rates/${rate.id}/deactivate`,
                                    )
                                "
                            >
                                <button type="submit" class="text-sm text-red-700 underline">
                                    ✕
                                </button>
                            </form>
                        </td>
                    </tr>
                    <tr v-if="props.rates.length === 0">
                        <td class="py-2 text-slate-500" colspan="6">{{ $t("fx.no_rates") }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
