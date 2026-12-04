<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../../Layouts/AppLayout.vue";
import LinkedRecords from "../../../components/LinkedRecords.vue";

// One customer (F5.1): details, contacts,
// addresses, and the opening journal link.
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
        is_walk_in: boolean;
        merged_into_customer_id: number | null;
        merged_into_name: string | null;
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
    openingEntry: { id: number; document_number: string } | null;
    linkedRecords: LinkedRecordNode | null;
    canExportData: boolean;
    canAnonymize: boolean;
}>();

const anonymizeForm = useForm({});

function anonymize(): void {
    if (!confirm(trans("parties.anonymize_confirm"))) {
        return;
    }

    anonymizeForm.post(
        `/businesses/${props.business.id}/parties/customers/${props.customer.id}/anonymize`,
    );
}
</script>

<template>
    <AppLayout>
        <h1>{{ customer.code }} — {{ customer.name }}</h1>
        <p v-if="customer.is_walk_in">{{ $t("parties.walk_in_customer") }}</p>
        <p v-if="customer.merged_into_customer_id">
            {{ $t("data_quality.merged_into") }}:
            <a
                :href="`/businesses/${business.id}/parties/customers/${customer.merged_into_customer_id}`"
            >
                {{ customer.merged_into_name }}
            </a>
        </p>
        <p>{{ customer.status }} — {{ customer.phone }}</p>
        <p>{{ $t("parties.customer_credit_limit") }}: {{ customer.credit_limit }}</p>
        <p>{{ $t("parties.customer_payment_terms") }}: {{ customer.payment_terms_days }}</p>
        <p>{{ $t("parties.customer_opening_balance") }}: {{ customer.opening_balance }}</p>
        <p v-if="customer.notes">{{ customer.notes }}</p>
        <p v-if="customer.tags">{{ customer.tags.join(", ") }}</p>
        <p v-if="customer.marketing_consent">{{ $t("parties.marketing_consent") }}</p>

        <p v-if="openingEntry">
            <Link :href="`/businesses/${business.id}/accounting/journals/${openingEntry.id}`">
                {{ $t("parties.opening_journal") }} — {{ openingEntry.document_number }}
            </Link>
        </p>

        <h2>{{ $t("parties.customer_contacts") }}</h2>
        <ul>
            <li v-for="contact in customer.contacts" :key="contact.id">
                {{ contact.name }} — {{ contact.phone }}
                <span v-if="contact.is_primary"
                    >({{ $t("parties.customer_contact_primary") }})</span
                >
            </li>
        </ul>

        <h2>{{ $t("parties.customer_addresses") }}</h2>
        <ul>
            <li v-for="address in customer.addresses" :key="address.id">
                {{ address.label }} — {{ address.governorate }} {{ address.city }}
                {{ address.address }}
                <span v-if="address.is_default"
                    >({{ $t("parties.customer_address_default") }})</span
                >
            </li>
        </ul>

        <Link :href="`/businesses/${business.id}/parties/customers/${customer.id}/edit`">
            {{ $t("app.edit") }}
        </Link>
        <a
            v-if="canExportData"
            :href="`/businesses/${business.id}/parties/customers/${customer.id}/export`"
        >
            {{ $t("parties.export_data") }}
        </a>
        <button
            v-if="canAnonymize && !customer.is_walk_in && customer.status !== 'archived'"
            type="button"
            :disabled="anonymizeForm.processing"
            @click="anonymize"
        >
            {{ $t("parties.anonymize") }}
        </button>
        <LinkedRecords v-if="linkedRecords" :records="linkedRecords" />
    </AppLayout>
</template>
