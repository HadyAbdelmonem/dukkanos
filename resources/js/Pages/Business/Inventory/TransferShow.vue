<script setup lang="ts">
import { ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Stock transfer show page (F6.5): the
// lines with their receipt split, and the
// workflow buttons (approve / dispatch /
// receive / cancel / reverse).
interface TransferLine {
    id: number;
    product_id: number;
    quantity: string;
    received_quantity: string;
    damaged_quantity: string;
    quarantined_quantity: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    transfer: {
        id: number;
        transfer_number: string;
        status: string;
        in_transit: boolean;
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

function post(action: string): void {
    useForm({}).post(
        `/businesses/${props.business.id}/inventory/transfers/${props.transfer.id}/${action}`,
    );
}

function receive(): void {
    useForm({ receipts: receipts.value }).post(
        `/businesses/${props.business.id}/inventory/transfers/${props.transfer.id}/receive`,
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <h1 class="text-2xl font-bold">
                {{ props.transfer.transfer_number }} —
                {{ $t(`stock.statuses.${props.transfer.status}`) }}
            </h1>

            <ul class="flex flex-col gap-2">
                <li v-for="line in props.transfer.lines" :key="line.id">
                    {{ $t("stock.product") }} #{{ line.product_id }} — {{ $t("stock.quantity") }}:
                    {{ line.quantity }} — {{ $t("stock.received") }}: {{ line.received_quantity }} —
                    {{ $t("stock.damaged") }}: {{ line.damaged_quantity }} —
                    {{ $t("stock.quarantined") }}: {{ line.quarantined_quantity }}
                </li>
            </ul>

            <div v-if="props.transfer.status === 'in_transit'" class="flex flex-col gap-4">
                <div v-for="line in props.transfer.lines" :key="line.id" class="flex gap-2">
                    <input
                        v-model="receipts[line.id].received_quantity"
                        type="text"
                        inputmode="decimal"
                        :placeholder="$t('stock.received')"
                        class="rounded border p-2"
                    />
                    <input
                        v-model="receipts[line.id].damaged_quantity"
                        type="text"
                        inputmode="decimal"
                        :placeholder="$t('stock.damaged')"
                        class="rounded border p-2"
                    />
                    <input
                        v-model="receipts[line.id].quarantined_quantity"
                        type="text"
                        inputmode="decimal"
                        :placeholder="$t('stock.quarantined')"
                        class="rounded border p-2"
                    />
                </div>
                <button
                    type="button"
                    class="rounded bg-cyan-700 px-4 py-2 text-white"
                    @click="receive"
                >
                    {{ $t("stock.received") }}
                </button>
            </div>

            <div class="flex gap-2">
                <button
                    v-if="props.transfer.status === 'pending_approval'"
                    type="button"
                    class="rounded border px-2 py-1"
                    @click="post('approve')"
                >
                    {{ $t("app.actions.approve") }}
                </button>
                <button
                    v-if="props.transfer.status === 'approved'"
                    type="button"
                    class="rounded border px-2 py-1"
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
                    class="rounded border px-2 py-1"
                    @click="post('cancel')"
                >
                    {{ $t("app.actions.cancel") }}
                </button>
                <button
                    v-if="props.transfer.status === 'completed'"
                    type="button"
                    class="rounded border px-2 py-1"
                    @click="post('reverse')"
                >
                    {{ $t("app.actions.reverse") }}
                </button>
            </div>
        </div>
    </AppLayout>
</template>
