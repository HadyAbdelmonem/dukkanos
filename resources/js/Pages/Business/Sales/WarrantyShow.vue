<script setup lang="ts">
import { ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import SalesPageHeader from "../../../Components/Sales/SalesPageHeader.vue";
import SalesStatusBadge from "../../../Components/Sales/SalesStatusBadge.vue";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import { dateOnly, dateTime } from "../../../Components/Sales/salesFormat";

// Warranty card (F8.15): the card itself,
// its claims, the file-claim form, the
// claim status buttons, the correction of
// the correctable fields (terms, coverage
// dates, serial/lot — the linkage never
// changes), the void and the print link.
type ClaimRow = {
    id: number;
    status: string;
    description: string;
    resolution_notes: string | null;
    created_by: { id: number; name: string } | null;
    decided_by: { id: number; name: string } | null;
    decided_at: string | null;
    created_at: string;
};

const props = defineProps<{
    business: { id: number; name: string };
    warranty: {
        id: number;
        warranty_number: string;
        status: string;
        is_expired: boolean;
        serial_number: string | null;
        lot_number: string | null;
        coverage_start_date: string;
        coverage_end_date: string;
        terms: string | null;
        void_reason: string | null;
        voided_at: string | null;
        customer: { id: number; name: string; code: string; phone: string | null } | null;
        invoice: {
            id: number;
            document_number: string;
            status: string;
            total_amount: string;
            posted_at: string | null;
        } | null;
        line: { id: number; unit_quantity: string; line_total: string } | null;
        product: { id: number; name_ar: string; sku: string | null } | null;
        variant: { id: number; name: string } | null;
        created_by: { id: number; name: string } | null;
        claims: ClaimRow[];
        created_at: string;
    };
    canManage: boolean;
    canClaim: boolean;
    claimStatuses: string[];
}>();

const claimForm = useForm({ description: "" });

const editForm = useForm({
    serial_number: props.warranty.serial_number ?? "",
    lot_number: props.warranty.lot_number ?? "",
    coverage_start_date: props.warranty.coverage_start_date,
    coverage_end_date: props.warranty.coverage_end_date,
    terms: props.warranty.terms ?? "",
});

const voidForm = useForm({ void_reason: "" });

function fileClaim(): void {
    claimForm.post(
        `/businesses/${props.business.id}/sales/warranties/${props.warranty.id}/claims`,
        {
            onSuccess: () => claimForm.reset(),
        },
    );
}

// Resolution notes per claim (the backend accepts them on a status
// change); kept locally until a status button sends them.
const resolutionNotes = ref<Record<number, string>>({});
const pendingVoid = ref(false);
const editOpen = ref(false);
const voidOpen = ref(false);

function changeClaimStatus(claimId: number, status: string): void {
    const form = useForm({ status, resolution_notes: resolutionNotes.value[claimId] ?? "" });
    form.post(
        `/businesses/${props.business.id}/sales/warranties/${props.warranty.id}/claims/${claimId}/status`,
    );
}

function saveEdit(): void {
    editForm.put(`/businesses/${props.business.id}/sales/warranties/${props.warranty.id}`);
}

function voidCard(): void {
    voidForm.post(`/businesses/${props.business.id}/sales/warranties/${props.warranty.id}/void`);
}

const nextStatuses: Record<string, string[]> = {
    filed: ["in_review", "rejected"],
    in_review: ["approved", "rejected"],
    approved: ["resolved"],
    rejected: ["closed"],
    resolved: ["closed"],
    closed: [],
};
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-6xl flex-col gap-6">
            <SalesPageHeader :title="props.warranty.warranty_number">
                <template #badge>
                    <SalesStatusBadge
                        :status="
                            props.warranty.status === 'voided'
                                ? 'voided'
                                : props.warranty.is_expired
                                  ? 'expired'
                                  : 'active'
                        "
                        :label="
                            props.warranty.status === 'voided'
                                ? $t('warranty.voided_label')
                                : props.warranty.is_expired
                                  ? $t('warranty.expired_label')
                                  : $t('warranty.active')
                        "
                    />
                </template>
                <a
                    :href="`/businesses/${props.business.id}/sales/warranties/${props.warranty.id}/print`"
                    target="_blank"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("warranty.print_card") }}
                </a>
                <a
                    :href="`/businesses/${props.business.id}/sales/warranties`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("warranty.warranties") }}
                </a>
            </SalesPageHeader>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <p>
                    <span class="font-bold">{{ $t("warranty.status") }}: </span>
                    <span v-if="props.warranty.status === 'voided'">{{
                        $t("warranty.voided_label")
                    }}</span>
                    <span v-else-if="props.warranty.is_expired">{{
                        $t("warranty.expired_label")
                    }}</span>
                    <span v-else>{{ $t("warranty.active") }}</span>
                </p>
                <p>
                    <span class="font-bold">{{ $t("warranty.customer") }}: </span>
                    {{ props.warranty.customer?.name }}
                </p>
                <p>
                    <span class="font-bold">{{ $t("warranty.invoice") }}: </span>
                    <a
                        v-if="props.warranty.invoice !== null"
                        :href="`/businesses/${props.business.id}/sales/invoices/${props.warranty.invoice.id}`"
                        class="text-cyan-700 underline"
                    >
                        {{ props.warranty.invoice.document_number }}
                    </a>
                </p>
                <p>
                    <span class="font-bold">{{ $t("warranty.product") }}: </span>
                    {{ props.warranty.product?.name_ar }}
                    <span v-if="props.warranty.variant !== null"
                        >— {{ props.warranty.variant.name }}</span
                    >
                </p>
                <p>
                    <span class="font-bold">{{ $t("warranty.serial_number") }}: </span>
                    {{ props.warranty.serial_number ?? "—" }}
                </p>
                <p>
                    <span class="font-bold">{{ $t("warranty.lot_number") }}: </span>
                    {{ props.warranty.lot_number ?? "—" }}
                </p>
                <p>
                    <span class="font-bold">{{ $t("warranty.coverage") }}: </span>
                    {{ $date(dateOnly(props.warranty.coverage_start_date)) }} —
                    {{ $date(dateOnly(props.warranty.coverage_end_date)) }}
                </p>
                <p v-if="props.warranty.terms !== null">
                    <span class="font-bold">{{ $t("warranty.terms") }}: </span>
                    {{ props.warranty.terms }}
                </p>
                <p v-if="props.warranty.void_reason !== null" class="text-red-700">
                    <span class="font-bold">{{ $t("warranty.void_reason") }}: </span>
                    {{ props.warranty.void_reason }}
                </p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="mb-3 text-base font-semibold">{{ $t("warranty.claims") }}</h2>
                <p v-if="props.warranty.claims.length === 0" class="text-sm text-slate-500">
                    {{ $t("warranty.no_claims") }}
                </p>
                <div
                    v-for="claim in props.warranty.claims"
                    :key="claim.id"
                    class="mb-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <p>
                        <SalesStatusBadge
                            :status="claim.status"
                            :label="$t(`warranty.${claim.status}`)"
                        />
                        — {{ claim.description }}
                    </p>
                    <p class="mt-1 text-xs text-slate-500">
                        {{ $datetime(dateTime(claim.created_at)) }}
                        <span v-if="claim.created_by">
                            · {{ $t("warranty.created_by") }}: {{ claim.created_by.name }}
                        </span>
                        <span v-if="claim.decided_by">
                            · {{ $t("warranty.decided_by") }}: {{ claim.decided_by.name }}
                        </span>
                    </p>
                    <p v-if="claim.resolution_notes !== null" class="text-sm">
                        {{ $t("warranty.resolution_notes") }}: {{ claim.resolution_notes }}
                    </p>
                    <div v-if="props.canManage" class="mt-2 flex flex-col gap-2">
                        <label
                            v-if="(nextStatuses[claim.status] ?? []).length > 0"
                            class="flex flex-col gap-1 text-sm"
                        >
                            {{ $t("warranty.resolution_notes") }}
                            <textarea
                                v-model="resolutionNotes[claim.id]"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                rows="2"
                            ></textarea>
                        </label>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="next in nextStatuses[claim.status] ?? []"
                                :key="next"
                                type="button"
                                class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="changeClaimStatus(claim.id, next)"
                            >
                                {{ $t(`sales_pages.claim_verb_${next}`) }}
                            </button>
                        </div>
                    </div>
                </div>

                <form
                    v-if="props.canClaim"
                    class="mt-4 flex flex-col gap-2"
                    @submit.prevent="fileClaim"
                >
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("warranty.description") }}
                        <textarea
                            v-model="claimForm.description"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            rows="2"
                        ></textarea>
                    </label>
                    <div v-if="claimForm.errors.description" class="text-sm text-red-600">
                        {{ claimForm.errors.description }}
                    </div>
                    <button
                        type="submit"
                        :disabled="claimForm.processing || claimForm.description.trim() === ''"
                        class="w-fit rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("warranty.file_claim") }}
                    </button>
                </form>
            </div>

            <button
                v-if="props.canManage && props.warranty.status === 'active'"
                type="button"
                class="self-start rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                @click="editOpen = !editOpen"
            >
                {{ $t("sales_pages.edit_warranty") }}
            </button>
            <form
                v-if="props.canManage && props.warranty.status === 'active' && editOpen"
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="saveEdit"
            >
                <h2 class="text-base font-semibold">{{ $t("sales_pages.edit_warranty") }}</h2>
                <SalesFormErrors :errors="editForm.errors" />
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("warranty.serial_number") }}
                    <input
                        v-model="editForm.serial_number"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("warranty.lot_number") }}
                    <input
                        v-model="editForm.lot_number"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("warranty.coverage_start_date") }}
                    <input
                        v-model="editForm.coverage_start_date"
                        type="date"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("warranty.coverage_end_date") }}
                    <input
                        v-model="editForm.coverage_end_date"
                        type="date"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("warranty.terms") }}
                    <textarea
                        v-model="editForm.terms"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        rows="3"
                    ></textarea>
                </label>
                <div v-if="editForm.errors.serial_number" class="text-sm text-red-600">
                    {{ editForm.errors.serial_number }}
                </div>
                <div v-if="editForm.errors.coverage_end_date" class="text-sm text-red-600">
                    {{ $date(editForm.errors.coverage_end_date) }}
                </div>
                <button
                    type="submit"
                    :disabled="editForm.processing"
                    class="w-fit rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("app.save") }}
                </button>
            </form>

            <button
                v-if="props.canManage && props.warranty.status === 'active'"
                type="button"
                class="self-start rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50"
                @click="voidOpen = !voidOpen"
            >
                {{ $t("warranty.void_warranty") }}
            </button>
            <form
                v-if="props.canManage && props.warranty.status === 'active' && voidOpen"
                class="flex flex-col gap-2 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="pendingVoid = true"
            >
                <h2 class="text-base font-semibold">{{ $t("warranty.void_warranty") }}</h2>
                <SalesFormErrors :errors="voidForm.errors" />
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("warranty.void_reason") }}
                    <input
                        v-model="voidForm.void_reason"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <div v-if="voidForm.errors.void_reason" class="text-sm text-red-600">
                    {{ voidForm.errors.void_reason }}
                </div>
                <button
                    type="submit"
                    :disabled="voidForm.processing || voidForm.void_reason.trim() === ''"
                    class="w-fit rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50 disabled:opacity-50"
                >
                    {{ $t("warranty.void_warranty") }}
                </button>
            </form>

            <ConfirmDialog
                :open="pendingVoid"
                :title="$t('sales_pages.confirm_void_title')"
                :message="$t('sales_pages.confirm_void_message')"
                :confirm-label="$t('warranty.void_warranty')"
                @confirm="
                    pendingVoid = false;
                    voidCard();
                "
                @cancel="pendingVoid = false"
            />
        </div>
    </AppLayout>
</template>
