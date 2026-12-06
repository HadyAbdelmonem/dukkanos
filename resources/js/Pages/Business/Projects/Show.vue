<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

interface Project {
    id: number;
    code: string;
    name: string;
    customer_name: string;
    customer_phone: string | null;
    site_address: string | null;
    start_date: string | null;
    expected_end_date: string | null;
    status: string;
    notes: string | null;
}

interface BoqRow {
    id: number;
    description: string;
    product_name: string | null;
    unit_name: string | null;
    ordered: string;
    delivered: string;
    remaining: string;
    status: string;
    unit_price: string;
}

interface Statement {
    billed: string;
    returns: string;
    net_billed: string;
    received: string;
    expenses: string;
    cogs: string;
    profit: string;
    currency: string;
}

interface DocRow {
    id: number;
    document_number: string;
    total_amount: string;
    status: string;
}

interface ExpenseRow {
    id: number;
    expense_number: string;
    total_amount: string;
    status: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    project: Project;
    boq: BoqRow[];
    fulfillment: {
        ordered: string;
        delivered: string;
        remaining: string;
        fulfilled_lines: number;
        total_lines: number;
    };
    statement: Statement;
    documents: {
        quotations: DocRow[];
        orders: DocRow[];
        invoices: DocRow[];
        returns: DocRow[];
        expenses: ExpenseRow[];
    };
    products: { id: number; name: string }[];
    units: { id: number; name_ar: string }[];
}>();

const lineForm = useForm({
    product_id: "",
    description: "",
    unit_id: "",
    quantity: "",
    unit_price: "",
});

function addLine(): void {
    lineForm.post(`/businesses/${props.business.id}/projects/${props.project.id}/boq-lines`, {
        onSuccess: () => lineForm.reset(),
    });
}

function fromBoq(): void {
    router.post(`/businesses/${props.business.id}/projects/${props.project.id}/from-boq`);
}

function closeProject(): void {
    router.patch(`/businesses/${props.business.id}/projects/${props.project.id}/close`);
}

