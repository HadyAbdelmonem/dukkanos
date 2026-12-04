<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";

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
    <div class="space-y-6 p-6">
        <div>
            <h1 class="text-2xl font-bold">{{ $t("withholding.rules") }}</h1>
            <p class="text-sm text-slate-500">{{ $t("withholding.subtitle") }}</p>
        </div>

        <div class="rounded border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
            {{ $t("withholding.reference_rates") }}
            <br />
            {{ $t("withholding.non_resident_note") }}
        </div>

        <div class="rounded border p-4">
            <h2 class="mb-2 font-semibold">{{ $t("withholding.rules") }}</h2>
            <form
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="form.post(`/businesses/${props.business.id}/withholding-rules`)"
            >
                <label class="text-sm">
                    <span class="block text-slate-500">{{ $t("withholding.category") }}</span>
                    <select
                        v-model="form.category"
                        class="rounded border px-2 py-1"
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
                <label class="text-sm">
                    <span class="block text-slate-500">{{ $t("withholding.rate") }} (%)</span>
                    <input
                        v-model="form.rate"
                        type="number"
                        step="0.01"
                        min="0"
                        max="100"
                        class="rounded border px-2 py-1"
                    />
                </label>
                <label class="text-sm">
                    <span class="block text-slate-500">{{ $t("withholding.effective_from") }}</span>
                    <input
                        v-model="form.effective_from"
                        type="date"
                        class="rounded border px-2 py-1"
                    />
                </label>
                <label class="text-sm">
                    <span class="block text-slate-500">{{ $t("withholding.effective_to") }}</span>
                    <input
                        v-model="form.effective_to"
                        type="date"
                        class="rounded border px-2 py-1"
                    />
                </label>
                <label class="text-sm">
                    <span class="block text-slate-500">{{ $t("withholding.minimum_amount") }}</span>
                    <input
                        v-model="form.minimum_amount"
                        type="number"
                        step="0.0001"
                        min="0"
                        class="rounded border px-2 py-1"
                    />
                </label>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded bg-slate-900 px-3 py-2 text-sm text-white disabled:opacity-50"
                >
                    {{ $t("withholding.rules") }}
                </button>
            </form>
            <p v-if="form.errors.rate" class="mt-2 text-sm text-red-700">{{ form.errors.rate }}</p>
            <p v-if="form.errors.category" class="mt-2 text-sm text-red-700">
                {{ form.errors.category }}
            </p>
        </div>

        <div class="rounded border p-4">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-start text-slate-500">
                        <th class="py-1 text-start">{{ $t("withholding.category") }}</th>
                        <th class="py-1 text-start">{{ $t("withholding.rate") }}</th>
                        <th class="py-1 text-start">{{ $t("withholding.effective_from") }}</th>
                        <th class="py-1 text-start">{{ $t("withholding.effective_to") }}</th>
                        <th class="py-1 text-start">{{ $t("withholding.minimum_amount") }}</th>
                        <th class="py-1 text-start">{{ $t("withholding.is_active") }}</th>
                        <th class="py-1 text-start"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="rule in props.rules" :key="rule.id" class="border-t">
                        <td class="py-1">{{ $t(`withholding.category_${rule.category}`) }}</td>
                        <td class="py-1">{{ rule.rate }}%</td>
                        <td class="py-1">{{ rule.effective_from }}</td>
                        <td class="py-1">{{ rule.effective_to ?? "—" }}</td>
                        <td class="py-1">{{ rule.minimum_amount }}</td>
                        <td class="py-1">{{ rule.is_active ? "✓" : "—" }}</td>
                        <td class="py-1">
                            <form
                                v-if="rule.is_active"
                                @submit.prevent="
                                    deactivateForm.patch(
                                        `/businesses/${props.business.id}/withholding-rules/${rule.id}/deactivate`,
                                    )
                                "
                            >
                                <button type="submit" class="text-sm text-red-700 underline">
                                    ✕
                                </button>
                            </form>
                        </td>
                    </tr>
                    <tr v-if="props.rules.length === 0">
                        <td class="py-2 text-slate-500" colspan="7">—</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
