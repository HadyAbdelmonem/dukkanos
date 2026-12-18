<script setup lang="ts">
import { computed, ref } from "vue";
import WhatsAppButton from "../../../Components/WhatsAppButton.vue";
import { useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../../Layouts/AppLayout.vue";
import AttributionBlock, { type AttributionEntry } from "../../../Components/AttributionBlock.vue";
import SalesPageHeader from "../../../Components/Sales/SalesPageHeader.vue";
import SalesStatusBadge from "../../../Components/Sales/SalesStatusBadge.vue";
import SalesTotalsBlock from "../../../Components/Sales/SalesTotalsBlock.vue";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import LinkedRecords from "../../../components/LinkedRecords.vue";
import { dateTime, money, quantity } from "../../../Components/Sales/salesFormat";

// Sales invoice show page (F8.2): the
// lines with their computed amounts, the
// receipt (splits with method, amount and
// masked receiving account name, tendered
// and change due), the journal link, the
// outstanding receivable, and the Payments
// and Cash/Account Movements tabs with
// drill-down (F5.10).
const props = defineProps<{
    attribution?: AttributionEntry[];
    business: { id: number; name: string };
    invoice: {
        id: number;
        document_number: string;
        status: string;
        discount_amount: string;
        is_tax_inclusive: boolean;
        subtotal_amount: string;
        tax_amount: string;
        total_amount: string;
        cash_tendered: string | null;
        change_due: string;
        currency: string;
        exchange_rate: string;
        posted_at: string | null;
        cancelled_at: string | null;
        cancel_reason: string | null;
        notes: string | null;
        customer_id: number;
        customer: {
            id: number;
            name: string;
            code: string;
            is_walk_in: boolean;
            payment_terms_days?: number | null;
        } | null;
        due_date?: string | null;
        payment_type?: string | null;
        warehouse: { id: number; name: string } | null;
        branch: { id: number; name_ar: string } | null;
        salesperson: { id: number; name: string } | null;
        lines: {
            id: number;
            product: { id: number; name_ar: string; sku: string } | null;
            variant: { id: number; name: string } | null;
            unit: { id: number; name_ar: string } | null;
            cableRoll: { id: number; roll_code: string } | null;
            unit_quantity: string;
            unit_price: string;
            discount_percent: string;
            discount_amount: string;
            adjustment_direction?: string | null;
            allocated_discount_amount: string;
            tax_amount: string;
            line_total: string;
            cost_snapshot?: string;
        }[];
    };
    journalEntry: { id: number; document_number: string } | null;
    reversalJournalEntry: { id: number; document_number: string } | null;
    cancelledBy: { id: number; name: string } | null;
    copiedFrom: { id: number; document_number: string } | null;
    allocatedAmount: string;
    outstandingAmount: string;
    effectiveDueDate?: string | null;
    whatsappUrl: string | null;
    payments: {
        id: number;
        document_number: string | null;
        status: string;
        total_amount: string;
        created_at: string;
        splits: {
            id: number;
            amount: string;
            external_reference: string | null;
            method: { id: number; code: string; name_ar: string } | null;
            account: { id: number; name_ar: string; name_en: string; type: string } | null;
        }[];
    }[];
    stockMovements: {
        id: number;
        movement_type: string;
        unit_quantity: string;
        base_quantity: string;
        product: { id: number; name_ar: string } | null;
        warehouse: { id: number; name: string } | null;
        created_at: string;
    }[];
    accountMovements: {
        id: number;
        movement_type: string;
        amount: string;
        account: { id: number; name_ar: string; name_en: string; type: string } | null;
        created_at: string;
    }[];
    linkedRecords: {
        type: string;
        id: number | string;
        label: string;
        number: string | null;
        status: string;
        url: string | null;
        amount: string | null;
        links: {
            type: string;
            id: number | string;
            label: string;
            number: string | null;
            status: string;
            url: string | null;
            amount: string | null;
        }[];
    } | null;
    canManage: boolean;
    canPost: boolean;
    canCancel: boolean;
    // F8.11: the invoice/line profit from
    // the cost snapshot — null for drafts
    // and cancelled invoices, and for
    // viewers without sales.view_profit.
    profit: {
        lines: Record<number, { net_revenue: string; cost: string; profit: string }>;
        net_revenue: string;
        cost: string;
        profit: string;
        margin_percent: string | null;
    } | null;
    credit: {
        outstanding: string;
        limit: string;
        overdue_outstanding: string;
        would_exceed_limit: boolean;
        has_overdue: boolean;
        needs_approval: boolean;
    } | null;
}>();

const activeTab = ref<"payments" | "movements">("payments");

const postForm = useForm({
    idempotency_key: crypto.randomUUID(),
    approval: null as {
        approver_email: string;
        approver_password: string;
        reason: string;
    } | null,
});

// F8.6: the approval fields show when
// posting this draft would create a
// credit that needs one, or when the
// post just failed for want of one.
const postApprovalForm = ref({
    approver_email: "",
    approver_password: "",
    reason: "",
});

const isPosted = computed(() => props.invoice.status === "posted");

const creditNeedsApproval = computed(
    () => props.credit?.needs_approval === true || postForm.errors.approval !== undefined,
);

// Every other reason the server refuses the post (no warehouse, no stock, a
// price or credit rule) used to vanish: the page only printed the approval
// message, so a refused ترحيل looked like a button that does nothing.
const postErrors = computed(() => {
    const { approval: _approval, ...rest } = postForm.errors;
    return rest as Record<string, string | undefined>;
});

const cancelErrors = computed(() => {
    const { cancel_reason: _reason, ...rest } = cancelForm.errors;
    return rest as Record<string, string | undefined>;
});

function post(): void {
    postForm.approval = creditNeedsApproval.value ? { ...postApprovalForm.value } : null;
    postForm.post(`/businesses/${props.business.id}/sales/invoices/${props.invoice.id}/post`);
}

// F8.10: cancelling a posted invoice needs
// a reason — an unexplained reversal is an
// audit hole. Copy & cancel uses the same
// reason field and the same form.
const cancelForm = useForm({
    cancel_reason: "",
});

function cancel(): void {
    cancelForm.post(`/businesses/${props.business.id}/sales/invoices/${props.invoice.id}/cancel`);
}

function copyAndCancel(): void {
    cancelForm.post(
        `/businesses/${props.business.id}/sales/invoices/${props.invoice.id}/copy-and-cancel`,
    );
}

// Explained totals (Phase B2): subtotal is the server net (after all
// discounts); before-discount adds the line discounts and the invoice
// discount back for display only.
const lineDiscountTotal = computed(() =>
    props.invoice.lines.reduce((sum, line) => sum + Number(line.discount_amount), 0),
);
const discountTotal = computed(
    () => lineDiscountTotal.value + Number(props.invoice.discount_amount),
);
const beforeDiscount = computed(() => Number(props.invoice.subtotal_amount) + discountTotal.value);
const hasOutstanding = computed(() => isPosted.value && Number(props.outstandingAmount) > 0);

const MOVEMENT_KEYS: Record<string, string> = {
    sale_issue: "sales_pages.movement_sale_issue",
    sale_reversal: "sales_pages.movement_sale_reversal",
    sales_return: "sales_pages.movement_sales_return",
    customer_collection: "sales_pages.movement_customer_collection",
    customer_advance: "sales_pages.movement_customer_advance",
    customer_refund: "sales_pages.movement_customer_refund",
};

function movementLabel(type: string): string {
    return trans(MOVEMENT_KEYS[type] ?? "sales_pages.movement_unknown");
}

// Cancel / copy-and-cancel go through a confirmation dialog; the
// reason stays mandatory (an unexplained reversal is an audit hole).
const pendingCancel = ref<"cancel" | "copy" | null>(null);

function askCancel(action: "cancel" | "copy"): void {
    if (cancelForm.cancel_reason.trim() === "") {
        cancelForm.setError("cancel_reason", trans("sales.cancel_reason_required"));
        return;
    }
    pendingCancel.value = action;
}

function confirmCancel(): void {
    const action = pendingCancel.value;
    pendingCancel.value = null;
    if (action === "cancel") {
        cancel();
    } else if (action === "copy") {
        copyAndCancel();
    }
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-6xl flex-col gap-6">
            <AttributionBlock :entries="props.attribution ?? []" />
            <SalesPageHeader :title="props.invoice.document_number">
                <template #badge>
                    <SalesStatusBadge
                        :status="props.invoice.status"
                        :label="$t(`sales.${props.invoice.status}`)"
                    />
                </template>
            </SalesPageHeader>

            <div
                v-if="hasOutstanding"
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3"
            >
                <p class="text-base font-bold text-red-800">
                    {{ $t("sales.remaining") }}:
                    {{ money(props.outstandingAmount, props.invoice.currency) }}
                </p>
                <a
                    v-if="props.invoice.customer !== null && !props.invoice.customer.is_walk_in"
                    :href="`/businesses/${props.business.id}/collections/${props.invoice.customer.id}`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("sales_pages.collect_via_collections") }}
                </a>
            </div>

            <div
                class="flex flex-col gap-1 rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm"
            >
                <p>{{ $t("sales.customer") }}: {{ props.invoice.customer?.name }}</p>
                <p v-if="props.effectiveDueDate">
                    {{ $t("sales.due_date") }}: {{ props.effectiveDueDate }}
                    <span
                        v-if="
                            props.invoice.customer?.payment_terms_days !== null &&
                            props.invoice.customer?.payment_terms_days !== undefined
                        "
                        class="text-slate-600"
                    >
                        · {{ $t("sales.payment_terms") }}:
                        {{ props.invoice.customer.payment_terms_days }}
                        {{ $t("sales.payment_terms_days") }}
                    </span>
                </p>
                <p>{{ $t("sales.warehouse") }}: {{ props.invoice.warehouse?.name }}</p>
                <p v-if="props.invoice.branch">
                    {{ $t("sales.branch") }}: {{ props.invoice.branch.name_ar }}
                </p>
                <p v-if="props.invoice.salesperson">
                    {{ $t("sales.salesperson") }}: {{ props.invoice.salesperson.name }}
                </p>
                <p v-if="props.invoice.exchange_rate !== '1.00000000'">
                    {{ $t("sales.exchange_rate") }}: {{ props.invoice.exchange_rate }}
                </p>
                <p v-if="props.profit">
                    {{ $t("sales.profit") }}:
                    {{ money(props.profit.profit, props.invoice.currency) }}
                    <span v-if="props.profit.margin_percent !== null">
                        ({{ props.profit.margin_percent }}%)
                    </span>
                </p>
                <p v-if="props.invoice.posted_at">
                    {{ $t("sales.posted_at") }}: {{ $datetime(dateTime(props.invoice.posted_at)) }}
                </p>
                <p v-if="props.journalEntry">
                    {{ $t("sales.journal") }}:
                    <a
                        :href="`/businesses/${props.business.id}/accounting/journals/${props.journalEntry.id}`"
                        class="text-cyan-700 underline"
                    >
                        {{ props.journalEntry.document_number }}
                    </a>
                </p>
                <p v-if="props.invoice.notes">{{ $t("sales.notes") }}: {{ props.invoice.notes }}</p>
                <p v-if="props.copiedFrom">
                    {{ $t("sales.copied_from") }}:
                    <a
                        :href="`/businesses/${props.business.id}/sales/invoices/${props.copiedFrom.id}`"
                        class="text-cyan-700 underline"
                    >
                        {{ props.copiedFrom.document_number }}
                    </a>
                </p>
            </div>

            <SalesTotalsBlock
                :currency="props.invoice.currency"
                :rows="[
                    { label: $t('sales_pages.before_discount'), value: beforeDiscount },
                    { label: $t('sales.invoice_adjustment'), value: -discountTotal },
                    { label: $t('sales_pages.net'), value: props.invoice.subtotal_amount },
                    { label: $t('sales.tax'), value: props.invoice.tax_amount },
                    { label: $t('sales.total'), value: props.invoice.total_amount, strong: true },
                    ...(isPosted
                        ? [
                              { label: $t('sales.paid'), value: props.allocatedAmount },
                              {
                                  label: $t('sales.remaining'),
                                  value: props.outstandingAmount,
                                  tone: hasOutstanding ? ('danger' as const) : ('success' as const),
                              },
                          ]
                        : []),
                ]"
                :note="
                    props.invoice.status === 'draft'
                        ? $t('sales_pages.draft_outstanding_note')
                        : props.invoice.is_tax_inclusive
                          ? $t('sales.tax_inclusive')
                          : $t('sales_pages.tax_exclusive_note')
                "
            />

            <LinkedRecords v-if="props.linkedRecords !== null" :records="props.linkedRecords" />

            <div
                v-if="props.invoice.status === 'cancelled'"
                class="flex flex-col gap-1 rounded-xl border border-red-200 bg-red-50 px-4 py-3"
            >
                <h2 class="text-base font-semibold text-red-800">{{ $t("sales.cancelled") }}</h2>
                <p v-if="props.invoice.cancelled_at">
                    {{ $t("sales.cancelled_at") }}:
                    {{ $datetime(dateTime(props.invoice.cancelled_at)) }}
                </p>
                <p v-if="props.cancelledBy">
                    {{ $t("sales.cancelled_by") }}: {{ props.cancelledBy.name }}
                </p>
                <p v-if="props.invoice.cancel_reason">
                    {{ $t("sales.cancel_reason") }}: {{ props.invoice.cancel_reason }}
                </p>
                <p v-if="props.reversalJournalEntry">
                    {{ $t("sales.reversal_journal") }}:
                    <a
                        :href="`/businesses/${props.business.id}/accounting/journals/${props.reversalJournalEntry.id}`"
                        class="text-cyan-700 underline"
                    >
                        {{ props.reversalJournalEntry.document_number }}
                    </a>
                </p>
            </div>

            <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.product") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.quantity") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.unit_price") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.line_adjustment") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.tax") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.total") }}
                            </th>
                            <th
                                v-if="props.profit"
                                class="px-4 py-2 text-start font-medium text-slate-500"
                            >
                                {{ $t("sales.profit") }}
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
                                <span v-if="line.cableRoll">· {{ line.cableRoll.roll_code }}</span>
                            </td>
                            <td class="px-4 py-2">{{ quantity(line.unit_quantity) }}</td>
                            <td class="px-4 py-2">
                                {{ money(line.unit_price, props.invoice.currency) }}
                            </td>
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
                                        : `${Number(line.discount_amount) < 0 ? "+" : "-"} ${money(String(Math.abs(Number(line.discount_amount))), props.invoice.currency)}`
                                }}
                                <span
                                    v-if="Number(line.discount_amount) !== 0"
                                    class="block text-xs text-slate-500"
                                >
                                    {{
                                        line.adjustment_direction === "addition"
                                            ? $t("sales.adjustment_addition")
                                            : $t("sales.adjustment_discount")
                                    }}
                                </span>
                            </td>
                            <td class="px-4 py-2">
                                {{ money(line.tax_amount, props.invoice.currency) }}
                            </td>
                            <td class="px-4 py-2">
                                {{ money(line.line_total, props.invoice.currency) }}
                            </td>
                            <td v-if="props.profit" class="px-4 py-2">
                                {{
                                    props.profit.lines[line.id]
                                        ? money(
                                              props.profit.lines[line.id].profit,
                                              props.invoice.currency,
                                          )
                                        : "—"
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div
                v-if="props.invoice.status === 'posted'"
                class="flex flex-col gap-1 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h2 class="text-base font-semibold">{{ $t("sales.receipt") }}</h2>
                <div v-for="payment in props.payments" :key="payment.id">
                    <p v-for="split in payment.splits" :key="split.id" class="text-sm">
                        {{ split.method?.name_ar }} ·
                        {{ money(split.amount, props.invoice.currency) }} ·
                        {{ split.account?.name_ar }}
                    </p>
                </div>
                <p v-if="props.invoice.cash_tendered !== null" class="text-sm">
                    {{ $t("sales.cash_tendered") }}:
                    {{ money(props.invoice.cash_tendered, props.invoice.currency) }} ·
                    {{ $t("sales.change_due") }}:
                    {{ money(props.invoice.change_due, props.invoice.currency) }}
                </p>
            </div>

            <div class="flex flex-wrap gap-2">
                <WhatsAppButton
                    :business-id="props.business.id"
                    type="sales_invoice"
                    :id="props.invoice.id"
                />
                <a
                    :href="`/businesses/${props.business.id}/sales/invoices/${props.invoice.id}/print`"
                    target="_blank"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("sales.invoice_print") }}
                </a>
                <a
                    v-if="props.invoice.status === 'posted'"
                    :href="`/businesses/${props.business.id}/sales/invoices/${props.invoice.id}/receipt`"
                    target="_blank"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("sales.receipt_print") }}
                </a>
                <a
                    :href="`/businesses/${props.business.id}/sales/invoices/${props.invoice.id}/pdf`"
                    target="_blank"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("sales.invoice_pdf") }}
                </a>
                <a
                    v-if="props.whatsappUrl !== null"
                    :href="props.whatsappUrl"
                    target="_blank"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("sales.invoice_share_whatsapp") }}
                </a>
                <a
                    v-if="props.invoice.status === 'posted'"
                    :href="`/businesses/${props.business.id}/sales/returns/create?sales_invoice_id=${props.invoice.id}`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("sales.create_return") }}
                </a>
                <a
                    v-if="isPosted"
                    :href="`/businesses/${props.business.id}/sales/warranties/create`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("warranty.register_from_invoice") }}
                </a>
            </div>

            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    :class="activeTab === 'payments' ? 'bg-slate-200' : ''"
                    @click="activeTab = 'payments'"
                >
                    {{ $t("sales.payments_tab") }}
                </button>
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    :class="activeTab === 'movements' ? 'bg-slate-200' : ''"
                    @click="activeTab = 'movements'"
                >
                    {{ $t("sales.movements_tab") }}
                </button>
            </div>

            <div v-if="activeTab === 'payments'" class="flex flex-col gap-2">
                <div
                    v-for="payment in props.payments"
                    :key="payment.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <a
                        :href="`/businesses/${props.business.id}/payments/${payment.id}`"
                        class="text-cyan-700 underline"
                    >
                        {{ payment.document_number ?? payment.id }}
                    </a>
                    <span>
                        · {{ money(payment.total_amount, props.invoice.currency) }} ·
                        <SalesStatusBadge
                            :status="payment.status"
                            :label="$t(`payments.${payment.status}`)"
                        />
                        · {{ $datetime(dateTime(payment.created_at)) }}
                    </span>
                    <p
                        v-for="split in payment.splits"
                        :key="split.id"
                        class="text-sm text-slate-600"
                    >
                        {{ split.method?.name_ar }} ·
                        {{ money(split.amount, props.invoice.currency) }} ·
                        {{ split.account?.name_ar }}
                    </p>
                </div>
                <p v-if="props.payments.length === 0" class="text-sm text-slate-600">
                    {{ $t("sales_pages.no_payments") }}
                </p>
            </div>

            <div v-if="activeTab === 'movements'" class="flex flex-col gap-2">
                <h3 class="text-base font-semibold">{{ $t("sales.movements_tab") }}</h3>
                <div
                    v-for="movement in props.stockMovements"
                    :key="`stock-${movement.id}`"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >
                    {{ movement.product?.name_ar }} · {{ movementLabel(movement.movement_type) }} ·
                    {{ quantity(movement.base_quantity) }} · {{ movement.warehouse?.name }} ·
                    {{ $datetime(dateTime(movement.created_at)) }}
                </div>
                <div
                    v-for="movement in props.accountMovements"
                    :key="`cash-${movement.id}`"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >
                    {{ movement.account?.name_ar }} · {{ movementLabel(movement.movement_type) }} ·
                    {{ money(movement.amount, props.invoice.currency) }} ·
                    {{ $datetime(dateTime(movement.created_at)) }}
                </div>
                <p
                    v-if="props.stockMovements.length === 0 && props.accountMovements.length === 0"
                    class="text-sm text-slate-600"
                >
                    {{ $t("sales_pages.no_movements") }}
                </p>
            </div>

            <div
                v-if="props.canPost && props.invoice.status === 'draft'"
                class="flex flex-col gap-3"
            >
                <p v-if="props.credit !== null" class="text-sm text-slate-600">
                    {{ $t("sales.credit_position_outstanding") }}:
                    {{ money(props.credit.outstanding, props.invoice.currency) }} ·
                    {{ $t("sales.credit_position_limit") }}:
                    {{ money(props.credit.limit, props.invoice.currency) }}
                    <span v-if="props.credit.has_overdue" class="text-red-700">
                        · {{ $t("sales.credit_position_overdue") }}:
                        {{ money(props.credit.overdue_outstanding, props.invoice.currency) }}
                    </span>
                </p>
                <p
                    v-if="props.credit?.would_exceed_limit"
                    class="rounded bg-yellow-100 px-2 py-1 text-sm text-yellow-800"
                >
                    {{
                        $t("sales.credit_limit_warning", {
                            outstanding: props.credit.outstanding,
                            limit: props.credit.limit,
                        })
                    }}
                </p>
                <p
                    v-if="props.credit?.has_overdue"
                    class="rounded bg-red-100 px-2 py-1 text-sm text-red-800"
                >
                    {{
                        $t("sales.credit_overdue_blocked", {
                            overdue: props.credit.overdue_outstanding,
                        })
                    }}
                </p>
                <form class="flex flex-col gap-3" novalidate @submit.prevent="post">
                    <div
                        v-if="creditNeedsApproval"
                        class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
                    >
                        <h3 class="text-base font-semibold">
                            {{ $t("sales.price_approval_title") }}
                        </h3>
                        <p class="text-sm text-slate-600">
                            {{ $t("sales.credit_approval_required") }}
                        </p>
                        <label class="flex flex-col gap-1 text-sm">
                            {{ $t("sales.price_approval_approver") }}
                            <input
                                v-model="postApprovalForm.approver_email"
                                type="email"
                                required
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </label>
                        <label class="flex flex-col gap-1 text-sm">
                            {{ $t("sales.price_approval_password") }}
                            <input
                                v-model="postApprovalForm.approver_password"
                                type="password"
                                required
                                autocomplete="off"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </label>
                        <label class="flex flex-col gap-1 text-sm">
                            {{ $t("sales.price_approval_reason") }}
                            <input
                                v-model="postApprovalForm.reason"
                                type="text"
                                required
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </label>
                        <p v-if="postForm.errors.approval" class="text-sm text-red-700">
                            {{ postForm.errors.approval }}
                        </p>
                    </div>
                    <SalesFormErrors :errors="postErrors" />
                    <button
                        type="submit"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        {{ $t("sales.post") }}
                    </button>
                </form>
                <a
                    v-if="props.canManage"
                    :href="`/businesses/${props.business.id}/sales/invoices/${props.invoice.id}/edit`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("sales.edit") }}
                </a>
                <a
                    :href="`/businesses/${props.business.id}/sales/pos?cart=${props.invoice.id}`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("sales.pos") }}
                </a>
            </div>

            <form
                v-if="props.canCancel && props.invoice.status === 'posted'"
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
                novalidate
                @submit.prevent="askCancel('cancel')"
            >
                <h2 class="text-base font-semibold">{{ $t("sales.cancel_invoice") }}</h2>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.cancel_reason") }}
                    <input
                        v-model="cancelForm.cancel_reason"
                        type="text"
                        required
                        maxlength="500"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <p v-if="cancelForm.errors.cancel_reason" class="text-sm text-red-700">
                    {{ cancelForm.errors.cancel_reason }}
                </p>
                <SalesFormErrors :errors="cancelErrors" />
                <div class="flex flex-wrap gap-2">
                    <button
                        type="submit"
                        class="rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50"
                    >
                        {{ $t("sales.cancel_invoice") }}
                    </button>
                    <button
                        type="button"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="askCancel('copy')"
                    >
                        {{ $t("sales.copy_and_cancel") }}
                    </button>
                </div>
            </form>

            <ConfirmDialog
                :open="pendingCancel !== null"
                :title="$t('sales_pages.confirm_cancel_title')"
                :message="$t('sales_pages.confirm_cancel_message')"
                :confirm-label="$t('sales.cancel_invoice')"
                @confirm="confirmCancel"
                @cancel="pendingCancel = null"
            />
        </div>
    </AppLayout>
</template>
