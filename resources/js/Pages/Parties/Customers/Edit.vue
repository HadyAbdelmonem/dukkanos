<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Edit a customer (F5.1): the opening balance
// is not editable here — it already posted
// its journal (see the plan §0.4).
const props = defineProps<{
    business: { id: number; name: string };
    customer: {
        id: number;
        code: string;
        name: string;
        group_id: number | null;
        phone: string | null;
        email: string | null;
        tax_id: string | null;
        credit_limit: string;
        payment_terms_days: number;
        default_price_list_id: number | null;
        status: string;
        notes: string | null;
        opening_balance: string;
        tags: string[] | null;
        marketing_consent: boolean;
        contacts: {
            id: number;
            name: string;
            role: string | null;
            phone: string;
            email: string | null;
            is_primary: boolean;
        }[];
        addresses: {
            id: number;
            label: string;
            governorate: string | null;
            city: string | null;
            address: string | null;
            is_default: boolean;
        }[];
    };
    groups: { id: number; name_ar: string; is_active: boolean }[];
    priceLists: { id: number; name: string; status: string }[];
}>();

type Contact = { name: string; role: string; phone: string; email: string; is_primary: boolean };
type Address = {
    label: string;
    governorate: string;
    city: string;
    address: string;
    is_default: boolean;
};

const form = useForm({
    name: props.customer.name,
    group_id: props.customer.group_id === null ? "" : String(props.customer.group_id),
    phone: props.customer.phone ?? "",
    email: props.customer.email ?? "",
    tax_id: props.customer.tax_id ?? "",
    credit_limit: props.customer.credit_limit,
    payment_terms_days: String(props.customer.payment_terms_days),
    default_price_list_id:
        props.customer.default_price_list_id === null
            ? ""
            : String(props.customer.default_price_list_id),
    status: props.customer.status,
    notes: props.customer.notes ?? "",
    tags: (props.customer.tags ?? []).join(", "),
    marketing_consent: props.customer.marketing_consent ?? false,
    contacts: props.customer.contacts.map((c): Contact => ({
        name: c.name,
        role: c.role ?? "",
        phone: c.phone,
        email: c.email ?? "",
        is_primary: c.is_primary,
    })),
    addresses: props.customer.addresses.map((a): Address => ({
        label: a.label,
        governorate: a.governorate ?? "",
        city: a.city ?? "",
        address: a.address ?? "",
        is_default: a.is_default,
    })),
});

// Inline errors for every field, including nested
// contact/address rows (Batch B).
function fieldError(key: string): string | undefined {
    return (form.errors as Record<string, string | undefined>)[key];
}

function addContact(): void {
    form.contacts.push({ name: "", role: "", phone: "", email: "", is_primary: false });
}

function removeContact(index: number): void {
    form.contacts.splice(index, 1);
}

function addAddress(): void {
    form.addresses.push({ label: "", governorate: "", city: "", address: "", is_default: false });
}

function removeAddress(index: number): void {
    form.addresses.splice(index, 1);
}

