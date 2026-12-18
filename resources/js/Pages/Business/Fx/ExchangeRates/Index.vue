<script setup lang="ts">
import { formatCalendarDate } from "../../../../utils/format";
import DateField from "../../../../Components/DateField.vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../../Layouts/AppLayout.vue";
import EmptyState from "../../../../components/ui/EmptyState.vue";
import FieldError from "../../../../Components/FieldError.vue";
import Pagination from "../../../../Components/Pagination.vue";
import { businessToday } from "../../../../utils/today";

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
    rates: {
        data: Rate[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    filters?: { currency: string | null };
    canManage?: boolean;
}>();

const currencyCodes = Object.keys(props.currencies).filter((code) => code !== props.baseCurrency);

const form = useForm({
    currency: currencyCodes[0] ?? "USD",
    rate: "",
    effective_from: businessToday(),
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
                            <FieldError :message="form.errors.currency" />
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
                            <FieldError :message="form.errors.rate" />
                        </div>
                        <div>
                            <label
                                for="fx_effective_from"
                                class="block text-sm font-medium text-slate-700"
                            >
                                {{ $t("fx.effective_from") }}
                            </label>
                            <DateField
                                id="fx_effective_from"
                                v-model="form.effective_from"
                                :aria-label="$t('fx.effective_from')"
                            />
                            <FieldError :message="form.errors.effective_from" />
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
            </div>

            <form
                method="get"
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("fx.currency") }}
                    <select
                        name="currency"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("app.all") }}</option>
                        <option
                            v-for="code in currencyCodes"
                            :key="code"
                            :value="code"
                            :selected="props.filters?.currency === code"
                        >
                            {{ code }}
                        </option>
                    </select>
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("app.filter") }}
                </button>
                <a
                    :href="`/businesses/${props.business.id}/exchange-rates`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("fx.clear_filters") }}
                </a>
            </form>

            <EmptyState v-if="props.rates.data.length === 0" :title="$t('fx.no_rates')" />

            <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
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
                            v-for="rate in props.rates.data"
                            :key="rate.id"
                            class="border-b border-slate-100 last:border-0"
                        >
                            <td class="px-4 py-2">{{ rate.currency }}</td>
                            <td class="px-4 py-2">
                                {{ rate.rate.replace(/(\.\d*?)0+$/, "$1").replace(/\.$/, "") }}
                            </td>
                            <td class="px-4 py-2">{{ formatCalendarDate(rate.effective_from) }}</td>
                            <td class="px-4 py-2">
                                {{ formatCalendarDate(rate.effective_to) || "—" }}
                            </td>
                            <td class="px-4 py-2">
                                {{ rate.is_active ? $t("fx.active") : $t("fx.inactive") }}
                            </td>
                            <td class="px-4 py-2">
                                <form
                                    v-if="rate.is_active && props.canManage"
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
                                        {{ $t("fx.deactivate") }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Pagination :links="props.rates.links" />
        </div>
    </AppLayout>
</template>
