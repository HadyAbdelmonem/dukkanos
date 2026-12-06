<script setup lang="ts">
import { computed, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Quotation show page (F8.7): the lines
// with their computed amounts, the
// validity + version, the lifecycle
// buttons (send / accept / reject /
// convert / delete), the print view and
// the WhatsApp share link, and the
// revision history (the preserved
// versions of a revised quotation).
const props = defineProps<{
    business: { id: number; name: string };
    quotation: {
        id: number;
        document_number: string;
        status: string;
        version: number;
        valid_until: string | null;
        discount_amount: string;
        is_tax_inclusive: boolean;
        subtotal_amount: string;
        tax_amount: string;
        total_amount: string;
        currency: string;
        notes: string | null;
        accepted_at: string | null;
        converted_invoice_id: number | null;
        converted_order_id: number | null;
        customer: { id: number; name: string; code: string; phone: string | null } | null;
        branch: { id: number; name_ar: string } | null;
        salesperson: { id: number; name: string } | null;
        lines: {
            id: number;
            product: { id: number; name_ar: string; sku: string } | null;
            variant: { id: number; name: string } | null;
            unit: { id: number; name_ar: string } | null;
            unit_quantity: string;
            unit_price: string;
            discount_percent: string;
            tax_amount: string;
            line_total: string;
        }[];
        revisions: {
            id: number;
            version: number;
            snapshot: {
                version: number;
                valid_until: string | null;
                total_amount: string;
                notes: string | null;
                lines: {
                    product_name: string;
                    variant_name: string | null;
                    unit_name: string | null;
                    unit_quantity: string;
                    unit_price: string;
                    line_total: string;
                }[];
            };
            created_at: string;
            creator: { id: number; name: string } | null;
        }[];
        convertedInvoice: { id: number; document_number: string; status: string } | null;
        convertedOrder: { id: number; document_number: string; status: string } | null;
    };
    whatsappUrl: string | null;
    canManage: boolean;
    canSend: boolean;
    canAccept: boolean;
    canReject: boolean;
    canConvert: boolean;
    canDelete: boolean;
    warehouses: { id: number; name: string }[];
}>();

const sendForm = useForm({});
const acceptForm = useForm({});
const rejectForm = useForm({});
const deleteForm = useForm({});
const convertForm = useForm({
    warehouse_id: null as number | null,
    approval: null as { approver_email: string; approver_password: string; reason: string } | null,
});
const convertToOrderForm = useForm({
    warehouse_id: null as number | null,
    approval: null as { approver_email: string; approver_password: string; reason: string } | null,
});

// The conversion can price a violation
// (the price list moved since the quote)
// — the approval fields show when the
// convert just failed for want of one.
const convertApprovalForm = ref({ approver_email: "", approver_password: "", reason: "" });
const convertToOrderApprovalForm = ref({
    approver_email: "",
    approver_password: "",
    reason: "",
});

const convertToOrderNeedsApproval = computed(
    () => convertToOrderForm.errors.approval !== undefined,
);

const convertNeedsApproval = computed(() => convertForm.errors.approval !== undefined);

function convertToOrder(): void {
    convertToOrderForm.approval = convertToOrderNeedsApproval.value
        ? { ...convertToOrderApprovalForm.value }
        : null;
    convertToOrderForm.post(
        `/businesses/${props.business.id}/sales/quotations/${props.quotation.id}/convert-to-order`,
    );
}

function send(): void {
    sendForm.post(`/businesses/${props.business.id}/sales/quotations/${props.quotation.id}/send`);
}

function accept(): void {
    acceptForm.post(
        `/businesses/${props.business.id}/sales/quotations/${props.quotation.id}/accept`,
    );
}

function reject(): void {
    rejectForm.post(
        `/businesses/${props.business.id}/sales/quotations/${props.quotation.id}/reject`,
    );
}

function convert(): void {
    convertForm.approval = convertNeedsApproval.value ? { ...convertApprovalForm.value } : null;
    convertForm.post(
        `/businesses/${props.business.id}/sales/quotations/${props.quotation.id}/convert`,
    );
}

function destroy(): void {
    deleteForm.delete(`/businesses/${props.business.id}/sales/quotations/${props.quotation.id}`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-4xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">
                    {{ props.quotation.document_number }}
                </h1>
                <span
                    class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                >
                    {{ $t(`sales.${props.quotation.status}`) }}
                </span>
            </div>

            <div
                class="flex flex-col gap-1 rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm"
            >
                <p>{{ $t("sales.customer") }}: {{ props.quotation.customer?.name }}</p>
                <p v-if="props.quotation.branch">
                    {{ $t("sales.branch") }}: {{ props.quotation.branch.name_ar }}
                </p>
                <p v-if="props.quotation.salesperson">
                    {{ $t("sales.salesperson") }}: {{ props.quotation.salesperson.name }}
                </p>
                <p>
                    {{ $t("sales.quotation_valid_until") }}:
                    {{ props.quotation.valid_until ?? "—" }}
                </p>
                <p>{{ $t("sales.quotation_version") }}: {{ props.quotation.version }}</p>
                <p>
                    {{ $t("sales.subtotal") }}: {{ props.quotation.subtotal_amount }}
                    {{ props.quotation.currency }}
                </p>
                <p>
                    {{ $t("sales.tax") }}: {{ props.quotation.tax_amount }}
                    {{ props.quotation.currency }}
                </p>
                <p>
                    {{ $t("sales.total") }}: {{ props.quotation.total_amount }}
                    {{ props.quotation.currency }}
                </p>
                <p v-if="props.quotation.accepted_at">
                    {{ $t("sales.quotation_accepted") }}: {{ props.quotation.accepted_at }}
                </p>
                <p v-if="props.quotation.convertedInvoice">
                    {{ $t("sales.invoices") }}:
                    <a
                        :href="`/businesses/${props.business.id}/sales/invoices/${props.quotation.convertedInvoice.id}`"
                        class="text-cyan-700 underline"
                    >
                        {{ props.quotation.convertedInvoice.document_number }}
                    </a>
                </p>
                <p v-if="props.quotation.convertedOrder">
                    {{ $t("sales.orders") }}:
                    <a
                        :href="`/businesses/${props.business.id}/sales/orders/${props.quotation.convertedOrder.id}`"
                        class="text-cyan-700 underline"
                    >
                        {{ props.quotation.convertedOrder.document_number }}
                    </a>
                </p>
                <p v-if="props.quotation.notes">
                    {{ $t("sales.notes") }}: {{ props.quotation.notes }}
                </p>
                <p
                    v-if="props.quotation.status === 'expired'"
                    class="rounded bg-yellow-100 px-2 py-1 text-sm text-yellow-800"
                >
                    {{ $t("sales.quotation_expired_note") }}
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
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="line in props.quotation.lines"
                            :key="line.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">
                                {{ line.product?.name_ar }}
                                <span v-if="line.variant">— {{ line.variant.name }}</span>
                                <span v-if="line.unit">({{ line.unit.name_ar }})</span>
                            </td>
                            <td class="px-4 py-2">{{ line.unit_quantity }}</td>
                            <td class="px-4 py-2">{{ line.unit_price }}</td>
                            <td class="px-4 py-2">{{ line.tax_amount }}</td>
                            <td class="px-4 py-2">{{ line.line_total }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="flex flex-wrap gap-2">
                <a
                    :href="`/businesses/${props.business.id}/sales/quotations/${props.quotation.id}/print`"
                    target="_blank"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("sales.quotation_print") }}
                </a>
                <a
                    :href="`/businesses/${props.business.id}/sales/quotations/${props.quotation.id}/pdf`"
                    target="_blank"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("sales.quotation_pdf") }}
                </a>
                <a
                    v-if="props.whatsappUrl !== null"
                    :href="props.whatsappUrl"
                    target="_blank"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("sales.quotation_share_whatsapp") }}
                </a>
            </div>

            <div class="flex flex-wrap gap-2">
                <button
                    v-if="props.canSend && props.quotation.status === 'draft'"
                    type="button"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    @click="send"
                >
                    {{ $t("sales.quotation_send") }}
                </button>
                <button
                    v-if="props.canAccept && props.quotation.status === 'sent'"
                    type="button"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    @click="accept"
                >
                    {{ $t("sales.quotation_accept") }}
                </button>
                <button
                    v-if="props.canReject && props.quotation.status === 'sent'"
                    type="button"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="reject"
                >
                    {{ $t("sales.quotation_reject") }}
                </button>
                <a
                    v-if="
                        props.canManage &&
                        (props.quotation.status === 'draft' || props.quotation.status === 'sent')
                    "
                    :href="`/businesses/${props.business.id}/sales/quotations/${props.quotation.id}/edit`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("sales.edit") }}
                </a>
                <button
                    v-if="props.canDelete && props.quotation.status === 'draft'"
                    type="button"
                    class="rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50"
                    @click="destroy"
                >
                    {{ $t("app.actions.delete") }}
                </button>
            </div>

            <form
                v-if="
                    props.canConvert &&
                    props.quotation.status === 'accepted' &&
                    props.quotation.converted_invoice_id === null &&
                    props.quotation.converted_order_id === null
                "
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="convert"
            >
                <h2 class="text-base font-semibold">{{ $t("sales.quotation_convert") }}</h2>
                <label class="flex items-center gap-2 text-sm">
                    {{ $t("sales.warehouse") }}
                    <select
                        v-model="convertForm.warehouse_id"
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
                <div v-if="convertNeedsApproval" class="flex flex-col gap-3">
                    <p class="text-sm text-slate-600">
                        {{ $t("sales.price_approval_required") }}
                    </p>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.price_approval_approver") }}
                        <input
                            v-model="convertApprovalForm.approver_email"
                            type="email"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.price_approval_password") }}
                        <input
                            v-model="convertApprovalForm.approver_password"
                            type="password"
                            required
                            autocomplete="off"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.price_approval_reason") }}
                        <input
                            v-model="convertApprovalForm.reason"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <p v-if="convertForm.errors.approval" class="text-sm text-red-700">
                        {{ convertForm.errors.approval }}
                    </p>
                </div>
                <button
                    type="submit"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("sales.quotation_convert") }}
                </button>
            </form>

            <form
                v-if="
                    props.canConvert &&
                    props.quotation.status === 'accepted' &&
                    props.quotation.converted_invoice_id === null &&
                    props.quotation.converted_order_id === null
                "
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="convertToOrder"
            >
                <h2 class="text-base font-semibold">{{ $t("sales.order_convert_to_order") }}</h2>
                <label class="flex items-center gap-2 text-sm">
                    {{ $t("sales.warehouse") }}
                    <select
                        v-model="convertToOrderForm.warehouse_id"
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
                <div v-if="convertToOrderNeedsApproval" class="flex flex-col gap-3">
                    <p class="text-sm text-slate-600">
                        {{ $t("sales.price_approval_required") }}
                    </p>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.price_approval_approver") }}
                        <input
                            v-model="convertToOrderApprovalForm.approver_email"
                            type="email"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.price_approval_password") }}
                        <input
                            v-model="convertToOrderApprovalForm.approver_password"
                            type="password"
                            required
                            autocomplete="off"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.price_approval_reason") }}
                        <input
                            v-model="convertToOrderApprovalForm.reason"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <p v-if="convertToOrderForm.errors.approval" class="text-sm text-red-700">
                        {{ convertToOrderForm.errors.approval }}
                    </p>
                </div>
                <button
                    type="submit"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("sales.order_convert_to_order") }}
                </button>
            </form>

            <div v-if="props.quotation.revisions.length > 0" class="flex flex-col gap-2">
                <h2 class="text-base font-semibold">{{ $t("sales.quotation_revisions") }}</h2>
                <div
                    v-for="revision in props.quotation.revisions"
                    :key="revision.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <p class="text-sm font-bold">
                        {{ $t("sales.quotation_version") }} {{ revision.version }} ·
                        {{ revision.snapshot.total_amount }} ·
                        {{ revision.created_at }}
                        <span v-if="revision.creator">· {{ revision.creator.name }}</span>
                    </p>
                    <p
                        v-for="(line, index) in revision.snapshot.lines"
                        :key="index"
                        class="text-sm text-slate-600"
                    >
                        {{ line.product_name }}
                        <span v-if="line.variant_name">— {{ line.variant_name }}</span>
                        · {{ line.unit_quantity }} · {{ line.unit_price }} ·
                        {{ line.line_total }}
                    </p>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
