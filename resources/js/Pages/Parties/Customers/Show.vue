<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import { money } from "../../../utils/format";
import AppLayout from "../../../Layouts/AppLayout.vue";
import LinkedRecords from "../../../components/LinkedRecords.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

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
        email: string | null;
        tax_id: string | null;
        group_name: string | null;
        price_list_name: string | null;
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
    balance: string;
    overdue: string;
    aging: {
        buckets: {
            current: string;
            days_1_30: string;
            days_31_60: string;
            days_61_90: string;
            days_90_plus: string;
        };
        total_outstanding: string;
    };
    canManage: boolean;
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
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div
                class="flex flex-wrap items-start justify-between gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <div>
                    <h1 class="text-2xl font-bold">{{ customer.code }} — {{ customer.name }}</h1>
                    <p v-if="customer.is_walk_in" class="mt-1 text-sm text-slate-500">
                        {{ $t("parties.walk_in_customer") }}
                    </p>
                    <p v-if="customer.merged_into_customer_id" class="mt-1 text-sm text-slate-500">
                        {{ $t("data_quality.merged_into") }}:
                        <a
                            :href="`/businesses/${business.id}/parties/customers/${customer.merged_into_customer_id}`"
                            class="font-medium text-slate-900 hover:underline"
                        >
                            {{ customer.merged_into_name }}
                        </a>
                    </p>
                </div>
                <div class="flex shrink-0 flex-wrap items-center justify-end gap-2">
                    <Link
                        :href="`/businesses/${business.id}/parties/customer/${customer.id}/statement`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("statements.statement") }}
                    </Link>
                    <Link
                        v-if="canManage"
                        :href="`/businesses/${business.id}/collections/${customer.id}`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("parties.collect") }}
                    </Link>
                    <Link
                        v-if="canManage && !customer.is_walk_in"
                        :href="`/businesses/${business.id}/parties/customers/${customer.id}/edit`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("app.edit") }}
                    </Link>
                    <a
                        v-if="canExportData"
                        :href="`/businesses/${business.id}/parties/customers/${customer.id}/export`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("parties.export_data") }}
                    </a>
                    <button
                        v-if="
                            canAnonymize && !customer.is_walk_in && customer.status !== 'archived'
                        "
                        type="button"
                        :disabled="anonymizeForm.processing"
                        class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50 disabled:opacity-50"
                        @click="anonymize"
                    >
                        {{ $t("parties.anonymize") }}
                    </button>
                </div>
            </div>

            <div class="flex flex-col gap-1 rounded-xl border border-slate-200 bg-white px-4 py-3">
                <p class="flex flex-wrap items-center gap-2 text-sm text-slate-600">
                    <span
                        v-if="customer.status === 'active'"
                        class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800"
                    >
                        {{ $t("parties.customer_active") }}
                    </span>
                    <span
                        v-else-if="customer.status === 'archived'"
                        class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                    >
                        {{ $t("parties.customer_archived") }}
                    </span>
                    <span
                        v-else
                        class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800"
                    >
                        {{ $t("parties.customer_blocked") }}
                    </span>
                    <span>{{ customer.phone }}</span>
                    <span v-if="customer.email">{{ customer.email }}</span>
                </p>
                <p class="text-sm font-semibold text-slate-900">
                    {{ $t("parties.current_balance") }}: {{ money(balance, null) }} ·
                    {{ $t("parties.overdue_amount") }}: {{ money(overdue, null) }}
                </p>
                <p v-if="customer.tax_id" class="text-sm text-slate-600">
                    {{ $t("parties.customer_tax_id") }}: {{ customer.tax_id }}
                </p>
                <p v-if="customer.group_name" class="text-sm text-slate-600">
                    {{ $t("parties.customer_group") }}: {{ customer.group_name }}
                </p>
                <p v-if="customer.price_list_name" class="text-sm text-slate-600">
                    {{ $t("parties.customer_price_list") }}: {{ customer.price_list_name }}
                </p>
                <p class="text-sm text-slate-600">
                    {{ $t("parties.customer_credit_limit") }}:
                    {{ money(customer.credit_limit, null) }}
                </p>
                <p class="text-sm text-slate-600">
                    {{ $t("parties.customer_payment_terms") }}: {{ customer.payment_terms_days }}
                </p>
                <p class="text-sm text-slate-600">
                    {{ $t("parties.customer_opening_balance") }}:
                    {{ money(customer.opening_balance, null) }}
                </p>
                <p v-if="customer.notes" class="text-sm text-slate-600">{{ customer.notes }}</p>
                <p v-if="customer.tags" class="text-sm text-slate-600">
                    {{ customer.tags.join(", ") }}
                </p>
                <p v-if="customer.marketing_consent" class="text-sm text-slate-600">
                    {{ $t("parties.marketing_consent") }}
                </p>
                <p v-if="openingEntry" class="text-sm">
                    <Link
                        :href="`/businesses/${business.id}/accounting/journals/${openingEntry.id}`"
                        class="font-medium text-slate-900 hover:underline"
                    >
                        {{ $t("parties.opening_journal") }} — {{ openingEntry.document_number }}
                    </Link>
                </p>
            </div>

            <section
                class="flex flex-col gap-2 rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">{{ $t("statements.aging") }}</h2>
                <p class="text-sm text-slate-600">
                    {{ $t("statements.bucket_current") }}:
                    {{ money(aging.buckets.current, null) }} ·
                    {{ $t("statements.bucket_days_1_30") }}:
                    {{ money(aging.buckets.days_1_30, null) }} ·
                    {{ $t("statements.bucket_days_31_60") }}:
                    {{ money(aging.buckets.days_31_60, null) }} ·
                    {{ $t("statements.bucket_days_61_90") }}:
                    {{ money(aging.buckets.days_61_90, null) }} ·
                    {{ $t("statements.bucket_days_90_plus") }}:
                    {{ money(aging.buckets.days_90_plus, null) }}
                </p>
                <p class="text-sm font-semibold">
                    {{ $t("statements.total_outstanding") }}:
                    {{ money(aging.total_outstanding, null) }}
                </p>
                <Link
                    :href="`/businesses/${business.id}/parties/customer/aging`"
                    class="text-sm font-medium text-slate-900 hover:underline"
                >
                    {{ $t("statements.aging") }}
                </Link>
            </section>

            <section
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">{{ $t("parties.customer_contacts") }}</h2>
                <EmptyState
                    v-if="customer.contacts.length === 0"
                    :title="$t('parties.no_customer_contacts')"
                />
                <ul v-else class="flex flex-col gap-2">
                    <li
                        v-for="contact in customer.contacts"
                        :key="contact.id"
                        class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm"
                    >
                        {{ contact.name }} — {{ contact.phone }}
                        <span v-if="contact.role" class="text-slate-500">— {{ contact.role }}</span>
                        <span v-if="contact.email" class="text-slate-500">
                            — {{ contact.email }}
                        </span>
                        <span v-if="contact.is_primary" class="text-slate-500"
                            >({{ $t("parties.customer_contact_primary") }})</span
                        >
                    </li>
                </ul>
            </section>

            <section
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">{{ $t("parties.customer_addresses") }}</h2>
                <EmptyState
                    v-if="customer.addresses.length === 0"
                    :title="$t('parties.no_customer_addresses')"
                />
                <ul v-else class="flex flex-col gap-2">
                    <li
                        v-for="address in customer.addresses"
                        :key="address.id"
                        class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm"
                    >
                        {{ address.label }} — {{ address.governorate }} {{ address.city }}
                        {{ address.address }}
                        <span v-if="address.is_default" class="text-slate-500"
                            >({{ $t("parties.customer_address_default") }})</span
                        >
                    </li>
                </ul>
            </section>

            <LinkedRecords v-if="linkedRecords" :records="linkedRecords" />
        </div>
    </AppLayout>
</template>
