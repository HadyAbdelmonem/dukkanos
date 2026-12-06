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
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("purchasing.title") }}</h1>
                <a
                    v-if="props.canManage"
                    :href="`/businesses/${props.business.id}/purchasing/invoices/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("purchasing.create") }}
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
                                {{ $t("purchasing.status") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.total_amount") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="invoice in props.invoices.data"
                            :key="invoice.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">
                                <a
                                    :href="`/businesses/${props.business.id}/purchasing/invoices/${invoice.id}`"
                                    class="text-cyan-700 underline"
                                >
                                    {{ invoice.document_number }}
                                </a>
                            </td>
                            <td class="px-4 py-2">{{ invoice.supplier?.name }}</td>
                            <td class="px-4 py-2">
                                <span
                                    class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                                >
                                    {{ $t(`purchasing.${invoice.status}`) }}
                                </span>
                            </td>
                            <td class="px-4 py-2">{{ invoice.total_amount }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
