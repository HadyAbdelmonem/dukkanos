<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Stock reservations (F6.8): the list.
interface ReservationRow {
    id: number;
    reservation_number: string;
    status: string;
    quantity: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    reservations: { data: ReservationRow[] };
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <h1 class="text-2xl font-bold">{{ $t("stock.reservations") }}</h1>

            <Link
                :href="`/businesses/${props.business.id}/inventory/reservations/create`"
                class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
            >
                {{ $t("app.create") }}
            </Link>

            <ul class="flex flex-col gap-3">
                <li
                    v-for="reservation in props.reservations.data"
                    :key="reservation.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <Link
                        :href="`/businesses/${props.business.id}/inventory/reservations/${reservation.id}`"
                        class="text-sm font-medium text-slate-900 hover:underline"
                    >
                        {{ reservation.reservation_number }} —
                        {{ $t(`stock.statuses.${reservation.status}`) }} —
                        {{ reservation.quantity }}
                    </Link>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
