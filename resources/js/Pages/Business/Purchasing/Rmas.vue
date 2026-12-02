<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";

// Supplier RMA index (F7.7): the open
// RMAs with their age in days (since
// logging) and a per-supplier summary
// block (open / replaced / credited /
// repaired / rejected counts).
const props = defineProps<{
    business: { id: number; name: string };
    rmas: {
        id: number;
        document_number: string;
        status: string;
        supplier: { id: number; name: string } | null;
        warehouse: { id: number; name: string } | null;
        created_at: string;
        logged_at: string | null;
        age_days: number | null;
        total_amount: string;
    }[];
    summary: { supplier_id: number; status: string; count: number }[];
    suppliers: { id: number; name: string }[];
    canManage: boolean;
}>();

function supplierName(id: number): string {
    return props.suppliers.find((supplier) => supplier.id === id)?.name ?? "—";
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-5xl flex-col gap-6">
            <div class="flex items-center justify-between">
                <h1 class="text-2xl font-bold">{{ $t("purchasing.rmas") }}</h1>
                <a
                    v-if="props.canManage"
                    :href="`/businesses/${props.business.id}/purchasing/rmas/create`"
                    class="rounded bg-cyan-700 px-3 py-2 text-white"
                >
                    {{ $t("purchasing.create_rma") }}
                </a>
            </div>

            <div v-if="props.summary.length > 0" class="rounded border p-3">
                <p class="font-bold">{{ $t("purchasing.rmas") }}</p>
                <ul>
                    <li v-for="row in props.summary" :key="`${row.supplier_id}-${row.status}`">
                        {{ supplierName(row.supplier_id) }} — {{ $t(`purchasing.${row.status}`) }}:
                        {{ row.count }}
                    </li>
                </ul>
            </div>

            <table class="w-full border">
                <thead>
                    <tr class="bg-slate-100">
                        <th class="border p-2 text-start">
                            {{ $t("purchasing.document_number") }}
                        </th>
                        <th class="border p-2 text-start">{{ $t("purchasing.supplier") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.status") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.age_days") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.total_amount") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="rma in props.rmas" :key="rma.id">
                        <td class="border p-2">
                            <a
                                :href="`/businesses/${props.business.id}/purchasing/rmas/${rma.id}`"
                                class="text-cyan-700 underline"
                            >
                                {{ rma.document_number }}
                            </a>
                        </td>
                        <td class="border p-2">{{ rma.supplier?.name ?? "—" }}</td>
                        <td class="border p-2">{{ $t(`purchasing.${rma.status}`) }}</td>
                        <td class="border p-2">{{ rma.age_days ?? "—" }}</td>
                        <td class="border p-2">{{ rma.total_amount }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
