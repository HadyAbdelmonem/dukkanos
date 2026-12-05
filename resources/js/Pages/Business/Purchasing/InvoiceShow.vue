<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Purchase invoice show page (F7.1): the
// lines with their computed amounts, the
// receipt, the journal link, the outstanding
// payable, the supplier-invoice attachments,
// and the post button (draft only).
const props = defineProps<{
    business: { id: number; name: string };
    invoice: {
        id: number;
        document_number: string;
        status: string;
        freight_amount: string;
        freight_allocation: string;
        discount_amount: string;
        is_tax_inclusive: boolean;
        total_amount: string;
        currency: string;
        exchange_rate: string;
        posted_at: string | null;
        notes: string | null;
        supplier_id: number;
        supplier: { id: number; name: string; code: string } | null;
        warehouse: { id: number; name: string } | null;
        lines: {
            id: number;
            product: { id: number; name_ar: string; sku: string } | null;
            variant: { id: number; name_ar: string } | null;
            unit: { id: number; name_ar: string } | null;
            unit_quantity: string;
            unit_cost: string;
            discount_amount: string;
            allocated_discount_amount: string;
            allocated_freight_amount: string;
            tax_amount: string;
            line_total: string;
            cost_snapshot: string;
        }[];
        receipt: { id: number; document_number: string; received_at: string } | null;
    };
    journalEntry: { id: number; document_number: string } | null;
    allocatedAmount: string;
    returnedAmount: string;
    attachments: { id: number; original_name: string; size: number; created_at: string }[];
    canManage: boolean;
    canPay: boolean;
    canReturn: boolean;
    costChanges: {
        product_id: number;
        variant_id: number | null;
        product_name: string;
        cost: string;
        previous_cost: string | null;
        change_percent: string | null;
        flagged: boolean;
        suggested_price: string | null;
        price_list_id: number | null;
        base_unit_id: number | null;
    }[];
}>();

const postForm = useForm({
    idempotency_key: crypto.randomUUID(),
});

function post(): void {
    postForm.post(`/businesses/${props.business.id}/purchasing/invoices/${props.invoice.id}/post`);
}

function updateSellingPrice(change: {
    product_id: number;
    variant_id: number | null;
    suggested_price: string | null;
}): void {
    useForm({
        product_id: change.product_id,
        variant_id: change.variant_id,
        price: change.suggested_price ?? "",
    }).post(
        `/businesses/${props.business.id}/purchasing/invoices/${props.invoice.id}/update-selling-price`,
    );
}

const uploadForm = useForm({
    file: null as File | null,
});

function upload(): void {
    uploadForm.post(
        `/businesses/${props.business.id}/purchasing/invoices/${props.invoice.id}/attachments`,
        { forceFormData: true },
    );
}

