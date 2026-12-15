<script setup lang="ts">
import { computed, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import AttributionBlock, { type AttributionEntry } from "../../../Components/AttributionBlock.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import { dateOnly } from "../../../Components/Sales/salesFormat";

// Purchase receipt show page (F7.3): the
// lines with their received quantities,
// the post button (draft only), and the
// F3.8 label-print link (the receipt's
// lines as print items, copies capped at
// 99 per the endpoint's validation).
const props = defineProps<{
    attribution?: AttributionEntry[];
    business: { id: number; name: string };
    receipt: {
        id: number;
        document_number: string;
        status: string;
        notes: string | null;
        receipt_date: string | null;
        supplier_delivery_note_number: string | null;
        order: {
            id: number;
            document_number: string;
            supplier: { id: number; name: string } | null;
        } | null;
        invoice: { id: number; document_number: string } | null;
        warehouse: { id: number; name: string } | null;
        lines: {
            id: number;
            product: { id: number; name_ar: string; sku: string } | null;
            variant: { id: number; name: string } | null;
            unit: { id: number; name_ar: string } | null;
            product_id: number;
            variant_id: number | null;
            unit_id: number | null;
            unit_quantity: string;
            unit_cost: string;
        }[];
    };
    canManage: boolean;
    // Set only when the edit page refuses a posted receipt: the
    // Arabic explanation plus the next-step links (a purchase
    // return, or a stock adjustment) — never a bare 403.
    editRefused?: {
        message: string;
        returnUrl: string;
        adjustmentUrl: string;
    } | null;
}>();

const actionForm = useForm({});
const pendingConfirm = ref<"post" | "delete" | null>(null);

function confirmPending(): void {
    const action = pendingConfirm.value;
    pendingConfirm.value = null;
    if (action === "post") {
        actionForm.post(
            `/businesses/${props.business.id}/purchasing/receipts/${props.receipt.id}/post`,
        );
    } else if (action === "delete") {
        actionForm.delete(
            `/businesses/${props.business.id}/purchasing/receipts/${props.receipt.id}`,
        );
    }
}

const labelsUrl = computed(() => {
    const params = new URLSearchParams();
    props.receipt.lines.forEach((line, index) => {
        params.set(`items[${index}][product_id]`, String(line.product_id));
        if (line.unit_id !== null) {
            params.set(`items[${index}][unit_id]`, String(line.unit_id));
        }
        if (line.variant_id !== null) {
            params.set(`items[${index}][variant_id]`, String(line.variant_id));
        }
        params.set(
            `items[${index}][copies]`,
            String(Math.min(99, Math.max(1, Math.floor(Number(line.unit_quantity))))),
        );
    });
    return `/businesses/${props.business.id}/catalog/labels/print?${params.toString()}`;
});
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-6">
            <AttributionBlock :entries="props.attribution ?? []" />
            <div
                v-if="props.editRefused"
                class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-4"
            >
                <p class="text-base font-semibold">{{ props.editRefused.message }}</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <a
                        :href="props.editRefused.returnUrl"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        {{ $t("purchasing.create_return") }}
                    </a>
                    <a
                        :href="props.editRefused.adjustmentUrl"
                        class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("stock.adjustment") }}
                    </a>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 class="text-2xl font-bold">
                            {{ props.receipt.document_number }}
                        </h1>
                        <p v-if="props.receipt.notes" class="mt-1 text-sm text-slate-500">
                            {{ props.receipt.notes }}
                        </p>
                    </div>
                    <span
                        class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                    >
                        {{ $t(`purchasing.${props.receipt.status}`) }}
                    </span>
                </div>
                <dl
                    class="mt-4 grid grid-cols-[140px_1fr] gap-x-4 gap-y-2 border-t border-slate-200 pt-4 text-sm"
                >
                    <dt class="text-slate-500">{{ $t("purchasing.supplier") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ props.receipt.order?.supplier?.name ?? "—" }}
                    </dd>
                    <dt class="text-slate-500">{{ $t("purchasing.order") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ props.receipt.order?.document_number ?? "—" }}
                    </dd>
                    <dt v-if="props.receipt.invoice" class="text-slate-500">
                        {{ $t("purchasing.invoice") }}
                    </dt>
                    <dd v-if="props.receipt.invoice" class="font-medium text-slate-900">
                        {{ props.receipt.invoice.document_number }}
                    </dd>
                    <dt class="text-slate-500">{{ $t("purchasing.warehouse") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ props.receipt.warehouse?.name ?? "—" }}
                    </dd>
                    <dt class="text-slate-500">{{ $t("purchasing.receipt_date") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ $date(dateOnly(props.receipt.receipt_date)) }}
                    </dd>
                    <dt class="text-slate-500">
                        {{ $t("purchasing.supplier_delivery_note_number") }}
                    </dt>
                    <dd class="font-medium text-slate-900">
                        {{ props.receipt.supplier_delivery_note_number ?? "—" }}
                    </dd>
                </dl>
            </div>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("purchasing.lines") }}</h2>
                <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.product") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.unit") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.quantity") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.unit_cost") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="line in props.receipt.lines"
                                :key="line.id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">
                                    {{ line.product?.name_ar }}
                                    <span v-if="line.variant">— {{ line.variant.name }}</span>
                                    <span v-if="line.product?.sku" class="text-xs text-slate-500">
                                        ({{ line.product.sku }})
                                    </span>
                                </td>
                                <td class="px-4 py-2">{{ line.unit?.name_ar }}</td>
                                <td class="px-4 py-2">{{ line.unit_quantity }}</td>
                                <td class="px-4 py-2">{{ line.unit_cost }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <div v-if="props.canManage" class="flex flex-wrap gap-2">
                <a
                    v-if="props.receipt.status === 'draft'"
                    :href="`/businesses/${props.business.id}/purchasing/receipts/${props.receipt.id}/edit`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("app.edit") }}
                </a>
                <button
                    v-if="props.receipt.status === 'draft'"
                    type="button"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    @click="pendingConfirm = 'post'"
                >
                    {{ $t("purchasing.post") }}
                </button>
                <button
                    v-if="props.receipt.status === 'draft'"
                    type="button"
                    class="rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50"
                    @click="pendingConfirm = 'delete'"
                >
                    {{ $t("app.delete") }}
                </button>
                <a
                    :href="labelsUrl"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("purchasing.print_labels") }}
                </a>
            </div>

            <ConfirmDialog
                :open="pendingConfirm !== null"
                :title="
                    pendingConfirm === 'delete'
                        ? $t('purchasing.confirm_delete_receipt_title')
                        : $t('purchasing.confirm_post_receipt_title')
                "
                :message="
                    pendingConfirm === 'delete'
                        ? $t('purchasing.confirm_delete_receipt_message')
                        : $t('purchasing.confirm_post_receipt_message')
                "
                :confirm-label="
                    pendingConfirm === 'delete' ? $t('app.delete') : $t('purchasing.post')
                "
                @confirm="confirmPending"
                @cancel="pendingConfirm = null"
            />
        </div>
    </AppLayout>
</template>
