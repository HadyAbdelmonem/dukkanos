<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";

// Quotations index (F8.7): filters
// (document number, salesperson, branch,
// date range, status) with the version,
// validity, salesperson, notes and date
// columns. The filters are a plain GET
// form; the server re-applies them inside
// the business scope (after the lazy
// expiry pass).
const props = defineProps<{
    business: { id: number; name: string };
    quotations: {
        data: {
            id: number;
            document_number: string;
            status: string;
            version: number;
            valid_until: string | null;
            total_amount: string;
            notes: string | null;
            customer: { id: number; name: string; code: string } | null;
            salesperson: { id: number; name: string } | null;
            branch: { id: number; name_ar: string } | null;
            created_at: string;
        }[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    filters: {
        q: string | null;
        customer_id: string | null;
        status: string | null;
        salesperson_id: string | null;
        branch_id: string | null;
        date_from: string | null;
        date_to: string | null;
    };
    branches: { id: number; name_ar: string }[];
    salespeople: { id: number; name: string }[];
    canManage: boolean;
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-6xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("sales.quotations") }}</h1>
                <div class="flex flex-wrap gap-2">
                    <a
                        v-if="props.canManage"
                        :href="`/businesses/${props.business.id}/sales/quotations/create`"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        {{ $t("sales.create") }}
                    </a>
                    <a
                        :href="`/businesses/${props.business.id}/sales/invoices`"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("sales.invoices") }}
                    </a>
                </div>
            </div>

            <form
                method="get"
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.document_number") }}
                    <input
                        type="text"
                        name="q"
                        :value="props.filters.q ?? ''"
                        :placeholder="$t('sales.search_document')"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.salesperson") }}
                    <select
                        name="salesperson_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("sales.all") }}</option>
                        <option
                            v-for="person in props.salespeople"
                            :key="person.id"
                            :value="person.id"
                            :selected="String(person.id) === props.filters.salesperson_id"
                        >
                            {{ person.name }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.branch") }}
                    <select
                        name="branch_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("sales.all") }}</option>
                        <option
                            v-for="branch in props.branches"
                            :key="branch.id"
                            :value="branch.id"
                            :selected="String(branch.id) === props.filters.branch_id"
                        >
                            {{ branch.name_ar }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.status") }}
                    <select
                        name="status"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("sales.all") }}</option>
                        <option value="draft" :selected="props.filters.status === 'draft'">
                            {{ $t("sales.draft") }}
                        </option>
                        <option value="sent" :selected="props.filters.status === 'sent'">
                            {{ $t("sales.sent") }}
                        </option>
                        <option value="accepted" :selected="props.filters.status === 'accepted'">
                            {{ $t("sales.accepted") }}
                        </option>
                        <option value="expired" :selected="props.filters.status === 'expired'">
                            {{ $t("sales.expired") }}
                        </option>
                        <option value="rejected" :selected="props.filters.status === 'rejected'">
                            {{ $t("sales.rejected") }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.from") }}
                    <input
                        type="date"
                        name="date_from"
                        :value="props.filters.date_from ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.to") }}
                    <input
                        type="date"
                        name="date_to"
                        :value="props.filters.date_to ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("sales.filters") }}
                </button>
            </form>

            <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.document_number") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.customer") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.salesperson") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.branch") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.status") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.quotation_version") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.quotation_valid_until") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.total") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.notes") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("sales.created_at") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="quotation in props.quotations.data"
                            :key="quotation.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">
                                <a
                                    :href="`/businesses/${props.business.id}/sales/quotations/${quotation.id}`"
                                    class="text-cyan-700 underline"
                                >
                                    {{ quotation.document_number }}
                                </a>
                                <a
                                    v-if="
                                        props.canManage &&
                                        (quotation.status === 'draft' ||
                                            quotation.status === 'sent')
                                    "
                                    :href="`/businesses/${props.business.id}/sales/quotations/${quotation.id}/edit`"
                                    class="ms-2 text-sm text-cyan-700 underline"
                                >
                                    {{ $t("sales.edit") }}
                                </a>
                            </td>
                            <td class="px-4 py-2">{{ quotation.customer?.name }}</td>
                            <td class="px-4 py-2">{{ quotation.salesperson?.name ?? "—" }}</td>
                            <td class="px-4 py-2">{{ quotation.branch?.name_ar ?? "—" }}</td>
                            <td class="px-4 py-2">{{ $t(`sales.${quotation.status}`) }}</td>
                            <td class="px-4 py-2">{{ quotation.version }}</td>
                            <td class="px-4 py-2">{{ quotation.valid_until ?? "—" }}</td>
                            <td class="px-4 py-2">{{ quotation.total_amount }}</td>
                            <td class="max-w-40 truncate px-4 py-2" :title="quotation.notes ?? ''">
                                {{ quotation.notes ?? "—" }}
                            </td>
                            <td class="px-4 py-2">{{ quotation.created_at }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="flex flex-wrap gap-2">
                <a
                    v-for="link in props.quotations.links"
                    :key="link.label"
                    :href="link.url ?? '#'"
                    :class="link.active ? 'font-bold' : 'text-cyan-700 underline'"
                >
                    {{ link.label.replaceAll("&laquo;", "«").replaceAll("&raquo;", "»") }}
                </a>
            </div>
        </div>
    </AppLayout>
</template>
