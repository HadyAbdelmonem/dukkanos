<script setup lang="ts">
import { computed } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Purchase receipt show page (F7.3): the
// lines with their received quantities,
// the post button (draft only), and the
// F3.8 label-print link (the receipt's
// lines as print items, copies capped at
// 99 per the endpoint's validation).
const props = defineProps<{
    business: { id: number; name: string };
    receipt: {
        id: number;
        document_number: string;
        status: string;
        notes: string | null;
        order: { id: number; document_number: string } | null;
        invoice: { id: number; document_number: string } | null;
        warehouse: { id: number; name: string } | null;
        lines: {
            id: number;
            product: { id: number; name_ar: string; sku: string } | null;
            variant: { id: number; name_ar: string } | null;
            unit: { id: number; name_ar: string } | null;
            product_id: number;
            variant_id: number | null;
            unit_id: number | null;
            unit_quantity: string;
            unit_cost: string;
        }[];
    };
    canManage: boolean;
}>();

const postForm = useForm({});

function post(): void {
    postForm.post(`/businesses/${props.business.id}/purchasing/receipts/${props.receipt.id}/post`);
}

const labelsUrl = computed(() => {
    const params = new URLSearchParams();
    props.receipt.lines.forEach((line, index) => {
        params.set(`items[${index}][product_id]`, String(line.product_id));
        if (line.unit_id !== null) {
            params.set(`items[${index}][unit_id]`, String(line.unit_id));
        }
        if (line.variant_id !== null) {
            params.set(`items[${index}][variant_id]`, String(line.variant_id));
        }
        params.set(
            `items[${index}][copies]`,
            String(Math.min(99, Math.max(1, Math.floor(Number(line.unit_quantity))))),
        );
    });
    return `/businesses/${props.business.id}/catalog/labels/print?${params.toString()}`;
});
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-4xl flex-col gap-6">
            <div class="flex items-center justify-between">
                <h1 class="text-2xl font-bold">
                    {{ props.receipt.document_number }}
                </h1>
                <span>{{ $t(`purchasing.${props.receipt.status}`) }}</span>
            </div>

            <p>
                {{ props.receipt.order?.document_number }} —
                {{ props.receipt.warehouse?.name }}
            </p>

            <table class="w-full border">
                <thead>
                    <tr class="bg-slate-100">
                        <th class="border p-2 text-start">{{ $t("purchasing.product") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.unit") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.quantity") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.unit_cost") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="line in props.receipt.lines" :key="line.id">
                        <td class="border p-2">
                            {{ line.product?.name_ar }}
                            <span v-if="line.variant">— {{ line.variant.name_ar }}</span>
                        </td>
                        <td class="border p-2">{{ line.unit?.name_ar }}</td>
                        <td class="border p-2">{{ line.unit_quantity }}</td>
                        <td class="border p-2">{{ line.unit_cost }}</td>
                    </tr>
                </tbody>
            </table>

            <div v-if="props.canManage" class="flex flex-wrap gap-2">
                <button
                    v-if="props.receipt.status === 'draft'"
                    type="button"
                    class="rounded bg-cyan-700 px-4 py-2 text-white"
                    @click="post"
                >
                    {{ $t("purchasing.receipt_posted") }}
                </button>
                <a :href="labelsUrl" class="rounded border px-4 py-2">
                    {{ $t("purchasing.print_labels") }}
                </a>
            </div>
        </div>
    </AppLayout>
</template>
