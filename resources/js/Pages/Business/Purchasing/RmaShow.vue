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
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <h1 class="text-2xl font-bold">{{ props.rma.document_number }}</h1>
                    <span
                        class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                    >
                        {{ $t(`purchasing.${props.rma.status}`) }}
                    </span>
                </div>
                <dl
                    class="mt-4 grid grid-cols-[140px_1fr] gap-x-4 gap-y-2 border-t border-slate-200 pt-4 text-sm"
                >
                    <dt class="text-slate-500">{{ $t("purchasing.supplier") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ props.rma.supplier?.name ?? "—" }}
                    </dd>
                    <dt class="text-slate-500">{{ $t("purchasing.warehouse") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ props.rma.warehouse?.name ?? "—" }}
                    </dd>
                    <dt v-if="props.rma.quarantine_warehouse !== null" class="text-slate-500">
                        {{ $t("purchasing.quarantine_warehouse") }}
                    </dt>
                    <dd
                        v-if="props.rma.quarantine_warehouse !== null"
                        class="font-medium text-slate-900"
                    >
                        {{ props.rma.quarantine_warehouse.name }}
                    </dd>
                    <dt class="text-slate-500">{{ $t("purchasing.total_amount") }}</dt>
                    <dd class="font-medium text-slate-900">{{ props.rma.total_amount }}</dd>
                    <dt v-if="props.rma.reason" class="text-slate-500">
                        {{ $t("purchasing.reason") }}
                    </dt>
                    <dd v-if="props.rma.reason" class="font-medium text-slate-900">
                        {{ props.rma.reason }}
                    </dd>
                    <dt v-if="props.rma.customer_return_reference" class="text-slate-500">
                        {{ $t("purchasing.customer_return_reference") }}
                    </dt>
                    <dd
                        v-if="props.rma.customer_return_reference"
                        class="font-medium text-slate-900"
                    >
                        {{ props.rma.customer_return_reference }}
                    </dd>
                    <dt v-if="props.rma.warranty_until" class="text-slate-500">
                        {{ $t("purchasing.warranty_until") }}
                    </dt>
                    <dd v-if="props.rma.warranty_until" class="font-medium text-slate-900">
                        {{ props.rma.warranty_until }}
                    </dd>
                    <dt v-if="props.rma.out_of_warranty" class="text-slate-500">
                        {{ $t("purchasing.out_of_warranty") }}
                    </dt>
                    <dd v-if="props.rma.out_of_warranty" class="font-medium text-slate-900">
                        {{ props.rma.out_of_warranty_reason ?? "—" }}
                    </dd>
                    <dt v-if="props.rma.rejected_disposition" class="text-slate-500">
                        {{ $t("purchasing.rejected_disposition") }}
                    </dt>
                    <dd v-if="props.rma.rejected_disposition" class="font-medium text-slate-900">
                        {{ $t(`purchasing.${props.rma.rejected_disposition}`) }}
                    </dd>
                </dl>
            </div>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("purchasing.lines") }}</h2>
                <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.product") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.quantity") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.cost_snapshot") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.defect_description") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.serial_number") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="line in props.rma.lines"
                                :key="line.id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">{{ line.product?.name_ar ?? "—" }}</td>
                                <td class="px-4 py-2">{{ line.unit_quantity }}</td>
                                <td class="px-4 py-2">{{ line.cost_snapshot }}</td>
                                <td class="px-4 py-2">{{ line.defect_description ?? "—" }}</td>
                                <td class="px-4 py-2">{{ line.serial_number ?? "—" }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section
                v-if="props.attachments.length > 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">{{ $t("attachments.title") }}</h2>
                <ul class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="attachment in props.attachments"
                        :key="attachment.id"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2"
                    >
                        <span class="font-medium">{{ attachment.original_name }}</span>
                        <button
                            v-if="props.canDelete"
                            type="button"
                            class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                            @click="deleteAttachment(attachment.id)"
                        >
                            {{ $t("app.delete") }}
                        </button>
                    </li>
                </ul>
            </section>

            <form
                v-if="props.canManage"
                class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="upload"
            >
                <input
                    type="file"
                    class="text-sm"
                    @change="
                        (event) => {
                            const target = event.target as HTMLInputElement;
                            uploadForm.file = target.files?.[0] ?? null;
                        }
                    "
                />
                <button
                    type="submit"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("purchasing.upload_attachment") }}
                </button>
            </form>

            <div v-if="props.canManage" class="flex flex-wrap gap-2">
                <button
                    v-if="props.rma.status === 'draft'"
                    type="button"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    @click="log"
                >
                    {{ $t("purchasing.log") }}
                </button>
                <button
                    v-if="props.rma.status === 'logged'"
                    type="button"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    @click="send"
                >
                    {{ $t("purchasing.send") }}
                </button>
                <form
                    v-if="props.rma.status === 'sent'"
                    class="flex flex-wrap items-end gap-2 rounded-xl border border-slate-200 bg-white px-4 py-4"
                    @submit.prevent="resolve"
                >
                    <div>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("purchasing.outcome") }}
                        </label>
                        <select
                            v-model="resolveForm.outcome"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="replaced">{{ $t("purchasing.replaced") }}</option>
                            <option value="credited">{{ $t("purchasing.credited") }}</option>
                            <option value="repaired">{{ $t("purchasing.repaired") }}</option>
                            <option value="rejected">{{ $t("purchasing.rejected") }}</option>
                        </select>
                    </div>
                    <div v-if="resolveForm.outcome === 'rejected'">
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("purchasing.disposition") }}
                        </label>
                        <select
                            v-model="resolveForm.disposition"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="write_off">{{ $t("purchasing.write_off") }}</option>
                            <option value="return_to_customer">
                                {{ $t("purchasing.return_to_customer") }}
                            </option>
                            <option value="sell_as_is">{{ $t("purchasing.sell_as_is") }}</option>
                        </select>
                    </div>
                    <button
                        type="submit"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        {{ $t("purchasing.resolve") }}
                    </button>
                </form>
                <button
                    v-if="
                        ['replaced', 'credited', 'repaired', 'rejected'].includes(props.rma.status)
                    "
                    type="button"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="close"
                >
                    {{ $t("purchasing.close") }}
                </button>
            </div>
        </div>
    </AppLayout>
</template>
