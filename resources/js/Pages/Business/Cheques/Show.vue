<script setup lang="ts">
import { formatCalendarDate } from "../../../utils/format";
import { computed, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import FieldError from "../../../Components/FieldError.vue";
import PrintButton from "../../../Components/PrintButton.vue";

// Cheque show (F9.5): the cheque, its allocations, its cash
// movements, the receipt + settlement + fee journals, the photo,
// and one form per legal next transition. A duplicate or
// out-of-order transition is refused by the server.
interface ChequeRow {
    id: number;
    direction: string;
    document_number: string;
    bank_name: string;
    cheque_number: string;
    amount: string;
    currency: string;
    status: string;
    received_at: string | null;
    issued_at: string | null;
    due_date: string;
    bounce_fee_amount: string;
    notes: string | null;
    customer: { id: number; name: string } | null;
    supplier: { id: number; name: string } | null;
    endorsed_supplier: { id: number; name: string } | null;
    deposit_account: { id: number; name_ar: string; name_en: string } | null;
    issued_from_account: { id: number; name_ar: string; name_en: string } | null;
    branch: { id: number; name_ar: string } | null;
}

interface AllocationRow {
    id: number;
    allocatable_type: string;
    allocatable_id: string;
    allocated_amount: string;
    status: string;
}

interface MovementRow {
    id: number;
    movement_number: string;
    movement_type: string;
    direction: string;
    signed_amount: string;
    currency: string;
    transaction_at: string | null;
    status: string;
}

interface AttachmentRow {
    id: number;
    original_name: string;
    mime_type: string;
    size: number;
    uploaded_by: string | null;
    created_at: string;
    download_url: string;
}

const props = defineProps<{
    business: { id: number; name: string; currency: string };
    cheque: ChequeRow;
    allocations: AllocationRow[];
    movements: MovementRow[];
    attachments: AttachmentRow[];
    receiptJournal: { id: number; document_number: string } | null;
    settlementJournal: { id: number; document_number: string } | null;
    feeJournal: { id: number; document_number: string } | null;
    bankAccounts: {
        id: number;
        name_ar: string;
        name_en: string;
        currency: string;
        type: string;
    }[];
    suppliers: { id: number; name: string }[];
    purchaseInvoices: {
        id: number;
        document_number: string;
        supplier_id: number;
        outstanding: string;
    }[];
    canManage: boolean;
}>();

const isReceived = computed(() => props.cheque.direction === "received");
const status = computed(() => props.cheque.status);

const canDeposit = computed(
    () => props.canManage && isReceived.value && status.value === "in_hand",
);
const canCollect = computed(
    () => props.canManage && isReceived.value && status.value === "deposited",
);
const canBounce = computed(
    () => props.canManage && isReceived.value && status.value === "deposited",
);
const canReturn = computed(
    () =>
        props.canManage &&
        isReceived.value &&
        (status.value === "in_hand" || status.value === "deposited"),
);
const canEndorse = computed(
    () => props.canManage && isReceived.value && status.value === "in_hand",
);
const canCancel = computed(
    () =>
        props.canManage &&
        ((isReceived.value && status.value === "in_hand") ||
            (!isReceived.value && status.value === "issued")),
);
const canClear = computed(() => props.canManage && !isReceived.value && status.value === "issued");

function transitionUrl(action: string) {
    return `/businesses/${props.business.id}/cheques/${props.cheque.id}/${action}`;
}

const depositForm = useForm({ deposit_account_id: "" });
function submitDeposit() {
    depositForm.post(transitionUrl("deposit"));
}

const collectForm = useForm({});
function submitCollect() {
    collectForm.post(transitionUrl("collect"));
}

const bounceForm = useForm({ reason: "", fee_amount: "" });
function submitBounce() {
    bounceForm
        .transform((data) => ({
            reason: data.reason,
            fee_amount: data.fee_amount === "" ? null : data.fee_amount,
        }))
        .post(transitionUrl("bounce"));
}

const returnForm = useForm({ reason: "" });
function submitReturn() {
    returnForm.post(transitionUrl("return"));
}

const endorseForm = useForm({
    supplier_id: "",
    allocations: [] as { invoice_id: number; amount: string }[],
});
const endorseAllocations = ref<{ invoice_id: string; amount: string }[]>([]);
const endorseInvoices = computed(() => {
    const supplierId = Number(endorseForm.supplier_id);
    return props.purchaseInvoices.filter((invoice) => invoice.supplier_id === supplierId);
});
function addEndorseAllocation() {
    endorseAllocations.value.push({ invoice_id: "", amount: "" });
}
function removeEndorseAllocation(index: number) {
    endorseAllocations.value.splice(index, 1);
}
function submitEndorse() {
    endorseForm
        .transform((data) => ({
            supplier_id: Number(data.supplier_id),
            allocations: endorseAllocations.value
                .filter((row) => row.invoice_id !== "" && row.amount !== "")
                .map((row) => ({ invoice_id: Number(row.invoice_id), amount: row.amount })),
        }))
        .post(transitionUrl("endorse"));
}

const cancelForm = useForm({ reason: "" });
function submitCancel() {
    cancelForm.post(transitionUrl("cancel"));
}

const clearForm = useForm({});
function submitClear() {
    clearForm.post(transitionUrl("clear"));
}

const attachForm = useForm({ file: null as File | null });
function submitAttach() {
    attachForm.post(transitionUrl("attachments"));
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex items-center justify-between gap-4">
                    <h1 class="text-2xl font-bold">{{ props.cheque.document_number }}</h1>
                    <div class="flex items-center gap-2">
                        <span
                            class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                        >
                            {{ $t(`cheques.${props.cheque.status}`) }}
                        </span>
                        <PrintButton label-key="cheques.print_cheque" />
                    </div>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <dl class="grid grid-cols-2 gap-3 text-sm md:grid-cols-3">
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t("cheques.direction") }}</dt>
                        <dd class="font-medium">
                            {{ $t(`cheques.${props.cheque.direction}`) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t("cheques.amount") }}</dt>
                        <dd class="font-medium">
                            {{ props.cheque.amount }} {{ props.cheque.currency }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t("cheques.due_date") }}</dt>
                        <dd class="font-medium">{{ formatCalendarDate(props.cheque.due_date) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t("cheques.bank_name") }}</dt>
                        <dd class="font-medium">{{ props.cheque.bank_name }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">
                            {{ $t("cheques.cheque_number") }}
                        </dt>
                        <dd class="font-medium">{{ props.cheque.cheque_number }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">
                            {{ isReceived ? $t("cheques.customer") : $t("cheques.supplier") }}
                        </dt>
                        <dd class="font-medium">
                            {{ props.cheque.customer?.name ?? props.cheque.supplier?.name ?? "—" }}
                        </dd>
                    </div>
                    <div v-if="props.cheque.endorsed_supplier">
                        <dt class="text-xs text-slate-500">
                            {{ $t("cheques.endorsed_supplier") }}
                        </dt>
                        <dd class="font-medium">
                            {{ props.cheque.endorsed_supplier.name }}
                        </dd>
                    </div>
                    <div v-if="props.cheque.deposit_account">
                        <dt class="text-xs text-slate-500">
                            {{ $t("cheques.deposit_account") }}
                        </dt>
                        <dd class="font-medium">
                            {{ props.cheque.deposit_account.name_ar }}
                        </dd>
                    </div>
                    <div v-if="props.cheque.issued_from_account">
                        <dt class="text-xs text-slate-500">
                            {{ $t("cheques.issued_from_account") }}
                        </dt>
                        <dd class="font-medium">
                            {{ props.cheque.issued_from_account.name_ar }}
                        </dd>
                    </div>
                </dl>
                <p v-if="props.cheque.notes" class="mt-3 text-sm text-slate-600">
                    {{ props.cheque.notes }}
                </p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="text-base font-semibold">{{ $t("cheques.allocations") }}</h2>
                <ul v-if="props.allocations.length > 0" class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="allocation in props.allocations"
                        :key="allocation.id"
                        class="flex items-center justify-between gap-3 border-b border-slate-100 pb-2 last:border-0 last:pb-0"
                    >
                        <div>
                            {{ $t("cheques.invoice") }} {{ allocation.allocatable_id }}
                            <span class="text-xs text-slate-500">
                                · {{ $t(`cheques.${allocation.status}`) }}
                            </span>
                        </div>
                        <div class="font-medium">{{ allocation.allocated_amount }}</div>
                    </li>
                </ul>
                <p v-else class="mt-2 text-sm text-slate-500">{{ $t("cheques.no_allocations") }}</p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="text-base font-semibold">{{ $t("cheques.movements") }}</h2>
                <ul v-if="props.movements.length > 0" class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="movement in props.movements"
                        :key="movement.id"
                        class="flex items-center justify-between gap-3 border-b border-slate-100 pb-2 last:border-0 last:pb-0"
                    >
                        <div>
                            <div class="font-medium">{{ movement.movement_number }}</div>
                            <div class="text-xs text-slate-500">
                                {{
                                    $t(
                                        `cash_account_movements.movement_types.${movement.movement_type}`,
                                    )
                                }}
                                · {{ $datetime(movement.transaction_at) }} ·
                                {{ $t(`cheques.${movement.status}`) }}
                            </div>
                        </div>
                        <div class="font-medium">
                            {{ movement.signed_amount }} {{ movement.currency }}
                        </div>
                    </li>
                </ul>
                <p v-else class="mt-2 text-sm text-slate-500">{{ $t("cheques.no_movements") }}</p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="text-base font-semibold">{{ $t("cheques.journal") }}</h2>
                <div class="mt-2 flex flex-col gap-1 text-sm">
                    <a
                        v-if="props.receiptJournal"
                        :href="`/businesses/${props.business.id}/accounting/journals/${props.receiptJournal.id}`"
                        class="font-medium text-slate-900 underline"
                    >
                        {{ $t("cheques.receipt_journal") }}:
                        {{ props.receiptJournal.document_number }}
                    </a>
                    <a
                        v-if="props.settlementJournal"
                        :href="`/businesses/${props.business.id}/accounting/journals/${props.settlementJournal.id}`"
                        class="font-medium text-slate-900 underline"
                    >
                        {{ $t("cheques.settlement_journal") }}:
                        {{ props.settlementJournal.document_number }}
                    </a>
                    <a
                        v-if="props.feeJournal"
                        :href="`/businesses/${props.business.id}/accounting/journals/${props.feeJournal.id}`"
                        class="font-medium text-red-700 underline"
                    >
                        {{ $t("cheques.fee_journal") }}:
                        {{ props.feeJournal.document_number }}
                    </a>
                    <span v-if="!props.receiptJournal" class="text-slate-500">—</span>
                </div>
            </div>

            <form
                v-if="props.canManage"
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                @submit.prevent="submitAttach"
            >
                <h2 class="text-base font-semibold">{{ $t("cheques.attachments") }}</h2>
                <ul v-if="props.attachments.length > 0" class="flex flex-col gap-2 text-sm">
                    <li v-for="attachment in props.attachments" :key="attachment.id">
                        <a :href="attachment.download_url" class="underline">
                            {{ attachment.original_name }}
                        </a>
                        <span class="text-xs text-slate-500">
                            · {{ attachment.uploaded_by ?? "—" }} ·
                            {{ $datetime(attachment.created_at) }}
                        </span>
                    </li>
                </ul>
                <div>
                    <input
                        type="file"
                        class="w-full text-sm"
                        @change="
                            (event) => {
                                const target = event.target as HTMLInputElement;
                                attachForm.file = target.files?.[0] ?? null;
                            }
                        "
                    />
                    <p v-if="attachForm.errors.file" class="mt-1 text-xs text-red-600">
                        {{ attachForm.errors.file }}
                    </p>
                </div>
                <button
                    type="submit"
                    :disabled="attachForm.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                >
                    {{ $t("cheques.upload_attachment") }}
                </button>
            </form>

            <form
                v-if="canDeposit"
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                novalidate
                @submit.prevent="submitDeposit"
            >
                <h2 class="text-base font-semibold">{{ $t("cheques.deposit") }}</h2>
                <select
                    v-model="depositForm.deposit_account_id"
                    required
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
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
                <FieldError :message="depositForm.errors.deposit_account_id" />
                <button
                    type="submit"
                    :disabled="depositForm.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                >
                    {{ $t("cheques.deposit") }}
                </button>
            </form>

            <form
                v-if="canCollect"
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                @submit.prevent="submitCollect"
            >
                <h2 class="text-base font-semibold">{{ $t("cheques.collect") }}</h2>
                <button
                    type="submit"
                    :disabled="collectForm.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                >
                    {{ $t("cheques.collect") }}
                </button>
            </form>

            <form
                v-if="canBounce"
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                novalidate
                @submit.prevent="submitBounce"
            >
                <h2 class="text-base font-semibold">{{ $t("cheques.bounce") }}</h2>
                <div>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("cheques.reason") }}
                    </label>
                    <input
                        v-model="bounceForm.reason"
                        type="text"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <FieldError :message="bounceForm.errors.reason" />
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("cheques.fee_amount") }}
                    </label>
                    <input
                        v-model="bounceForm.fee_amount"
                        type="number"
                        step="0.01"
                        min="0"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <FieldError :message="bounceForm.errors.fee_amount" />
                </div>
                <button
                    type="submit"
                    :disabled="bounceForm.processing"
                    class="self-start rounded-lg bg-red-700 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                >
                    {{ $t("cheques.bounce") }}
                </button>
            </form>

            <form
                v-if="canReturn"
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                novalidate
                @submit.prevent="submitReturn"
            >
                <h2 class="text-base font-semibold">{{ $t("cheques.return") }}</h2>
                <div>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("cheques.reason") }}
                    </label>
                    <input
                        v-model="returnForm.reason"
                        type="text"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <FieldError :message="returnForm.errors.reason" />
                </div>
                <button
                    type="submit"
                    :disabled="returnForm.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                >
                    {{ $t("cheques.return") }}
                </button>
            </form>

            <form
                v-if="canEndorse"
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                novalidate
                @submit.prevent="submitEndorse"
            >
                <h2 class="text-base font-semibold">{{ $t("cheques.endorse") }}</h2>
                <select
                    v-model="endorseForm.supplier_id"
                    required
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                >
                    <option value="" disabled>—</option>
                    <option
                        v-for="supplier in props.suppliers"
                        :key="supplier.id"
                        :value="supplier.id"
                    >
                        {{ supplier.name }}
                    </option>
                </select>
                <FieldError :message="endorseForm.errors.supplier_id" />
                <div v-if="endorseInvoices.length > 0">
                    <div class="flex items-center justify-between">
                        <span class="block text-sm font-medium text-slate-700">
                            {{ $t("cheques.allocations") }}
                        </span>
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 px-3 py-1 text-xs font-medium"
                            @click="addEndorseAllocation"
                        >
                            +
                        </button>
                    </div>
                    <div
                        v-for="(row, index) in endorseAllocations"
                        :key="index"
                        class="mt-2 flex gap-2"
                    >
                        <select
                            v-model="row.invoice_id"
                            class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm"
                        >
                            <option value="" disabled>—</option>
                            <option
                                v-for="invoice in endorseInvoices"
                                :key="invoice.id"
                                :value="invoice.id"
                            >
                                {{ invoice.document_number }} ·
                                {{ $t("cheques.outstanding") }}
                                {{ invoice.outstanding }}
                            </option>
                        </select>
                        <div>
                            <input
                                v-model="row.amount"
                                type="number"
                                step="0.01"
                                min="0.01"
                                placeholder="0.00"
                                class="w-32 rounded-lg border border-slate-300 px-2 py-1.5 text-sm"
                            />
                            <FieldError
                                :message="endorseForm.errors[`allocations.${index}.amount`]"
                            />
                        </div>
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                            @click="removeEndorseAllocation(index)"
                        >
                            ✕
                        </button>
                    </div>
                </div>
                <button
                    type="submit"
                    :disabled="endorseForm.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                >
                    {{ $t("cheques.endorse") }}
                </button>
            </form>

            <form
                v-if="canCancel"
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                novalidate
                @submit.prevent="submitCancel"
            >
                <h2 class="text-base font-semibold">{{ $t("cheques.cancel") }}</h2>
                <div>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("cheques.reason") }}
                    </label>
                    <input
                        v-model="cancelForm.reason"
                        type="text"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <FieldError :message="cancelForm.errors.reason" />
                </div>
                <button
                    type="submit"
                    :disabled="cancelForm.processing"
                    class="self-start rounded-lg bg-red-700 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                >
                    {{ $t("cheques.cancel") }}
                </button>
            </form>

            <form
                v-if="canClear"
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                @submit.prevent="submitClear"
            >
                <h2 class="text-base font-semibold">{{ $t("cheques.clear") }}</h2>
                <button
                    type="submit"
                    :disabled="clearForm.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                >
                    {{ $t("cheques.clear") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
