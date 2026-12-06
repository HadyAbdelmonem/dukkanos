<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

interface ReturnLine {
    id: number;
    product_name: string;
    quantity: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    return: {
        id: number;
        document_number: string;
        supplier_name: string;
        warehouse_name: string;
        status: string;
        reason: string | null;
        lines: ReturnLine[];
    };
}>();

const form = useForm({});
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ props.return.document_number }}</h1>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm">
                <dl class="grid grid-cols-[140px_1fr] gap-x-4 gap-y-2">
                    <dt class="text-slate-500">{{ $t("consignment.supplier") }}</dt>
                    <dd class="font-medium text-slate-900">{{ props.return.supplier_name }}</dd>
                    <dt class="text-slate-500">{{ $t("consignment.warehouse") }}</dt>
                    <dd class="font-medium text-slate-900">{{ props.return.warehouse_name }}</dd>
                    <dt class="text-slate-500">{{ $t("consignment.status") }}</dt>
                    <dd class="font-medium text-slate-900">{{ props.return.status }}</dd>
                    <template v-if="props.return.reason">
                        <dt class="text-slate-500">{{ $t("consignment.reason") }}</dt>
                        <dd class="font-medium text-slate-900">{{ props.return.reason }}</dd>
                    </template>
                </dl>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("consignment.lines") }}</h2>
                <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("consignment.product") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("consignment.quantity") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="line in props.return.lines"
                                :key="line.id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">{{ line.product_name }}</td>
                                <td class="px-4 py-2">{{ line.quantity }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="flex flex-wrap gap-2">
                <button
                    v-if="props.return.status === 'draft'"
                    type="button"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    @click="
                        form.post(
                            `/businesses/${props.business.id}/consignment/returns/${props.return.id}/post`,
                        )
                    "
                >
                    {{ $t("consignment.post") }}
                </button>
                <Link
                    :href="`/businesses/${props.business.id}/consignment`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("consignment.back") }}
                </Link>
            </div>
        </div>
    </AppLayout>
</template>