function cancelProject(): void {
    router.patch(`/businesses/${props.business.id}/projects/${props.project.id}/cancel`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <div>
                    <h1 class="text-2xl font-bold">
                        {{ props.project.code }} — {{ props.project.name }}
                    </h1>
                    <p class="text-sm text-slate-500">
                        {{ props.project.customer_name }}
                        <span v-if="props.project.customer_phone"
                            >· {{ props.project.customer_phone }}</span
                        >
                        <span v-if="props.project.site_address"
                            >· {{ props.project.site_address }}</span
                        >
                    </p>
                </div>
                <span
                    class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                >
                    {{ $t(`projects.status_${props.project.status}`) }}
                </span>
            </div>

            <div v-if="props.project.status === 'active'" class="flex flex-wrap gap-2">
                <button
                    type="button"
                    :disabled="props.boq.length === 0"
                    class="rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    @click="fromBoq"
                >
                    {{ $t("projects.create_quotation") }}
                </button>
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="closeProject"
                >
                    {{ $t("projects.close") }}
                </button>
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="cancelProject"
                >
                    {{ $t("projects.cancel") }}
                </button>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="mb-2 text-base font-semibold">{{ $t("projects.boq") }}</h2>
                <p v-if="props.boq.length === 0" class="text-sm text-slate-500">
                    {{ $t("projects.no_boq_lines") }}
                </p>
                <table v-else class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("projects.description") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("projects.unit_price") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("projects.ordered") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("projects.delivered") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("projects.remaining") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("projects.status") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in props.boq"
                            :key="row.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">
                                {{ row.description }}
                                <span v-if="row.product_name">· {{ row.product_name }}</span>
                                <span v-else class="text-slate-400"
                                    >· {{ $t("projects.service_line") }}</span
                                >
                            </td>
                            <td class="px-4 py-2">{{ row.unit_price }}</td>
                            <td class="px-4 py-2">{{ row.ordered }} {{ row.unit_name ?? "" }}</td>
                            <td class="px-4 py-2">{{ row.delivered }}</td>
                            <td class="px-4 py-2">{{ row.remaining }}</td>
                            <td class="px-4 py-2">{{ $t(`projects.line_${row.status}`) }}</td>
                        </tr>
                    </tbody>
                </table>
                <p class="mt-2 text-sm text-slate-500">
                    {{ $t("projects.fulfillment") }}: {{ props.fulfillment.fulfilled_lines }} /
                    {{ props.fulfillment.total_lines }} · {{ $t("projects.delivered") }}
                    {{ props.fulfillment.delivered }} / {{ props.fulfillment.ordered }}
                </p>
            </div>

            <div
                v-if="props.project.status === 'active' || props.project.status === 'on_hold'"
                class="rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="mb-2 text-base font-semibold">{{ $t("projects.add_boq_line") }}</h2>
                <form class="grid grid-cols-1 gap-4 sm:grid-cols-2" @submit.prevent="addLine">
                    <div class="col-span-2">
                        <label class="block text-sm font-medium text-slate-700">{{
                            $t("projects.description")
                        }}</label>
                        <input
                            v-model="lineForm.description"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="lineForm.errors.description" class="text-sm text-red-600">
                            {{ lineForm.errors.description }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">{{
                            $t("projects.product")
                        }}</label>
                        <select
                            v-model="lineForm.product_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">—</option>
                            <option
                                v-for="product in props.products"
                                :key="product.id"
                                :value="product.id"
                            >
                                {{ product.name }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">{{
                            $t("projects.unit")
                        }}</label>
                        <select
                            v-model="lineForm.unit_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">—</option>
                            <option v-for="unit in props.units" :key="unit.id" :value="unit.id">
                                {{ unit.name_ar }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">{{
                            $t("projects.quantity")
                        }}</label>
                        <input
                            v-model="lineForm.quantity"
                            type="number"
                            step="0.001"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="lineForm.errors.quantity" class="text-sm text-red-600">
                            {{ lineForm.errors.quantity }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">{{
                            $t("projects.unit_price")
                        }}</label>
                        <input
                            v-model="lineForm.unit_price"
                            type="number"
                            step="0.0001"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="lineForm.errors.unit_price" class="text-sm text-red-600">
                            {{ lineForm.errors.unit_price }}
                        </p>
                    </div>
                    <div class="col-span-2">
                        <button
                            type="submit"
                            :disabled="lineForm.processing"
                            class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                        >
                            {{ $t("projects.add_boq_line") }}
                        </button>
                    </div>
                </form>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="mb-2 text-base font-semibold">{{ $t("projects.statement") }}</h2>
                <dl class="grid grid-cols-2 gap-2 text-sm">
                    <dt>{{ $t("projects.billed") }}</dt>
                    <dd>{{ props.statement.billed }} {{ props.statement.currency }}</dd>
                    <dt>{{ $t("projects.returns") }}</dt>
                    <dd>{{ props.statement.returns }} {{ props.statement.currency }}</dd>
                    <dt>{{ $t("projects.net_billed") }}</dt>
                    <dd>{{ props.statement.net_billed }} {{ props.statement.currency }}</dd>
                    <dt>{{ $t("projects.received") }}</dt>
                    <dd>{{ props.statement.received }} {{ props.statement.currency }}</dd>
                    <dt>{{ $t("projects.cogs") }}</dt>
                    <dd>{{ props.statement.cogs }} {{ props.statement.currency }}</dd>
                    <dt>{{ $t("projects.expenses") }}</dt>
                    <dd>{{ props.statement.expenses }} {{ props.statement.currency }}</dd>
                    <dt class="font-semibold">{{ $t("projects.profit") }}</dt>
                    <dd class="font-semibold">
                        {{ props.statement.profit }} {{ props.statement.currency }}
                    </dd>
                </dl>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="mb-2 text-base font-semibold">{{ $t("projects.documents") }}</h2>
                <p
                    v-if="
                        props.documents.quotations.length === 0 &&
                        props.documents.orders.length === 0 &&
                        props.documents.invoices.length === 0 &&
                        props.documents.returns.length === 0 &&
                        props.documents.expenses.length === 0
                    "
                    class="text-sm text-slate-500"
                >
                    {{ $t("projects.no_documents") }}
                </p>
                <div v-else class="space-y-3 text-sm">
                    <div v-if="props.documents.invoices.length > 0">
                        <h3 class="font-medium">{{ $t("projects.invoices") }}</h3>
                        <ul>
                            <li v-for="doc in props.documents.invoices" :key="doc.id">
                                {{ doc.document_number }} — {{ doc.total_amount }} ·
                                {{ doc.status }}
                            </li>
                        </ul>
                    </div>
                    <div v-if="props.documents.returns.length > 0">
                        <h3 class="font-medium">{{ $t("projects.returns_title") }}</h3>
                        <ul>
                            <li v-for="doc in props.documents.returns" :key="doc.id">
                                {{ doc.document_number }} — {{ doc.total_amount }} ·
                                {{ doc.status }}
                            </li>
                        </ul>
                    </div>
                    <div v-if="props.documents.quotations.length > 0">
                        <h3 class="font-medium">{{ $t("projects.quotations") }}</h3>
                        <ul>
                            <li v-for="doc in props.documents.quotations" :key="doc.id">
                                {{ doc.document_number }} — {{ doc.total_amount }} ·
                                {{ doc.status }}
                            </li>
                        </ul>
                    </div>
                    <div v-if="props.documents.orders.length > 0">
                        <h3 class="font-medium">{{ $t("projects.orders") }}</h3>
                        <ul>
                            <li v-for="doc in props.documents.orders" :key="doc.id">
                                {{ doc.document_number }} — {{ doc.total_amount }} ·
                                {{ doc.status }}
                            </li>
                        </ul>
                    </div>
                    <div v-if="props.documents.expenses.length > 0">
                        <h3 class="font-medium">{{ $t("projects.expenses_title") }}</h3>
                        <ul>
                            <li v-for="doc in props.documents.expenses" :key="doc.id">
                                {{ doc.expense_number }} — {{ doc.total_amount }} · {{ doc.status }}
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
