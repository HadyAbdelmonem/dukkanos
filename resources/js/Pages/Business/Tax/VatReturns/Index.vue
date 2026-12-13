<script setup lang="ts">
import { Link, router } from "@inertiajs/vue3";
import { reactive } from "vue";
import Pagination from "../../../../Components/Pagination.vue";
import PrintButton from "../../../../Components/PrintButton.vue";
import AppLayout from "../../../../Layouts/AppLayout.vue";

interface FiledReturn {
    id: number;
    period_start: string;
    period_end: string;
    output_vat: string;
    input_vat: string;
    net_payable: string;
    filed_at: string | null;
    status: string;
}

interface CurrentReturn {
    period_start: string;
    period_end: string;
    due_date: string;
    status: "draft" | "filed";
    output: { total: string };
    input: { total: string };
    net_payable: string;
    reconciled: boolean;
}

const props = defineProps<{
    business: { id: number; name: string };
    vatEnabled: boolean;
    current: CurrentReturn;
    filed: {
        data: FiledReturn[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
    filters: { search: string | null };
}>();

const filters = reactive({ search: props.filters.search ?? "" });

function applyFilters(): void {
    router.get(`/businesses/${props.business.id}/vat-returns`, filters, {
        preserveState: true,
        replace: true,
    });
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 class="text-2xl font-bold">{{ $t("vat_returns.title") }}</h1>
                        <p class="mt-1 text-sm text-slate-500">{{ $t("vat_returns.subtitle") }}</p>
                    </div>
                    <PrintButton />
                </div>
            </div>

            <div
                v-if="!vatEnabled"
                class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
            >
                {{ $t("vat_returns.vat_disabled") }}
                <a
                    :href="`/businesses/${props.business.id}/catalog/tax`"
                    class="mt-2 inline-block font-semibold underline"
                >
                    {{ $t("vat_returns.vat_disabled_link") }}
                </a>
            </div>

            <template v-else>
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-base font-semibold">
                            {{ $t("vat_returns.current_period") }}
                        </h2>
                        <span
                            class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                            :class="
                                props.current.status === 'filed'
                                    ? 'bg-emerald-100 text-emerald-800'
                                    : 'bg-amber-100 text-amber-800'
                            "
                        >
                            {{ $t("vat_returns.status_label") }}:
                            {{ $t(`vat_returns.${props.current.status}`) }}
                        </span>
                    </div>
                    <div class="mt-3 grid grid-cols-2 gap-4 md:grid-cols-4">
                        <div>
                            <div class="text-sm text-slate-500">{{ $t("vat_returns.period") }}</div>
                            <div class="font-semibold">
                                {{ $date(props.current.period_start) }} —
                                {{ $date(props.current.period_end) }}
                            </div>
                            <div class="text-sm text-slate-500">
                                {{ $t("vat_returns.due_date") }}:
                                {{ $date(props.current.due_date) }}
                            </div>
                        </div>
                        <div>
                            <div class="text-sm text-slate-500">
                                {{ $t("vat_returns.output_vat") }}
                            </div>
                            <div class="font-semibold">{{ props.current.output.total }}</div>
                        </div>
                        <div>
                            <div class="text-sm text-slate-500">
                                {{ $t("vat_returns.input_vat") }}
                            </div>
                            <div class="font-semibold">{{ props.current.input.total }}</div>
                        </div>
                        <div>
                            <div class="text-sm text-slate-500">
                                {{ $t("vat_returns.net_payable") }}
                            </div>
                            <div class="font-semibold">{{ props.current.net_payable }}</div>
                            <div
                                class="text-sm"
                                :class="
                                    props.current.reconciled ? 'text-emerald-700' : 'text-red-700'
                                "
                            >
                                {{
                                    props.current.reconciled
                                        ? $t("vat_returns.reconciled")
                                        : $t("vat_returns.not_reconciled")
                                }}
                            </div>
                        </div>
                    </div>
                    <div class="mt-4">
                        <Link
                            :href="`/businesses/${props.business.id}/vat-returns/${props.current.period_start}`"
                            class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                        >
                            {{ $t("vat_returns.view") }}
                        </Link>
                    </div>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <h2 class="text-base font-semibold">{{ $t("vat_returns.filed_returns") }}</h2>
                    <form
                        class="mt-3 flex flex-wrap items-end gap-3 print:hidden"
                        @submit.prevent="applyFilters"
                    >
                        <label class="flex min-w-52 flex-1 flex-col gap-1 text-sm">
                            {{ $t("app.actions.search") }}
                            <input
                                v-model="filters.search"
                                type="search"
                                :placeholder="$t('vat_returns.search_placeholder')"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </label>
                        <button
                            type="submit"
                            class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                        >
                            {{ $t("vat_returns.filters") }}
                        </button>
                        <a
                            :href="`/businesses/${props.business.id}/vat-returns`"
                            class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        >
                            {{ $t("vat_returns.clear_filters") }}
                        </a>
                    </form>
                    <div
                        v-if="props.filed.data.length > 0"
                        class="mt-3 overflow-x-auto rounded-xl border border-slate-200"
                    >
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="bg-slate-50 text-start">
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("vat_returns.period") }}
                                    </th>
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("vat_returns.status_label") }}
                                    </th>
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("vat_returns.output_vat") }}
                                    </th>
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("vat_returns.input_vat") }}
                                    </th>
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("vat_returns.net_payable") }}
                                    </th>
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("vat_returns.filed_at") }}
                                    </th>
                                    <th
                                        class="px-4 py-2 text-start font-medium text-slate-500"
                                    ></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="row in props.filed.data"
                                    :key="row.id"
                                    class="border-t border-slate-200"
                                >
                                    <td class="px-4 py-2">
                                        {{ $date(row.period_start) }} — {{ $date(row.period_end) }}
                                    </td>
                                    <td class="px-4 py-2">
                                        <span
                                            class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800"
                                        >
                                            {{ $t(`vat_returns.${row.status}`) }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-2">{{ row.output_vat }}</td>
                                    <td class="px-4 py-2">{{ row.input_vat }}</td>
                                    <td class="px-4 py-2">{{ row.net_payable }}</td>
                                    <td class="px-4 py-2">{{ $datetime(row.filed_at ?? "—") }}</td>
                                    <td class="px-4 py-2">
                                        <Link
                                            :href="`/businesses/${props.business.id}/vat-returns/${row.period_start}`"
                                            class="font-medium text-cyan-700 underline"
                                        >
                                            {{ $t("vat_returns.view") }}
                                        </Link>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-else class="mt-3 text-sm text-slate-500">
                        {{ $t("vat_returns.empty_filed") }}
                    </p>
                    <Pagination :links="props.filed.links" class="mt-3" />
                </div>
            </template>
        </div>
    </AppLayout>
</template>
