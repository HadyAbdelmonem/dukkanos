<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import { computed, ref } from "vue";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../../Layouts/AppLayout.vue";
import { scrollBehavior } from "../../../utils/scroll";

// Business settings (F2.3): currency, timezone, fiscal year, negative
// stock, return/shortage policies, rounding, approval threshold. The
// fiscal-year and shortage fields carry the spec's open-item notes.
interface BusinessRow {
    id: number;
    name: string;
}

interface SettingsRow {
    currency: string;
    timezone: string;
    fiscal_year_start: string;
    negative_stock_allowed: boolean;
    return_policy: string;
    sales_return_policy: string;
    shortage_policy: string;
    cash_session_blind_close: boolean;
    rounding_mode: string;
    approval_threshold_amount: string | null;
    below_cost_policy: string;
    discount_limits: Record<string, string>;
    credit_policy: string;
    overdue_block_threshold: string;
    default_customer_credit_limit?: string | number;
    default_payment_terms_days: number;
    data_retention_years: number;
    fraud_high_discount_percent: number;
    fraud_cash_variance_amount: string;
    fraud_after_hours_start: string;
    fraud_after_hours_end: string;
    deposit_policy: string;
    deposit_fee_percent: string;
    print_footer_text: string | null;
    address: string | null;
    commercial_register: string | null;
    print_logo_url: string | null;
}

const props = defineProps<{
    business: BusinessRow;
    settings: SettingsRow;
    returnPolicies: string[];
    shortagePolicies: string[];
    roundingModes: string[];
    belowCostPolicies: string[];
    creditPolicies: string[];
    depositPolicies: string[];
    currencies: { code: string; name_ar: string; name_en: string; symbol: string }[];
}>();

const form = useForm({
    currency: props.settings.currency,
    timezone: props.settings.timezone,
    fiscal_year_start: props.settings.fiscal_year_start,
    negative_stock_allowed: props.settings.negative_stock_allowed,
    return_policy: props.settings.return_policy,
    sales_return_policy: props.settings.sales_return_policy,
    shortage_policy: props.settings.shortage_policy,
    cash_session_blind_close: props.settings.cash_session_blind_close,
    rounding_mode: props.settings.rounding_mode,
    approval_threshold_amount: props.settings.approval_threshold_amount ?? "",
    below_cost_policy: props.settings.below_cost_policy,
    discount_limits: {
        cashier: props.settings.discount_limits.cashier ?? "5",
        manager: props.settings.discount_limits.manager ?? "20",
    },
    credit_policy: props.settings.credit_policy,
    overdue_block_threshold: props.settings.overdue_block_threshold,
    default_customer_credit_limit:
        props.settings.default_customer_credit_limit !== undefined &&
        props.settings.default_customer_credit_limit !== null
            ? String(props.settings.default_customer_credit_limit)
            : "50000",
    default_payment_terms_days: props.settings.default_payment_terms_days,
    data_retention_years: props.settings.data_retention_years,
    fraud_high_discount_percent: props.settings.fraud_high_discount_percent,
    fraud_cash_variance_amount: props.settings.fraud_cash_variance_amount,
    fraud_after_hours_start: props.settings.fraud_after_hours_start,
    fraud_after_hours_end: props.settings.fraud_after_hours_end,
    deposit_policy: props.settings.deposit_policy,
    deposit_fee_percent: props.settings.deposit_fee_percent,
    print_footer_text: props.settings.print_footer_text ?? "",
    address: props.settings.address ?? "",
    commercial_register: props.settings.commercial_register ?? "",
    print_logo: null as File | null,
});

function onLogoChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    form.print_logo = input.files?.[0] ?? null;
}

function submit(): void {
    form.patch(`/businesses/${props.business.id}/settings`, { preserveScroll: true });
}

