<script setup lang="ts">
import { ref } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import AttributionBlock, { type AttributionEntry } from "../../../Components/AttributionBlock.vue";
import ListFilters from "../../../Components/ListFilters.vue";
import Pagination from "../../../Components/Pagination.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";

// Stock adjustments (F6.4): the list with
// product/warehouse names, value and date,
// search/filters/pagination, and a
// permission-gated, confirmed approve.
interface AdjustmentRow {
    id: number;
    product: { id: number; name_ar: string; sku: string } | null;
    variant: { id: number; name: string } | null;
    warehouse: { id: number; name: string } | null;
    quantity: string;
    unit_cost: string;
    value: string;
    reason: string;
    status: string;
    created_at: string | null;
    reversed_at: string | null;
    reversal_reason: string | null;
    attribution?: AttributionEntry[];
}

const props = defineProps<{
    business: { id: number; name: string };
    adjustments: {
        data: AdjustmentRow[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    warehouses: { id: number; name: string }[];
    statuses: string[];
    filters: {
        search: string | null;
        status: string | null;
        warehouse_id: string | null;
        date_from: string | null;
        date_to: string | null;
    };
    canManage: boolean;
}>();

const pendingApprove = ref<AdjustmentRow | null>(null);

// Reversal (Dec 2026): a posted adjustment is undone by a reversing
// journal + reversing movement; the record keeps its history.
const reversing = ref<number | null>(null);
const reverseReason = ref("");
const reverseForm = useForm({ reason: "" });

function startReverse(id: number): void {
    reversing.value = id;
    reverseReason.value = "";
}

function cancelReverse(): void {
    reversing.value = null;
    reverseReason.value = "";
}

function submitReverse(adjustment: AdjustmentRow): void {
    reverseForm.reason = reverseReason.value;
    reverseForm.post(
        `/businesses/${props.business.id}/inventory/adjustments/${adjustment.id}/reverse`,
        {
            preserveScroll: true,
            onSuccess: () => {
                reversing.value = null;
                reverseReason.value = "";
            },
        },
    );
}

function confirmApprove(): void {
    const adjustment = pendingApprove.value;
    pendingApprove.value = null;
    if (adjustment !== null) {
        useForm({}).post(
            `/businesses/${props.business.id}/inventory/adjustments/${adjustment.id}/approve`,
        );
    }
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <h1 class="text-2xl font-bold">{{ $t("stock.adjustments") }}</h1>
                <Link
                    v-if="props.canManage"
                    :href="`/businesses/${props.business.id}/inventory/adjustments/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("app.create") }}
                </Link>
            </div>

            <ListFilters
                :filters="props.filters"
                :warehouses="props.warehouses"
                :statuses="props.statuses"
                status-prefix="stock.statuses"
                lang-prefix="stock"
                :clear-href="`/businesses/${props.business.id}/inventory/adjustments`"
            />

            <p
                v-if="props.adjustments.data.length === 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500"
            >
                {{ $t("stock.no_results") }}
            </p>
            <ul v-else class="flex flex-col gap-2">
                <li
                    v-for="adjustment in props.adjustments.data"
                    :key="adjustment.id"
                    class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2"
                >
                    <span class="text-sm font-medium">
                        {{ adjustment.product?.name_ar ?? "—" }}
                        <span v-if="adjustment.variant">— {{ adjustment.variant.name }}</span>
                        ({{ $t("stock.sku") }}: {{ adjustment.product?.sku ?? "—" }}) —
                        {{ adjustment.warehouse?.name ?? "—" }} —
                        {{ $t(`stock.reasons.${adjustment.reason}`) }} — {{ adjustment.quantity }} —
                        {{ $t("stock.value") }}: {{ adjustment.value }} —
                        {{ $datetime(adjustment.created_at ?? "—") }}
                        <span
                            class="rounded-full bg-slate-200 px-2 py-0.5 text-xs font-medium text-slate-700"
                        >
                            {{
                                adjustment.status === "reversed"
                                    ? $t("stock.adjustment_reversed_status")
                                    : $t(`stock.statuses.${adjustment.status}`)
                            }}
                        </span>
                    </span>
                    <AttributionBlock compact :entries="adjustment.attribution ?? []" />
                    <button
                        v-if="props.canManage && adjustment.status === 'pending_approval'"
                        type="button"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="pendingApprove = adjustment"
                    >
                        {{ $t("app.actions.approve") }}
                    </button>
                    <button
                        v-if="
                            props.canManage &&
                            adjustment.status === 'posted' &&
                            reversing !== adjustment.id
                        "
                        type="button"
                        class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                        @click="startReverse(adjustment.id)"
                    >
                        {{ $t("stock.reverse_adjustment") }}
                    </button>
                    <div
                        v-if="reversing === adjustment.id"
                        class="flex w-full flex-col gap-2 sm:flex-row"
                    >
                        <input
                            v-model="reverseReason"
                            type="text"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm sm:flex-1"
                            :placeholder="$t('stock.reversal_reason')"
                        />
                        <div class="flex flex-wrap gap-2">
                            <button
                                type="button"
                                class="rounded-lg bg-red-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-red-700 disabled:opacity-60"
                                :disabled="reverseForm.processing"
                                @click="submitReverse(adjustment)"
                            >
                                {{ $t("stock.reverse_adjustment") }}
                            </button>
                            <button
                                type="button"
                                class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="cancelReverse()"
                            >
                                {{ $t("app.actions.cancel") }}
                            </button>
                        </div>
                        <p v-if="reverseForm.errors.reason" class="text-sm text-red-700">
                            {{ reverseForm.errors.reason }}
                        </p>
                    </div>
                </li>
            </ul>

            <Pagination :links="props.adjustments.links" />

            <ConfirmDialog
                :open="pendingApprove !== null"
                :title="$t('stock.confirm_approve_title')"
                :message="$t('stock.confirm_approve_message')"
                :confirm-label="$t('app.actions.approve')"
                @confirm="confirmApprove"
                @cancel="pendingApprove = null"
            />
        </div>
    </AppLayout>
</template>
