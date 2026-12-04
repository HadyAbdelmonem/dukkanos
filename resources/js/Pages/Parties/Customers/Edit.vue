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
        <h1>{{ props.customer.code }} — {{ props.customer.name }}</h1>

        <form @submit.prevent="submit">
            <label>
                {{ $t("parties.customer_name") }}
                <input v-model="form.name" type="text" required />
            </label>
            <div v-if="form.errors.name">{{ form.errors.name }}</div>

            <label>
                {{ $t("parties.customer_group") }}
                <select v-model="form.group_id">
                    <option value="">{{ $t("app.none") }}</option>
                    <option v-for="group in props.groups" :key="group.id" :value="group.id">
                        {{ group.name_ar }}
                    </option>
                </select>
            </label>

            <label>
                {{ $t("parties.customer_phone") }}
                <input v-model="form.phone" type="tel" />
            </label>
            <div v-if="form.errors.phone">{{ form.errors.phone }}</div>

            <label>
                {{ $t("parties.customer_tax_id") }}
                <input v-model="form.tax_id" type="text" />
            </label>

            <label>
                {{ $t("parties.customer_credit_limit") }}
                <input v-model="form.credit_limit" type="number" step="any" min="0" />
            </label>

            <label>
                {{ $t("parties.customer_payment_terms") }}
                <input v-model="form.payment_terms_days" type="number" min="0" />
            </label>

            <label>
                {{ $t("parties.customer_price_list") }}
                <select v-model="form.default_price_list_id">
                    <option value="">{{ $t("app.none") }}</option>
                    <option v-for="list in props.priceLists" :key="list.id" :value="list.id">
                        {{ list.name }}
                    </option>
                </select>
            </label>

            <label>
                {{ $t("parties.customer_status") }}
                <select v-model="form.status">
                    <option value="active">{{ $t("parties.customer_active") }}</option>
                    <option value="blocked">{{ $t("parties.customer_blocked") }}</option>
                </select>
            </label>

            <label>
                {{ $t("parties.customer_notes") }}
                <textarea v-model="form.notes"></textarea>
            </label>

            <label>
                {{ $t("parties.customer_tags") }}
                <input v-model="form.tags" type="text" />
            </label>

            <label>
                <input v-model="form.marketing_consent" type="checkbox" />
                {{ $t("parties.marketing_consent") }}
            </label>

            <h2>{{ $t("parties.customer_contacts") }}</h2>
            <div v-for="(contact, index) in form.contacts" :key="index">
                <input
                    v-model="contact.name"
                    type="text"
                    :placeholder="$t('parties.customer_contact_name')"
                    required
                />
                <input
                    v-model="contact.role"
                    type="text"
                    :placeholder="$t('parties.customer_contact_role')"
                />
                <input
                    v-model="contact.phone"
                    type="tel"
                    :placeholder="$t('parties.customer_contact_phone')"
                    required
                />
                <input
                    v-model="contact.email"
                    type="email"
                    :placeholder="$t('parties.customer_contact_email')"
                />
                <label>
                    {{ $t("parties.customer_contact_primary") }}
                    <input v-model="contact.is_primary" type="checkbox" />
                </label>
                <button type="button" @click="removeContact(index)">
                    {{ $t("app.actions.remove") }}
                </button>
            </div>
            <button type="button" @click="addContact">{{ $t("app.actions.add_line") }}</button>

            <h2>{{ $t("parties.customer_addresses") }}</h2>
            <div v-for="(address, index) in form.addresses" :key="index">
                <input
                    v-model="address.label"
                    type="text"
                    :placeholder="$t('parties.customer_address_label')"
                    required
                />
                <input
                    v-model="address.governorate"
                    type="text"
                    :placeholder="$t('parties.customer_address_governorate')"
                />
                <input
                    v-model="address.city"
                    type="text"
                    :placeholder="$t('parties.customer_address_city')"
                />
                <input
                    v-model="address.address"
                    type="text"
                    :placeholder="$t('parties.customer_address')"
                />
                <label>
                    {{ $t("parties.customer_address_default") }}
                    <input v-model="address.is_default" type="checkbox" />
                </label>
                <button type="button" @click="removeAddress(index)">
                    {{ $t("app.actions.remove") }}
                </button>
            </div>
            <button type="button" @click="addAddress">{{ $t("app.actions.add_line") }}</button>

            <button type="submit" :disabled="form.processing">{{ $t("app.actions.save") }}</button>
        </form>
    </AppLayout>
</template>
