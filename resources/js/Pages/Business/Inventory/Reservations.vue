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

            <Link :href="`/businesses/${props.business.id}/inventory/reservations/create`">
                {{ $t("app.create") }}
            </Link>

            <ul class="flex flex-col gap-2">
                <li v-for="reservation in props.reservations.data" :key="reservation.id">
                    <Link
                        :href="`/businesses/${props.business.id}/inventory/reservations/${reservation.id}`"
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
