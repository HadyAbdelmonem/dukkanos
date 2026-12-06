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
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">
                    {{ props.transfer.transfer_number }} —
                    {{ $t(`stock.statuses.${props.transfer.status}`) }}
                </h1>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <ul class="flex flex-col gap-2 text-sm">
                    <li
                        v-for="line in props.transfer.lines"
                        :key="line.id"
                        class="rounded-lg bg-slate-50 px-3 py-2 font-medium"
                    >
                        {{ $t("stock.product") }} #{{ line.product_id }} —
                        {{ $t("stock.quantity") }}: {{ line.quantity }} —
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
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("stock.damaged") }}
                        <input
                            v-model="receipts[line.id].damaged_quantity"
                            type="text"
                            inputmode="decimal"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("stock.quarantined") }}
                        <input
                            v-model="receipts[line.id].quarantined_quantity"
                            type="text"
                            inputmode="decimal"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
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

            <div class="flex flex-wrap gap-2">
                <button
                    v-if="props.transfer.status === 'pending_approval'"
                    type="button"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="post('approve')"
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
                    @click="post('cancel')"
                >
                    {{ $t("app.actions.cancel") }}
                </button>
                <button
                    v-if="props.transfer.status === 'completed'"
                    type="button"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="post('reverse')"
                >
                    {{ $t("app.actions.reverse") }}
                </button>
            </div>
        </div>
    </AppLayout>
</template>
