<script setup lang="ts">
import { ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import AttributionBlock, { type AttributionEntry } from "../../../Components/AttributionBlock.vue";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";

// Purchase return show page (F7.5): the
// lines with their quantities and the
// cost snapshot, the post button (draft
// only), and the edit / delete actions
// for a draft.
const props = defineProps<{
    attribution?: AttributionEntry[];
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
        quarantine_warehouse: { id: number; name: string } | null;
        lines: {
            id: number;
            product: { id: number; name_ar: string; sku: string } | null;
            variant: { id: number; name: string } | null;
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

const actionForm = useForm({});
const pendingConfirm = ref<"post" | "delete" | null>(null);

function confirmPending(): void {
    const action = pendingConfirm.value;
    pendingConfirm.value = null;
    if (action === "post") {
        actionForm.post(
            `/businesses/${props.business.id}/purchasing/returns/${props.purchaseReturn.id}/post`,
        );
    } else if (action === "delete") {
        actionForm.delete(
            `/businesses/${props.business.id}/purchasing/returns/${props.purchaseReturn.id}`,
        );
    }
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-6">
            <AttributionBlock :entries="props.attribution ?? []" />
            <SalesFormErrors :errors="actionForm.errors" />

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 class="text-2xl font-bold">
                            {{ props.purchaseReturn.document_number }}
                        </h1>
                        <p v-if="props.purchaseReturn.reason" class="mt-1 text-sm text-slate-500">
                            {{ props.purchaseReturn.reason }}
                        </p>
                    </div>
                    <span
                        class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                    >
                        {{ $t(`purchasing.${props.purchaseReturn.status}`) }}
                    </span>
                </div>
                <dl
                    class="mt-4 grid grid-cols-[140px_1fr] gap-x-4 gap-y-2 border-t border-slate-200 pt-4 text-sm"
                >
                    <dt class="text-slate-500">{{ $t("purchasing.supplier") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ props.purchaseReturn.supplier?.name ?? "—" }}
                    </dd>
                    <dt class="text-slate-500">{{ $t("purchasing.invoice") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ props.purchaseReturn.invoice?.document_number ?? "—" }}
                    </dd>
                    <dt class="text-slate-500">{{ $t("purchasing.warehouse") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ props.purchaseReturn.warehouse?.name ?? "—" }}
                    </dd>
                    <dt class="text-slate-500">{{ $t("purchasing.disposition") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ $t(`purchasing.disposition_${props.purchaseReturn.disposition}`) }}
                    </dd>
                    <dt v-if="props.purchaseReturn.quarantine_warehouse" class="text-slate-500">
                        {{ $t("purchasing.quarantine_warehouse") }}
                    </dt>
                    <dd
                        v-if="props.purchaseReturn.quarantine_warehouse"
                        class="font-medium text-slate-900"
                    >
                        {{ props.purchaseReturn.quarantine_warehouse?.name ?? "—" }}
                    </dd>
                    <dt class="text-slate-500">{{ $t("purchasing.return_total") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ props.purchaseReturn.total_amount }}
                    </dd>
                </dl>
                <div
                    v-if="props.canManage"
                    class="mt-4 flex flex-wrap gap-2 border-t border-slate-200 pt-4"
                >
                    <a
                        v-if="props.purchaseReturn.status === 'draft'"
                        :href="`/businesses/${props.business.id}/purchasing/returns/${props.purchaseReturn.id}/edit`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("app.edit") }}
                    </a>
                    <button
                        v-if="props.purchaseReturn.status === 'draft'"
                        type="button"
                        class="rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                        :disabled="actionForm.processing"
                        @click="pendingConfirm = 'post'"
                    >
                        {{ $t("purchasing.post_return") }}
                    </button>
                    <button
                        v-if="props.purchaseReturn.status === 'draft'"
                        type="button"
                        class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50 disabled:opacity-50"
                        :disabled="actionForm.processing"
                        @click="pendingConfirm = 'delete'"
                    >
                        {{ $t("app.delete") }}
                    </button>
                </div>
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
                                    {{ $t("purchasing.cost_snapshot") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.tax_amount") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.line_total") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="line in props.purchaseReturn.lines"
                                :key="line.id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">
                                    {{ line.product?.name_ar ?? "—" }}
                                    <span v-if="line.variant">— {{ line.variant?.name }}</span>
                                    <span v-if="line.product?.sku" class="text-xs text-slate-500">
                                        ({{ line.product?.sku }})
                                    </span>
                                </td>
                                <td class="px-4 py-2">{{ line.unit?.name_ar ?? "—" }}</td>
                                <td class="px-4 py-2">{{ line.unit_quantity }}</td>
                                <td class="px-4 py-2">{{ line.cost_snapshot }}</td>
                                <td class="px-4 py-2">{{ line.tax_amount }}</td>
                                <td class="px-4 py-2">{{ line.line_total }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <ConfirmDialog
                :open="pendingConfirm !== null"
                :title="
                    pendingConfirm === 'delete'
                        ? $t('purchasing.confirm_delete_return_title')
                        : $t('purchasing.confirm_post_return_title')
                "
                :message="
                    pendingConfirm === 'delete'
                        ? $t('purchasing.confirm_delete_return_message')
                        : $t('purchasing.confirm_post_return_message')
                "
                :confirm-label="
                    pendingConfirm === 'delete' ? $t('app.delete') : $t('purchasing.post_return')
                "
                @confirm="confirmPending"
                @cancel="pendingConfirm = null"
            />
        </div>
    </AppLayout>
</template>
