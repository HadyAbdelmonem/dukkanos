<script setup lang="ts">
import { useForm, usePage } from "@inertiajs/vue3";
import { computed } from "vue";
import { trans } from "laravel-vue-i18n";
import FieldError from "../../../../../Components/FieldError.vue";
import PrintButton from "../../../../../Components/PrintButton.vue";
import AppLayout from "../../../../../Layouts/AppLayout.vue";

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
const page = usePage<{ permissions?: string[] }>();
const canManage = computed(
    () => page.props.permissions === undefined || page.props.permissions.includes("tax.manage"),
);

function deactivate(ruleId: number): void {
    if (!confirm(trans("stamp_duty.deactivate_confirm"))) {
        return;
    }
    deactivateForm.patch(`/businesses/${props.business.id}/stamp-duty-rules/${ruleId}/deactivate`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <h1 class="text-2xl font-bold">{{ $t("stamp_duty.rules") }}</h1>
                    <PrintButton />
                </div>
                <p class="mt-1 text-sm text-slate-500">{{ $t("stamp_duty.subtitle") }}</p>
            </div>

            <div
                class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
            >
                {{ $t("stamp_duty.law_note") }}
                <br />
                {{ $t("stamp_duty.advertising_note") }}
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("stamp_duty.rules") }}</h2>
                <form
                    v-if="canManage"
                    class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2"
                    @submit.prevent="form.post(`/businesses/${props.business.id}/stamp-duty-rules`)"
                >
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("stamp_duty.document_type") }}
                        <select
                            v-model="form.document_type"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option v-for="type in props.documentTypes" :key="type" :value="type">
                                {{ $t(`stamp_duty.document_${type}`) }}
                            </option>
                        </select>
                        <FieldError :message="form.errors.document_type" />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("stamp_duty.calculation") }}
                        <select
                            v-model="form.calculation"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option v-for="calc in props.calculations" :key="calc" :value="calc">
                                {{ $t(`stamp_duty.calculation_${calc}`) }}
                            </option>
                        </select>
                        <FieldError :message="form.errors.calculation" />
                    </label>
                    <label
                        v-if="form.calculation === 'fixed'"
                        class="block text-sm font-medium text-slate-700"
                    >
                        {{ $t("stamp_duty.amount") }}
                        <input
                            v-model="form.amount"
                            type="number"
                            step="0.0001"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <FieldError :message="form.errors.amount" />
                    </label>
                    <label
                        v-if="form.calculation === 'percentage'"
                        class="block text-sm font-medium text-slate-700"
                    >
                        {{ $t("stamp_duty.rate") }} (%)
                        <input
                            v-model="form.rate"
                            type="number"
                            step="0.01"
                            min="0"
                            max="100"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <FieldError :message="form.errors.rate" />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("stamp_duty.effective_from") }}
                        <input
                            v-model="form.effective_from"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <FieldError :message="form.errors.effective_from" />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("stamp_duty.effective_to") }}
                        <input
                            v-model="form.effective_to"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <FieldError :message="form.errors.effective_to" />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("stamp_duty.minimum_amount") }}
                        <input
                            v-model="form.minimum_amount"
                            type="number"
                            step="0.0001"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <FieldError :message="form.errors.minimum_amount" />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("stamp_duty.maximum_amount") }}
                        <input
                            v-model="form.maximum_amount"
                            type="number"
                            step="0.0001"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <FieldError :message="form.errors.maximum_amount" />
                    </label>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("stamp_duty.add_rule") }}
                    </button>
                </form>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stamp_duty.document_type") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stamp_duty.calculation") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stamp_duty.amount") }} / {{ $t("stamp_duty.rate") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stamp_duty.effective_from") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stamp_duty.effective_to") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stamp_duty.minimum_amount") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stamp_duty.maximum_amount") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stamp_duty.is_active") }}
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
                                    {{ $t(`stamp_duty.document_${rule.document_type}`) }}
                                </td>
                                <td class="px-4 py-2">
                                    {{ $t(`stamp_duty.calculation_${rule.calculation}`) }}
                                </td>
                                <td class="px-4 py-2">
                                    {{
                                        rule.calculation === "fixed" ? rule.amount : `${rule.rate}%`
                                    }}
                                </td>
                                <td class="px-4 py-2">{{ rule.effective_from }}</td>
                                <td class="px-4 py-2">{{ rule.effective_to ?? "—" }}</td>
                                <td class="px-4 py-2">{{ rule.minimum_amount }}</td>
                                <td class="px-4 py-2">{{ rule.maximum_amount ?? "—" }}</td>
                                <td class="px-4 py-2">
                                    <span
                                        class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                                        :class="
                                            rule.is_active
                                                ? 'bg-emerald-100 text-emerald-800'
                                                : 'bg-slate-200 text-slate-700'
                                        "
                                    >
                                        {{
                                            rule.is_active
                                                ? $t("stamp_duty.active")
                                                : $t("stamp_duty.inactive")
                                        }}
                                    </span>
                                </td>
                                <td class="px-4 py-2">
                                    <button
                                        v-if="canManage && rule.is_active"
                                        type="button"
                                        class="text-sm font-medium text-red-700 underline disabled:opacity-50"
                                        :disabled="deactivateForm.processing"
                                        @click="deactivate(rule.id)"
                                    >
                                        {{ $t("stamp_duty.deactivate") }}
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="props.rules.length === 0">
                                <td class="px-4 py-2 text-slate-500" colspan="9">
                                    {{ $t("stamp_duty.empty_rules") }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
