<script setup lang="ts">
import { computed, ref } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../../Layouts/AppLayout.vue";
import FieldError from "../../../Components/FieldError.vue";
import PrintButton from "../../../Components/PrintButton.vue";
import SearchSelect from "../../../Components/SearchSelect.vue";
import SalesStatusBadge from "../../../Components/Sales/SalesStatusBadge.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";

interface Project {
    id: number;
    code: string;
    name: string;
    customer_id: number;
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
    product_id: number | null;
    description: string;
    product_name: string | null;
    unit_id: number | null;
    unit_name: string | null;
    quantity: string;
    ordered: string;
    delivered: string;
    remaining: string;
    status: string;
    unit_price: string;
    line_total: string;
    // Present only with sales.view_profit (absence, not false).
    below_cost?: boolean;
}

interface Statement {
    billed: string;
    returns: string;
    net_billed: string;
    received: string;
    expenses: string;
    // Absent without sales.view_profit.
    cogs?: string;
    profit?: string;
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
    boq_total: string;
    can_view_profit: boolean;
    customers: { id: number; name: string }[];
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
    product_id: "" as number | string,
    description: "",
    unit_id: "" as number | string,
    quantity: "",
    unit_price: "",
});

function addLine(): void {
    lineForm.post(`/businesses/${props.business.id}/projects/${props.project.id}/boq-lines`, {
        onSuccess: () => lineForm.reset(),
    });
}

// Edit project data (Batch C): same fields as creation.
const showEdit = ref(false);
const editForm = useForm({
    customer_id: props.project.customer_id as number | string,
    name: props.project.name,
    site_address: props.project.site_address ?? "",
    start_date: props.project.start_date ?? "",
    expected_end_date: props.project.expected_end_date ?? "",
    notes: props.project.notes ?? "",
});
const editDatesInvalid = computed(
    () =>
        editForm.start_date !== "" &&
        editForm.expected_end_date !== "" &&
        editForm.expected_end_date < editForm.start_date,
);

function submitEdit(): void {
    editForm.patch(`/businesses/${props.business.id}/projects/${props.project.id}`, {
        onSuccess: () => {
            showEdit.value = false;
        },
    });
}

// Edit one BOQ line inline (Batch C).
const editingLineId = ref<number | null>(null);
const editLineForm = useForm({
    product_id: "" as number | string,
    description: "",
    unit_id: "" as number | string,
    quantity: "",
    unit_price: "",
});

function startEditLine(row: BoqRow): void {
    editingLineId.value = row.id;
    editLineForm.clearErrors();
    editLineForm.product_id = row.product_id ?? "";
    editLineForm.description = row.description;
    editLineForm.unit_id = row.unit_id ?? "";
    editLineForm.quantity = row.quantity;
    editLineForm.unit_price = row.unit_price;
}

function submitEditLine(): void {
    if (editingLineId.value === null) {
        return;
    }
    editLineForm.patch(
        `/businesses/${props.business.id}/projects/${props.project.id}/boq-lines/${editingLineId.value}`,
        {
            onSuccess: () => {
                editingLineId.value = null;
            },
        },
    );
}

const isClosed = computed(
    () => props.project.status === "completed" || props.project.status === "cancelled",
);

// One confirm dialog for close / cancel / hold / resume /
// delete-line (Batch C cross-cutting confirms).
type ConfirmKind = "close" | "cancel" | "hold" | "resume" | "delete_line";
const confirmKind = ref<ConfirmKind | null>(null);
const deleteLineId = ref<number | null>(null);

const confirmMessage = computed((): string => {
    switch (confirmKind.value) {
        case "close":
            return trans("projects.confirm_close");
        case "cancel":
            return trans("projects.confirm_cancel");
        case "hold":
            return trans("projects.confirm_hold");
        case "resume":
            return trans("projects.confirm_resume");
        case "delete_line":
            return trans("projects.confirm_delete_boq_line");
        default:
            return "";
    }
});

function askDeleteLine(row: BoqRow): void {
    deleteLineId.value = row.id;
    confirmKind.value = "delete_line";
}

