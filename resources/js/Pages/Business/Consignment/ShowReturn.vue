<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";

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
    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <h1 class="text-2xl font-bold">{{ props.return.document_number }}</h1>
            <button
                v-if="props.return.status === 'draft'"
                type="button"
                class="rounded bg-slate-900 px-3 py-2 text-sm text-white"
                @click="
                    form.post(
                        `/businesses/${props.business.id}/consignment/returns/${props.return.id}/post`,
                    )
                "
            >
                {{ $t("consignment.post") }}
            </button>
        </div>

        <div class="rounded border p-4 text-sm">
            <p>
                <span class="text-slate-500">{{ $t("consignment.supplier") }}:</span>
                {{ props.return.supplier_name }}
            </p>
            <p>
                <span class="text-slate-500">{{ $t("consignment.warehouse") }}:</span>
                {{ props.return.warehouse_name }}
            </p>
            <p>
                <span class="text-slate-500">{{ $t("consignment.status") }}:</span>
                {{ props.return.status }}
            </p>
            <p v-if="props.return.reason">
                <span class="text-slate-500">{{ $t("consignment.reason") }}:</span>
                {{ props.return.reason }}
            </p>
        </div>

        <div class="rounded border p-4">
            <h2 class="mb-2 font-semibold">{{ $t("consignment.lines") }}</h2>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-start text-slate-500">
                        <th class="py-1 text-start">{{ $t("consignment.product") }}</th>
                        <th class="py-1 text-start">{{ $t("consignment.quantity") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="line in props.return.lines" :key="line.id" class="border-t">
                        <td class="py-2">{{ line.product_name }}</td>
                        <td class="py-2">{{ line.quantity }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Link :href="`/businesses/${props.business.id}/consignment`" class="text-sm text-sky-700">
            {{ $t("consignment.back") }}
        </Link>
    </div>
</template>
