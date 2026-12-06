<script setup lang="ts">
import { ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Stock reservation show page (F6.8):
// the hold, and the release / consume /
// cancel workflow.
const props = defineProps<{
    business: { id: number; name: string };
    reservation: {
        id: number;
        reservation_number: string;
        status: string;
        quantity: string;
        released_quantity: string;
        consumed_quantity: string;
    };
}>();

const quantity = ref("");

function post(action: string, data: { quantity?: string } = {}): void {
    useForm(data).post(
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

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <p class="text-sm">
                    {{ $t("stock.quantity") }}:
                    <span class="font-medium">{{ props.reservation.quantity }}</span> —
                    {{ $t("stock.released") }}:
                    <span class="font-medium">{{ props.reservation.released_quantity }}</span> —
                    {{ $t("stock.consumed") }}:
                    <span class="font-medium">{{ props.reservation.consumed_quantity }}</span>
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
                    </label>
                    <button
                        type="button"
                        class="self-end rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="post('release', { quantity })"
                    >
                        {{ $t("stock.release") }}
                    </button>
                    <button
                        type="button"
                        class="self-end rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                        @click="post('consume', { quantity })"
                    >
                        {{ $t("stock.consume") }}
                    </button>
                </div>
                <button
                    type="button"
                    class="w-fit rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="post('cancel')"
                >
                    {{ $t("app.actions.cancel") }}
                </button>
            </div>
        </div>
    </AppLayout>
</template>
