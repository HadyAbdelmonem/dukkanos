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
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("purchasing.returns") }}</h1>
                <a
                    v-if="props.canManage"
                    :href="`/businesses/${props.business.id}/purchasing/returns/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("purchasing.new_return") }}
                </a>
            </div>

            <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.document_number") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.supplier") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.invoice") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.disposition") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.status") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.total") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="purchaseReturn in props.returns.data"
                            :key="purchaseReturn.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">
                                <a
                                    :href="`/businesses/${props.business.id}/purchasing/returns/${purchaseReturn.id}`"
                                    class="text-cyan-700 underline"
                                >
                                    {{ purchaseReturn.document_number }}
                                </a>
                            </td>
                            <td class="px-4 py-2">{{ purchaseReturn.supplier?.name }}</td>
                            <td class="px-4 py-2">
                                {{ purchaseReturn.invoice?.document_number }}
                            </td>
                            <td class="px-4 py-2">
                                {{ $t(`purchasing.disposition_${purchaseReturn.disposition}`) }}
                            </td>
                            <td class="px-4 py-2">
                                <span
                                    class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                                >
                                    {{ $t(`purchasing.${purchaseReturn.status}`) }}
                                </span>
                            </td>
                            <td class="px-4 py-2">{{ purchaseReturn.total_amount }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
