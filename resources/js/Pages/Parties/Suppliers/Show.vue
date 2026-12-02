<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import LinkedRecords from "../../../components/LinkedRecords.vue";

// One supplier (F5.2): details, contacts,
// addresses, the opening journal link, and
// the linked supplier product codes.
interface LinkedRecordLink {
    type: string;
    id: number | string;
    label: string;
    number: string | null;
    status: string;
    url: string | null;
    amount: string | null;
}

interface LinkedRecordNode extends LinkedRecordLink {
    links: LinkedRecordLink[];
}

defineProps<{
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
    openingEntry: { id: number; document_number: string } | null;
    productCodes: {
        id: number;
        supplier_code: string;
        supplier_name: string | null;
        product: { id: number; name_ar: string } | null;
    }[];
    linkedRecords: LinkedRecordNode | null;
}>();
</script>

<template>
    <AppLayout>
        <h1>{{ supplier.code }} — {{ supplier.name }}</h1>
        <p>{{ supplier.status }} — {{ supplier.phone }}</p>
        <p>{{ $t("parties.supplier_payment_terms") }}: {{ supplier.payment_terms_days }}</p>
        <p>{{ $t("parties.supplier_opening_balance") }}: {{ supplier.opening_balance }}</p>
        <p v-if="supplier.notes">{{ supplier.notes }}</p>
        <p v-if="supplier.tags">{{ supplier.tags.join(", ") }}</p>

        <p v-if="openingEntry">
            <Link :href="`/businesses/${business.id}/accounting/journals/${openingEntry.id}`">
                {{ $t("parties.opening_journal") }} — {{ openingEntry.document_number }}
            </Link>
        </p>

        <h2>{{ $t("parties.supplier_contacts") }}</h2>
        <ul>
            <li v-for="contact in supplier.contacts" :key="contact.id">
                {{ contact.name }} — {{ contact.phone }}
                <span v-if="contact.is_primary"
                    >({{ $t("parties.customer_contact_primary") }})</span
                >
            </li>
        </ul>

        <h2>{{ $t("parties.supplier_addresses") }}</h2>
        <ul>
            <li v-for="address in supplier.addresses" :key="address.id">
                {{ address.label }} — {{ address.governorate }} {{ address.city }}
                {{ address.address }}
                <span v-if="address.is_default"
                    >({{ $t("parties.customer_address_default") }})</span
                >
            </li>
        </ul>

        <h2>{{ $t("parties.supplier_product_codes") }}</h2>
        <ul>
            <li v-for="code in productCodes" :key="code.id">
                {{ code.supplier_code }} — {{ code.supplier_name }} — {{ code.product?.name_ar }}
            </li>
        </ul>

        <Link :href="`/businesses/${business.id}/parties/suppliers/${supplier.id}/edit`">
            {{ $t("app.edit") }}
        </Link>
        <LinkedRecords v-if="linkedRecords" :records="linkedRecords" />
    </AppLayout>
</template>
