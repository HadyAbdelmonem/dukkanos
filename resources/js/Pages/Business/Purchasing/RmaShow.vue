<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Supplier RMA show page (F7.7): the
// lines, the lifecycle buttons (log /
// send / resolve / close), and the
// photos (attachments).
const props = defineProps<{
    business: { id: number; name: string };
    rma: {
        id: number;
        document_number: string;
        status: string;
        reason: string | null;
        customer_return_reference: string | null;
        warranty_until: string | null;
        out_of_warranty: boolean;
        out_of_warranty_reason: string | null;
        rejected_disposition: string | null;
        logged_at: string | null;
        sent_at: string | null;
        resolved_at: string | null;
        closed_at: string | null;
        supplier: { id: number; name: string } | null;
        warehouse: { id: number; name: string } | null;
        quarantine_warehouse: { id: number; name: string } | null;
        total_amount: string;
        lines: {
            id: number;
            product: { id: number; name_ar: string; sku: string } | null;
            unit: { id: number; name_ar: string } | null;
            unit_quantity: string;
            base_quantity: string;
            cost_snapshot: string;
            defect_description: string | null;
            serial_number: string | null;
        }[];
    };
    attachments: { id: number; original_name: string; size: number; created_at: string }[];
    canManage: boolean;
    canDelete: boolean;
}>();

const resolveForm = useForm({ outcome: "replaced", disposition: "write_off" });

function log(): void {
    useForm({}).post(`/businesses/${props.business.id}/purchasing/rmas/${props.rma.id}/log`);
}

function send(): void {
    useForm({}).post(`/businesses/${props.business.id}/purchasing/rmas/${props.rma.id}/send`);
}

function resolve(): void {
    resolveForm.post(`/businesses/${props.business.id}/purchasing/rmas/${props.rma.id}/resolve`);
}

function close(): void {
    useForm({}).post(`/businesses/${props.business.id}/purchasing/rmas/${props.rma.id}/close`);
}

const uploadForm = useForm({
    file: null as File | null,
});

function upload(): void {
    uploadForm.post(
        `/businesses/${props.business.id}/purchasing/rmas/${props.rma.id}/attachments`,
        { forceFormData: true },
    );
}

