<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ListFilters from "../../../Components/ListFilters.vue";
import Pagination from "../../../Components/Pagination.vue";

// Stock reservations (F6.8): the list with
// product/warehouse names and expiry.
interface ReservationRow {
    id: number;
    reservation_number: string;
    status: string;
    product: { id: number; name_ar: string; sku: string } | null;
    variant: { id: number; name: string } | null;
    warehouse: { id: number; name: string } | null;
    quantity: string;
    outstanding_quantity: string;
    source_number: string | null;
    expires_at: string | null;
    created_at: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    reservations: {
        data: ReservationRow[];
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
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <h1 class="text-2xl font-bold">{{ $t("stock.reservations") }}</h1>

            <Link
                :href="`/businesses/${props.business.id}/inventory/reservations/create`"
                class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
            >
                {{ $t("app.create") }}
            </Link>

            <ListFilters
                :filters="props.filters"
                :warehouses="props.warehouses"
                :statuses="props.statuses"
                status-prefix="stock.statuses"
                lang-prefix="stock"
                :clear-href="`/businesses/${props.business.id}/inventory/reservations`"
            />

            <p
                v-if="props.reservations.data.length === 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500"
            >
                {{ $t("stock.no_results") }}
            </p>
            <ul v-else class="flex flex-col gap-3">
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
                        {{ reservation.product?.name_ar ?? "—" }}
                        <span v-if="reservation.variant">— {{ reservation.variant.name }}</span>
                        ({{ $t("stock.sku") }}: {{ reservation.product?.sku ?? "—" }}) —
                        {{ reservation.warehouse?.name ?? "—" }} — {{ $t("stock.quantity") }}:
                        {{ reservation.quantity }} — {{ $t("stock.outstanding") }}:
                        {{ reservation.outstanding_quantity }} — {{ $t("stock.expires_at") }}:
                        {{ $datetime(reservation.expires_at ?? "—") }} —
                        {{ $datetime(reservation.created_at ?? "—") }}
                    </Link>
                    <span
                        class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                    >
                        {{ $t(`stock.statuses.${reservation.status}`) }}
                    </span>
                </li>
            </ul>

            <Pagination :links="props.reservations.links" />
        </div>
    </AppLayout>
</template>
