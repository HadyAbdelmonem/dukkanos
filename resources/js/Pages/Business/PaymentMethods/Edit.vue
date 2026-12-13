<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Edit a payment method (F5.5). The code is immutable — it is the
// stable key the cash-account allowed_methods and the payments
// engine join on.
const props = defineProps<{
    business: { id: number; name: string };
    method: {
        id: number;
        code: string;
        name_ar: string;
        name_en: string;
        icon: string | null;
        color: string | null;
        is_active: boolean;
        allowed_transaction_types: string[] | null;
        default_account_id: number | null;
        requires_reference: boolean;
        requires_attachment: boolean;
        split_eligible: boolean;
        is_manual_entry: boolean;
        branch_ids: number[] | null;
        allowed_account_ids: number[];
    };
    accounts: { id: number; name_ar: string; name_en: string }[];
    branches: { id: number; name_ar: string }[];
    transactionTypes: string[];
}>();

const form = useForm({
    name_ar: props.method.name_ar,
    name_en: props.method.name_en,
    icon: props.method.icon ?? "",
    color: props.method.color ?? "",
    allowed_transaction_types: [...(props.method.allowed_transaction_types ?? [])],
    default_account_id:
        props.method.default_account_id === null ? "" : String(props.method.default_account_id),
    requires_reference: props.method.requires_reference,
    requires_attachment: props.method.requires_attachment,
    split_eligible: props.method.split_eligible,
    is_manual_entry: props.method.is_manual_entry,
    is_active: props.method.is_active,
    branch_ids: [...(props.method.branch_ids ?? [])],
    allowed_account_ids: [...props.method.allowed_account_ids],
});

function toggle(list: number[] | string[], value: number | string): void {
    const index = list.indexOf(value as never);

    if (index === -1) {
        list.push(value as never);
    } else {
        list.splice(index, 1);
    }
}

function submit(): void {
    form.transform((data) => ({
        ...data,
        icon: data.icon === "" ? null : data.icon,
        color: data.color === "" ? null : data.color,
        default_account_id: data.default_account_id === "" ? null : Number(data.default_account_id),
        branch_ids: data.branch_ids.length === 0 ? null : data.branch_ids,
    })).put(`/businesses/${props.business.id}/payment-methods/${props.method.id}`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">
                    {{ $t("payment_methods.edit_method") }} — {{ props.method.code }}
                </h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                novalidate
                @submit.prevent="submit"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="name_ar" class="block text-sm font-medium text-slate-700">
                            {{ $t("payment_methods.name") }} (AR)
                        </label>
                        <input
                            id="name_ar"
                            v-model="form.name_ar"
                            type="text"
                            required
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
                            required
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