function submit(): void {
    form.transform((data) => ({
        ...data,
        group_id: data.group_id === "" ? null : Number(data.group_id),
        default_price_list_id:
            data.default_price_list_id === "" ? null : Number(data.default_price_list_id),
        tags:
            data.tags === ""
                ? []
                : data.tags
                      .split(",")
                      .map((tag) => tag.trim())
                      .filter(Boolean),
    })).put(`/businesses/${props.business.id}/parties/customers/${props.customer.id}`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">
                    {{ props.customer.code }} — {{ props.customer.name }}
                </h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                novalidate
                @submit.prevent="submit"
            >
                <p class="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-600">
                    {{ $t("parties.customer_opening_balance") }}:
                    {{ props.customer.opening_balance }} —
                    {{ $t("parties.opening_balance_not_editable") }}
                </p>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">
                            {{ $t("parties.customer_name") }}
                        </label>
                        <input
                            id="name"
                            v-model="form.name"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.name" class="mt-1 text-sm text-red-600">
                            {{ form.errors.name }}
                        </p>
                    </div>

                    <div>
                        <label for="group_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("parties.customer_group") }}
                        </label>
                        <select
                            id="group_id"
                            v-model="form.group_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("app.none") }}</option>
                            <option v-for="group in props.groups" :key="group.id" :value="group.id">
                                {{ group.name_ar }}
                            </option>
                        </select>
                        <p v-if="form.errors.group_id" class="mt-1 text-sm text-red-600">
                            {{ form.errors.group_id }}
                        </p>
                    </div>

                    <div>
                        <label for="phone" class="block text-sm font-medium text-slate-700">
                            {{ $t("parties.customer_phone") }}
                        </label>
                        <input
                            id="phone"
                            v-model="form.phone"
                            type="tel"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.phone" class="mt-1 text-sm text-red-600">
                            {{ form.errors.phone }}
                        </p>
                    </div>

                    <div>
                        <label for="email" class="block text-sm font-medium text-slate-700">
                            {{ $t("parties.customer_email") }}
                        </label>
                        <input
                            id="email"
                            v-model="form.email"
                            type="email"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.email" class="mt-1 text-sm text-red-600">
                            {{ form.errors.email }}
                        </p>
                    </div>

                    <div>
                        <label for="tax_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("parties.customer_tax_id") }}
                        </label>
                        <input
                            id="tax_id"
                            v-model="form.tax_id"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.tax_id" class="mt-1 text-sm text-red-600">
                            {{ form.errors.tax_id }}
                        </p>
                    </div>

                    <div>
                        <label for="credit_limit" class="block text-sm font-medium text-slate-700">
                            {{ $t("parties.customer_credit_limit") }}
                        </label>
                        <input
                            id="credit_limit"
                            v-model="form.credit_limit"
                            type="number"
                            step="any"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.credit_limit" class="mt-1 text-sm text-red-600">
                            {{ form.errors.credit_limit }}
                        </p>
                    </div>

                    <div>
                        <label
                            for="payment_terms_days"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("parties.customer_payment_terms") }}
                        </label>
                        <input
                            id="payment_terms_days"
                            v-model="form.payment_terms_days"
                            type="number"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.payment_terms_days" class="mt-1 text-sm text-red-600">
                            {{ form.errors.payment_terms_days }}
                        </p>
                    </div>

                    <div>
                        <label
                            for="default_price_list_id"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("parties.customer_price_list") }}
                        </label>
                        <select
                            id="default_price_list_id"
                            v-model="form.default_price_list_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("app.none") }}</option>
                            <option
                                v-for="list in props.priceLists"
                                :key="list.id"
                                :value="list.id"
                            >
                                {{ list.name }}
                            </option>
                        </select>
                        <p
                            v-if="form.errors.default_price_list_id"
                            class="mt-1 text-sm text-red-600"
                        >
                            {{ form.errors.default_price_list_id }}
                        </p>
                    </div>

                    <div>
                        <label for="status" class="block text-sm font-medium text-slate-700">
                            {{ $t("parties.customer_status") }}
                        </label>
                        <select
                            id="status"
                            v-model="form.status"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="active">{{ $t("parties.customer_active") }}</option>
                            <option value="blocked">{{ $t("parties.customer_blocked") }}</option>
                        </select>
                        <p v-if="form.errors.status" class="mt-1 text-sm text-red-600">
                            {{ form.errors.status }}
                        </p>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="notes" class="block text-sm font-medium text-slate-700">
                            {{ $t("parties.customer_notes") }}
                        </label>
                        <textarea
                            id="notes"
                            v-model="form.notes"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        ></textarea>
                        <p v-if="form.errors.notes" class="mt-1 text-sm text-red-600">
                            {{ form.errors.notes }}
                        </p>
                    </div>

                    <div>
                        <label for="tags" class="block text-sm font-medium text-slate-700">
                            {{ $t("parties.customer_tags") }}
                        </label>
                        <input
                            id="tags"
                            v-model="form.tags"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.tags" class="mt-1 text-sm text-red-600">
                            {{ form.errors.tags }}
                        </p>
                        <p v-if="fieldError('tags.0')" class="mt-1 text-sm text-red-600">
                            {{ fieldError("tags.0") }}
                        </p>
                    </div>

                    <div class="sm:col-span-2">
                        <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                            <input
                                v-model="form.marketing_consent"
                                type="checkbox"
                                class="h-4 w-4"
                            />
                            <p
                                v-if="form.errors.marketing_consent"
                                class="mt-1 text-sm text-red-600"
                            >
                                {{ form.errors.marketing_consent }}
                            </p>
                            {{ $t("parties.marketing_consent") }}
                        </label>
                    </div>
                </div>

                <div class="flex flex-col gap-3">
                    <h2 class="text-base font-semibold">{{ $t("parties.customer_contacts") }}</h2>
                    <p v-if="fieldError('contacts')" class="text-sm text-red-600">
                        {{ fieldError("contacts") }}
                    </p>
                    <div
                        v-for="(contact, index) in form.contacts"
                        :key="index"
                        class="flex flex-col gap-3 rounded-lg border border-slate-200 px-4 py-3"
                    >
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("parties.customer_contact_name") }}
                                <input
                                    v-model="contact.name"
                                    type="text"
                                    required
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                                <p
                                    v-if="fieldError(`contacts.${index}.name`)"
                                    class="mt-1 text-sm text-red-600"
                                >
                                    {{ fieldError(`contacts.${index}.name`) }}
                                </p>
                            </label>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("parties.customer_contact_role") }}
                                <input
                                    v-model="contact.role"
                                    type="text"
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                                <p
                                    v-if="fieldError(`contacts.${index}.role`)"
                                    class="mt-1 text-sm text-red-600"
                                >
                                    {{ fieldError(`contacts.${index}.role`) }}
                                </p>
                            </label>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("parties.customer_contact_phone") }}
                                <input
                                    v-model="contact.phone"
                                    type="tel"
                                    required
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                                <p
                                    v-if="fieldError(`contacts.${index}.phone`)"
                                    class="mt-1 text-sm text-red-600"
                                >
                                    {{ fieldError(`contacts.${index}.phone`) }}
                                </p>
                            </label>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("parties.customer_contact_email") }}
                                <input
                                    v-model="contact.email"
                                    type="email"
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                                <p
                                    v-if="fieldError(`contacts.${index}.email`)"
                                    class="mt-1 text-sm text-red-600"
                                >
                                    {{ fieldError(`contacts.${index}.email`) }}
                                </p>
                            </label>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <label
                                class="flex items-center gap-2 text-sm font-medium text-slate-700"
                            >
                                {{ $t("parties.customer_contact_primary") }}
                                <input
                                    v-model="contact.is_primary"
                                    type="checkbox"
                                    class="h-4 w-4"
                                />
                                <p
                                    v-if="fieldError(`contacts.${index}.is_primary`)"
                                    class="mt-1 text-sm text-red-600"
                                >
                                    {{ fieldError(`contacts.${index}.is_primary`) }}
                                </p>
                            </label>
                            <button
                                type="button"
                                class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                                @click="removeContact(index)"
                            >
                                {{ $t("app.actions.remove") }}
                            </button>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="self-start rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="addContact"
                    >
                        {{ $t("app.actions.add_line") }}
                    </button>
                </div>

                <div class="flex flex-col gap-3">
                    <h2 class="text-base font-semibold">{{ $t("parties.customer_addresses") }}</h2>
                    <p v-if="fieldError('addresses')" class="text-sm text-red-600">
                        {{ fieldError("addresses") }}
                    </p>
                    <div
                        v-for="(address, index) in form.addresses"
                        :key="index"
                        class="flex flex-col gap-3 rounded-lg border border-slate-200 px-4 py-3"
                    >
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("parties.customer_address_label") }}
                                <input
                                    v-model="address.label"
                                    type="text"
                                    required
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                                <p
                                    v-if="fieldError(`addresss.${index}.label`)"
                                    class="mt-1 text-sm text-red-600"
                                >
                                    {{ fieldError(`addresss.${index}.label`) }}
                                </p>
                            </label>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("parties.customer_address_governorate") }}
                                <input
                                    v-model="address.governorate"
                                    type="text"
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                                <p
                                    v-if="fieldError(`addresss.${index}.governorate`)"
                                    class="mt-1 text-sm text-red-600"
                                >
                                    {{ fieldError(`addresss.${index}.governorate`) }}
                                </p>
                            </label>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("parties.customer_address_city") }}
                                <input
                                    v-model="address.city"
                                    type="text"
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                                <p
                                    v-if="fieldError(`addresss.${index}.city`)"
                                    class="mt-1 text-sm text-red-600"
                                >
                                    {{ fieldError(`addresss.${index}.city`) }}
                                </p>
                            </label>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("parties.customer_address") }}
                                <input
                                    v-model="address.address"
                                    type="text"
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                                <p
                                    v-if="fieldError(`addresss.${index}.address`)"
                                    class="mt-1 text-sm text-red-600"
                                >
                                    {{ fieldError(`addresss.${index}.address`) }}
                                </p>
                            </label>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <label
                                class="flex items-center gap-2 text-sm font-medium text-slate-700"
                            >
                                {{ $t("parties.customer_address_default") }}
                                <input
                                    v-model="address.is_default"
                                    type="checkbox"
                                    class="h-4 w-4"
                                />
                                <p
                                    v-if="fieldError(`addresss.${index}.is_default`)"
                                    class="mt-1 text-sm text-red-600"
                                >
                                    {{ fieldError(`addresss.${index}.is_default`) }}
                                </p>
                            </label>
                            <button
                                type="button"
                                class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                                @click="removeAddress(index)"
                            >
                                {{ $t("app.actions.remove") }}
                            </button>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="self-start rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="addAddress"
                    >
                        {{ $t("app.actions.add_line") }}
                    </button>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("app.actions.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
