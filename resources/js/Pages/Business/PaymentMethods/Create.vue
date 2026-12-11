<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import { useFocusFirstError } from "../../../composables/useFocusFirstError";

// Create a payment method (F5.5): identity, routing, reference
// flags, split eligibility, branch restrictions.
const props = defineProps<{
    business: { id: number; name: string };
    accounts: { id: number; name_ar: string; name_en: string }[];
    branches: { id: number; name_ar: string }[];
    transactionTypes: string[];
}>();

const form = useForm({
    code: "",
    name_ar: "",
    name_en: "",
    icon: "",
    color: "",
    allowed_transaction_types: [] as string[],
    default_account_id: "",
    requires_reference: false,
    requires_attachment: false,
    split_eligible: true,
    is_manual_entry: false,
    is_active: true,
    branch_ids: [] as number[],
    allowed_account_ids: [] as number[],
});

function toggle(list: number[] | string[], value: number | string): void {
    const index = list.indexOf(value as never);

    if (index === -1) {
        list.push(value as never);
    } else {
        list.splice(index, 1);
    }
}

const { focusFirstError } = useFocusFirstError();

function submit(): void {
    form.transform((data) => ({
        ...data,
        icon: data.icon === "" ? null : data.icon,
        color: data.color === "" ? null : data.color,
        default_account_id: data.default_account_id === "" ? null : Number(data.default_account_id),
        branch_ids: data.branch_ids.length === 0 ? null : data.branch_ids,
        allowed_account_ids: data.allowed_account_ids.length === 0 ? [] : data.allowed_account_ids,
    })).post(`/businesses/${props.business.id}/payment-methods`, { onError: focusFirstError });
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("payment_methods.create_method") }}</h1>
            </div>

            <form
                novalidate
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="submit"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="code" class="block text-sm font-medium text-slate-700">
                            {{ $t("payment_methods.code") }}
                        </label>
                        <input
                            id="code"
                            v-model="form.code"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <div v-if="form.errors.code" class="mt-1 text-sm text-red-600">
                            {{ form.errors.code }}
                        </div>
                    </div>

                    <div>
                        <label for="name_ar" class="block text-sm font-medium text-slate-700">
                            {{ $t("payment_methods.name") }} (AR)
                        </label>
                        <input
                            id="name_ar"
                            v-model="form.name_ar"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <div v-if="form.errors.name_ar" class="mt-1 text-sm text-red-600">
                            {{ form.errors.name_ar }}
                        </div>
                    </div>

                    <div>
                        <label for="name_en" class="block text-sm font-medium text-slate-700">
                            {{ $t("payment_methods.name") }} (EN)
                        </label>
                        <input
                            id="name_en"
                            v-model="form.name_en"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <div v-if="form.errors.name_en" class="mt-1 text-sm text-red-600">
                            {{ form.errors.name_en }}
                        </div>
                    </div>

                    <div>
                        <label for="icon" class="block text-sm font-medium text-slate-700">
                            {{ $t("payment_methods.icon") }}
                        </label>
                        <input
                            id="icon"
                            v-model="form.icon"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.icon" class="mt-1 text-sm text-red-600">
                            {{ form.errors.icon }}
                        </p>
                    </div>

                    <div>
                        <label for="color" class="block text-sm font-medium text-slate-700">
                            {{ $t("payment_methods.color") }}
                        </label>
                        <input
                            id="color"
                            v-model="form.color"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.color" class="mt-1 text-sm text-red-600">
                            {{ form.errors.color }}
                        </p>
                    </div>

                    <div>
                        <label
                            for="default_account_id"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("payment_methods.default_account") }}
                        </label>
                        <select
                            id="default_account_id"
                            v-model="form.default_account_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">—</option>
                            <option
                                v-for="account in props.accounts"
                                :key="account.id"
                                :value="account.id"
                            >
                                {{ account.name_ar }} / {{ account.name_en }}
                            </option>
                        </select>
                        <div
                            v-if="form.errors.default_account_id"
                            class="mt-1 text-sm text-red-600"
                        >
                            {{ form.errors.default_account_id }}
                        </div>
                    </div>
                </div>

                <fieldset class="rounded-xl border border-slate-200 px-4 py-3">
                    <legend class="text-sm font-medium text-slate-700">
                        {{ $t("payment_methods.allowed_transaction_types") }}
                    </legend>
                    <div class="flex flex-col gap-2">
                        <label
                            v-for="type in props.transactionTypes"
                            :key="type"
                            class="flex items-center gap-2 text-sm text-slate-700"
                        >
                            <input
                                type="checkbox"
                                :checked="form.allowed_transaction_types.includes(type)"
                                class="h-4 w-4 rounded border-slate-300"
                                @change="toggle(form.allowed_transaction_types, type)"
                            />
                            {{ $t(`payment_methods.transaction_types.${type}`) }}
                        </label>
                    </div>
                </fieldset>

                <fieldset class="rounded-xl border border-slate-200 px-4 py-3">
                    <legend class="text-sm font-medium text-slate-700">
                        {{ $t("payment_methods.allowed_accounts") }}
                    </legend>
                    <div class="flex flex-col gap-2">
                        <label
                            v-for="account in props.accounts"
                            :key="account.id"
                            class="flex items-center gap-2 text-sm text-slate-700"
                        >
                            <input
                                type="checkbox"
                                :checked="form.allowed_account_ids.includes(account.id)"
                                class="h-4 w-4 rounded border-slate-300"
                                @change="toggle(form.allowed_account_ids, account.id)"
                            />
                            {{ account.name_ar }} / {{ account.name_en }}
                        </label>
                    </div>
                </fieldset>

                <div class="flex flex-col gap-2">
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input
                            v-model="form.requires_reference"
                            type="checkbox"
                            class="h-4 w-4 rounded border-slate-300"
                        />
                        {{ $t("payment_methods.requires_reference") }}
                    </label>
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input
                            v-model="form.requires_attachment"
                            type="checkbox"
                            class="h-4 w-4 rounded border-slate-300"
                        />
                        {{ $t("payment_methods.requires_attachment") }}
                    </label>
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input
                            v-model="form.split_eligible"
                            type="checkbox"
                            class="h-4 w-4 rounded border-slate-300"
                        />
                        {{ $t("payment_methods.split_eligible") }}
                    </label>
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input
                            v-model="form.is_manual_entry"
                            type="checkbox"
                            class="h-4 w-4 rounded border-slate-300"
                        />
                        {{ $t("payment_methods.is_manual_entry") }}
                    </label>
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input
                            v-model="form.is_active"
                            type="checkbox"
                            class="h-4 w-4 rounded border-slate-300"
                        />
                        {{ $t("payment_methods.active") }}
                    </label>
                </div>

                <fieldset class="rounded-xl border border-slate-200 px-4 py-3">
                    <legend class="text-sm font-medium text-slate-700">
                        {{ $t("payment_methods.branch_restrictions") }}
                    </legend>
                    <div class="flex flex-col gap-2">
                        <label
                            v-for="branch in props.branches"
                            :key="branch.id"
                            class="flex items-center gap-2 text-sm text-slate-700"
                        >
                            <input
                                type="checkbox"
                                :checked="form.branch_ids.includes(branch.id)"
                                class="h-4 w-4 rounded border-slate-300"
                                @change="toggle(form.branch_ids, branch.id)"
                            />
                            {{ branch.name_ar }}
                        </label>
                    </div>
                </fieldset>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("app.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
