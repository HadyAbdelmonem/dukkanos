<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";

// Purchase receipts index (F7.3): status
// filter, paginated list.
const props = defineProps<{
    business: { id: number; name: string };
    receipts: {
        data: {
            id: number;
            document_number: string;
            status: string;
            order: { id: number; document_number: string } | null;
            received_at: string;
        }[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    canManage: boolean;
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-4xl flex-col gap-6">
            <div class="flex items-center justify-between">
                <h1 class="text-2xl font-bold">{{ $t("purchasing.receipts") }}</h1>
            </div>

            <table class="w-full border">
                <thead>
                    <tr class="bg-slate-100">
                        <th class="border p-2 text-start">
                            {{ $t("purchasing.document_number") }}
                        </th>
                        <th class="border p-2 text-start">{{ $t("purchasing.order") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.status") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="receipt in props.receipts.data" :key="receipt.id">
                        <td class="border p-2">
                            <a
                                :href="`/businesses/${props.business.id}/purchasing/receipts/${receipt.id}`"
                                class="text-cyan-700 underline"
                            >
                                {{ receipt.document_number }}
                            </a>
                        </td>
                        <td class="border p-2">{{ receipt.order?.document_number }}</td>
                        <td class="border p-2">{{ $t(`purchasing.${receipt.status}`) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
