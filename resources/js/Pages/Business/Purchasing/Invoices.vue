<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";
import { money } from "../../../utils/format";
import { usePage } from "@inertiajs/vue3";
import ListFilters from "../../../Components/ListFilters.vue";
import Pagination from "../../../Components/Pagination.vue";

const locale = (usePage().props.locale as string) ?? "ar";

// Purchase invoices index (F7.1): supplier
// and status filters, paginated list. The
// date filters are a plain GET form, like
// the sales invoices list; the server
// re-applies them inside the business
// scope. The filters prop arrives with
// the backend date-filter work — until
// then the inputs simply start empty.
const props = defineProps<{
    business: { id: number; name: string };
    invoices: {
        data: {
            id: number;
            document_number: string;
            supplier_invoice_number: string | null;
            due_date: string | null;
            status: string;
            total_amount: string;
            outstanding_amount: string;
            supplier: { id: number; name: string } | null;
            created_at: string;
        }[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    suppliers: { id: number; name: string }[];
    canManage: boolean;
    filters: {
        supplier_id: string | null;
        status: string | null;
        date_from: string | null;
        date_to: string | null;
        search: string | null;
    };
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

            <ListFilters
                :filters="props.filters"
                :suppliers="props.suppliers"
                :suppliers-url="`/businesses/${props.business.id}/purchasing/invoices/supplier-lookup`"
                :statuses="['draft', 'posted', 'cancelled_by_reversal']"
                status-prefix="purchasing"
                lang-prefix="purchasing"
                :clear-href="`/businesses/${props.business.id}/purchasing/invoices`"
            />

            <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.document_number") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.supplier_invoice_number") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.supplier") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.due_date") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.status") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.date") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.total_amount") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.outstanding") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="props.invoices.data.length === 0">
                            <td colspan="8" class="px-4 py-6 text-center text-slate-500">
                                {{ $t("purchasing.no_results") }}
                            </td>
                        </tr>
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
                            <td class="px-4 py-2">{{ invoice.supplier_invoice_number ?? "—" }}</td>
                            <td class="px-4 py-2">{{ invoice.supplier?.name }}</td>
                            <td class="px-4 py-2">{{ $date(invoice.due_date ?? "—") }}</td>
                            <td class="px-4 py-2">
                                <span
                                    class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                                >
                                    {{ $t(`purchasing.${invoice.status}`) }}
                                </span>
                            </td>
                            <td class="px-4 py-2">{{ $datetime(invoice.created_at) }}</td>
                            <td class="px-4 py-2">
                                {{ money(invoice.total_amount, "EGP", locale) }}
                            </td>
                            <td class="px-4 py-2">
                                {{ money(invoice.outstanding_amount, "EGP", locale) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Pagination :links="props.invoices.links" />
        </div>
    </AppLayout>
</template>
