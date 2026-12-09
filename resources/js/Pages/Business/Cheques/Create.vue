<script setup lang="ts">
import { computed, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import FieldError from "../../../Components/FieldError.vue";
import SearchSelect from "../../../Components/SearchSelect.vue";

// Create a cheque (F9.5): received from a customer or issued
// to a supplier. Receiving posts at once (Dr cheques under
// collection / Cr receivables) and settles the invoice like a
// receipt; issuing posts at once (Dr payables / Cr cheques
// payable). Allocations link it to the party's POSTED invoices
// and are capped at each invoice's outstanding.
interface InvoiceOption {
    id: number;
    document_number: string;
    customer_id?: number;
    supplier_id?: number;
    outstanding: string;
}

const props = defineProps<{
    business: { id: number; name: string; currency: string };
    direction: string;
    customers: { id: number; name: string }[];
    suppliers: { id: number; name: string }[];
    branches: { id: number; name_ar: string }[];
    bankAccounts: {
        id: number;
        name_ar: string;
        name_en: string;
        currency: string;
        type: string;
    }[];
    salesInvoices: InvoiceOption[];
    purchaseInvoices: InvoiceOption[];
}>();

const form = useForm({
    direction: props.direction,
    customer_id: "",
    supplier_id: "",
    branch_id: "",
    bank_name: "",
    cheque_number: "",
    amount: "",
    received_at: new Date().toISOString().slice(0, 10),
    issued_at: new Date().toISOString().slice(0, 10),
    due_date: "",
    issued_from_account_id: "",
    allocations: [] as { invoice_id: number; amount: string }[],
    notes: "",
});

const allocations = ref<{ invoice_id: string; amount: string }[]>([]);

const isReceived = computed(() => form.direction === "received");

const customerOptions = computed(() =>
    props.customers.map((customer) => ({ id: String(customer.id), label: customer.name })),
);
const supplierOptions = computed(() =>
    props.suppliers.map((supplier) => ({ id: String(supplier.id), label: supplier.name })),
);
// Explained live total: allocated vs the cheque amount.
const allocatedTotal = computed(() =>
    allocations.value.reduce((sum, row) => sum + (Number(row.amount) || 0), 0),
);
const allocationDifference = computed(() => (Number(form.amount) || 0) - allocatedTotal.value);

const partyInvoices = computed(() => {
    if (isReceived.value) {
        const customerId = Number(form.customer_id);
        return props.salesInvoices.filter((invoice) => invoice.customer_id === customerId);
    }
    const supplierId = Number(form.supplier_id);
    return props.purchaseInvoices.filter((invoice) => invoice.supplier_id === supplierId);
});

function addAllocation() {
    allocations.value.push({ invoice_id: "", amount: "" });
}

function removeAllocation(index: number) {
    allocations.value.splice(index, 1);
}

function submit() {
    form.transform((data) => ({
        direction: data.direction,
        customer_id:
            data.direction === "received" && data.customer_id !== ""
                ? Number(data.customer_id)
                : null,
        supplier_id:
            data.direction === "issued" && data.supplier_id !== ""
                ? Number(data.supplier_id)
                : null,
        branch_id: data.branch_id === "" ? null : Number(data.branch_id),
        bank_name: data.bank_name,
        cheque_number: data.cheque_number,
        amount: data.amount,
        received_at: data.direction === "received" ? data.received_at : null,
        issued_at: data.direction === "issued" ? data.issued_at : null,
        due_date: data.due_date,
        issued_from_account_id:
            data.direction === "issued" && data.issued_from_account_id !== ""
                ? Number(data.issued_from_account_id)
                : null,
        allocations: allocations.value
            .filter((row) => row.invoice_id !== "" && row.amount !== "")
            .map((row) => ({ invoice_id: Number(row.invoice_id), amount: row.amount })),
        notes: data.notes === "" ? null : data.notes,
    })).post(`/businesses/${props.business.id}/cheques`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("cheques.new_cheque") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                @submit.prevent="submit"
            >
                <div>
                    <label for="direction" class="block text-sm font-medium text-slate-700">
                        {{ $t("cheques.direction") }}
                    </label>
                    <select
                        id="direction"
                        v-model="form.direction"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="received">{{ $t("cheques.received") }}</option>
                        <option value="issued">{{ $t("cheques.issued") }}</option>
                    </select>
                    <FieldError :message="form.errors.direction" />
                </div>

                <div v-if="isReceived">
                    <label for="customer_id" class="block text-sm font-medium text-slate-700">
                        {{ $t("cheques.customer") }}
                    </label>
                    <SearchSelect
                        id="customer_id"
                        v-model="form.customer_id"
                        :options="customerOptions"
                        class="mt-1"
                    />
                    <FieldError :message="form.errors.customer_id" />
                </div>

                <div v-if="!isReceived">
                    <label for="supplier_id" class="block text-sm font-medium text-slate-700">
                        {{ $t("cheques.supplier") }}
                    </label>
                    <SearchSelect
                        id="supplier_id"
                        v-model="form.supplier_id"
                        :options="supplierOptions"
                        class="mt-1"
                    />
                    <FieldError :message="form.errors.supplier_id" />
                </div>

                <div>
                    <label for="bank_name" class="block text-sm font-medium text-slate-700">
                        {{ $t("cheques.bank_name") }}
                    </label>
                    <input
                        id="bank_name"
                        v-model="form.bank_name"
                        type="text"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <FieldError :message="form.errors.bank_name" />
                </div>

                <div>
                    <label for="cheque_number" class="block text-sm font-medium text-slate-700">
                        {{ $t("cheques.cheque_number") }}
                    </label>
                    <input
                        id="cheque_number"
                        v-model="form.cheque_number"
                        type="text"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>

                <div>
                    <label for="amount" class="block text-sm font-medium text-slate-700">
                        {{ $t("cheques.amount") }} ({{ props.business.currency }})
                    </label>
                    <input
                        id="amount"
                        v-model="form.amount"
                        type="number"
                        step="0.01"
                        min="0.01"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>

                <div v-if="isReceived">
                    <label for="received_at" class="block text-sm font-medium text-slate-700">
                        {{ $t("cheques.received_at") }}
                    </label>
                    <input
                        id="received_at"
                        v-model="form.received_at"
                        type="date"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <FieldError :message="form.errors.received_at" />
                </div>

                <div v-if="!isReceived">
                    <label for="issued_at" class="block text-sm font-medium text-slate-700">
                        {{ $t("cheques.issued_at") }}
                    </label>
                    <input
                        id="issued_at"
                        v-model="form.issued_at"
                        type="date"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <FieldError :message="form.errors.issued_at" />
                </div>

                <div>
                    <label for="due_date" class="block text-sm font-medium text-slate-700">
                        {{ $t("cheques.due_date") }}
                    </label>
                    <input
                        id="due_date"
                        v-model="form.due_date"
                        type="date"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <FieldError :message="form.errors.due_date" />
                </div>

                <div v-if="!isReceived">
                    <label
                        for="issued_from_account_id"
                        class="block text-sm font-medium text-slate-700"
                    >
                        {{ $t("cheques.issued_from_account") }}
                    </label>
                    <select
                        id="issued_from_account_id"
                        v-model="form.issued_from_account_id"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="" disabled>—</option>
                        <option
                            v-for="account in props.bankAccounts"
                            :key="account.id"
                            :value="account.id"
                        >
                            {{ account.name_ar }} · {{ account.currency }}
                        </option>
                    </select>
                    <FieldError :message="form.errors.issued_from_account_id" />
                </div>

                <div>
                    <label for="branch_id" class="block text-sm font-medium text-slate-700">
                        {{ $t("cheques.branch") }}
                    </label>
                    <select
                        id="branch_id"
                        v-model="form.branch_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">—</option>
                        <option
                            v-for="branch in props.branches"
                            :key="branch.id"
                            :value="branch.id"
                        >
                            {{ branch.name_ar }}
                        </option>
                    </select>
                    <FieldError :message="form.errors.branch_id" />
                </div>

                <div v-if="partyInvoices.length > 0">
                    <div class="flex items-center justify-between">
                        <span class="block text-sm font-medium text-slate-700">
                            {{ $t("cheques.allocations") }}
                        </span>
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 px-3 py-1 text-xs font-medium"
                            @click="addAllocation"
                        >
                            +
                        </button>
                    </div>
                    <div v-for="(row, index) in allocations" :key="index" class="mt-2 flex gap-2">
                        <div class="w-full">
                            <SearchSelect
                                v-model="row.invoice_id"
                                :options="
                                    partyInvoices.map((invoice) => ({
                                        id: String(invoice.id),
                                        label: `${invoice.document_number} · ${invoice.outstanding}`,
                                    }))
                                "
                            />
                            <FieldError :message="form.errors[`allocations.${index}.invoice_id`]" />
                        </div>
                        <div>
                            <input
                                v-model="row.amount"
                                type="number"
                                step="0.01"
                                min="0.01"
                                placeholder="0.00"
                                class="w-32 rounded-lg border border-slate-300 px-2 py-1.5 text-sm"
                            />
                            <FieldError :message="form.errors[`allocations.${index}.amount`]" />
                        </div>
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                            @click="removeAllocation(index)"
                        >
                            ✕
                        </button>
                    </div>
                </div>

                <p v-if="allocations.length > 0" class="text-sm text-slate-600">
                    {{ $t("cheques.allocated_total") }}: {{ allocatedTotal.toFixed(2) }} ·
                    {{ $t("cheques.amount") }}: {{ form.amount || "0" }} ·
                    {{ $t("cheques.allocation_difference") }}:
                    <span :class="allocationDifference < 0 ? 'font-semibold text-red-600' : ''">
                        {{ allocationDifference.toFixed(2) }}
                    </span>
                </p>
                <FieldError :message="form.errors.allocations" />

                <div>
                    <label for="notes" class="block text-sm font-medium text-slate-700">
                        {{ $t("cheques.notes") }}
                    </label>
                    <textarea
                        id="notes"
                        v-model="form.notes"
                        rows="2"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <FieldError :message="form.errors.notes" />
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                >
                    {{ $t("app.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
