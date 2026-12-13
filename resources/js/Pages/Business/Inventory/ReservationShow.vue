<script setup lang="ts">
import { ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";

// Stock reservation show page (F6.8, Batch C): product /
// warehouse / expiry / source display, remaining explained,
// confirm before cancel, inline errors.
const props = defineProps<{
    business: { id: number; name: string };
    reservation: {
        id: number;
        reservation_number: string;
        status: string;
        quantity: string;
        released_quantity: string;
        consumed_quantity: string;
        remaining_quantity: string;
        product: { id: number; name_ar: string; sku: string; unit: string | null } | null;
        variant: { id: number; name: string; sku: string } | null;
        warehouse: { id: number; name: string } | null;
        source_type: string;
        source_number: string | null;
        expires_at: string | null;
        notes: string | null;
        created_at: string | null;
    };
}>();

const quantity = ref("");
const confirmCancel = ref(false);
const actionForm = useForm({ quantity: "" });

function post(action: string, withQuantity = false): void {
    actionForm.quantity = withQuantity ? quantity.value : "";
    actionForm.post(
        `/businesses/${props.business.id}/inventory/reservations/${props.reservation.id}/${action}`,
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">
                    {{ props.reservation.reservation_number }} —
                    {{ $t(`stock.statuses.${props.reservation.status}`) }}
                </h1>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm">
                <p>
                    {{ $t("stock.product") }}:
                    <span class="font-medium">
                        {{ props.reservation.product?.name_ar ?? "—" }}
                        <span v-if="props.reservation.variant">
                            — {{ props.reservation.variant.name }}
                        </span>
                        ({{ $t("stock.sku") }}: {{ props.reservation.product?.sku ?? "—" }} —
                        {{ $t("stock.unit") }}: {{ props.reservation.product?.unit ?? "—" }})
                    </span>
                    — {{ $t("stock.warehouse") }}:
                    <span class="font-medium">{{ props.reservation.warehouse?.name ?? "—" }}</span>
                    — {{ $t("stock.expires_at") }}:
                    {{ $datetime(props.reservation.expires_at ?? "—") }} — {{ $t("stock.source") }}:
                    {{ props.reservation.source_type }}
                    <span v-if="props.reservation.source_number">
                        ({{ props.reservation.source_number }})
                    </span>
                    — {{ $t("stock.date") }}: {{ $datetime(props.reservation.created_at ?? "—") }}
                </p>
                <p class="mt-2">
                    {{ $t("stock.quantity") }}:
                    <span class="font-medium">{{ props.reservation.quantity }}</span> —
                    {{ $t("stock.released") }}:
                    <span class="font-medium">{{ props.reservation.released_quantity }}</span> —
                    {{ $t("stock.consumed") }}:
                    <span class="font-medium">{{ props.reservation.consumed_quantity }}</span> —
                    {{ $t("stock.remaining") }}:
                    <span class="font-medium">{{ props.reservation.remaining_quantity }}</span>
                </p>
                <p class="mt-1 text-slate-500">{{ $t("stock.remaining_hint") }}</p>
                <p v-if="props.reservation.notes" class="mt-2 text-slate-500">
                    {{ $t("stock.notes") }}: {{ props.reservation.notes }}
                </p>
            </div>

            <div
                v-if="props.reservation.status === 'active'"
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-[1fr_auto_auto]">
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("stock.quantity") }}
                        <input
                            v-model="quantity"
                            type="text"
                            inputmode="decimal"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <span
                            v-if="actionForm.errors.quantity"
                            class="mt-1 block text-sm font-normal text-red-600"
                        >
                            {{ actionForm.errors.quantity }}
                        </span>
                    </label>
                    <button
                        type="button"
                        class="self-end rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="post('release', true)"
                    >
                        {{ $t("stock.release") }}
                    </button>
                    <button
                        type="button"
                        class="self-end rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                        @click="post('consume', true)"
                    >
                        {{ $t("stock.consume") }}
                    </button>
                </div>
                <p
                    v-for="(message, key) in actionForm.errors"
                    v-show="key !== 'quantity'"
                    :key="key"
                    class="text-sm text-red-600"
                >
                    {{ message }}
                </p>
                <button
                    type="button"
                    class="w-fit rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="confirmCancel = true"
                >
                    {{ $t("app.actions.cancel") }}
                </button>
            </div>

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
        </div>
    </AppLayout>
</template>
