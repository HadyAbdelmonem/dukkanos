<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";

// Purchase returns index (F7.5): status
// filter, paginated list.
const props = defineProps<{
    business: { id: number; name: string };
    returns: {
        data: {
            id: number;
            document_number: string;
            status: string;
            disposition: string;
            total_amount: string;
            supplier: { id: number; name: string } | null;
            invoice: { id: number; document_number: string } | null;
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
                <h1 class="text-2xl font-bold">{{ $t("purchasing.returns") }}</h1>
                <a
                    v-if="props.canManage"
                    :href="`/businesses/${props.business.id}/purchasing/returns/create`"
                    class="rounded bg-cyan-700 px-3 py-2 text-white"
                >
                    {{ $t("purchasing.new_return") }}
                </a>
            </div>

            <table class="w-full border">
                <thead>
                    <tr class="bg-slate-100">
                        <th class="border p-2 text-start">
                            {{ $t("purchasing.document_number") }}
                        </th>
                        <th class="border p-2 text-start">{{ $t("purchasing.supplier") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.invoice") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.disposition") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.status") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.total") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="purchaseReturn in props.returns.data" :key="purchaseReturn.id">
                        <td class="border p-2">
                            <a
                                :href="`/businesses/${props.business.id}/purchasing/returns/${purchaseReturn.id}`"
                                class="text-cyan-700 underline"
                            >
                                {{ purchaseReturn.document_number }}
                            </a>
                        </td>
                        <td class="border p-2">{{ purchaseReturn.supplier?.name }}</td>
                        <td class="border p-2">{{ purchaseReturn.invoice?.document_number }}</td>
                        <td class="border p-2">
                            {{ $t(`purchasing.disposition_${purchaseReturn.disposition}`) }}
                        </td>
                        <td class="border p-2">{{ $t(`purchasing.${purchaseReturn.status}`) }}</td>
                        <td class="border p-2">{{ purchaseReturn.total_amount }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
