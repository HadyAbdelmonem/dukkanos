<script setup lang="ts">
import { computed } from "vue";
import { Link, useForm } from "@inertiajs/vue3";

interface ReceiptLine {
    id: number;
    product_name: string;
    base_quantity: string;
    unit_cost: string;
}

interface Receipt {
    id: number;
    document_number: string;
    invoice_number: string | null;
    currency: string;
    received_at: string | null;
    lines: ReceiptLine[];
}

interface Supplier {
    id: number;
    name: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    baseCurrency: string;
    suppliers: Supplier[];
    receipts: Receipt[];
    methods: string[];
    componentTypes: string[];
}>();

const form = useForm({
    supplier_id: "" as string | number,
    allocation_method: props.methods[0] ?? "by_value",
    notes: "",
    components: [{ component_type: "freight", amount: "", description: "" }],
    receipt_ids: [] as number[],
});

const total = computed(() =>
    form.components.reduce((sum, component) => sum + (Number(component.amount) || 0), 0),
);

function addComponent(): void {
    form.components.push({ component_type: "other", amount: "", description: "" });
}

function removeComponent(index: number): void {
    if (form.components.length > 1) {
        form.components.splice(index, 1);
    }
}

function toggleReceipt(id: number): void {
    const index = form.receipt_ids.indexOf(id);
    if (index >= 0) {
        form.receipt_ids.splice(index, 1);
    } else {
        form.receipt_ids.push(id);
    }
}
</script>

<template>
    <div class="space-y-6 p-6">
        <div>
            <h1 class="text-2xl font-bold">{{ $t("landed_cost.create") }}</h1>
            <p class="text-sm text-slate-500">{{ $t("landed_cost.subtitle") }}</p>
        </div>

        <form
            class="space-y-6"
            @submit.prevent="form.post(`/businesses/${props.business.id}/landed-cost`)"
        >
            <div class="grid gap-4 rounded border p-4 md:grid-cols-2">
                <label class="text-sm">
                    <span class="block text-slate-500">{{ $t("landed_cost.supplier") }}</span>
                    <select v-model="form.supplier_id" class="w-full rounded border px-2 py-1">
                        <option value="" disabled>{{ $t("landed_cost.supplier") }}</option>
                        <option
                            v-for="supplier in props.suppliers"
                            :key="supplier.id"
                            :value="supplier.id"
                        >
                            {{ supplier.name }}
                        </option>
                    </select>
                </label>
                <label class="text-sm">
                    <span class="block text-slate-500">{{
                        $t("landed_cost.allocation_method")
                    }}</span>
                    <select
                        v-model="form.allocation_method"
                        class="w-full rounded border px-2 py-1"
                    >
                        <option v-for="method in props.methods" :key="method" :value="method">
                            {{ $t(`landed_cost.${method}`) }}
                        </option>
                    </select>
                </label>
                <label class="text-sm md:col-span-2">
                    <span class="block text-slate-500">{{ $t("landed_cost.notes") }}</span>
                    <input
                        v-model="form.notes"
                        type="text"
                        class="w-full rounded border px-2 py-1"
                    />
                </label>
            </div>

            <div class="rounded border p-4">
                <h2 class="mb-2 font-semibold">{{ $t("landed_cost.components") }}</h2>
                <div
                    v-for="(component, index) in form.components"
                    :key="index"
                    class="mb-3 grid gap-3 md:grid-cols-4"
                >
                    <label class="text-sm">
                        <span class="block text-slate-500">{{
                            $t("landed_cost.component_type")
                        }}</span>
                        <select
                            v-model="component.component_type"
                            class="w-full rounded border px-2 py-1"
                        >
                            <option v-for="type in props.componentTypes" :key="type" :value="type">
                                {{ $t(`landed_cost.${type}`) }}
                            </option>
                        </select>
                    </label>
                    <label class="text-sm">
                        <span class="block text-slate-500"
                            >{{ $t("landed_cost.amount") }} ({{ props.baseCurrency }})</span
                        >
                        <input
                            v-model="component.amount"
                            type="number"
                            min="0"
                            step="0.0001"
                            class="w-full rounded border px-2 py-1"
                        />
                    </label>
                    <label class="text-sm">
                        <span class="block text-slate-500">{{
                            $t("landed_cost.description")
                        }}</span>
                        <input
                            v-model="component.description"
                            type="text"
                            class="w-full rounded border px-2 py-1"
                        />
                    </label>
                    <button
                        type="button"
                        class="self-end text-sm text-red-700"
                        @click="removeComponent(index)"
                    >
                        ✕
                    </button>
                </div>
                <button type="button" class="text-sm text-sky-700" @click="addComponent">
                    {{ $t("landed_cost.add_component") }}
                </button>
                <p class="mt-2 text-sm">
                    {{ $t("landed_cost.total") }}:
                    <strong>{{ total.toFixed(4) }} {{ props.baseCurrency }}</strong>
                </p>
                <p v-if="form.errors.components" class="mt-1 text-sm text-red-700">
                    {{ form.errors.components }}
                </p>
            </div>

            <div class="rounded border p-4">
                <h2 class="mb-2 font-semibold">{{ $t("landed_cost.receipts") }}</h2>
                <p v-if="props.receipts.length === 0" class="text-sm text-slate-500">
                    {{ $t("landed_cost.select_receipts") }}
                </p>
                <div
                    v-for="receipt in props.receipts"
                    :key="receipt.id"
                    class="mb-3 rounded border p-3"
                >
                    <label class="flex items-center gap-2 text-sm font-semibold">
                        <input
                            type="checkbox"
                            :checked="form.receipt_ids.includes(receipt.id)"
                            @change="toggleReceipt(receipt.id)"
                        />
                        {{ receipt.document_number }}
                        <span v-if="receipt.invoice_number" class="font-normal text-slate-500">
                            ({{ receipt.invoice_number }} — {{ receipt.currency }})
                        </span>
                    </label>
                    <ul class="mt-1 list-disc ps-6 text-sm text-slate-600">
                        <li v-for="line in receipt.lines" :key="line.id">
                            {{ line.product_name }} — {{ line.base_quantity }}
                        </li>
                    </ul>
                </div>
                <p v-if="form.errors.receipt_ids" class="mt-1 text-sm text-red-700">
                    {{ form.errors.receipt_ids }}
                </p>
            </div>

            <div class="flex gap-3">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded bg-slate-900 px-4 py-2 text-sm text-white disabled:opacity-50"
                >
                    {{ $t("landed_cost.create") }}
                </button>
                <Link
                    :href="`/businesses/${props.business.id}/landed-cost`"
                    class="rounded border px-4 py-2 text-sm"
                >
                    {{ $t("landed_cost.back") }}
                </Link>
            </div>
        </form>
    </div>
</template>
