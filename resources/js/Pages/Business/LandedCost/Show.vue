<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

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
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div
                class="flex flex-wrap items-start justify-between gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <div>
                    <h1 class="text-2xl font-bold">{{ props.document.document_number }}</h1>
                    <p class="mt-1 text-sm text-slate-500">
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
                <div class="flex flex-wrap gap-2">
                    <button
                        v-if="props.document.status === 'draft'"
                        type="button"
                        :disabled="postForm.processing"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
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
                        class="rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50 disabled:opacity-50"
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
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("landed_cost.back") }}
                    </Link>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("landed_cost.components") }}</h2>
                <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("landed_cost.component_type") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("landed_cost.description") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("landed_cost.amount") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(component, index) in props.document.components"
                                :key="index"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">
                                    {{ $t(`landed_cost.${component.component_type}`) }}
                                </td>
                                <td class="px-4 py-2">{{ component.description ?? "—" }}</td>
                                <td class="px-4 py-2">
                                    {{ component.amount }} {{ props.baseCurrency }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div
                v-if="props.document.allocations.length > 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">{{ $t("landed_cost.allocations") }}</h2>
                <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("landed_cost.receipt") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("landed_cost.product") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("landed_cost.received_quantity") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("landed_cost.remaining_quantity") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("landed_cost.sold_quantity") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("landed_cost.basis_value") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("landed_cost.allocated_amount") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("landed_cost.inventory_amount") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("landed_cost.cogs_amount") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(allocation, index) in props.document.allocations"
                                :key="index"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">{{ allocation.receipt_number }}</td>
                                <td class="px-4 py-2">{{ allocation.product_name }}</td>
                                <td class="px-4 py-2">{{ allocation.received_quantity }}</td>
                                <td class="px-4 py-2">{{ allocation.remaining_quantity }}</td>
                                <td class="px-4 py-2">{{ allocation.sold_quantity }}</td>
                                <td class="px-4 py-2">{{ allocation.basis_value }}</td>
                                <td class="px-4 py-2">{{ allocation.allocated_amount }}</td>
                                <td class="px-4 py-2">{{ allocation.inventory_amount }}</td>
                                <td class="px-4 py-2">{{ allocation.cogs_amount }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div
                v-if="props.journals.length > 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">{{ $t("landed_cost.journals") }}</h2>
                <ul class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="journal in props.journals"
                        :key="journal.id"
                        class="rounded-lg bg-slate-50 px-3 py-2 font-medium"
                    >
                        <Link
                            :href="`/businesses/${props.business.id}/accounting/journal-entries/${journal.id}`"
                            class="text-cyan-700 hover:underline"
                        >
                            {{ journal.document_number }}
                        </Link>
                        <span class="text-slate-500"> ({{ journal.source_type }})</span>
                    </li>
                </ul>
            </div>
        </div>
    </AppLayout>
</template>
