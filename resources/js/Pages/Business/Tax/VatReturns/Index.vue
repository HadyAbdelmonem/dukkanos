<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import AppLayout from "../../../../Layouts/AppLayout.vue";

interface FiledReturn {
    id: number;
    period_start: string;
    period_end: string;
    output_vat: string;
    input_vat: string;
    net_payable: string;
    filed_at: string | null;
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
    filed: FiledReturn[];
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("vat_returns.title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $t("vat_returns.subtitle") }}</p>
            </div>

            <div
                v-if="!vatEnabled"
                class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
            >
                {{ $t("vat_returns.vat_disabled") }}
            </div>

            <template v-else>
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <h2 class="text-base font-semibold">{{ $t("vat_returns.current_period") }}</h2>
                    <div class="mt-3 grid grid-cols-2 gap-4 md:grid-cols-4">
                        <div>
                            <div class="text-sm text-slate-500">{{ $t("vat_returns.period") }}</div>
                            <div class="font-semibold">
                                {{ props.current.period_start }} — {{ props.current.period_end }}
                            </div>
                            <div class="text-sm text-slate-500">
                                {{ $t("vat_returns.due_date") }}: {{ props.current.due_date }}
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
                    <div
                        v-if="props.filed.length > 0"
                        class="mt-3 overflow-x-auto rounded-xl border border-slate-200"
                    >
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="bg-slate-50 text-start">
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("vat_returns.period") }}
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
                                    v-for="row in props.filed"
                                    :key="row.id"
                                    class="border-t border-slate-200"
                                >
                                    <td class="px-4 py-2">
                                        {{ row.period_start }} — {{ row.period_end }}
                                    </td>
                                    <td class="px-4 py-2">{{ row.output_vat }}</td>
                                    <td class="px-4 py-2">{{ row.input_vat }}</td>
                                    <td class="px-4 py-2">{{ row.net_payable }}</td>
                                    <td class="px-4 py-2">{{ row.filed_at ?? "—" }}</td>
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
                    <p v-else class="mt-3 text-sm text-slate-500">—</p>
                </div>
            </template>
        </div>
    </AppLayout>
</template>