function runConfirmed(): void {
    const base = `/businesses/${props.business.id}/projects/${props.project.id}`;
    switch (confirmKind.value) {
        case "close":
            router.patch(`${base}/close`);
            break;
        case "cancel":
            router.patch(`${base}/cancel`);
            break;
        case "hold":
            router.patch(`${base}/hold`);
            break;
        case "resume":
            router.patch(`${base}/resume`);
            break;
        case "delete_line":
            if (deleteLineId.value !== null) {
                router.delete(`${base}/boq-lines/${deleteLineId.value}`);
            }
            break;
        default:
            break;
    }
    confirmKind.value = null;
    deleteLineId.value = null;
}

function fromBoq(): void {
    router.post(`/businesses/${props.business.id}/projects/${props.project.id}/from-boq`);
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
                <div class="flex items-center gap-2">
                    <SalesStatusBadge
                        :status="props.project.status"
                        :label="$t(`projects.status_${props.project.status}`)"
                    />
                    <PrintButton label-key="projects.print_summary" />
                </div>
            </div>

            <div class="flex flex-wrap gap-2 print:hidden">
                <button
                    v-if="!isClosed"
                    type="button"
                    class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="showEdit = !showEdit"
                >
                    {{ $t("projects.edit") }}
                </button>
                <button
                    v-if="props.project.status === 'active'"
                    type="button"
                    :disabled="props.boq.length === 0"
                    class="rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    @click="fromBoq"
                >
                    {{ $t("projects.create_quotation") }}
                </button>
                <button
                    v-if="props.project.status === 'active'"
                    type="button"
                    class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="confirmKind = 'hold'"
                >
                    {{ $t("projects.hold") }}
                </button>
                <button
                    v-if="props.project.status === 'on_hold'"
                    type="button"
                    class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="confirmKind = 'resume'"
                >
                    {{ $t("projects.resume") }}
                </button>
                <button
                    v-if="!isClosed"
                    type="button"
                    class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="confirmKind = 'close'"
                >
                    {{ $t("projects.close") }}
                </button>
                <button
                    v-if="!isClosed"
                    type="button"
                    class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="confirmKind = 'cancel'"
                >
                    {{ $t("projects.cancel") }}
                </button>
            </div>

            <form
                v-if="showEdit && !isClosed"
                class="space-y-4 rounded-xl border border-slate-200 bg-white px-4 py-4 print:hidden"
                @submit.prevent="submitEdit"
            >
                <h2 class="text-base font-semibold">{{ $t("projects.edit") }}</h2>
                <div>
                    <label class="block text-sm font-medium text-slate-700">{{
                        $t("projects.customer")
                    }}</label>
                    <SearchSelect
                        v-model="editForm.customer_id"
                        :options="props.customers.map((c) => ({ id: c.id, label: c.name }))"
                    />
                    <FieldError :message="editForm.errors.customer_id" />
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">{{
                        $t("projects.name")
                    }}</label>
                    <input
                        v-model="editForm.name"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <FieldError :message="editForm.errors.name" />
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">{{
                        $t("projects.site_address")
                    }}</label>
                    <input
                        v-model="editForm.site_address"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <FieldError :message="editForm.errors.site_address" />
                </div>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-sm font-medium text-slate-700">{{
                            $t("projects.start_date")
                        }}</label>
                        <input
                            v-model="editForm.start_date"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <FieldError :message="editForm.errors.start_date" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">{{
                            $t("projects.expected_end_date")
                        }}</label>
                        <input
                            v-model="editForm.expected_end_date"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <FieldError :message="editForm.errors.expected_end_date" />
                        <p v-if="editDatesInvalid" class="mt-1 text-sm text-red-600">
                            {{ $t("projects.dates_invalid") }}
                        </p>
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">{{
                        $t("projects.notes")
                    }}</label>
                    <textarea
                        v-model="editForm.notes"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <FieldError :message="editForm.errors.notes" />
                </div>
                <button
                    type="submit"
                    :disabled="editForm.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("projects.save") }}
                </button>
            </form>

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
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("projects.line_total") }}
                            </th>
                            <th
                                v-if="!isClosed"
                                class="px-4 py-2 text-start font-medium text-slate-500 print:hidden"
                            >
                                {{ $t("projects.actions") }}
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
                                <span
                                    v-if="row.below_cost"
                                    class="mt-1 block text-xs font-medium text-amber-700"
                                >
                                    {{ $t("projects.below_cost_warning") }}
                                </span>
                            </td>
                            <td class="px-4 py-2">{{ row.unit_price }}</td>
                            <td class="px-4 py-2">{{ row.ordered }} {{ row.unit_name ?? "" }}</td>
                            <td class="px-4 py-2">{{ row.delivered }}</td>
                            <td class="px-4 py-2">{{ row.remaining }}</td>
                            <td class="px-4 py-2">
                                <SalesStatusBadge
                                    :status="row.status"
                                    :label="$t(`projects.line_${row.status}`)"
                                />
                            </td>
                            <td class="px-4 py-2">{{ row.line_total }}</td>
                            <td v-if="!isClosed" class="px-4 py-2 print:hidden">
                                <div class="flex gap-2">
                                    <button
                                        type="button"
                                        class="text-sm font-medium text-sky-700 underline"
                                        @click="startEditLine(row)"
                                    >
                                        {{ $t("projects.edit_boq_line") }}
                                    </button>
                                    <button
                                        type="button"
                                        class="text-sm font-medium text-red-600 underline"
                                        @click="askDeleteLine(row)"
                                    >
                                        {{ $t("projects.delete_boq_line") }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr
                            v-if="editingLineId !== null"
                            class="border-t border-slate-200 print:hidden"
                        >
                            <td :colspan="isClosed ? 7 : 8" class="px-4 py-3">
                                <form
                                    class="grid grid-cols-1 gap-4 sm:grid-cols-2"
                                    @submit.prevent="submitEditLine"
                                >
                                    <div class="col-span-2">
                                        <label class="block text-sm font-medium text-slate-700">{{
                                            $t("projects.description")
                                        }}</label>
                                        <input
                                            v-model="editLineForm.description"
                                            type="text"
                                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                        />
                                        <FieldError :message="editLineForm.errors.description" />
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-slate-700">{{
                                            $t("projects.product")
                                        }}</label>
                                        <SearchSelect
                                            v-model="editLineForm.product_id"
                                            :options="
                                                props.products.map((pr) => ({
                                                    id: pr.id,
                                                    label: pr.name,
                                                }))
                                            "
                                        />
                                        <FieldError :message="editLineForm.errors.product_id" />
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-slate-700">{{
                                            $t("projects.unit")
                                        }}</label>
                                        <select
                                            v-model="editLineForm.unit_id"
                                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                        >
                                            <option value="">—</option>
                                            <option
                                                v-for="unit in props.units"
                                                :key="unit.id"
                                                :value="unit.id"
                                            >
                                                {{ unit.name_ar }}
                                            </option>
                                        </select>
                                        <FieldError :message="editLineForm.errors.unit_id" />
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-slate-700">{{
                                            $t("projects.quantity")
                                        }}</label>
                                        <input
                                            v-model="editLineForm.quantity"
                                            type="number"
                                            step="0.001"
                                            min="0"
                                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                        />
                                        <FieldError :message="editLineForm.errors.quantity" />
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-slate-700">{{
                                            $t("projects.unit_price")
                                        }}</label>
                                        <input
                                            v-model="editLineForm.unit_price"
                                            type="number"
                                            step="0.0001"
                                            min="0"
                                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                        />
                                        <FieldError :message="editLineForm.errors.unit_price" />
                                    </div>
                                    <div class="col-span-2 flex gap-2">
                                        <button
                                            type="submit"
                                            :disabled="editLineForm.processing"
                                            class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                                        >
                                            {{ $t("projects.save") }}
                                        </button>
                                        <button
                                            type="button"
                                            class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                            @click="editingLineId = null"
                                        >
                                            {{ $t("app.actions.cancel") }}
                                        </button>
                                    </div>
                                </form>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="border-t-2 bg-slate-50 font-semibold">
                            <td class="px-4 py-2" :colspan="isClosed ? 6 : 6">
                                {{ $t("projects.boq_total") }}
                            </td>
                            <td class="px-4 py-2">{{ props.boq_total }}</td>
                            <td v-if="!isClosed" class="print:hidden"></td>
                        </tr>
                    </tfoot>
                </table>
                <p class="mt-2 text-sm text-slate-500">
                    {{ $t("projects.fulfillment") }}: {{ props.fulfillment.fulfilled_lines }} /
                    {{ props.fulfillment.total_lines }} · {{ $t("projects.delivered") }}
                    {{ props.fulfillment.delivered }} / {{ props.fulfillment.ordered }}
                </p>
            </div>

            <div
                v-if="props.project.status === 'active' || props.project.status === 'on_hold'"
                class="rounded-xl border border-slate-200 bg-white px-4 py-4 print:hidden"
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
                        <FieldError :message="lineForm.errors.description" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">{{
                            $t("projects.product")
                        }}</label>
                        <SearchSelect
                            v-model="lineForm.product_id"
                            :options="props.products.map((pr) => ({ id: pr.id, label: pr.name }))"
                        />
                        <FieldError :message="lineForm.errors.product_id" />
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
                        <FieldError :message="lineForm.errors.unit_id" />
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
                        <FieldError :message="lineForm.errors.quantity" />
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
                        <FieldError :message="lineForm.errors.unit_price" />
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
                    <template v-if="props.can_view_profit && props.statement.cogs !== undefined">
                        <dt>{{ $t("projects.cogs") }}</dt>
                        <dd>{{ props.statement.cogs }} {{ props.statement.currency }}</dd>
                    </template>
                    <dt>{{ $t("projects.expenses") }}</dt>
                    <dd>{{ props.statement.expenses }} {{ props.statement.currency }}</dd>
                    <template v-if="props.can_view_profit && props.statement.profit !== undefined">
                        <dt class="font-semibold">{{ $t("projects.profit") }}</dt>
                        <dd class="font-semibold">
                            {{ props.statement.profit }} {{ props.statement.currency }}
                        </dd>
                    </template>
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
                                <SalesStatusBadge
                                    :status="doc.status"
                                    :label="$t(`sales.${doc.status}`)"
                                />
                            </li>
                        </ul>
                    </div>
                    <div v-if="props.documents.returns.length > 0">
                        <h3 class="font-medium">{{ $t("projects.returns_title") }}</h3>
                        <ul>
                            <li v-for="doc in props.documents.returns" :key="doc.id">
                                {{ doc.document_number }} — {{ doc.total_amount }} ·
                                <SalesStatusBadge
                                    :status="doc.status"
                                    :label="$t(`sales.${doc.status}`)"
                                />
                            </li>
                        </ul>
                    </div>
                    <div v-if="props.documents.quotations.length > 0">
                        <h3 class="font-medium">{{ $t("projects.quotations") }}</h3>
                        <ul>
                            <li v-for="doc in props.documents.quotations" :key="doc.id">
                                {{ doc.document_number }} — {{ doc.total_amount }} ·
                                <SalesStatusBadge
                                    :status="doc.status"
                                    :label="$t(`sales.${doc.status}`)"
                                />
                            </li>
                        </ul>
                    </div>
                    <div v-if="props.documents.orders.length > 0">
                        <h3 class="font-medium">{{ $t("projects.orders") }}</h3>
                        <ul>
                            <li v-for="doc in props.documents.orders" :key="doc.id">
                                {{ doc.document_number }} — {{ doc.total_amount }} ·
                                <SalesStatusBadge
                                    :status="doc.status"
                                    :label="$t(`sales.${doc.status}`)"
                                />
                            </li>
                        </ul>
                    </div>
                    <div v-if="props.documents.expenses.length > 0">
                        <h3 class="font-medium">{{ $t("projects.expenses_title") }}</h3>
                        <ul>
                            <li v-for="doc in props.documents.expenses" :key="doc.id">
                                {{ doc.expense_number }} — {{ doc.total_amount }} ·
                                <SalesStatusBadge
                                    :status="doc.status"
                                    :label="$t(`expenses.${doc.status}`)"
                                />
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
            <ConfirmDialog
                :open="confirmKind !== null"
                :title="$t('app.actions.confirm')"
                :message="confirmMessage"
                @confirm="runConfirmed"
                @cancel="confirmKind = null"
            />
        </div>
    </AppLayout>
</template>
