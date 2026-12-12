<script setup lang="ts">
import { money } from "../../../utils/format";
import { ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";

// Stock transfer show page (F6.5): the
// lines with their receipt split, and the
// workflow buttons (approve / dispatch /
// receive / cancel / reverse).
interface TransferLine {
    id: number;
    product_id: number;
    product: { id: number; name_ar: string; sku: string; unit: string | null } | null;
    variant: { id: number; name: string } | null;
    quantity: string;
    received_quantity: string;
    damaged_quantity: string;
    quarantined_quantity: string;
    unit_cost: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    transfer: {
        id: number;
        transfer_number: string;
        status: string;
        in_transit: boolean;
        from_warehouse: { id: number; name: string } | null;
        to_warehouse: { id: number; name: string } | null;
        quarantine_warehouse: { id: number; name: string } | null;
        notes: string | null;
        created_at: string | null;
        total_quantity: string;
        total_value: string;
        lines: TransferLine[];
    };
}>();

const receipts = ref<
    Record<
        number,
        { received_quantity: string; damaged_quantity: string; quarantined_quantity: string }
    >
>(
    Object.fromEntries(
        props.transfer.lines.map((line) => [
            line.id,
            {
                received_quantity: line.quantity,
                damaged_quantity: "0",
                quarantined_quantity: "0",
            },
        ]),
    ),
);

const confirmApprove = ref(false);
const confirmCancel = ref(false);
const confirmReverse = ref(false);

// Persistent forms so receipt/workflow errors stay inline (Batch C).
const actionForm = useForm({});
const receiveForm = useForm({ receipts: receipts.value });

function post(action: string): void {
    actionForm.post(
        `/businesses/${props.business.id}/inventory/transfers/${props.transfer.id}/${action}`,
    );
}

function receive(): void {
    receiveForm.receipts = receipts.value;
    receiveForm.post(
        `/businesses/${props.business.id}/inventory/transfers/${props.transfer.id}/receive`,
    );
}

function receiptError(lineId: number, field: string): string | undefined {
    return (receiveForm.errors as Record<string, string>)[`receipts.${lineId}.${field}`];
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">
                    {{ props.transfer.transfer_number }} —
                    {{ $t(`stock.statuses.${props.transfer.status}`) }}
                </h1>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm">
                <p>
                    {{ $t("stock.from_warehouse") }}:
                    <span class="font-medium">{{
                        props.transfer.from_warehouse?.name ?? "—"
                    }}</span>
                    — {{ $t("stock.to_warehouse") }}:
                    <span class="font-medium">{{ props.transfer.to_warehouse?.name ?? "—" }}</span>
                    <span v-if="props.transfer.quarantine_warehouse">
                        — {{ $t("stock.quarantined") }}:
                        {{ props.transfer.quarantine_warehouse.name }}</span
                    >
                    — {{ $t("stock.date") }}: {{ $datetime(props.transfer.created_at ?? "—") }} —
                    {{ $t("stock.total_quantity") }}: {{ props.transfer.total_quantity }} —
                    {{ $t("stock.total_value") }}: {{ money(props.transfer.total_value, null) }}
                </p>
                <p v-if="props.transfer.notes" class="mt-2 text-slate-500">
                    {{ $t("stock.notes") }}: {{ props.transfer.notes }}
                </p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <p v-if="props.transfer.lines.length === 0" class="text-sm text-slate-500">
                    {{ $t("stock.no_results") }}
                </p>
                <ul v-else class="flex flex-col gap-2 text-sm">
                    <li
                        v-for="line in props.transfer.lines"
                        :key="line.id"
                        class="rounded-lg bg-slate-50 px-3 py-2 font-medium"
                    >
                        {{ line.product?.name_ar ?? "—" }}
                        <span v-if="line.variant">— {{ line.variant.name }}</span>
                        ({{ $t("stock.sku") }}: {{ line.product?.sku ?? "—" }} —
                        {{ $t("stock.unit") }}: {{ line.product?.unit ?? "—" }}) —
                        {{ $t("stock.quantity") }}: {{ line.quantity }} —
                        {{ $t("stock.unit_cost") }}: {{ money(line.unit_cost, null) }} —
                        {{ $t("stock.received") }}: {{ line.received_quantity }} —
                        {{ $t("stock.damaged") }}: {{ line.damaged_quantity }} —
                        {{ $t("stock.quarantined") }}: {{ line.quarantined_quantity }}
                    </li>
                </ul>
            </div>

            <div
                v-if="props.transfer.status === 'in_transit'"
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <div
                    v-for="line in props.transfer.lines"
                    :key="line.id"
                    class="grid grid-cols-1 gap-3 sm:grid-cols-3"
                >
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("stock.received") }}
                        <input
                            v-model="receipts[line.id].received_quantity"
                            type="text"
                            inputmode="decimal"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <span
                            v-if="receiptError(line.id, 'received_quantity')"
                            class="mt-1 block text-sm font-normal text-red-600"
                        >
                            {{ receiptError(line.id, "received_quantity") }}
                        </span>
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("stock.damaged") }}
                        <input
                            v-model="receipts[line.id].damaged_quantity"
                            type="text"
                            inputmode="decimal"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <span
                            v-if="receiptError(line.id, 'damaged_quantity')"
                            class="mt-1 block text-sm font-normal text-red-600"
                        >
                            {{ receiptError(line.id, "damaged_quantity") }}
                        </span>
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("stock.quarantined") }}
                        <input
                            v-model="receipts[line.id].quarantined_quantity"
                            type="text"
                            inputmode="decimal"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <span
                            v-if="receiptError(line.id, 'quarantined_quantity')"
                            class="mt-1 block text-sm font-normal text-red-600"
                        >
                            {{ receiptError(line.id, "quarantined_quantity") }}
                        </span>
                    </label>
                </div>
                <button
                    type="button"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    @click="receive"
                >
                    {{ $t("stock.received") }}
                </button>
            </div>

            <p v-for="(message, key) in actionForm.errors" :key="key" class="text-sm text-red-600">
                {{ message }}
            </p>
            <p v-if="receiveForm.errors.receipts" class="text-sm text-red-600">
                {{ receiveForm.errors.receipts }}
            </p>

            <div class="flex flex-wrap gap-2">
                <button
                    v-if="props.transfer.status === 'pending_approval'"
                    type="button"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="confirmApprove = true"
                >
                    {{ $t("app.actions.approve") }}
                </button>
                <button
                    v-if="props.transfer.status === 'approved'"
                    type="button"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="post('dispatch')"
                >
                    {{ $t("app.actions.dispatch") }}
                </button>
                <button
                    v-if="
                        props.transfer.status === 'draft' ||
                        props.transfer.status === 'pending_approval' ||
                        props.transfer.status === 'approved'
                    "
                    type="button"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="confirmCancel = true"
                >
                    {{ $t("app.actions.cancel") }}
                </button>
                <button
                    v-if="props.transfer.status === 'completed'"
                    type="button"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="confirmReverse = true"
                >
                    {{ $t("app.actions.reverse") }}
                </button>
            </div>

            <ConfirmDialog
                :open="confirmApprove"
                :title="$t('stock.confirm_approve_title')"
                :message="$t('stock.confirm_approve_message')"
                :confirm-label="$t('app.actions.approve')"
                @confirm="
                    confirmApprove = false;
                    post('approve');
                "
                @cancel="confirmApprove = false"
            />
            <ConfirmDialog
                :open="confirmCancel"
                :title="$t('stock.confirm_cancel_title')"
                :message="$t('stock.confirm_cancel_message')"
                :confirm-label="$t('app.actions.cancel')"
                @confirm="
                    confirmCancel = false;
                    post('cancel');
                "
                @cancel="confirmCancel = false"
            />
            <ConfirmDialog
                :open="confirmReverse"
                :title="$t('stock.confirm_reverse_title')"
                :message="$t('stock.confirm_reverse_transfer_message')"
                :confirm-label="$t('app.actions.reverse')"
                @confirm="
                    confirmReverse = false;
                    post('reverse');
                "
                @cancel="confirmReverse = false"
            />
        </div>
    </AppLayout>
</template>