function deleteAttachment(attachmentId: number): void {
    useForm({}).delete(
        `/businesses/${props.business.id}/purchasing/invoices/${props.invoice.id}/attachments/${attachmentId}`,
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-4xl flex-col gap-6">
            <div class="flex items-center justify-between">
                <h1 class="text-2xl font-bold">
                    {{ props.invoice.document_number }}
                </h1>
                <span class="rounded border px-2 py-1">
                    {{ $t(`purchasing.${props.invoice.status}`) }}
                </span>
            </div>

            <div class="flex flex-col gap-1">
                <p>{{ $t("purchasing.supplier") }}: {{ props.invoice.supplier?.name }}</p>
                <p>{{ $t("purchasing.warehouse") }}: {{ props.invoice.warehouse?.name }}</p>
                <p>
                    {{ $t("purchasing.total_amount") }}: {{ props.invoice.total_amount }}
                    {{ props.invoice.currency }}
                </p>
                <p>{{ $t("purchasing.exchange_rate") }}: {{ props.invoice.exchange_rate }}</p>
                <p>{{ $t("purchasing.allocated") }}: {{ props.allocatedAmount }}</p>
                <p>
                    {{ $t("purchasing.outstanding") }}:
                    {{
                        (
                            Number(props.invoice.total_amount) -
                            Number(props.allocatedAmount) -
                            Number(props.returnedAmount)
                        ).toFixed(4)
                    }}
                </p>
                <p v-if="props.invoice.posted_at">
                    {{ $t("purchasing.posted_at") }}: {{ props.invoice.posted_at }}
                </p>
                <p v-if="props.invoice.receipt">
                    {{ $t("purchasing.receipt") }}:
                    {{ props.invoice.receipt.document_number }}
                </p>
                <p v-if="props.journalEntry">
                    {{ $t("purchasing.journal") }}:
                    <a
                        :href="`/businesses/${props.business.id}/accounting/journals/${props.journalEntry.id}`"
                        class="text-cyan-700 underline"
                    >
                        {{ props.journalEntry.document_number }}
                    </a>
                </p>
            </div>

            <table class="w-full border">
                <thead>
                    <tr class="bg-slate-100">
                        <th class="border p-2 text-start">{{ $t("purchasing.product") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.quantity") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.unit_cost") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.tax_amount") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.line_total") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="line in props.invoice.lines" :key="line.id">
                        <td class="border p-2">
                            {{ line.product?.name_ar }}
                            <span v-if="line.variant">— {{ line.variant.name_ar }}</span>
                            <span v-if="line.unit">({{ line.unit.name_ar }})</span>
                        </td>
                        <td class="border p-2">{{ line.unit_quantity }}</td>
                        <td class="border p-2">{{ line.unit_cost }}</td>
                        <td class="border p-2">{{ line.tax_amount }}</td>
                        <td class="border p-2">{{ line.line_total }}</td>
                    </tr>
                </tbody>
            </table>

            <div
                v-if="props.costChanges.some((change) => change.flagged)"
                class="rounded border border-amber-300 bg-amber-50 p-3"
            >
                <p class="font-bold">{{ $t("purchasing.cost_changed") }}</p>
                <div
                    v-for="change in props.costChanges.filter((c) => c.flagged)"
                    :key="change.product_id"
                    class="mt-2 flex flex-wrap items-center gap-2"
                >
                    <span>{{ change.product_name }}</span>
                    <span>{{ change.previous_cost ?? "—" }} → {{ change.cost }}</span>
                    <span>({{ change.change_percent }}%)</span>
                    <span v-if="change.suggested_price !== null">
                        {{ $t("purchasing.suggested_price") }}:
                        {{ change.suggested_price }}
                    </span>
                    <button
                        v-if="change.suggested_price !== null"
                        type="button"
                        class="rounded bg-cyan-700 px-3 py-1 text-white"
                        @click="updateSellingPrice(change)"
                    >
                        {{ $t("purchasing.update_selling_price") }}
                    </button>
                </div>
            </div>

            <div v-if="props.canPay || props.canReturn" class="flex gap-2">
                <a
                    v-if="props.canPay"
                    :href="`/businesses/${props.business.id}/payments/create?party_type=supplier&party_id=${props.invoice.supplier_id}&allocatable_type=purchase_invoice&allocatable_id=${props.invoice.id}`"
                    class="rounded bg-cyan-700 px-4 py-2 text-white"
                >
                    {{ $t("purchasing.pay_supplier") }}
                </a>
                <a
                    v-if="props.canReturn"
                    :href="`/businesses/${props.business.id}/purchasing/returns/create?purchase_invoice_id=${props.invoice.id}`"
                    class="rounded border px-4 py-2"
                >
                    {{ $t("purchasing.create_return") }}
                </a>
                <a
                    v-if="props.canReturn"
                    :href="`/businesses/${props.business.id}/purchasing/rmas/create?purchase_invoice_id=${props.invoice.id}`"
                    class="rounded border px-4 py-2"
                >
                    {{ $t("purchasing.create_rma") }}
                </a>
            </div>

            <div v-if="props.canManage" class="flex gap-2">
                <a
                    v-if="props.invoice.status === 'draft'"
                    :href="`/businesses/${props.business.id}/purchasing/invoices/${props.invoice.id}/edit`"
                    class="rounded border px-4 py-2"
                >
                    {{ $t("app.edit") }}
                </a>
                <form v-if="props.invoice.status === 'draft'" @submit.prevent="post">
                    <button type="submit" class="rounded bg-cyan-700 px-4 py-2 text-white">
                        {{ $t("purchasing.post") }}
                    </button>
                </form>
            </div>

            <div class="flex flex-col gap-2">
                <h2 class="text-lg font-bold">{{ $t("purchasing.attachments") }}</h2>
                <ul class="flex flex-col gap-1">
                    <li
                        v-for="attachment in props.attachments"
                        :key="attachment.id"
                        class="flex items-center gap-2"
                    >
                        <span>{{ attachment.original_name }}</span>
                        <button
                            v-if="props.canManage"
                            type="button"
                            class="text-red-700 underline"
                            @click="deleteAttachment(attachment.id)"
                        >
                            ✕
                        </button>
                    </li>
                </ul>
                <form v-if="props.canManage" class="flex gap-2" @submit.prevent="upload">
                    <input
                        type="file"
                        @change="
                            (event) => {
                                const target = event.target as HTMLInputElement;
                                uploadForm.file = target.files?.[0] ?? null;
                            }
                        "
                    />
                    <button type="submit" class="rounded border px-3 py-1">
                        {{ $t("purchasing.upload_attachment") }}
                    </button>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
