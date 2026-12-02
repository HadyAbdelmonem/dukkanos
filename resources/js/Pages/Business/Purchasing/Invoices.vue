<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";

// Purchase invoices index (F7.1): supplier
// and status filters, paginated list.
const props = defineProps<{
    business: { id: number; name: string };
    invoices: {
        data: {
            id: number;
            document_number: string;
            status: string;
            total_amount: string;
            supplier: { id: number; name: string } | null;
            created_at: string;
        }[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    suppliers: { id: number; name: string }[];
    canManage: boolean;
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-4xl flex-col gap-6">
            <div class="flex items-center justify-between">
                <h1 class="text-2xl font-bold">{{ $t("purchasing.title") }}</h1>
                <a
                    v-if="props.canManage"
                    :href="`/businesses/${props.business.id}/purchasing/invoices/create`"
                    class="rounded bg-cyan-700 px-4 py-2 text-white"
                >
                    {{ $t("purchasing.create") }}
                </a>
            </div>

            <table class="w-full border">
                <thead>
                    <tr class="bg-slate-100">
                        <th class="border p-2 text-start">
                            {{ $t("purchasing.document_number") }}
                        </th>
                        <th class="border p-2 text-start">{{ $t("purchasing.supplier") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.status") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.total_amount") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="invoice in props.invoices.data" :key="invoice.id">
                        <td class="border p-2">
                            <a
                                :href="`/businesses/${props.business.id}/purchasing/invoices/${invoice.id}`"
                                class="text-cyan-700 underline"
                            >
                                {{ invoice.document_number }}
                            </a>
                        </td>
                        <td class="border p-2">{{ invoice.supplier?.name }}</td>
                        <td class="border p-2">{{ $t(`purchasing.${invoice.status}`) }}</td>
                        <td class="border p-2">{{ invoice.total_amount }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