function deleteAttachment(attachmentId: number): void {
    useForm({}).delete(
        `/businesses/${props.business.id}/purchasing/rmas/${props.rma.id}/attachments/${attachmentId}`,
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-4xl flex-col gap-6">
            <h1 class="text-2xl font-bold">{{ props.rma.document_number }}</h1>
            <p>{{ $t("purchasing.status") }}: {{ $t(`purchasing.${props.rma.status}`) }}</p>
            <p>{{ $t("purchasing.supplier") }}: {{ props.rma.supplier?.name ?? "—" }}</p>
            <p>{{ $t("purchasing.warehouse") }}: {{ props.rma.warehouse?.name ?? "—" }}</p>
            <p v-if="props.rma.quarantine_warehouse !== null">
                {{ $t("purchasing.quarantine_warehouse") }}:
                {{ props.rma.quarantine_warehouse.name }}
            </p>
            <p>{{ $t("purchasing.total_amount") }}: {{ props.rma.total_amount }}</p>
            <p v-if="props.rma.reason">{{ $t("purchasing.reason") }}: {{ props.rma.reason }}</p>
            <p v-if="props.rma.customer_return_reference">
                {{ $t("purchasing.customer_return_reference") }}:
                {{ props.rma.customer_return_reference }}
            </p>
            <p v-if="props.rma.warranty_until">
                {{ $t("purchasing.warranty_until") }}: {{ props.rma.warranty_until }}
            </p>
            <p v-if="props.rma.out_of_warranty">
                {{ $t("purchasing.out_of_warranty") }}:
                {{ props.rma.out_of_warranty_reason ?? "—" }}
            </p>
            <p v-if="props.rma.rejected_disposition">
                {{ $t("purchasing.rejected_disposition") }}:
                {{ $t(`purchasing.${props.rma.rejected_disposition}`) }}
            </p>

            <table class="w-full border">
                <thead>
                    <tr class="bg-slate-100">
                        <th class="border p-2 text-start">{{ $t("purchasing.product") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.quantity") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.cost_snapshot") }}</th>
                        <th class="border p-2 text-start">
                            {{ $t("purchasing.defect_description") }}
                        </th>
                        <th class="border p-2 text-start">{{ $t("purchasing.serial_number") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="line in props.rma.lines" :key="line.id">
                        <td class="border p-2">{{ line.product?.name_ar ?? "—" }}</td>
                        <td class="border p-2">{{ line.unit_quantity }}</td>
                        <td class="border p-2">{{ line.cost_snapshot }}</td>
                        <td class="border p-2">{{ line.defect_description ?? "—" }}</td>
                        <td class="border p-2">{{ line.serial_number ?? "—" }}</td>
                    </tr>
                </tbody>
            </table>

            <div v-if="props.attachments.length > 0">
                <h2 class="font-bold">{{ $t("attachments.title") }}</h2>
                <ul>
                    <li
                        v-for="attachment in props.attachments"
                        :key="attachment.id"
                        class="flex items-center gap-2"
                    >
                        {{ attachment.original_name }}
                        <button
                            v-if="props.canDelete"
                            type="button"
                            class="text-red-700 underline"
                            @click="deleteAttachment(attachment.id)"
                        >
                            ✕
                        </button>
                    </li>
                </ul>
            </div>

            <form v-if="props.canManage" class="flex gap-2" @submit.prevent="upload">
                <input
                    type="file"
                    @change="
                        (event) => {
                            const target = event.target as HTMLInputElement;
                            uploadForm.file = target.files?.[0] ?? null;
                        }
                    "
                />
                <button type="submit" class="rounded border px-3 py-1">
                    {{ $t("purchasing.upload_attachment") }}
                </button>
            </form>

            <div v-if="props.canManage" class="flex flex-wrap gap-2">
                <button
                    v-if="props.rma.status === 'draft'"
                    type="button"
                    class="rounded bg-cyan-700 px-3 py-2 text-white"
                    @click="log"
                >
                    {{ $t("purchasing.log") }}
                </button>
                <button
                    v-if="props.rma.status === 'logged'"
                    type="button"
                    class="rounded bg-cyan-700 px-3 py-2 text-white"
                    @click="send"
                >
                    {{ $t("purchasing.send") }}
                </button>
                <form
                    v-if="props.rma.status === 'sent'"
                    class="flex flex-wrap items-center gap-2"
                    @submit.prevent="resolve"
                >
                    <select v-model="resolveForm.outcome" class="rounded border p-2">
                        <option value="replaced">{{ $t("purchasing.replaced") }}</option>
                        <option value="credited">{{ $t("purchasing.credited") }}</option>
                        <option value="repaired">{{ $t("purchasing.repaired") }}</option>
                        <option value="rejected">{{ $t("purchasing.rejected") }}</option>
                    </select>
                    <select
                        v-if="resolveForm.outcome === 'rejected'"
                        v-model="resolveForm.disposition"
                        class="rounded border p-2"
                    >
                        <option value="write_off">{{ $t("purchasing.write_off") }}</option>
                        <option value="return_to_customer">
                            {{ $t("purchasing.return_to_customer") }}
                        </option>
                        <option value="sell_as_is">{{ $t("purchasing.sell_as_is") }}</option>
                    </select>
                    <button type="submit" class="rounded bg-cyan-700 px-3 py-2 text-white">
                        {{ $t("purchasing.resolve") }}
                    </button>
                </form>
                <button
                    v-if="
                        ['replaced', 'credited', 'repaired', 'rejected'].includes(props.rma.status)
                    "
                    type="button"
                    class="rounded border px-3 py-2"
                    @click="close"
                >
                    {{ $t("purchasing.close") }}
                </button>
            </div>
        </div>
    </AppLayout>
</template>
