<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Edit a supplier (F5.2): the opening balance
// is not editable here — it already posted
// its journal (see the plan §0.1).
const props = defineProps<{
    business: { id: number; name: string };
    supplier: {
        id: number;
        code: string;
        name: string;
        phone: string | null;
        tax_id: string | null;
        payment_terms_days: number;
        status: string;
        notes: string | null;
        opening_balance: string;
        tags: string[] | null;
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
    name: props.supplier.name,
    phone: props.supplier.phone ?? "",
    tax_id: props.supplier.tax_id ?? "",
    payment_terms_days: String(props.supplier.payment_terms_days),
    status: props.supplier.status,
    notes: props.supplier.notes ?? "",
    tags: (props.supplier.tags ?? []).join(", "),
    contacts: props.supplier.contacts.map((c): Contact => ({
        name: c.name,
        role: c.role ?? "",
        phone: c.phone,
        email: c.email ?? "",
        is_primary: c.is_primary,
    })),
    addresses: props.supplier.addresses.map((a): Address => ({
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
        tags:
            data.tags === ""
                ? []
                : data.tags
                      .split(",")
                      .map((tag) => tag.trim())
                      .filter(Boolean),
    })).put(`/businesses/${props.business.id}/parties/suppliers/${props.supplier.id}`);
}
</script>

<template>
    <AppLayout>
        <h1>{{ props.supplier.code }} — {{ props.supplier.name }}</h1>

        <form @submit.prevent="submit">
            <label>
                {{ $t("parties.supplier_name") }}
                <input v-model="form.name" type="text" required />
            </label>
            <div v-if="form.errors.name">{{ form.errors.name }}</div>

            <label>
                {{ $t("parties.supplier_phone") }}
                <input v-model="form.phone" type="tel" />
            </label>
            <div v-if="form.errors.phone">{{ form.errors.phone }}</div>

            <label>
                {{ $t("parties.supplier_tax_id") }}
                <input v-model="form.tax_id" type="text" />
            </label>

            <label>
                {{ $t("parties.supplier_payment_terms") }}
                <input v-model="form.payment_terms_days" type="number" min="0" />
            </label>

            <label>
                {{ $t("parties.supplier_status") }}
                <select v-model="form.status">
                    <option value="active">{{ $t("parties.supplier_active") }}</option>
                    <option value="blocked">{{ $t("parties.supplier_blocked") }}</option>
                </select>
            </label>

            <label>
                {{ $t("parties.supplier_notes") }}
                <textarea v-model="form.notes"></textarea>
            </label>

            <label>
                {{ $t("parties.supplier_tags") }}
                <input v-model="form.tags" type="text" />
            </label>

            <h2>{{ $t("parties.supplier_contacts") }}</h2>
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

            <h2>{{ $t("parties.supplier_addresses") }}</h2>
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
