<script setup lang="ts">
import { computed, reactive, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../../Layouts/AppLayout.vue";
import AttributionBlock, { type AttributionEntry } from "../../../Components/AttributionBlock.vue";
import SalesPageHeader from "../../../Components/Sales/SalesPageHeader.vue";
import SalesStatusBadge from "../../../Components/Sales/SalesStatusBadge.vue";
import SalesTotalsBlock from "../../../Components/Sales/SalesTotalsBlock.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import { dateTime, money, quantity } from "../../../Components/Sales/salesFormat";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";

// Sales order show page (F8.8): the
// lines with their fulfilled + remaining
// quantities, the confirm button, the
// deposit form + the deposits table (the
// advance, what was applied, refunded,
// forfeited, and what remains), the
// fulfillment form (per-line quantities
// defaulting to the remainder, the
// warehouse, the cable-roll picker), the
// cancel form (reason + the explicit
// refund account/method + the deposit
// policy), and the fulfillment invoices.
type OrderLine = {
    id: number;
    product_id: number;
    product: { id: number; name_ar: string; sku: string } | null;
    variant: { id: number; name: string } | null;
    unit: { id: number; name_ar: string } | null;
    unit_quantity: string;
    fulfilled_quantity: string;
    awaiting_arrival: boolean;
    unit_price: string;
    discount_percent: string;
    tax_amount: string;
    line_total: string;
};

type DepositRow = {
    id: number;
    status: string;
    applied_amount: string;
    refunded_amount: string;
    forfeited_amount: string;
    payment: { id: number; document_number: string; total_amount: string; status: string } | null;
    refund_payment: { id: number; document_number: string } | null;
    forfeit_journal_entry: { id: number; document_number: string } | null;
};

type Roll = { id: number; roll_code: string; remaining_length_m: string };

const props = defineProps<{
    attribution?: AttributionEntry[];
    business: { id: number; name: string };
    order: {
        id: number;
        document_number: string;
        status: string;
        discount_amount: string;
        is_tax_inclusive: boolean;
        subtotal_amount: string;
        tax_amount: string;
        total_amount: string;
        currency: string;
        notes: string | null;
        delivery_date?: string | null;
        confirmed_at: string | null;
        cancelled_at: string | null;
        cancel_reason: string | null;
        customer: { id: number; name: string; code: string; phone: string | null } | null;
        branch: { id: number; name_ar: string } | null;
        salesperson: { id: number; name: string } | null;
        warehouse: { id: number; name: string } | null;
        quotation: { id: number; document_number: string } | null;
        lines: OrderLine[];
        deposits: DepositRow[];
    };
    invoices: {
        id: number;
        document_number: string;
        status: string;
        total_amount: string;
        posted_at: string | null;
    }[];
    depositPolicy: string | null;
    depositFeePercent: string | null;
    canManage: boolean;
    canConfirm: boolean;
    canFulfill: boolean;
    canDeposit: boolean;
    canCancel: boolean;
    canDelete: boolean;
    warehouses: { id: number; name: string }[];
    paymentMethods: { id: number; name_ar: string; name_en: string }[];
    cashAccounts: { id: number; name_ar: string; name_en: string; type: string }[];
}>();

function remainingOf(line: OrderLine): number {
    return Number(line.unit_quantity) - Number(line.fulfilled_quantity);
}

function depositRemainder(deposit: DepositRow): string {
    const remainder =
        Number(deposit.payment?.total_amount ?? 0) -
        Number(deposit.applied_amount) -
        Number(deposit.refunded_amount) -
        Number(deposit.forfeited_amount);
    return String(remainder);
}

const orderOpen = computed(
    () =>
        props.order.status === "draft" ||
        props.order.status === "confirmed" ||
        props.order.status === "partially_fulfilled",
);

const fulfillableLines = computed(() => props.order.lines.filter((line) => remainingOf(line) > 0));

const confirmForm = useForm({});
const deleteForm = useForm({});

const depositForm = useForm({
    payment_method_id: props.paymentMethods[0]?.id ?? 0,
    cash_account_id: props.cashAccounts[0]?.id ?? 0,
    amount: "",
    notes: "",
    idempotency_key: crypto.randomUUID(),
});

function confirmOrder(): void {
    confirmForm.post(`/businesses/${props.business.id}/sales/orders/${props.order.id}/confirm`);
}

function recordDeposit(): void {
    depositForm.post(`/businesses/${props.business.id}/sales/orders/${props.order.id}/deposit`);
}

function destroy(): void {
    deleteForm.delete(`/businesses/${props.business.id}/sales/orders/${props.order.id}`);
}

// The fulfillment form: one row per
// line that still has a remainder,
// defaulting to the full remainder. The
// idempotency key is generated once per
// page load, so a double submit (or a
// retried request) returns the same
// invoice instead of fulfilling twice.
const fulfillForm = useForm({
    warehouse_id: props.order.warehouse?.id ?? null,
    idempotency_key: crypto.randomUUID(),
    approval: null as { approver_email: string; approver_password: string; reason: string } | null,
    lines: fulfillableLines.value.map((line) => ({
        sales_order_line_id: line.id,
        unit_quantity: String(remainingOf(line)),
        cable_roll_id: null as number | null,
    })),
});

const fulfillApprovalForm = ref({ approver_email: "", approver_password: "", reason: "" });

const fulfillNeedsApproval = computed(() => fulfillForm.errors.approval !== undefined);

const rolls = reactive<Record<number, Roll[]>>({});

async function fetchRolls(index: number): Promise<void> {
    const line = fulfillForm.lines[index];
    if (line === undefined) {
        rolls[index] = [];
        return;
    }
    const orderLine = props.order.lines.find(
        (candidate) => candidate.id === line.sales_order_line_id,
    );
    if (orderLine === undefined) {
        rolls[index] = [];
        return;
    }
    const params = new URLSearchParams({ product_id: String(orderLine.product_id) });
    if (fulfillForm.warehouse_id !== null) {
        params.set("warehouse_id", String(fulfillForm.warehouse_id));
    }
    try {
        const response = await fetch(
            `/businesses/${props.business.id}/sales/cable-rolls?${params.toString()}`,
            { headers: { Accept: "application/json" } },
        );
        if (response.ok) {
            rolls[index] = ((await response.json()) as { rolls: Roll[] }).rolls;
        } else {
            rolls[index] = [];
        }
    } catch {
        rolls[index] = [];
    }
}

function rollsFor(index: number): Roll[] {
    return rolls[index] ?? [];
}

function fulfill(): void {
    fulfillForm.approval = fulfillNeedsApproval.value ? { ...fulfillApprovalForm.value } : null;
    fulfillForm.post(`/businesses/${props.business.id}/sales/orders/${props.order.id}/fulfill`);
}

void fulfillForm.lines.forEach((_line, index) => void fetchRolls(index));

// The cancel form: the reason is
// audited; the refund account + method
// are the explicit cash-out route for
// the unapplied deposit remainder.
const cancelForm = useForm({
    reason: "",
    refund_cash_account_id: null as number | null,
    refund_payment_method_id: null as number | null,
});

function requestCancellation(): void {
    if (cancelForm.reason.trim() === "") {
        cancelForm.setError("reason", trans("sales.cancel_reason_required"));
        return;
    }

    cancelForm.clearErrors();
    pendingAction.value = "cancel";
}

function cancel(): void {
    cancelForm.post(`/businesses/${props.business.id}/sales/orders/${props.order.id}/cancel`);
}

const pendingAction = ref<"delete" | "cancel" | null>(null);

function confirmPending(): void {
    const action = pendingAction.value;
    pendingAction.value = null;
    if (action === "delete") {
        destroy();
    } else if (action === "cancel") {
        cancel();
    }
}

const depositsTotal = computed(() =>
    props.order.deposits.reduce(
        (sum, deposit) => sum + Number(deposit.payment?.total_amount ?? 0),
        0,
    ),
);
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-6xl flex-col gap-6">
            <AttributionBlock :entries="props.attribution ?? []" />
            <SalesPageHeader
                :title="props.order.document_number"
                :subtitle="$t('sales_pages.order_confirm_note')"
            >
                <template #badge>
                    <SalesStatusBadge
                        :status="props.order.status"
                        :label="$t(`sales.${props.order.status}`)"
                    />
                </template>
            </SalesPageHeader>

            <div
                class="flex flex-col gap-1 rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm"
            >
                <p>{{ $t("sales.customer") }}: {{ props.order.customer?.name }}</p>
                <p v-if="props.order.delivery_date">
                    {{ $t("sales.delivery_date") }}:
                    {{ $date(props.order.delivery_date.slice(0, 10)) }}
                </p>
                <p v-if="props.order.branch">
                    {{ $t("sales.branch") }}: {{ props.order.branch.name_ar }}
                </p>
                <p v-if="props.order.salesperson">
                    {{ $t("sales.salesperson") }}: {{ props.order.salesperson.name }}
                </p>
                <p v-if="props.order.warehouse">
                    {{ $t("sales.warehouse") }}: {{ props.order.warehouse.name }}
                </p>
                <p v-if="props.order.quotation">
                    {{ $t("sales.quotation") }}:
                    <a
                        :href="`/businesses/${props.business.id}/sales/quotations/${props.order.quotation.id}`"
                        class="text-cyan-700 underline"
                    >
                        {{ props.order.quotation.document_number }}
                    </a>
                </p>
                <p v-if="props.order.confirmed_at">
                    {{ $t("sales.order_confirmed_at") }}:
                    {{ $datetime(dateTime(props.order.confirmed_at)) }}
                </p>
                <p v-if="props.order.cancelled_at">
                    {{ $t("sales.order_cancelled_at") }}:
                    {{ $datetime(dateTime(props.order.cancelled_at)) }}
                    <span v-if="props.order.cancel_reason">— {{ props.order.cancel_reason }}</span>
                </p>
                <p v-if="props.order.notes">{{ $t("sales.notes") }}: {{ props.order.notes }}</p>
            </div>

            <SalesTotalsBlock
                :currency="props.order.currency"
                :rows="[
                    { label: $t('sales_pages.net'), value: props.order.subtotal_amount },
                    {
                        label: $t('sales.invoice_discount'),
                        value: -Number(props.order.discount_amount),
                    },
                    { label: $t('sales.tax'), value: props.order.tax_amount },
                    { label: $t('sales.total'), value: props.order.total_amount, strong: true },
                    ...(props.order.deposits.length > 0
                        ? [
                              { label: $t('sales.order_deposits'), value: depositsTotal },
                              {
                                  label: $t('sales.remaining'),
                                  value: Number(props.order.total_amount) - depositsTotal,
                              },
                          ]
                        : []),
                ]"
                :note="
                    props.order.is_tax_inclusive
                        ? $t('sales.tax_inclusive')
                        : $t('sales_pages.tax_exclusive_note')
                "
            />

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
                                {{ $t("sales.fulfilled") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.remaining") }}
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
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="line in props.order.lines"
                            :key="line.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">
                                {{ line.product?.name_ar }}
                                <span v-if="line.variant">— {{ line.variant.name }}</span>
                                <span v-if="line.unit">({{ line.unit.name_ar }})</span>
                                <span
                                    v-if="line.awaiting_arrival"
                                    class="rounded bg-yellow-100 px-2 py-0.5 text-xs text-yellow-800"
                                >
                                    {{ $t("sales.awaiting_arrival") }}
                                </span>
                            </td>
                            <td class="px-4 py-2">{{ quantity(line.unit_quantity) }}</td>
                            <td class="px-4 py-2">{{ quantity(line.fulfilled_quantity) }}</td>
                            <td class="px-4 py-2">{{ quantity(remainingOf(line)) }}</td>
                            <td class="px-4 py-2">
                                {{ money(line.unit_price, props.order.currency) }}
                            </td>
                            <td class="px-4 py-2">
                                {{ money(line.tax_amount, props.order.currency) }}
                            </td>
                            <td class="px-4 py-2">
                                {{ money(line.line_total, props.order.currency) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="flex flex-wrap gap-2">
                <a
                    :href="`/businesses/${props.business.id}/sales/orders/${props.order.id}/print`"
                    target="_blank"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("sales.order_print") }}
                </a>
                <a
                    :href="`/businesses/${props.business.id}/sales/orders/${props.order.id}/pdf`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("sales.order_pdf") }}
                </a>
                <a
                    v-if="props.canManage && props.order.status === 'draft'"
                    :href="`/businesses/${props.business.id}/sales/orders/${props.order.id}/edit`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("sales.edit") }}
                </a>
                <button
                    v-if="props.canConfirm && props.order.status === 'draft'"
                    type="button"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    @click="confirmOrder"
                >
                    {{ $t("sales.order_confirm") }}
                </button>
                <button
                    v-if="props.canDelete && props.order.status === 'draft'"
                    type="button"
                    class="rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50"
                    @click="pendingAction = 'delete'"
                >
                    {{ $t("app.actions.delete") }}
                </button>
            </div>

            <form
                v-if="props.canDeposit && orderOpen"
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
                novalidate
                @submit.prevent="recordDeposit"
            >
                <h2 class="text-base font-semibold">{{ $t("sales.order_deposit") }}</h2>
                <p class="text-sm text-slate-600">{{ $t("sales_pages.order_deposit_note") }}</p>
                <SalesFormErrors :errors="depositForm.errors" />
                <div class="flex flex-wrap gap-2">
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.payment_method") }}
                        <select
                            v-model="depositForm.payment_method_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option
                                v-for="method in props.paymentMethods"
                                :key="method.id"
                                :value="method.id"
                            >
                                {{ method.name_ar }}
                            </option>
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.cash_account") }}
                        <select
                            v-model="depositForm.cash_account_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option
                                v-for="account in props.cashAccounts"
                                :key="account.id"
                                :value="account.id"
                            >
                                {{ account.name_ar }} (#{{ account.id }})
                            </option>
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.amount") }}
                        <input
                            v-model="depositForm.amount"
                            type="text"
                            inputmode="decimal"
                            required
                            class="w-28 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                </div>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.notes") }}
                    <textarea
                        v-model="depositForm.notes"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        rows="2"
                    />
                </label>
                <p v-if="depositForm.errors.amount" class="text-sm text-red-700">
                    {{ depositForm.errors.amount }}
                </p>
                <button
                    type="submit"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("sales.order_deposit_record") }}
                </button>
            </form>

            <div v-if="props.order.deposits.length > 0" class="flex flex-col gap-2">
                <h2 class="text-base font-semibold">{{ $t("sales.order_deposits") }}</h2>
                <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("sales.payment") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("sales.amount") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("sales.deposit_applied") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("sales.deposit_refunded") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("sales.deposit_forfeited") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("sales.deposit_remainder") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("sales.status") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="deposit in props.order.deposits"
                                :key="deposit.id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">{{ deposit.payment?.document_number }}</td>
                                <td class="px-4 py-2">
                                    {{ money(deposit.payment?.total_amount, props.order.currency) }}
                                </td>
                                <td class="px-4 py-2">
                                    {{ money(deposit.applied_amount, props.order.currency) }}
                                </td>
                                <td class="px-4 py-2">
                                    {{ money(deposit.refunded_amount, props.order.currency) }}
                                    <span v-if="deposit.refund_payment">
                                        ({{ deposit.refund_payment.document_number }})
                                    </span>
                                </td>
                                <td class="px-4 py-2">
                                    {{ money(deposit.forfeited_amount, props.order.currency) }}
                                    <span v-if="deposit.forfeit_journal_entry">
                                        ({{ deposit.forfeit_journal_entry.document_number }})
                                    </span>
                                </td>
                                <td class="px-4 py-2">
                                    {{ money(depositRemainder(deposit), props.order.currency) }}
                                </td>
                                <td class="px-4 py-2">
                                    <SalesStatusBadge
                                        :status="deposit.status"
                                        :label="$t(`sales.${deposit.status}`)"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <p
                v-if="props.canFulfill && props.order.status === 'draft'"
                class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
            >
                {{ $t("sales_pages.order_confirm_first_note") }}
            </p>

            <form
                v-if="
                    props.canFulfill &&
                    (props.order.status === 'confirmed' ||
                        props.order.status === 'partially_fulfilled') &&
                    fulfillableLines.length > 0
                "
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
                novalidate
                @submit.prevent="fulfill"
            >
                <h2 class="text-base font-semibold">{{ $t("sales.order_fulfill") }}</h2>
                <p class="text-sm text-slate-600">{{ $t("sales_pages.order_confirm_note") }}</p>
                <SalesFormErrors :errors="fulfillForm.errors" />
                <label class="flex items-center gap-2 text-sm">
                    {{ $t("sales.warehouse") }}
                    <select
                        v-model="fulfillForm.warehouse_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option :value="null">—</option>
                        <option
                            v-for="warehouse in props.warehouses"
                            :key="warehouse.id"
                            :value="warehouse.id"
                        >
                            {{ warehouse.name }}
                        </option>
                    </select>
                </label>
                <div
                    v-for="(line, index) in fulfillForm.lines"
                    :key="line.sales_order_line_id"
                    class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-4"
                >
                    <span class="text-sm">
                        {{
                            props.order.lines.find(
                                (candidate) => candidate.id === line.sales_order_line_id,
                            )?.product?.name_ar
                        }}
                    </span>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales_pages.fulfill_quantity") }}
                        <input
                            v-model="line.unit_quantity"
                            type="text"
                            inputmode="decimal"
                            class="w-20 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="flex items-center gap-1 text-sm text-slate-600">
                        {{ $t("sales.cable_roll") }}
                        <select
                            v-model="line.cable_roll_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            @focus="fetchRolls(index)"
                        >
                            <option :value="null">—</option>
                            <option v-for="roll in rollsFor(index)" :key="roll.id" :value="roll.id">
                                {{ roll.roll_code }} ({{ roll.remaining_length_m }})
                            </option>
                        </select>
                    </label>
                </div>
                <div v-if="fulfillNeedsApproval" class="flex flex-col gap-3">
                    <p class="text-sm text-slate-600">
                        {{ $t("sales.price_approval_required") }}
                    </p>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.price_approval_approver") }}
                        <input
                            v-model="fulfillApprovalForm.approver_email"
                            type="email"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.price_approval_password") }}
                        <input
                            v-model="fulfillApprovalForm.approver_password"
                            type="password"
                            required
                            autocomplete="off"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.price_approval_reason") }}
                        <input
                            v-model="fulfillApprovalForm.reason"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <p v-if="fulfillForm.errors.approval" class="text-sm text-red-700">
                        {{ fulfillForm.errors.approval }}
                    </p>
                </div>
                <p v-if="fulfillForm.errors.lines" class="text-sm text-red-700">
                    {{ fulfillForm.errors.lines }}
                </p>
                <button
                    type="submit"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("sales.order_fulfill") }}
                </button>
            </form>

            <div v-if="props.invoices.length > 0" class="flex flex-col gap-2">
                <h2 class="text-base font-semibold">{{ $t("sales.invoices") }}</h2>
                <p v-for="invoice in props.invoices" :key="invoice.id" class="text-sm">
                    <a
                        :href="`/businesses/${props.business.id}/sales/invoices/${invoice.id}`"
                        class="text-cyan-700 underline"
                    >
                        {{ invoice.document_number }}
                    </a>
                    ·
                    <SalesStatusBadge
                        :status="invoice.status"
                        :label="$t(`sales.${invoice.status}`)"
                    />
                    · {{ money(invoice.total_amount, props.order.currency) }}
                </p>
            </div>

            <form
                v-if="props.canCancel && orderOpen"
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
                novalidate
                @submit.prevent="requestCancellation"
            >
                <h2 class="text-base font-semibold">{{ $t("sales.order_cancel") }}</h2>
                <SalesFormErrors :errors="{ ...cancelForm.errors, reason: undefined }" />
                <p class="text-sm text-slate-600">
                    {{ $t("business.deposit_policy") }}:
                    {{
                        props.depositPolicy !== null
                            ? $t(`business.deposit_${props.depositPolicy}`)
                            : "—"
                    }}
                    <span v-if="props.depositFeePercent !== null">
                        · {{ $t("business.deposit_fee_percent") }}: {{ props.depositFeePercent }}%
                    </span>
                </p>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.order_cancel_reason") }}
                    <textarea
                        v-model="cancelForm.reason"
                        aria-required="true"
                        aria-describedby="order-cancel-reason-error"
                        :aria-invalid="!!cancelForm.errors.reason"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        rows="2"
                        @input="cancelForm.clearErrors('reason')"
                    />
                </label>
                <div class="flex flex-wrap gap-2">
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.refund_payment_method") }}
                        <select
                            v-model="cancelForm.refund_payment_method_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option :value="null">—</option>
                            <option
                                v-for="method in props.paymentMethods"
                                :key="method.id"
                                :value="method.id"
                            >
                                {{ method.name_ar }}
                            </option>
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.refund_cash_account") }}
                        <select
                            v-model="cancelForm.refund_cash_account_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option :value="null">—</option>
                            <option
                                v-for="account in props.cashAccounts"
                                :key="account.id"
                                :value="account.id"
                            >
                                {{ account.name_ar }} (#{{ account.id }})
                            </option>
                        </select>
                    </label>
                </div>
                <p
                    v-if="cancelForm.errors.reason"
                    id="order-cancel-reason-error"
                    class="text-sm text-red-700"
                    role="alert"
                >
                    {{ cancelForm.errors.reason }}
                </p>
                <button
                    type="submit"
                    class="self-start rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50"
                >
                    {{ $t("sales.order_cancel") }}
                </button>
            </form>

            <ConfirmDialog
                :open="pendingAction !== null"
                :title="
                    pendingAction === 'cancel'
                        ? $t('sales_pages.confirm_cancel_title')
                        : $t('sales_pages.confirm_delete_title')
                "
                :message="
                    pendingAction === 'cancel'
                        ? $t('sales_pages.confirm_cancel_message')
                        : $t('sales_pages.confirm_delete_message')
                "
                :confirm-label="
                    pendingAction === 'cancel' ? $t('sales.order_cancel') : $t('app.actions.delete')
                "
                @confirm="confirmPending"
                @cancel="pendingAction = null"
            />
        </div>
    </AppLayout>
</template>
