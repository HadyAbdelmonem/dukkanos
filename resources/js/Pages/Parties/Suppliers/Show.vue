<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import LinkedRecords from "../../../components/LinkedRecords.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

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
        bank_account: string | null;
        group_name: string | null;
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
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div
                class="flex flex-wrap items-start justify-between gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ supplier.code }} — {{ supplier.name }}</h1>
                <div class="flex shrink-0 flex-wrap items-center justify-end gap-2">
                    <Link
                        :href="`/businesses/${business.id}/parties/supplier/${supplier.id}/statement`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("statements.statement") }}
                    </Link>
                    <Link
                        v-if="canManage"
                        :href="`/businesses/${business.id}/payments/create?party_type=supplier&party_id=${supplier.id}`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("parties.pay_supplier") }}
                    </Link>
                    <Link
                        v-if="canManage"
                        :href="`/businesses/${business.id}/parties/suppliers/${supplier.id}/edit`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("app.edit") }}
                    </Link>
                </div>
            </div>

            <div class="flex flex-col gap-1 rounded-xl border border-slate-200 bg-white px-4 py-3">
                <p class="flex flex-wrap items-center gap-2 text-sm text-slate-600">
                    <span
                        v-if="supplier.status === 'active'"
                        class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800"
                    >
                        {{ $t("parties.supplier_active") }}
                    </span>
                    <span
                        v-else
                        class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800"
                    >
                        {{ $t("parties.supplier_blocked") }}
                    </span>
                    <span>{{ supplier.phone }}</span>
                </p>
                <p class="text-sm font-semibold text-slate-900">
                    {{ $t("parties.current_balance") }}: {{ balance }} ·
                    {{ $t("parties.due_amount") }}: {{ overdue }}
                </p>
                <p v-if="supplier.tax_id" class="text-sm text-slate-600">
                    {{ $t("parties.supplier_tax_id") }}: {{ supplier.tax_id }}
                </p>
                <p v-if="supplier.bank_account" class="text-sm text-slate-600">
                    {{ $t("parties.supplier_bank_account") }}: {{ supplier.bank_account }}
                </p>
                <p v-if="supplier.group_name" class="text-sm text-slate-600">
                    {{ $t("parties.supplier_group") }}: {{ supplier.group_name }}
                </p>
                <p class="text-sm text-slate-600">
                    {{ $t("parties.supplier_payment_terms") }}: {{ supplier.payment_terms_days }}
                </p>
                <p class="text-sm text-slate-600">
                    {{ $t("parties.supplier_opening_balance") }}: {{ supplier.opening_balance }}
                </p>
                <p v-if="supplier.notes" class="text-sm text-slate-600">{{ supplier.notes }}</p>
                <p v-if="supplier.tags" class="text-sm text-slate-600">
                    {{ supplier.tags.join(", ") }}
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
                    {{ $t("statements.bucket_current") }}: {{ aging.buckets.current }} ·
                    {{ $t("statements.bucket_days_1_30") }}: {{ aging.buckets.days_1_30 }} ·
                    {{ $t("statements.bucket_days_31_60") }}: {{ aging.buckets.days_31_60 }} ·
                    {{ $t("statements.bucket_days_61_90") }}: {{ aging.buckets.days_61_90 }} ·
                    {{ $t("statements.bucket_days_90_plus") }}: {{ aging.buckets.days_90_plus }}
                </p>
                <p class="text-sm font-semibold">
                    {{ $t("statements.total_outstanding") }}: {{ aging.total_outstanding }}
                </p>
                <Link
                    :href="`/businesses/${business.id}/parties/supplier/aging`"
                    class="text-sm font-medium text-slate-900 hover:underline"
                >
                    {{ $t("statements.aging") }}
                </Link>
            </section>

            <section
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">{{ $t("parties.supplier_contacts") }}</h2>
                <EmptyState
                    v-if="supplier.contacts.length === 0"
                    :title="$t('parties.no_supplier_contacts')"
                />
                <ul v-else class="flex flex-col gap-2">
                    <li
                        v-for="contact in supplier.contacts"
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
                <h2 class="text-base font-semibold">{{ $t("parties.supplier_addresses") }}</h2>
                <EmptyState
                    v-if="supplier.addresses.length === 0"
                    :title="$t('parties.no_supplier_addresses')"
                />
                <ul v-else class="flex flex-col gap-2">
                    <li
                        v-for="address in supplier.addresses"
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

            <section
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">
                    {{ $t("parties.supplier_product_codes") }}
                </h2>
                <EmptyState
                    v-if="productCodes.length === 0"
                    :title="$t('parties.no_supplier_product_codes')"
                />
                <ul v-else class="flex flex-col gap-2">
                    <li
                        v-for="code in productCodes"
                        :key="code.id"
                        class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm"
                    >
                        {{ code.supplier_code }} — {{ code.supplier_name }} —
                        {{ code.product?.name_ar }}
                    </li>
                </ul>
            </section>

            <LinkedRecords v-if="linkedRecords" :records="linkedRecords" />
        </div>
    </AppLayout>
</template>
