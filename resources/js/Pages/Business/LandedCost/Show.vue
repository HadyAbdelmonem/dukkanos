<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";

interface Allocation {
    receipt_number: string;
    product_name: string;
    received_quantity: string;
    remaining_quantity: string;
    sold_quantity: string;
    basis_value: string;
    allocated_amount: string;
    inventory_amount: string;
    cogs_amount: string;
}

interface Component {
    component_type: string;
    amount: string;
    description: string | null;
}

interface Journal {
    id: number;
    source_type: string;
    document_number: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    baseCurrency: string;
    document: {
        id: number;
        document_number: string;
        supplier_name: string;
        allocation_method: string;
        total_amount: string;
        status: string;
        posted_at: string | null;
        notes: string | null;
        components: Component[];
        allocations: Allocation[];
    };
    journals: Journal[];
}>();

const postForm = useForm({});
const cancelForm = useForm({});
</script>

<template>
    <div class="space-y-6 p-6">
        <div class="flex items-start justify-between">
            <div>
                <h1 class="text-2xl font-bold">{{ props.document.document_number }}</h1>
                <p class="text-sm text-slate-500">
                    {{ props.document.supplier_name }} —
                    {{ $t(`landed_cost.${props.document.allocation_method}`) }} —
                    {{ $t(`landed_cost.${props.document.status}`) }}
                </p>
                <p class="mt-1 text-sm">
                    {{ $t("landed_cost.total") }}:
                    <strong>{{ props.document.total_amount }} {{ props.baseCurrency }}</strong>
                </p>
                <p v-if="props.document.notes" class="mt-1 text-sm text-slate-500">
                    {{ props.document.notes }}
                </p>
            </div>
            <div class="flex gap-2">
                <button
                    v-if="props.document.status === 'draft'"
                    type="button"
                    :disabled="postForm.processing"
                    class="rounded bg-slate-900 px-3 py-2 text-sm text-white disabled:opacity-50"
                    @click="
                        postForm.post(
                            `/businesses/${props.business.id}/landed-cost/${props.document.id}/post`,
                        )
                    "
                >
                    {{ $t("landed_cost.post") }}
                </button>
                <button
                    v-if="props.document.status === 'posted'"
                    type="button"
                    :disabled="cancelForm.processing"
                    class="rounded border border-red-700 px-3 py-2 text-sm text-red-700 disabled:opacity-50"
                    @click="
                        cancelForm.patch(
                            `/businesses/${props.business.id}/landed-cost/${props.document.id}/cancel`,
                        )
                    "
                >
                    {{ $t("landed_cost.cancel") }}
                </button>
                <Link
                    :href="`/businesses/${props.business.id}/landed-cost`"
                    class="rounded border px-3 py-2 text-sm"
                >
                    {{ $t("landed_cost.back") }}
                </Link>
            </div>
        </div>

        <div class="rounded border p-4">
            <h2 class="mb-2 font-semibold">{{ $t("landed_cost.components") }}</h2>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-start text-slate-500">
                        <th class="py-1 text-start">{{ $t("landed_cost.component_type") }}</th>
                        <th class="py-1 text-start">{{ $t("landed_cost.description") }}</th>
                        <th class="py-1 text-start">{{ $t("landed_cost.amount") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="(component, index) in props.document.components"
                        :key="index"
                        class="border-t"
                    >
                        <td class="py-2">{{ $t(`landed_cost.${component.component_type}`) }}</td>
                        <td class="py-2">{{ component.description ?? "—" }}</td>
                        <td class="py-2">{{ component.amount }} {{ props.baseCurrency }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-if="props.document.allocations.length > 0" class="rounded border p-4">
            <h2 class="mb-2 font-semibold">{{ $t("landed_cost.allocations") }}</h2>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-start text-slate-500">
                        <th class="py-1 text-start">{{ $t("landed_cost.receipt") }}</th>
                        <th class="py-1 text-start">{{ $t("landed_cost.product") }}</th>
                        <th class="py-1 text-start">{{ $t("landed_cost.received_quantity") }}</th>
                        <th class="py-1 text-start">{{ $t("landed_cost.remaining_quantity") }}</th>
                        <th class="py-1 text-start">{{ $t("landed_cost.sold_quantity") }}</th>
                        <th class="py-1 text-start">{{ $t("landed_cost.basis_value") }}</th>
                        <th class="py-1 text-start">{{ $t("landed_cost.allocated_amount") }}</th>
                        <th class="py-1 text-start">{{ $t("landed_cost.inventory_amount") }}</th>
                        <th class="py-1 text-start">{{ $t("landed_cost.cogs_amount") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="(allocation, index) in props.document.allocations"
                        :key="index"
                        class="border-t"
                    >
                        <td class="py-2">{{ allocation.receipt_number }}</td>
                        <td class="py-2">{{ allocation.product_name }}</td>
                        <td class="py-2">{{ allocation.received_quantity }}</td>
                        <td class="py-2">{{ allocation.remaining_quantity }}</td>
                        <td class="py-2">{{ allocation.sold_quantity }}</td>
                        <td class="py-2">{{ allocation.basis_value }}</td>
                        <td class="py-2">{{ allocation.allocated_amount }}</td>
                        <td class="py-2">{{ allocation.inventory_amount }}</td>
                        <td class="py-2">{{ allocation.cogs_amount }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-if="props.journals.length > 0" class="rounded border p-4">
            <h2 class="mb-2 font-semibold">{{ $t("landed_cost.journals") }}</h2>
            <ul class="space-y-1 text-sm">
                <li v-for="journal in props.journals" :key="journal.id">
                    <Link
                        :href="`/businesses/${props.business.id}/accounting/journal-entries/${journal.id}`"
                        class="text-sky-700"
                    >
                        {{ journal.document_number }}
                    </Link>
                    <span class="text-slate-500"> ({{ journal.source_type }})</span>
                </li>
            </ul>
        </div>
    </div>
</template>
