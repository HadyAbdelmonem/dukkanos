<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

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
    shortage_policy: string;
    rounding_mode: string;
    approval_threshold_amount: string | null;
}

const props = defineProps<{
    business: BusinessRow;
    settings: SettingsRow;
    returnPolicies: string[];
    shortagePolicies: string[];
    roundingModes: string[];
}>();

const form = useForm({
    currency: props.settings.currency,
    timezone: props.settings.timezone,
    fiscal_year_start: props.settings.fiscal_year_start,
    negative_stock_allowed: props.settings.negative_stock_allowed,
    return_policy: props.settings.return_policy,
    shortage_policy: props.settings.shortage_policy,
    rounding_mode: props.settings.rounding_mode,
    approval_threshold_amount: props.settings.approval_threshold_amount ?? "",
});

function submit(): void {
    form.patch(`/businesses/${props.business.id}/settings`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-md flex-col gap-6">
            <h1 class="text-2xl font-bold">
                {{ $t("business.edit_settings") }} — {{ props.business.name }}
            </h1>

            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <div>
                    <label for="currency" class="block text-sm font-medium text-slate-700">
                        {{ $t("business.currency") }}
                    </label>
                    <input
                        id="currency"
                        v-model="form.currency"
                        type="text"
                        required
                        maxlength="3"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm uppercase"
                    />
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
                    </div>
                </div>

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
                    <p class="mt-1 text-xs text-slate-500">
                        {{ $t("business.shortage_warning") }}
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
