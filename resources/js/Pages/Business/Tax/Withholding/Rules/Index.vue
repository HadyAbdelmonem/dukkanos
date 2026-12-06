<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../../../Layouts/AppLayout.vue";

interface Rule {
    id: number;
    category: string;
    rate: string;
    effective_from: string;
    effective_to: string | null;
    minimum_amount: string;
    is_active: boolean;
}

const props = defineProps<{
    business: { id: number; name: string };
    rules: Rule[];
    categories: string[];
    referenceRates: Record<string, string>;
}>();

const form = useForm({
    category: props.categories[0] ?? "supplies",
    rate: props.referenceRates[props.categories[0] ?? "supplies"] ?? "",
    effective_from: new Date().toISOString().slice(0, 10),
    effective_to: "",
    minimum_amount: "300.0000",
});

const deactivateForm = useForm({});
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("withholding.rules") }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $t("withholding.subtitle") }}</p>
            </div>

            <div
                class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
            >
                {{ $t("withholding.reference_rates") }}
                <br />
                {{ $t("withholding.non_resident_note") }}
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("withholding.rules") }}</h2>
                <form
                    class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2"
                    @submit.prevent="
                        form.post(`/businesses/${props.business.id}/withholding-rules`)
                    "
                >
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("withholding.category") }}
                        <select
                            v-model="form.category"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            @change="form.rate = props.referenceRates[form.category] ?? ''"
                        >
                            <option
                                v-for="category in props.categories"
                                :key="category"
                                :value="category"
                            >
                                {{ $t(`withholding.category_${category}`) }}
                            </option>
                        </select>
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("withholding.rate") }} (%)
                        <input
                            v-model="form.rate"
                            type="number"
                            step="0.01"
                            min="0"
                            max="100"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("withholding.effective_from") }}
                        <input
                            v-model="form.effective_from"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("withholding.effective_to") }}
                        <input
                            v-model="form.effective_to"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("withholding.minimum_amount") }}
                        <input
                            v-model="form.minimum_amount"
                            type="number"
                            step="0.0001"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("withholding.rules") }}
                    </button>
                </form>
                <p v-if="form.errors.rate" class="mt-1 text-sm text-red-600">
                    {{ form.errors.rate }}
                </p>
                <p v-if="form.errors.category" class="mt-1 text-sm text-red-600">
                    {{ form.errors.category }}
                </p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("withholding.category") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("withholding.rate") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("withholding.effective_from") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("withholding.effective_to") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("withholding.minimum_amount") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("withholding.is_active") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="rule in props.rules"
                                :key="rule.id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">
                                    {{ $t(`withholding.category_${rule.category}`) }}
                                </td>
                                <td class="px-4 py-2">{{ rule.rate }}%</td>
                                <td class="px-4 py-2">{{ rule.effective_from }}</td>
                                <td class="px-4 py-2">{{ rule.effective_to ?? "—" }}</td>
                                <td class="px-4 py-2">{{ rule.minimum_amount }}</td>
                                <td class="px-4 py-2">{{ rule.is_active ? "✓" : "—" }}</td>
                                <td class="px-4 py-2">
                                    <form
                                        v-if="rule.is_active"
                                        @submit.prevent="
                                            deactivateForm.patch(
                                                `/businesses/${props.business.id}/withholding-rules/${rule.id}/deactivate`,
                                            )
                                        "
                                    >
                                        <button
                                            type="submit"
                                            class="text-sm text-red-700 underline"
                                        >
                                            ✕
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <tr v-if="props.rules.length === 0">
                                <td class="px-4 py-2 text-slate-500" colspan="7">—</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
