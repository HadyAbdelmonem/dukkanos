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
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">
                    {{ props.supplier.code }} — {{ props.supplier.name }}
                </h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="submit"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">
                            {{ $t("parties.supplier_name") }}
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
                        <label for="phone" class="block text-sm font-medium text-slate-700">
                            {{ $t("parties.supplier_phone") }}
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
                        <label for="tax_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("parties.supplier_tax_id") }}
                        </label>
                        <input
                            id="tax_id"
                            v-model="form.tax_id"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>

                    <div>
                        <label
                            for="payment_terms_days"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("parties.supplier_payment_terms") }}
                        </label>
                        <input
                            id="payment_terms_days"
                            v-model="form.payment_terms_days"
                            type="number"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>

                    <div>
                        <label for="status" class="block text-sm font-medium text-slate-700">
                            {{ $t("parties.supplier_status") }}
                        </label>
                        <select
                            id="status"
                            v-model="form.status"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="active">{{ $t("parties.supplier_active") }}</option>
                            <option value="blocked">{{ $t("parties.supplier_blocked") }}</option>
                        </select>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="notes" class="block text-sm font-medium text-slate-700">
                            {{ $t("parties.supplier_notes") }}
                        </label>
                        <textarea
                            id="notes"
                            v-model="form.notes"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        ></textarea>
                    </div>

                    <div>
                        <label for="tags" class="block text-sm font-medium text-slate-700">
                            {{ $t("parties.supplier_tags") }}
                        </label>
                        <input
                            id="tags"
                            v-model="form.tags"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                </div>

                <div class="flex flex-col gap-3">
                    <h2 class="text-base font-semibold">{{ $t("parties.supplier_contacts") }}</h2>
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
                            </label>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("parties.customer_contact_role") }}
                                <input
                                    v-model="contact.role"
                                    type="text"
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                            </label>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("parties.customer_contact_phone") }}
                                <input
                                    v-model="contact.phone"
                                    type="tel"
                                    required
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                            </label>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("parties.customer_contact_email") }}
                                <input
                                    v-model="contact.email"
                                    type="email"
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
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
                    <h2 class="text-base font-semibold">{{ $t("parties.supplier_addresses") }}</h2>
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
                            </label>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("parties.customer_address_governorate") }}
                                <input
                                    v-model="address.governorate"
                                    type="text"
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                            </label>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("parties.customer_address_city") }}
                                <input
                                    v-model="address.city"
                                    type="text"
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                            </label>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("parties.customer_address") }}
                                <input
                                    v-model="address.address"
                                    type="text"
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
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
