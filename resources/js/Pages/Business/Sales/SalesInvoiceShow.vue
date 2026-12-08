<script setup lang="ts">
import { computed, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Sales invoice show page (F8.2): the
// lines with their computed amounts, the
// receipt (splits with method, amount and
// masked receiving account name, tendered
// and change due), the journal link, the
// outstanding receivable, and the Payments
// and Cash/Account Movements tabs with
// drill-down (F5.10).
const props = defineProps<{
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
        customer: { id: number; name: string; code: string; is_walk_in: boolean } | null;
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
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-4xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">
                    {{ props.invoice.document_number }}
                </h1>
                <span
                    class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                >
                    {{ $t(`sales.${props.invoice.status}`) }}
                </span>
            </div>

            <div
                class="flex flex-col gap-1 rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm"
            >
                <p>{{ $t("sales.customer") }}: {{ props.invoice.customer?.name }}</p>
                <p>{{ $t("sales.warehouse") }}: {{ props.invoice.warehouse?.name }}</p>
                <p v-if="props.invoice.branch">
                    {{ $t("sales.branch") }}: {{ props.invoice.branch.name_ar }}
                </p>
                <p v-if="props.invoice.salesperson">
                    {{ $t("sales.salesperson") }}: {{ props.invoice.salesperson.name }}
                </p>
                <p>
                    {{ $t("sales.subtotal") }}: {{ props.invoice.subtotal_amount }}
                    {{ props.invoice.currency }}
                </p>
                <p>
                    {{ $t("sales.tax") }}: {{ props.invoice.tax_amount }}
                    {{ props.invoice.currency }}
                </p>
                <p>
                    {{ $t("sales.total") }}: {{ props.invoice.total_amount }}
                    {{ props.invoice.currency }}
                </p>
                <p v-if="props.invoice.exchange_rate !== '1.00000000'">
                    {{ $t("sales.exchange_rate") }}: {{ props.invoice.exchange_rate }}
                </p>
                <p>{{ $t("sales.allocated") }}: {{ props.allocatedAmount }}</p>
                <p>{{ $t("sales.outstanding") }}: {{ props.outstandingAmount }}</p>
                <p v-if="props.profit">
                    {{ $t("sales.profit") }}: {{ props.profit.profit }}
                    {{ props.invoice.currency }}
                    <span v-if="props.profit.margin_percent !== null">
                        ({{ props.profit.margin_percent }}%)
                    </span>
                </p>
                <p v-if="props.invoice.posted_at">
                    {{ $t("sales.posted_at") }}: {{ props.invoice.posted_at }}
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

            <div
                v-if="props.invoice.status === 'cancelled'"
                class="flex flex-col gap-1 rounded-xl border border-red-200 bg-red-50 px-4 py-3"
            >
                <h2 class="text-base font-semibold text-red-800">{{ $t("sales.cancelled") }}</h2>
                <p v-if="props.invoice.cancelled_at">
                    {{ $t("sales.cancelled_at") }}: {{ props.invoice.cancelled_at }}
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
                            <td class="px-4 py-2">{{ line.unit_quantity }}</td>
                            <td class="px-4 py-2">{{ line.unit_price }}</td>
                            <td class="px-4 py-2">{{ line.tax_amount }}</td>
                            <td class="px-4 py-2">{{ line.line_total }}</td>
                            <td v-if="props.profit" class="px-4 py-2">
                                {{ props.profit.lines[line.id]?.profit ?? "—" }}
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
                        {{ split.method?.name_ar }} · {{ split.amount }} ·
                        {{ split.account?.name_ar }}
                    </p>
                </div>
                <p v-if="props.invoice.cash_tendered !== null" class="text-sm">
                    {{ $t("sales.cash_tendered") }}: {{ props.invoice.cash_tendered }} ·
                    {{ $t("sales.change_due") }}: {{ props.invoice.change_due }}
                </p>
            </div>

            <div class="flex flex-wrap gap-2">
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
                    <span> · {{ payment.total_amount }} · {{ payment.status }}</span>
                    <p
                        v-for="split in payment.splits"
                        :key="split.id"
                        class="text-sm text-slate-600"
                    >
                        {{ split.method?.name_ar }} · {{ split.amount }} ·
                        {{ split.account?.name_ar }}
                    </p>
                </div>
                <p v-if="props.payments.length === 0" class="text-sm text-slate-600">—</p>
            </div>

            <div v-if="activeTab === 'movements'" class="flex flex-col gap-2">
                <h3 class="text-base font-semibold">{{ $t("sales.movements_tab") }}</h3>
                <div
                    v-for="movement in props.stockMovements"
                    :key="`stock-${movement.id}`"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >
                    {{ movement.product?.name_ar }} · {{ movement.movement_type }} ·
                    {{ movement.base_quantity }} · {{ movement.warehouse?.name }}
                </div>
                <div
                    v-for="movement in props.accountMovements"
                    :key="`cash-${movement.id}`"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >
                    {{ movement.account?.name_ar }} · {{ movement.movement_type }} ·
                    {{ movement.amount }}
                </div>
                <p
                    v-if="props.stockMovements.length === 0 && props.accountMovements.length === 0"
                    class="text-sm text-slate-600"
                >
                    —
                </p>
            </div>

            <div
                v-if="props.canPost && props.invoice.status === 'draft'"
                class="flex flex-col gap-3"
            >
                <p v-if="props.credit !== null" class="text-sm text-slate-600">
                    {{ $t("sales.credit_position_outstanding") }}: {{ props.credit.outstanding }} ·
                    {{ $t("sales.credit_position_limit") }}: {{ props.credit.limit }}
                    <span v-if="props.credit.has_overdue" class="text-red-700">
                        · {{ $t("sales.credit_position_overdue") }}:
                        {{ props.credit.overdue_outstanding }}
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
                <form class="flex flex-col gap-3" @submit.prevent="post">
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
                    v-if="isPosted"
                    :href="`/businesses/${props.business.id}/sales/warranties/create`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("warranty.register_from_invoice") }}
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
                @submit.prevent="cancel"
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
                        @click="copyAndCancel"
                    >
                        {{ $t("sales.copy_and_cancel") }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
