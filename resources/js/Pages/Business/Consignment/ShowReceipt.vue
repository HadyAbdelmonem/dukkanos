<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

interface ReceiptLine {
    id: number;
    product_name: string;
    quantity: string;
    agreed_unit_cost: string;
    quantity_remaining: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    receipt: {
        id: number;
        document_number: string;
        supplier_name: string;
        warehouse_name: string;
        status: string;
        notes: string | null;
        lines: ReceiptLine[];
    };
}>();

const form = useForm({});
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div
                class="flex flex-wrap items-start justify-between gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ props.receipt.document_number }}</h1>
                <button
                    v-if="props.receipt.status === 'draft'"
                    type="button"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    @click="
                        form.post(
                            `/businesses/${props.business.id}/consignment/receipts/${props.receipt.id}/receive`,
                        )
                    "
                >
                    {{ $t("consignment.receive") }}
                </button>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm">
                <dl class="grid grid-cols-[140px_1fr] gap-x-4 gap-y-2">
                    <dt class="text-slate-500">{{ $t("consignment.supplier") }}</dt>
                    <dd class="font-medium text-slate-900">{{ props.receipt.supplier_name }}</dd>
                    <dt class="text-slate-500">{{ $t("consignment.warehouse") }}</dt>
                    <dd class="font-medium text-slate-900">{{ props.receipt.warehouse_name }}</dd>
                    <dt class="text-slate-500">{{ $t("consignment.status") }}</dt>
                    <dd class="font-medium text-slate-900">{{ props.receipt.status }}</dd>
                    <template v-if="props.receipt.notes">
                        <dt class="text-slate-500">{{ $t("consignment.notes") }}</dt>
                        <dd class="font-medium text-slate-900">{{ props.receipt.notes }}</dd>
                    </template>
                </dl>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("consignment.lines") }}</h2>
                <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("consignment.product") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("consignment.quantity") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("consignment.agreed_unit_cost") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("consignment.quantity_remaining") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="line in props.receipt.lines"
                                :key="line.id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">{{ line.product_name }}</td>
                                <td class="px-4 py-2">{{ line.quantity }}</td>
                                <td class="px-4 py-2">{{ line.agreed_unit_cost }}</td>
                                <td class="px-4 py-2">{{ line.quantity_remaining }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <Link
                :href="`/businesses/${props.business.id}/consignment`"
                class="text-sm font-medium text-cyan-700 hover:underline"
            >
                {{ $t("consignment.back") }}
            </Link>
        </div>
    </AppLayout>
</template>
