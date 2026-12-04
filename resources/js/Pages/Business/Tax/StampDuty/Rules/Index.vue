<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";

interface Rule {
    id: number;
    document_type: string;
    calculation: string;
    amount: string | null;
    rate: string | null;
    effective_from: string;
    effective_to: string | null;
    minimum_amount: string;
    maximum_amount: string | null;
    is_active: boolean;
}

const props = defineProps<{
    business: { id: number; name: string };
    rules: Rule[];
    documentTypes: string[];
    calculations: string[];
}>();

const form = useForm({
    document_type: props.documentTypes[0] ?? "sales_invoice",
    calculation: "fixed",
    amount: "",
    rate: "",
    effective_from: new Date().toISOString().slice(0, 10),
    effective_to: "",
    minimum_amount: "0.0000",
    maximum_amount: "",
});

const deactivateForm = useForm({});
</script>

<template>
    <div class="space-y-6 p-6">
        <div>
            <h1 class="text-2xl font-bold">{{ $t("stamp_duty.rules") }}</h1>
            <p class="text-sm text-slate-500">{{ $t("stamp_duty.subtitle") }}</p>
        </div>

        <div class="rounded border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
            {{ $t("stamp_duty.law_note") }}
            <br />
            {{ $t("stamp_duty.advertising_note") }}
        </div>

        <div class="rounded border p-4">
            <h2 class="mb-2 font-semibold">{{ $t("stamp_duty.rules") }}</h2>
            <form
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="form.post(`/businesses/${props.business.id}/stamp-duty-rules`)"
            >
                <label class="text-sm">
                    <span class="block text-slate-500">{{ $t("stamp_duty.document_type") }}</span>
                    <select v-model="form.document_type" class="rounded border px-2 py-1">
                        <option v-for="type in props.documentTypes" :key="type" :value="type">
                            {{ $t(`stamp_duty.document_${type}`) }}
                        </option>
                    </select>
                </label>
                <label class="text-sm">
                    <span class="block text-slate-500">{{ $t("stamp_duty.calculation") }}</span>
                    <select v-model="form.calculation" class="rounded border px-2 py-1">
                        <option v-for="calc in props.calculations" :key="calc" :value="calc">
                            {{ $t(`stamp_duty.calculation_${calc}`) }}
                        </option>
                    </select>
                </label>
                <label v-if="form.calculation === 'fixed'" class="text-sm">
                    <span class="block text-slate-500">{{ $t("stamp_duty.amount") }}</span>
                    <input
                        v-model="form.amount"
                        type="number"
                        step="0.0001"
                        min="0"
                        class="rounded border px-2 py-1"
                    />
                </label>
                <label v-if="form.calculation === 'percentage'" class="text-sm">
                    <span class="block text-slate-500">{{ $t("stamp_duty.rate") }} (%)</span>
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
                    <span class="block text-slate-500">{{ $t("stamp_duty.effective_from") }}</span>
                    <input
                        v-model="form.effective_from"
                        type="date"
                        class="rounded border px-2 py-1"
                    />
                </label>
                <label class="text-sm">
                    <span class="block text-slate-500">{{ $t("stamp_duty.effective_to") }}</span>
                    <input
                        v-model="form.effective_to"
                        type="date"
                        class="rounded border px-2 py-1"
                    />
                </label>
                <label class="text-sm">
                    <span class="block text-slate-500">{{ $t("stamp_duty.minimum_amount") }}</span>
                    <input
                        v-model="form.minimum_amount"
                        type="number"
                        step="0.0001"
                        min="0"
                        class="rounded border px-2 py-1"
                    />
                </label>
                <label class="text-sm">
                    <span class="block text-slate-500">{{ $t("stamp_duty.maximum_amount") }}</span>
                    <input
                        v-model="form.maximum_amount"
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
                    {{ $t("stamp_duty.rules") }}
                </button>
            </form>
            <p v-if="form.errors.amount" class="mt-2 text-sm text-red-700">
                {{ form.errors.amount }}
            </p>
            <p v-if="form.errors.rate" class="mt-2 text-sm text-red-700">{{ form.errors.rate }}</p>
            <p v-if="form.errors.document_type" class="mt-2 text-sm text-red-700">
                {{ form.errors.document_type }}
            </p>
        </div>

        <div class="rounded border p-4">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-start text-slate-500">
                        <th class="py-1 text-start">{{ $t("stamp_duty.document_type") }}</th>
                        <th class="py-1 text-start">{{ $t("stamp_duty.calculation") }}</th>
                        <th class="py-1 text-start">
                            {{ $t("stamp_duty.amount") }} / {{ $t("stamp_duty.rate") }}
                        </th>
                        <th class="py-1 text-start">{{ $t("stamp_duty.effective_from") }}</th>
                        <th class="py-1 text-start">{{ $t("stamp_duty.effective_to") }}</th>
                        <th class="py-1 text-start">{{ $t("stamp_duty.minimum_amount") }}</th>
                        <th class="py-1 text-start">{{ $t("stamp_duty.maximum_amount") }}</th>
                        <th class="py-1 text-start">{{ $t("stamp_duty.is_active") }}</th>
                        <th class="py-1 text-start"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="rule in props.rules" :key="rule.id" class="border-t">
                        <td class="py-1">{{ $t(`stamp_duty.document_${rule.document_type}`) }}</td>
                        <td class="py-1">{{ $t(`stamp_duty.calculation_${rule.calculation}`) }}</td>
                        <td class="py-1">
                            {{ rule.calculation === "fixed" ? rule.amount : `${rule.rate}%` }}
                        </td>
                        <td class="py-1">{{ rule.effective_from }}</td>
                        <td class="py-1">{{ rule.effective_to ?? "—" }}</td>
                        <td class="py-1">{{ rule.minimum_amount }}</td>
                        <td class="py-1">{{ rule.maximum_amount ?? "—" }}</td>
                        <td class="py-1">{{ rule.is_active ? "✓" : "—" }}</td>
                        <td class="py-1">
                            <form
                                v-if="rule.is_active"
                                @submit.prevent="
                                    deactivateForm.patch(
                                        `/businesses/${props.business.id}/stamp-duty-rules/${rule.id}/deactivate`,
                                    )
                                "
                            >
                                <button type="submit" class="text-sm text-red-700">✕</button>
                            </form>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
