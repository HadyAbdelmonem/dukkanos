<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";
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
        supplier_name: string | null;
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
    canChangeStatus: boolean;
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
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ props.roll.roll_code }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ props.roll.product_name }} ({{ props.roll.product_sku }})
                </p>
                <p class="mt-2 text-sm">
                    {{ $t("catalog.remaining_length_m") }}: {{ props.roll.remaining_length_m }} /
                    {{ props.roll.original_length_m }} م
                </p>
                <p class="mt-1 text-sm">
                    {{ $t("catalog.cost_per_meter") }}: {{ props.roll.cost_per_meter }} —
                    {{ $t("catalog.total_cost") }}: {{ props.roll.total_cost }}
                </p>
                <p class="mt-1 text-sm">{{ $t(`catalog.roll_status_${props.roll.status}`) }}</p>
                <p v-if="props.roll.barcode" class="mt-1 text-sm text-slate-500">
                    {{ props.roll.barcode }}
                </p>
                <p class="mt-1 text-sm text-slate-500">{{ props.roll.warehouse_name }}</p>
                <p v-if="props.roll.supplier_name" class="mt-1 text-sm text-slate-500">
                    {{ $t("catalog.supplier") }}: {{ props.roll.supplier_name }}
                </p>
                <Link
                    :href="`/businesses/${props.business.id}/catalog/labels/print?roll_id=${props.roll.id}`"
                    class="mt-2 inline-block rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("catalog.label_print") }}
                </Link>
                <p v-if="props.roll.receipt_reference" class="mt-1 text-sm text-slate-500">
                    {{ props.roll.receipt_reference }}
                </p>
            </div>

            <div v-if="props.canChangeStatus" class="flex flex-wrap gap-2">
                <div v-for="status in props.allowedTransitions" :key="status">
                    <button
                        type="button"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="changeStatus(status)"
                    >
                        {{ $t(`catalog.roll_status_${status}`) }}
                    </button>
                </div>
            </div>
            <p v-if="statusForm.errors.status" class="text-sm text-red-600">
                {{ statusForm.errors.status }}
            </p>

            <div v-if="props.canManageStock" class="flex flex-col gap-4">
                <form
                    class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                    @submit.prevent="postAction('cut', cutForm)"
                >
                    <label for="cut_length_m" class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.roll_cut") }}
                    </label>
                    <div class="flex gap-2">
                        <input
                            id="cut_length_m"
                            v-model="cutForm.length_m"
                            type="number"
                            step="0.001"
                            min="0.001"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <button
                            type="submit"
                            class="shrink-0 self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                        >
                            {{ $t("catalog.roll_cut") }}
                        </button>
                    </div>
                    <p v-if="cutForm.errors.length_m" class="text-sm text-red-600">
                        {{ cutForm.errors.length_m }}
                    </p>
                </form>
                <form
                    class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                    @submit.prevent="postAction('transfer', transferForm)"
                >
                    <label
                        for="transfer_warehouse"
                        class="block text-sm font-medium text-slate-700"
                    >
                        {{ $t("catalog.roll_transfer") }}
                    </label>
                    <div class="flex gap-2">
                        <select
                            id="transfer_warehouse"
                            v-model="transferForm.to_warehouse_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option
                                v-for="warehouse in props.warehouses"
                                :key="warehouse.id"
                                :value="warehouse.id"
                            >
                                {{ warehouse.name }}
                            </option>
                        </select>
                        <button
                            type="submit"
                            class="shrink-0 self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                        >
                            {{ $t("catalog.roll_transfer") }}
                        </button>
                    </div>
                    <p v-if="transferForm.errors.to_warehouse_id" class="text-sm text-red-600">
                        {{ transferForm.errors.to_warehouse_id }}
                    </p>
                </form>
                <form
                    class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                    @submit.prevent="postAction('damage', damageForm)"
                >
                    <label for="damage_length_m" class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.roll_damage") }}
                    </label>
                    <div class="flex gap-2">
                        <input
                            id="damage_length_m"
                            v-model="damageForm.length_m"
                            type="number"
                            step="0.001"
                            min="0.001"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <button
                            type="submit"
                            class="shrink-0 self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                        >
                            {{ $t("catalog.roll_damage") }}
                        </button>
                    </div>
                    <p v-if="damageForm.errors.length_m" class="text-sm text-red-600">
                        {{ damageForm.errors.length_m }}
                    </p>
                </form>
                <form
                    class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                    @submit.prevent="postAction('scrap', scrapForm)"
                >
                    <label for="scrap_length_m" class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.roll_scrap") }}
                    </label>
                    <div class="flex gap-2">
                        <input
                            id="scrap_length_m"
                            v-model="scrapForm.length_m"
                            type="number"
                            step="0.001"
                            min="0.001"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <button
                            type="submit"
                            class="shrink-0 self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                        >
                            {{ $t("catalog.roll_scrap") }}
                        </button>
                    </div>
                    <p v-if="scrapForm.errors.length_m" class="text-sm text-red-600">
                        {{ scrapForm.errors.length_m }}
                    </p>
                </form>
                <form
                    class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                    @submit.prevent="postAction('return', returnForm)"
                >
                    <label for="return_length_m" class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.roll_return") }}
                    </label>
                    <div class="flex gap-2">
                        <input
                            id="return_length_m"
                            v-model="returnForm.length_m"
                            type="number"
                            step="0.001"
                            min="0.001"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <button
                            type="submit"
                            class="shrink-0 self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                        >
                            {{ $t("catalog.roll_return") }}
                        </button>
                    </div>
                    <p v-if="returnForm.errors.length_m" class="text-sm text-red-600">
                        {{ returnForm.errors.length_m }}
                    </p>
                </form>
            </div>

            <h2 class="text-base font-semibold">{{ $t("catalog.roll_events") }}</h2>
            <ul class="flex flex-col gap-3">
                <li
                    v-for="event in props.events"
                    :key="event.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >
                    {{ $t(`catalog.roll_event_${event.type}`) }}
                    <span v-if="event.from_status && event.to_status">
                        —
                        <span
                            class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                        >
                            {{ $t(`catalog.roll_status_${event.from_status}`) }}
                        </span>
                        →
                        <span
                            class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800"
                        >
                            {{ $t(`catalog.roll_status_${event.to_status}`) }}
                        </span>
                    </span>
                    <span v-if="event.length_m"> — {{ event.length_m }} م </span>
                    — {{ $datetime(event.created_at) }}
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