// Settings search: jump to a field by its (translated) label; the
// single form below is untouched, so submit still sends everything.
const search = ref("");
const searchableFields = [
    ["currency", "business.currency"],
    ["timezone", "business.timezone"],
    ["fiscal_year_start", "business.fiscal_year_start"],
    ["negative_stock_allowed", "business.negative_stock_allowed"],
    ["return_policy", "business.return_policy"],
    ["sales_return_policy", "business.sales_return_policy"],
    ["below_cost_policy", "business.below_cost_policy"],
    ["discount_limit_cashier", "business.discount_limit_cashier"],
    ["discount_limit_manager", "business.discount_limit_manager"],
    ["credit_policy", "business.credit_policy"],
    ["overdue_block_threshold", "business.overdue_block_threshold"],
    ["default_customer_credit_limit", "business.default_customer_credit_limit"],
    ["default_payment_terms_days", "business.default_payment_terms_days"],
    ["data_retention_years", "business.data_retention_years"],
    ["fraud_high_discount_percent", "business.fraud_high_discount_percent"],
    ["fraud_cash_variance_amount", "business.fraud_cash_variance_amount"],
    ["deposit_policy", "business.deposit_policy"],
    ["deposit_fee_percent", "business.deposit_fee_percent"],
    ["shortage_policy", "business.shortage_policy"],
    ["cash_session_blind_close", "business.cash_session_blind_close"],
    ["rounding_mode", "business.rounding_mode"],
    ["approval_threshold_amount", "business.approval_threshold_amount"],
    ["print_footer_text", "business.print_footer_text"],
    ["print_logo", "business.print_logo"],
] as const;
const searchMatches = computed(() => {
    const needle = search.value.trim().toLowerCase();
    if (needle === "") return [];
    return searchableFields
        .map(([id, labelKey]) => ({ id, label: trans(labelKey) }))
        .filter((field) => field.label.toLowerCase().includes(needle));
});
function jumpTo(id: string): void {
    const el = document.getElementById(id);
    el?.scrollIntoView({ behavior: scrollBehavior(), block: "center" });
    el?.focus();
}
const errorMessages = computed(() => Object.values(form.errors));
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-2xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">
                    {{ $t("business.edit_settings") }} — {{ props.business.name }}
                </h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                novalidate
                @submit.prevent="submit"
            >
                <div>
                    <label for="settings_search" class="block text-sm font-medium text-slate-700">
                        {{ $t("business.settings_search") }}
                    </label>
                    <input
                        id="settings_search"
                        v-model="search"
                        type="search"
                        :placeholder="$t('business.settings_search_hint')"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <ul v-if="searchMatches.length > 0" class="mt-2 flex flex-wrap gap-2">
                        <li v-for="match in searchMatches" :key="match.id">
                            <button
                                type="button"
                                class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="jumpTo(match.id)"
                            >
                                {{ match.label }}
                            </button>
                        </li>
                    </ul>
                </div>
                <nav class="flex flex-wrap gap-2 text-sm font-medium text-cyan-700">
                    <a href="#settings-general" class="hover:underline">
                        {{ $t("business.settings_section_general") }}
                    </a>
                    <a href="#settings-policies" class="hover:underline">
                        {{ $t("business.settings_section_policies") }}
                    </a>
                    <a href="#settings-credit" class="hover:underline">
                        {{ $t("business.settings_section_credit") }}
                    </a>
                    <a href="#settings-fraud" class="hover:underline">
                        {{ $t("business.settings_section_fraud") }}
                    </a>
                    <a href="#settings-print" class="hover:underline">
                        {{ $t("business.print_section") }}
                    </a>
                </nav>
                <div
                    v-if="form.hasErrors"
                    data-form-errors
                    role="alert"
                    class="rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-700"
                >
                    <p class="font-semibold">{{ $t("business.settings_errors_title") }}</p>
                    <ul class="mt-1 list-inside list-disc">
                        <li v-for="(message, index) in errorMessages" :key="index">
                            {{ message }}
                        </li>
                    </ul>
                </div>
                <h2 id="settings-general" class="text-base font-semibold">
                    {{ $t("business.settings_section_general") }}
                </h2>
                <div>
                    <label for="currency" class="block text-sm font-medium text-slate-700">
                        {{ $t("business.currency") }}
                    </label>
                    <select
                        id="currency"
                        v-model="form.currency"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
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
                    <label for="timezone" class="block text-sm font-medium text-slate-700">
                        {{ $t("business.timezone") }}
                    </label>
                    <input
                        id="timezone"
                        v-model="form.timezone"
                        type="text"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.timezone" class="mt-1 text-sm text-red-600">
                        {{ form.errors.timezone }}
                    </p>
                </div>

                <div>
                    <label for="fiscal_year_start" class="block text-sm font-medium text-slate-700">
                        {{ $t("business.fiscal_year_start") }}
                    </label>
                    <input
                        id="fiscal_year_start"
                        v-model="form.fiscal_year_start"
                        type="text"
                        required
                        placeholder="01-01"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p class="mt-1 text-xs text-slate-500">
                        {{ $t("business.fiscal_year_note") }}
                    </p>
                    <p v-if="form.errors.fiscal_year_start" class="mt-1 text-sm text-red-600">
                        {{ form.errors.fiscal_year_start }}
                    </p>
                </div>

                <div class="flex items-start gap-2">
                    <input
                        id="negative_stock_allowed"
                        v-model="form.negative_stock_allowed"
                        type="checkbox"
                        class="mt-1"
                    />
                    <div>
                        <label
                            for="negative_stock_allowed"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("business.negative_stock_allowed") }}
                        </label>
                        <p class="mt-1 text-xs text-slate-500">
                            {{ $t("business.negative_stock_hint") }}
                        </p>
                        <p
                            v-if="form.errors.negative_stock_allowed"
                            class="mt-1 text-sm text-red-600"
                        >
                            {{ form.errors.negative_stock_allowed }}
                        </p>
                    </div>
                </div>

                <h2 id="settings-policies" class="text-base font-semibold">
                    {{ $t("business.settings_section_policies") }}
                </h2>
                <div>
                    <label for="return_policy" class="block text-sm font-medium text-slate-700">
                        {{ $t("business.return_policy") }}
                    </label>
                    <select
                        id="return_policy"
                        v-model="form.return_policy"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="policy in props.returnPolicies"
                            :key="policy"
                            :value="policy"
                        >
                            {{ $t(`business.return_${policy}`) }}
                        </option>
                    </select>
                    <p v-if="form.errors.return_policy" class="mt-1 text-sm text-red-600">
                        {{ form.errors.return_policy }}
                    </p>
                </div>

                <div>
                    <label
                        for="sales_return_policy"
                        class="block text-sm font-medium text-slate-700"
                    >
                        {{ $t("business.sales_return_policy") }}
                    </label>
                    <select
                        id="sales_return_policy"
                        v-model="form.sales_return_policy"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="policy in props.returnPolicies"
                            :key="policy"
                            :value="policy"
                        >
                            {{ $t(`business.return_${policy}`) }}
                        </option>
                    </select>
                    <p v-if="form.errors.sales_return_policy" class="mt-1 text-sm text-red-600">
                        {{ form.errors.sales_return_policy }}
                    </p>
                </div>

                <div>
                    <label for="below_cost_policy" class="block text-sm font-medium text-slate-700">
                        {{ $t("business.below_cost_policy") }}
                    </label>
                    <select
                        id="below_cost_policy"
                        v-model="form.below_cost_policy"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="policy in props.belowCostPolicies"
                            :key="policy"
                            :value="policy"
                        >
                            {{ $t(`business.below_cost_${policy}`) }}
                        </option>
                    </select>
                    <p v-if="form.errors.below_cost_policy" class="mt-1 text-sm text-red-600">
                        {{ form.errors.below_cost_policy }}
                    </p>
                </div>

                <h2 id="settings-credit" class="text-base font-semibold">
                    {{ $t("business.settings_section_credit") }}
                </h2>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label
                            for="discount_limit_cashier"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("business.discount_limit_cashier") }}
                        </label>
                        <input
                            id="discount_limit_cashier"
                            v-model="form.discount_limits.cashier"
                            type="number"
                            min="0"
                            max="100"
                            step="0.01"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p
                            v-if="form.errors['discount_limits.cashier']"
                            class="mt-1 text-sm text-red-600"
                        >
                            {{ form.errors["discount_limits.cashier"] }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="discount_limit_manager"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("business.discount_limit_manager") }}
                        </label>
                        <input
                            id="discount_limit_manager"
                            v-model="form.discount_limits.manager"
                            type="number"
                            min="0"
                            max="100"
                            step="0.01"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p
                            v-if="form.errors['discount_limits.manager']"
                            class="mt-1 text-sm text-red-600"
                        >
                            {{ form.errors["discount_limits.manager"] }}
                        </p>
                    </div>
                </div>

                <div>
                    <label for="credit_policy" class="block text-sm font-medium text-slate-700">
                        {{ $t("business.credit_policy") }}
                    </label>
                    <select
                        id="credit_policy"
                        v-model="form.credit_policy"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="policy in props.creditPolicies"
                            :key="policy"
                            :value="policy"
                        >
                            {{ $t(`business.credit_${policy}`) }}
                        </option>
                    </select>
                    <p v-if="form.errors.credit_policy" class="mt-1 text-sm text-red-600">
                        {{ form.errors.credit_policy }}
                    </p>
                </div>

                <div>
                    <label
                        for="overdue_block_threshold"
                        class="block text-sm font-medium text-slate-700"
                    >
                        {{ $t("business.overdue_block_threshold") }}
                    </label>
                    <input
                        id="overdue_block_threshold"
                        v-model="form.overdue_block_threshold"
                        type="number"
                        min="0"
                        step="0.01"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.overdue_block_threshold" class="mt-1 text-sm text-red-600">
                        {{ form.errors.overdue_block_threshold }}
                    </p>
                </div>

                <div>
                    <label
                        for="default_customer_credit_limit"
                        class="block text-sm font-medium text-slate-700"
                    >
                        {{ $t("business.default_customer_credit_limit") }}
                    </label>
                    <input
                        id="default_customer_credit_limit"
                        v-model="form.default_customer_credit_limit"
                        type="number"
                        min="0"
                        step="0.01"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p
                        v-if="form.errors.default_customer_credit_limit"
                        class="mt-1 text-sm text-red-600"
                    >
                        {{ form.errors.default_customer_credit_limit }}
                    </p>
                </div>

                <div>
                    <label
                        for="default_payment_terms_days"
                        class="block text-sm font-medium text-slate-700"
                    >
                        {{ $t("business.default_payment_terms_days") }}
                    </label>
                    <input
                        id="default_payment_terms_days"
                        v-model="form.default_payment_terms_days"
                        type="number"
                        min="0"
                        max="3650"
                        step="1"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p
                        v-if="form.errors.default_payment_terms_days"
                        class="mt-1 text-sm text-red-600"
                    >
                        {{ form.errors.default_payment_terms_days }}
                    </p>
                </div>

                <h2 id="settings-fraud" class="text-base font-semibold">
                    {{ $t("business.settings_section_fraud") }}
                </h2>
                <div>
                    <label
                        for="data_retention_years"
                        class="block text-sm font-medium text-slate-700"
                    >
                        {{ $t("business.data_retention_years") }}
                    </label>
                    <input
                        id="data_retention_years"
                        v-model="form.data_retention_years"
                        type="number"
                        min="1"
                        max="10"
                        step="1"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.data_retention_years" class="mt-1 text-sm text-red-600">
                        {{ form.errors.data_retention_years }}
                    </p>
                </div>

                <div>
                    <label
                        for="fraud_high_discount_percent"
                        class="block text-sm font-medium text-slate-700"
                    >
                        {{ $t("business.fraud_high_discount_percent") }}
                    </label>
                    <input
                        id="fraud_high_discount_percent"
                        v-model="form.fraud_high_discount_percent"
                        type="number"
                        min="0"
                        max="100"
                        step="1"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p
                        v-if="form.errors.fraud_high_discount_percent"
                        class="mt-1 text-sm text-red-600"
                    >
                        {{ form.errors.fraud_high_discount_percent }}
                    </p>
                </div>

                <div>
                    <label
                        for="fraud_cash_variance_amount"
                        class="block text-sm font-medium text-slate-700"
                    >
                        {{ $t("business.fraud_cash_variance_amount") }}
                    </label>
                    <input
                        id="fraud_cash_variance_amount"
                        v-model="form.fraud_cash_variance_amount"
                        type="number"
                        min="0"
                        step="0.01"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p
                        v-if="form.errors.fraud_cash_variance_amount"
                        class="mt-1 text-sm text-red-600"
                    >
                        {{ form.errors.fraud_cash_variance_amount }}
                    </p>
                </div>

                <div>
                    <label
                        for="fraud_after_hours_start"
                        class="block text-sm font-medium text-slate-700"
                    >
                        {{ $t("business.fraud_after_hours_start") }}
                    </label>
                    <input
                        id="fraud_after_hours_start"
                        v-model="form.fraud_after_hours_start"
                        type="time"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.fraud_after_hours_start" class="mt-1 text-sm text-red-600">
                        {{ form.errors.fraud_after_hours_start }}
                    </p>
                </div>

                <div>
                    <label
                        for="fraud_after_hours_end"
                        class="block text-sm font-medium text-slate-700"
                    >
                        {{ $t("business.fraud_after_hours_end") }}
                    </label>
                    <input
                        id="fraud_after_hours_end"
                        v-model="form.fraud_after_hours_end"
                        type="time"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.fraud_after_hours_end" class="mt-1 text-sm text-red-600">
                        {{ form.errors.fraud_after_hours_end }}
                    </p>
                </div>

                <h2 class="text-base font-semibold">
                    {{ $t("business.settings_section_policies") }}
                </h2>
                <div>
                    <label for="deposit_policy" class="block text-sm font-medium text-slate-700">
                        {{ $t("business.deposit_policy") }}
                    </label>
                    <select
                        id="deposit_policy"
                        v-model="form.deposit_policy"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="policy in props.depositPolicies"
                            :key="policy"
                            :value="policy"
                        >
                            {{ $t(`business.deposit_${policy}`) }}
                        </option>
                    </select>
                    <p v-if="form.errors.deposit_policy" class="mt-1 text-sm text-red-600">
                        {{ form.errors.deposit_policy }}
                    </p>
                </div>

                <div>
                    <label
                        for="deposit_fee_percent"
                        class="block text-sm font-medium text-slate-700"
                    >
                        {{ $t("business.deposit_fee_percent") }}
                    </label>
                    <input
                        id="deposit_fee_percent"
                        v-model="form.deposit_fee_percent"
                        type="number"
                        min="0"
                        max="100"
                        step="0.01"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.deposit_fee_percent" class="mt-1 text-sm text-red-600">
                        {{ form.errors.deposit_fee_percent }}
                    </p>
                </div>

                <div>
                    <label for="shortage_policy" class="block text-sm font-medium text-slate-700">
                        {{ $t("business.shortage_policy") }}
                    </label>
                    <select
                        id="shortage_policy"
                        v-model="form.shortage_policy"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="policy in props.shortagePolicies"
                            :key="policy"
                            :value="policy"
                        >
                            {{ $t(`business.shortage_${policy}`) }}
                        </option>
                    </select>
                    <p v-if="form.errors.shortage_policy" class="mt-1 text-sm text-red-600">
                        {{ form.errors.shortage_policy }}
                    </p>
                    <p class="mt-1 text-xs text-slate-500">
                        {{ $t("business.shortage_warning") }}
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <input
                        id="cash_session_blind_close"
                        v-model="form.cash_session_blind_close"
                        type="checkbox"
                        class="h-4 w-4 rounded border-slate-300"
                    />
                    <label
                        for="cash_session_blind_close"
                        class="text-sm font-medium text-slate-700"
                    >
                        {{ $t("business.cash_session_blind_close") }}
                    </label>
                    <p
                        v-if="form.errors.cash_session_blind_close"
                        class="mt-1 text-sm text-red-600"
                    >
                        {{ form.errors.cash_session_blind_close }}
                    </p>
                </div>

                <div>
                    <label for="rounding_mode" class="block text-sm font-medium text-slate-700">
                        {{ $t("business.rounding_mode") }}
                    </label>
                    <select
                        id="rounding_mode"
                        v-model="form.rounding_mode"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option v-for="mode in props.roundingModes" :key="mode" :value="mode">
                            {{ $t(`business.rounding_${mode}`) }}
                        </option>
                    </select>
                    <p v-if="form.errors.rounding_mode" class="mt-1 text-sm text-red-600">
                        {{ form.errors.rounding_mode }}
                    </p>
                </div>

                <div>
                    <label
                        for="approval_threshold_amount"
                        class="block text-sm font-medium text-slate-700"
                    >
                        {{ $t("business.approval_threshold_amount") }}
                    </label>
                    <input
                        id="approval_threshold_amount"
                        v-model="form.approval_threshold_amount"
                        type="number"
                        min="0"
                        step="0.01"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p class="mt-1 text-xs text-slate-500">
                        {{ $t("business.approval_threshold_hint") }}
                    </p>
                    <p
                        v-if="form.errors.approval_threshold_amount"
                        class="mt-1 text-sm text-red-600"
                    >
                        {{ form.errors.approval_threshold_amount }}
                    </p>
                </div>

                <h2 id="settings-print" class="text-base font-semibold">
                    {{ $t("business.print_section") }}
                </h2>

                <div>
                    <div>
                        <label for="address" class="block text-sm font-medium text-slate-700">
                            {{ $t("business.address") }}
                        </label>
                        <input
                            id="address"
                            v-model="form.address"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.address" class="mt-1 text-sm text-red-600">
                            {{ form.errors.address }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="commercial_register"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("business.commercial_register") }}
                        </label>
                        <input
                            id="commercial_register"
                            v-model="form.commercial_register"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.commercial_register" class="mt-1 text-sm text-red-600">
                            {{ form.errors.commercial_register }}
                        </p>
                    </div>
                    <label for="print_footer_text" class="block text-sm font-medium text-slate-700">
                        {{ $t("business.print_footer_text") }}
                    </label>
                    <input
                        id="print_footer_text"
                        v-model="form.print_footer_text"
                        type="text"
                        maxlength="500"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p class="mt-1 text-xs text-slate-500">
                        {{ $t("business.print_footer_hint") }}
                    </p>
                    <p v-if="form.errors.print_footer_text" class="mt-1 text-sm text-red-600">
                        {{ form.errors.print_footer_text }}
                    </p>
                </div>

                <div>
                    <label for="print_logo" class="block text-sm font-medium text-slate-700">
                        {{ $t("business.print_logo") }}
                    </label>
                    <img
                        v-if="props.settings.print_logo_url"
                        :src="props.settings.print_logo_url"
                        alt=""
                        class="mt-2 max-h-16"
                    />
                    <input
                        id="print_logo"
                        type="file"
                        accept="image/png,image/jpeg"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        @change="onLogoChange"
                    />
                    <p class="mt-1 text-xs text-slate-500">
                        {{ $t("business.print_logo_hint") }}
                    </p>
                    <p v-if="form.errors.print_logo" class="mt-1 text-sm text-red-600">
                        {{ form.errors.print_logo }}
                    </p>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("business.save") }}
                </button>
            </form>

            <a
                :href="`/businesses/${props.business.id}`"
                class="text-sm font-medium text-slate-700 hover:underline"
            >
                {{ $t("business.back_to_business") }}
            </a>
        </div>
    </AppLayout>
</template>
