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
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <h1 class="text-2xl font-bold">
                {{ props.reservation.reservation_number }} —
                {{ $t(`stock.statuses.${props.reservation.status}`) }}
            </h1>

            <p>
                {{ $t("stock.quantity") }}: {{ props.reservation.quantity }} —
                {{ $t("stock.released") }}: {{ props.reservation.released_quantity }} —
                {{ $t("stock.consumed") }}: {{ props.reservation.consumed_quantity }}
            </p>

            <div v-if="props.reservation.status === 'active'" class="flex flex-col gap-4">
                <div class="flex gap-2">
                    <input
                        v-model="quantity"
                        type="text"
                        inputmode="decimal"
                        :placeholder="$t('stock.quantity')"
                        class="rounded border p-2"
                    />
                    <button
                        type="button"
                        class="rounded border px-2 py-1"
                        @click="post('release', { quantity })"
                    >
                        {{ $t("stock.release") }}
                    </button>
                    <button
                        type="button"
                        class="rounded bg-cyan-700 px-4 py-2 text-white"
                        @click="post('consume', { quantity })"
                    >
                        {{ $t("stock.consume") }}
                    </button>
                </div>
                <button
                    type="button"
                    class="w-fit rounded border px-2 py-1"
                    @click="post('cancel')"
                >
                    {{ $t("app.actions.cancel") }}
                </button>
            </div>
        </div>
    </AppLayout>
</template>
