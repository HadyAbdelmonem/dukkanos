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
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div
                class="flex flex-wrap items-start justify-between gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ supplier.code }} — {{ supplier.name }}</h1>
                <Link
                    :href="`/businesses/${business.id}/parties/suppliers/${supplier.id}/edit`"
                    class="shrink-0 rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("app.edit") }}
                </Link>
            </div>

            <div class="flex flex-col gap-1 rounded-xl border border-slate-200 bg-white px-4 py-3">
                <p class="text-sm text-slate-600">{{ supplier.status }} — {{ supplier.phone }}</p>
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
