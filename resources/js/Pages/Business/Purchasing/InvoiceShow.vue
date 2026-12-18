<script setup lang="ts">
import { computed } from "vue";
import WhatsAppButton from "../../../Components/WhatsAppButton.vue";
import { useForm } from "@inertiajs/vue3";
import { money } from "../../../utils/format";
import AppLayout from "../../../Layouts/AppLayout.vue";
import AttributionBlock, { type AttributionEntry } from "../../../Components/AttributionBlock.vue";

// Purchase invoice show page (F7.1): the
// lines with their computed amounts, the
// receipt, the journal link, the outstanding
// payable, the supplier-invoice attachments,
// and the post button (draft only).
const props = defineProps<{
    attribution?: AttributionEntry[];
    business: { id: number; name: string };
    invoice: {
        id: number;
        document_number: string;
        status: string;
        freight_amount: string;
        freight_allocation: string;
        discount_amount: string;
        invoice_adjustment_direction?: string | null;
        supplier_invoice_number: string | null;
        supplier_invoice_date: string | null;
        due_date: string | null;
        is_tax_inclusive: boolean;
        total_amount: string;
        currency: string;
        exchange_rate: string;
        posted_at: string | null;
        notes: string | null;
        cancelled_at: string | null;
        cancel_reason: string | null;
        supplier_id: number;
        supplier: { id: number; name: string; code: string } | null;
        warehouse: { id: number; name: string } | null;
        lines: {
            id: number;
            product: { id: number; name_ar: string; sku: string } | null;
            variant: { id: number; name: string } | null;
            unit: { id: number; name_ar: string } | null;
            unit_quantity: string;
            unit_cost: string;
            discount_amount: string;
            adjustment_direction?: string | null;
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
    outstandingAmount: string;
    returnedAmount: string;
    attachments: { id: number; original_name: string; size: number; created_at: string }[];
    canManage: boolean;
    canPay: boolean;
    canReturn: boolean;
    canCancel: boolean;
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

// Cancel by reversal (Dec 2026): the invoice keeps its history, a
// reversing journal undoes it and the received stock goes back out.
const cancelForm = useForm({
    cancel_reason: "",
});
const cancelInvoiceError = computed(
    () => (cancelForm.errors as Record<string, string | undefined>).invoice,
);

function cancelInvoice(): void {
    cancelForm.post(
        `/businesses/${props.business.id}/purchasing/invoices/${props.invoice.id}/cancel`,
        { preserveScroll: true },
    );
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
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-6">
            <AttributionBlock :entries="props.attribution ?? []" />
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 class="text-2xl font-bold">
                            {{ props.invoice.document_number }}
                        </h1>
                        <p v-if="props.invoice.notes" class="mt-1 text-sm text-slate-500">
                            {{ props.invoice.notes }}
                        </p>
                    </div>
                    <span
                        class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                    >
                        {{ $t(`purchasing.${props.invoice.status}`) }}
                    </span>
                </div>
                <dl
                    class="mt-4 grid grid-cols-[140px_1fr] gap-x-4 gap-y-2 border-t border-slate-200 pt-4 text-sm"
                >
                    <dt class="text-slate-500">{{ $t("purchasing.supplier") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ props.invoice.supplier?.name ?? "—" }}
                    </dd>
                    <dt v-if="props.invoice.supplier_invoice_number" class="text-slate-500">
                        {{ $t("purchasing.supplier_invoice_number") }}
                    </dt>
                    <dd
                        v-if="props.invoice.supplier_invoice_number"
                        class="font-medium text-slate-900"
                    >
                        {{ props.invoice.supplier_invoice_number }}
                    </dd>
                    <dt v-if="props.invoice.supplier_invoice_date" class="text-slate-500">
                        {{ $t("purchasing.supplier_invoice_date") }}
                    </dt>
                    <dd
                        v-if="props.invoice.supplier_invoice_date"
                        class="font-medium text-slate-900"
                    >
                        {{ $date(props.invoice.supplier_invoice_date) }}
                    </dd>
                    <dt v-if="props.invoice.due_date" class="text-slate-500">
                        {{ $t("purchasing.due_date") }}
                    </dt>
                    <dd v-if="props.invoice.due_date" class="font-medium text-slate-900">
                        {{ $date(props.invoice.due_date) }}
                    </dd>
                    <dt class="text-slate-500">{{ $t("purchasing.warehouse") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ props.invoice.warehouse?.name ?? "—" }}
                    </dd>
                    <dt v-if="Number(props.invoice.discount_amount) !== 0" class="text-slate-500">
                        {{ $t("purchasing.invoice_adjustment") }}
                    </dt>
                    <dd
                        v-if="Number(props.invoice.discount_amount) !== 0"
                        class="font-medium"
                        :class="
                            props.invoice.invoice_adjustment_direction === 'addition'
                                ? 'text-emerald-700'
                                : 'text-slate-900'
                        "
                    >
                        {{
                            `${Number(props.invoice.discount_amount) < 0 ? "+" : "-"} ${Math.abs(Number(props.invoice.discount_amount)).toFixed(2)} ${props.invoice.currency}`
                        }}
                        ({{
                            props.invoice.invoice_adjustment_direction === "addition"
                                ? $t("purchasing.adjustment_addition")
                                : $t("purchasing.adjustment_discount")
                        }})
                    </dd>
                    <dt class="text-slate-500">{{ $t("purchasing.total_amount") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ money(props.invoice.total_amount, props.invoice.currency) }}
                    </dd>
                    <dt class="text-slate-500">{{ $t("purchasing.exchange_rate") }}</dt>
                    <dd class="font-medium text-slate-900">{{ props.invoice.exchange_rate }}</dd>
                    <dt class="text-slate-500">{{ $t("purchasing.allocated") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ money(props.allocatedAmount, props.invoice.currency) }}
                    </dd>
                    <dt class="text-slate-500">{{ $t("purchasing.outstanding") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ money(props.outstandingAmount, props.invoice.currency) }}
                    </dd>
                    <dt v-if="props.invoice.posted_at" class="text-slate-500">
                        {{ $t("purchasing.posted_at") }}
                    </dt>
                    <dd v-if="props.invoice.posted_at" class="font-medium text-slate-900">
                        {{ $datetime(props.invoice.posted_at) }}
                    </dd>
                    <dt v-if="props.invoice.receipt" class="text-slate-500">
                        {{ $t("purchasing.receipt") }}
                    </dt>
                    <dd v-if="props.invoice.receipt" class="font-medium text-slate-900">
                        {{ props.invoice.receipt.document_number }}
                    </dd>
                    <dt v-if="props.journalEntry" class="text-slate-500">
                        {{ $t("purchasing.journal") }}
                    </dt>
                    <dd v-if="props.journalEntry" class="font-medium text-slate-900">
                        <a
                            :href="`/businesses/${props.business.id}/accounting/journals/${props.journalEntry.id}`"
                            class="text-cyan-700 underline"
                        >
                            {{ props.journalEntry.document_number }}
                        </a>
                    </dd>
                </dl>
            </div>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("purchasing.lines") }}</h2>
                <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.product") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.quantity") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.unit_cost") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.line_adjustment") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.tax_amount") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.line_total") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="line in props.invoice.lines"
                                :key="line.id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">
                                    {{ line.product?.name_ar }}
                                    <span v-if="line.variant">— {{ line.variant.name }}</span>
                                    <span v-if="line.unit">({{ line.unit.name_ar }})</span>
                                </td>
                                <td class="px-4 py-2">{{ line.unit_quantity }}</td>
                                <td class="px-4 py-2">{{ line.unit_cost }}</td>
                                <td
                                    class="px-4 py-2"
                                    :class="
                                        line.adjustment_direction === 'addition'
                                            ? 'font-medium text-emerald-700'
                                            : ''
                                    "
                                >
                                    {{
                                        Number(line.discount_amount) === 0
                                            ? "—"
                                            : `${Number(line.discount_amount) < 0 ? "+" : "-"} ${Math.abs(Number(line.discount_amount)).toFixed(2)}`
                                    }}
                                    <span
                                        v-if="Number(line.discount_amount) !== 0"
                                        class="block text-xs text-slate-500"
                                    >
                                        {{
                                            line.adjustment_direction === "addition"
                                                ? $t("purchasing.adjustment_addition")
                                                : $t("purchasing.adjustment_discount")
                                        }}
                                    </span>
                                </td>
                                <td class="px-4 py-2">
                                    {{ money(line.tax_amount, props.invoice.currency) }}
                                </td>
                                <td class="px-4 py-2">
                                    {{ money(line.line_total, props.invoice.currency) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <div
                v-if="props.costChanges.some((change) => change.flagged)"
                class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-4"
            >
                <p class="text-base font-semibold">{{ $t("purchasing.cost_changed") }}</p>
                <div
                    v-for="change in props.costChanges.filter((c) => c.flagged)"
                    :key="change.product_id"
                    class="mt-3 flex flex-wrap items-center gap-2 rounded-lg bg-white px-3 py-2 text-sm"
                >
                    <span class="font-medium">{{ change.product_name }}</span>
                    <span>{{ change.previous_cost ?? "—" }} → {{ change.cost }}</span>
                    <span>({{ change.change_percent }}%)</span>
                    <span v-if="change.suggested_price !== null">
                        {{ $t("purchasing.suggested_price") }}:
                        {{ change.suggested_price }}
                    </span>
                    <button
                        v-if="change.suggested_price !== null"
                        type="button"
                        class="rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-slate-800"
                        @click="updateSellingPrice(change)"
                    >
                        {{ $t("purchasing.update_selling_price") }}
                    </button>
                </div>
            </div>

            <div v-if="props.canPay || props.canReturn" class="flex flex-wrap gap-2">
                <a
                    v-if="props.canPay"
                    :href="`/businesses/${props.business.id}/payments/create?party_type=supplier&party_id=${props.invoice.supplier_id}&allocatable_type=purchase_invoice&allocatable_id=${props.invoice.id}`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("purchasing.pay_supplier") }}
                </a>
                <a
                    v-if="props.canReturn"
                    :href="`/businesses/${props.business.id}/purchasing/returns/create?purchase_invoice_id=${props.invoice.id}`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("purchasing.create_return") }}
                </a>
                <a
                    v-if="props.canReturn"
                    :href="`/businesses/${props.business.id}/purchasing/rmas/create?purchase_invoice_id=${props.invoice.id}`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("purchasing.create_rma") }}
                </a>
            </div>

            <div v-if="props.canManage" class="flex flex-wrap gap-2">
                <WhatsAppButton
                    :business-id="props.business.id"
                    type="purchase_invoice"
                    :id="props.invoice.id"
                />
                <a
                    :href="`/businesses/${props.business.id}/purchasing/invoices/${props.invoice.id}/print`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("purchasing.invoice_print") }}
                </a>
                <a
                    v-if="props.invoice.status === 'draft'"
                    :href="`/businesses/${props.business.id}/purchasing/invoices/${props.invoice.id}/edit`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("app.edit") }}
                </a>
                <form v-if="props.invoice.status === 'draft'" @submit.prevent="post">
                    <button
                        type="submit"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        {{ $t("purchasing.post") }}
                    </button>
                </form>
            </div>

            <section
                v-if="props.invoice.status === 'cancelled_by_reversal'"
                class="rounded-xl border border-slate-300 bg-slate-50 px-4 py-4 text-sm"
            >
                <p class="font-semibold">{{ $t("purchasing.cancelled_by_reversal") }}</p>
                <p v-if="props.invoice.cancel_reason" class="mt-1 text-slate-700">
                    {{ $t("purchasing.cancel_reason") }}: {{ props.invoice.cancel_reason }}
                </p>
            </section>

            <section
                v-if="props.canCancel"
                class="rounded-xl border border-red-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">{{ $t("purchasing.cancel_invoice") }}</h2>
                <p class="mt-1 text-sm text-slate-600">
                    {{ $t("purchasing.cancel_invoice_message") }}
                </p>
                <form class="mt-3 flex flex-col gap-2 sm:flex-row" @submit.prevent="cancelInvoice">
                    <input
                        v-model="cancelForm.cancel_reason"
                        type="text"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm sm:flex-1"
                        :placeholder="$t('purchasing.cancel_reason_placeholder')"
                    />
                    <button
                        type="submit"
                        class="rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700 disabled:opacity-60"
                        :disabled="cancelForm.processing"
                    >
                        {{ $t("purchasing.cancel_invoice") }}
                    </button>
                </form>
                <p v-if="cancelForm.errors.cancel_reason" class="mt-2 text-sm text-red-700">
                    {{ cancelForm.errors.cancel_reason }}
                </p>
                <p v-if="cancelInvoiceError" class="mt-2 text-sm text-red-700">
                    {{ cancelInvoiceError }}
                </p>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("purchasing.attachments") }}</h2>
                <ul v-if="props.attachments.length > 0" class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="attachment in props.attachments"
                        :key="attachment.id"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2"
                    >
                        <span class="font-medium">{{ attachment.original_name }}</span>
                        <button
                            v-if="props.canManage"
                            type="button"
                            class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                            @click="deleteAttachment(attachment.id)"
                        >
                            {{ $t("app.delete") }}
                        </button>
                    </li>
                </ul>
                <form
                    v-if="props.canManage"
                    class="mt-4 flex flex-wrap items-center gap-2"
                    @submit.prevent="upload"
                >
                    <input
                        type="file"
                        class="text-sm"
                        @change="
                            (event) => {
                                const target = event.target as HTMLInputElement;
                                uploadForm.file = target.files?.[0] ?? null;
                            }
                        "
                    />
                    <button
                        type="submit"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("purchasing.upload_attachment") }}
                    </button>
                </form>
            </section>
        </div>
    </AppLayout>
</template>
