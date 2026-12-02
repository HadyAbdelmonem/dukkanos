<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// A cable roll's detail (F3.12): lengths, cost
// basis, the immutable event history, and the
// guarded status transitions.
const props = defineProps<{
    business: { id: number; name: string };
    roll: {
        id: number;
        roll_code: string;
        barcode: string | null;
        product_name: string;
        product_sku: string;
        original_length_m: string;
        remaining_length_m: string;
        total_cost: string;
        cost_per_meter: string;
        supplier_id: number | null;
        receipt_reference: string | null;
        warehouse_name: string;
        status: string;
    };
    events: {
        id: number;
        type: string;
        from_status: string | null;
        to_status: string | null;
        length_m: string | null;
        created_at: string;
    }[];
    allowedTransitions: string[];
    canManageStock: boolean;
    warehouses: { id: number; name: string }[];
}>();

const statusForm = useForm({
    status: "",
});

function changeStatus(status: string): void {
    statusForm
        .transform(() => ({ status }))
        .patch(`/businesses/${props.business.id}/catalog/cable-rolls/${props.roll.id}/status`, {
            preserveScroll: true,
        });
}

// The cut workflow (F6.12): cut /
// transfer / damage / scrap / return.
const cutForm = useForm({ length_m: "" });
const transferForm = useForm({ to_warehouse_id: "" });
const damageForm = useForm({ length_m: "" });
const scrapForm = useForm({ length_m: "" });
const returnForm = useForm({ length_m: "" });

type RollForm = {
    post: (url: string, options: { preserveScroll: boolean }) => void;
};

function postAction(action: string, form: RollForm): void {
    form.post(`/businesses/${props.business.id}/catalog/cable-rolls/${props.roll.id}/${action}`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <AppLayout>
        <h1>{{ props.roll.roll_code }}</h1>
        <p>{{ props.roll.product_name }} ({{ props.roll.product_sku }})</p>
        <p>
            {{ $t("catalog.remaining_length_m") }}: {{ props.roll.remaining_length_m }} /
            {{ props.roll.original_length_m }} م
        </p>
        <p>
            {{ $t("catalog.cost_per_meter") }}: {{ props.roll.cost_per_meter }} —
            {{ $t("catalog.total_cost") }}: {{ props.roll.total_cost }}
        </p>
        <p>{{ $t(`catalog.roll_status_${props.roll.status}`) }}</p>
        <p v-if="props.roll.barcode">{{ props.roll.barcode }}</p>
        <p>{{ props.roll.warehouse_name }}</p>
        <p v-if="props.roll.receipt_reference">{{ props.roll.receipt_reference }}</p>

        <div v-for="status in props.allowedTransitions" :key="status">
            <button type="button" @click="changeStatus(status)">
                {{ $t(`catalog.roll_status_${status}`) }}
            </button>
        </div>
        <div v-if="statusForm.errors.status">{{ statusForm.errors.status }}</div>

        <div v-if="props.canManageStock" class="flex flex-col gap-4">
            <form @submit.prevent="postAction('cut', cutForm)">
                <label>{{ $t("catalog.roll_cut") }}</label>
                <input v-model="cutForm.length_m" type="number" step="0.001" min="0.001" />
                <button type="submit">{{ $t("catalog.roll_cut") }}</button>
                <div v-if="cutForm.errors.length_m">{{ cutForm.errors.length_m }}</div>
            </form>
            <form @submit.prevent="postAction('transfer', transferForm)">
                <label>{{ $t("catalog.roll_transfer") }}</label>
                <select v-model="transferForm.to_warehouse_id">
                    <option
                        v-for="warehouse in props.warehouses"
                        :key="warehouse.id"
                        :value="warehouse.id"
                    >
                        {{ warehouse.name }}
                    </option>
                </select>
                <button type="submit">{{ $t("catalog.roll_transfer") }}</button>
                <div v-if="transferForm.errors.to_warehouse_id">
                    {{ transferForm.errors.to_warehouse_id }}
                </div>
            </form>
            <form @submit.prevent="postAction('damage', damageForm)">
                <label>{{ $t("catalog.roll_damage") }}</label>
                <input v-model="damageForm.length_m" type="number" step="0.001" min="0.001" />
                <button type="submit">{{ $t("catalog.roll_damage") }}</button>
                <div v-if="damageForm.errors.length_m">{{ damageForm.errors.length_m }}</div>
            </form>
            <form @submit.prevent="postAction('scrap', scrapForm)">
                <label>{{ $t("catalog.roll_scrap") }}</label>
                <input v-model="scrapForm.length_m" type="number" step="0.001" min="0.001" />
                <button type="submit">{{ $t("catalog.roll_scrap") }}</button>
                <div v-if="scrapForm.errors.length_m">{{ scrapForm.errors.length_m }}</div>
            </form>
            <form @submit.prevent="postAction('return', returnForm)">
                <label>{{ $t("catalog.roll_return") }}</label>
                <input v-model="returnForm.length_m" type="number" step="0.001" min="0.001" />
                <button type="submit">{{ $t("catalog.roll_return") }}</button>
                <div v-if="returnForm.errors.length_m">{{ returnForm.errors.length_m }}</div>
            </form>
        </div>

        <h2>{{ $t("catalog.roll_events") }}</h2>
        <ul>
            <li v-for="event in props.events" :key="event.id">
                {{ $t(`catalog.roll_event_${event.type}`) }}
                <span v-if="event.from_status">
                    — {{ event.from_status }} → {{ event.to_status }}
                </span>
                <span v-if="event.length_m"> — {{ event.length_m }} م </span>
                — {{ event.created_at }}
            </li>
        </ul>
    </AppLayout>
</template>
