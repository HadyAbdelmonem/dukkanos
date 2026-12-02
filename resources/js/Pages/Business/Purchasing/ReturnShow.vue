<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Purchase return show page (F7.5): the
// lines with their quantities and the
// cost snapshot, the post button (draft
// only), and the edit / delete actions
// for a draft.
const props = defineProps<{
    business: { id: number; name: string };
    purchaseReturn: {
        id: number;
        document_number: string;
        status: string;
        return_type: string;
        disposition: string;
        reason: string | null;
        total_amount: string;
        supplier: { id: number; name: string } | null;
        invoice: { id: number; document_number: string } | null;
        warehouse: { id: number; name: string } | null;
        quarantineWarehouse: { id: number; name: string } | null;
        lines: {
            id: number;
            product: { id: number; name_ar: string; sku: string } | null;
            variant: { id: number; name_ar: string } | null;
            unit: { id: number; name_ar: string } | null;
            unit_quantity: string;
            base_quantity: string;
            cost_snapshot: string;
            tax_amount: string;
            line_total: string;
        }[];
    };
    canManage: boolean;
}>();

const postForm = useForm({});
const deleteForm = useForm({});

function post(): void {
    postForm.post(
        `/businesses/${props.business.id}/purchasing/returns/${props.purchaseReturn.id}/post`,
    );
}

function destroy(): void {
    deleteForm.delete(
        `/businesses/${props.business.id}/purchasing/returns/${props.purchaseReturn.id}`,
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-4xl flex-col gap-6">
            <div class="flex items-center justify-between">
                <h1 class="text-2xl font-bold">{{ props.purchaseReturn.document_number }}</h1>
                <div class="flex gap-2">
                    <a
                        v-if="props.canManage && props.purchaseReturn.status === 'draft'"
                        :href="`/businesses/${props.business.id}/purchasing/returns/${props.purchaseReturn.id}/edit`"
                        class="rounded border px-3 py-2"
                    >
                        {{ $t("app.edit") }}
                    </a>
                    <button
                        v-if="props.canManage && props.purchaseReturn.status === 'draft'"
                        type="button"
                        class="rounded bg-cyan-700 px-3 py-2 text-white"
                        :disabled="postForm.processing"
                        @click="post"
                    >
                        {{ $t("purchasing.post_return") }}
                    </button>
                    <button
                        v-if="props.canManage && props.purchaseReturn.status === 'draft'"
                        type="button"
                        class="rounded border px-3 py-2 text-red-700"
                        :disabled="deleteForm.processing"
                        @click="destroy"
                    >
                        {{ $t("app.delete") }}
                    </button>
                </div>
            </div>

            <div class="flex flex-wrap gap-4">
                <p>{{ $t("purchasing.supplier") }}: {{ props.purchaseReturn.supplier?.name }}</p>
                <p>
                    {{ $t("purchasing.invoice") }}:
                    {{ props.purchaseReturn.invoice?.document_number ?? "—" }}
                </p>
                <p>{{ $t("purchasing.warehouse") }}: {{ props.purchaseReturn.warehouse?.name }}</p>
                <p>
                    {{ $t("purchasing.disposition") }}:
                    {{ $t(`purchasing.disposition_${props.purchaseReturn.disposition}`) }}
                </p>
                <p v-if="props.purchaseReturn.quarantineWarehouse !== null">
                    {{ $t("purchasing.quarantine_warehouse") }}:
                    {{ props.purchaseReturn.quarantineWarehouse.name }}
                </p>
                <p>
                    {{ $t("purchasing.status") }}:
                    {{ $t(`purchasing.${props.purchaseReturn.status}`) }}
                </p>
                <p>{{ $t("purchasing.return_total") }}: {{ props.purchaseReturn.total_amount }}</p>
            </div>

            <p v-if="props.purchaseReturn.reason !== null">{{ props.purchaseReturn.reason }}</p>

            <table class="w-full border">
                <thead>
                    <tr class="bg-slate-100">
                        <th class="border p-2 text-start">{{ $t("purchasing.product") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.unit") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.quantity") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.cost_snapshot") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.tax_amount") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.line_total") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="line in props.purchaseReturn.lines" :key="line.id">
                        <td class="border p-2">{{ line.product?.name_ar }}</td>
                        <td class="border p-2">{{ line.unit?.name_ar }}</td>
                        <td class="border p-2">{{ line.unit_quantity }}</td>
                        <td class="border p-2">{{ line.cost_snapshot }}</td>
                        <td class="border p-2">{{ line.tax_amount }}</td>
                        <td class="border p-2">{{ line.line_total }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
