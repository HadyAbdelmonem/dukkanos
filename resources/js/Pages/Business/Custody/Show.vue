<script setup lang="ts">
// Custody & advances (F9.7): one custody's detail — the
// issue, its expense receipts, and the settle / return
// forms. A settlement posts Dr the receipt's category / Cr
// custody 1421; a return puts the cash back into the account
// it came from.
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import PrintButton from "../../../Components/PrintButton.vue";

interface Settlement {
    id: number;
    amount: string;
    description: string;
    receipt_number: string | null;
    category: { code: string; name: string } | null;
    settled_at: string;
}

interface CategoryOption {
    id: number;
    code: string;
    name: string;
}

interface Custody {
    id: number;
    document_number: string;
    employee: { id: number | null; name: string | null };
    account: { id: number; name: string } | null;
    amount: string;
    settled_amount: string;
    returned_amount: string;
    remaining: string;
    status: string;
    issued_date: string;
    purpose: string | null;
    notes: string | null;
    settlements: Settlement[];
}

const props = defineProps<{
    business: { id: number; name: string };
    custody: Custody;
    expenseCategories: CategoryOption[];
    canManage: boolean;
}>();

const settleForm = useForm({
    gl_account_id: "",
    amount: "",
    description: "",
    receipt_number: "",
    settled_at: "",
    attachment: null as File | null,
});

const returnForm = useForm({
    amount: "",
    returned_at: "",
});

const submitSettle = (): void => {
    settleForm.post(`/businesses/${props.business.id}/custody/${props.custody.id}/settle`, {
        forceFormData: true,
    });
};

const submitReturn = (): void => {
    returnForm.post(`/businesses/${props.business.id}/custody/${props.custody.id}/return`);
};

const onAttachment = (event: Event): void => {
    const input = event.target as HTMLInputElement;
    settleForm.attachment = input.files?.[0] ?? null;
};

const statusLabel = (status: string): string => {
    if (status === "open") return "custody.open";
    return "custody.settled";
};
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">
                    {{ props.custody.document_number }}
                </h1>
                <div class="flex gap-2">
                    <PrintButton label-key="custody.print_custody" />
                    <a
                        :href="`/businesses/${props.business.id}/custody`"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium"
                    >
                        {{ $t("custody.title") }}
                    </a>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 text-sm shadow-sm">
                <dl class="grid grid-cols-2 gap-3">
                    <div>
                        <dt class="text-xs text-slate-500">
                            {{ $t("custody.employee") }}
                        </dt>
                        <dd class="font-medium">
                            {{ props.custody.employee.name }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">
                            {{ $t("custody.cash_account") }}
                        </dt>
                        <dd class="font-medium">
                            {{ props.custody.account?.name ?? "—" }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">
                            {{ $t("custody.amount") }}
                        </dt>
                        <dd class="font-medium">{{ props.custody.amount }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">
                            {{ $t("custody.remaining") }}
                        </dt>
                        <dd class="font-medium">
                            {{ props.custody.remaining }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">
                            {{ $t("custody.settled_amount") }}
                        </dt>
                        <dd>{{ props.custody.settled_amount }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">
                            {{ $t("custody.returned_amount") }}
                        </dt>
                        <dd>{{ props.custody.returned_amount }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">
                            {{ $t("custody.issued_date") }}
                        </dt>
                        <dd>{{ $date(props.custody.issued_date) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">
                            {{ $t("custody.status") }}
                        </dt>
                        <dd>{{ $t(statusLabel(props.custody.status)) }}</dd>
                    </div>
                    <div v-if="props.custody.purpose">
                        <dt class="text-xs text-slate-500">
                            {{ $t("custody.purpose") }}
                        </dt>
                        <dd>{{ props.custody.purpose }}</dd>
                    </div>
                </dl>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white shadow-sm">
                <h2 class="border-b px-4 py-2 font-medium">
                    {{ $t("custody.settle_custody") }}
                </h2>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b text-start text-xs text-slate-500">
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.settled_at") }}
                            </th>
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.description") }}
                            </th>
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.category") }}
                            </th>
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.receipt_number") }}
                            </th>
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.amount") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="settlement in props.custody.settlements"
                            :key="settlement.id"
                            class="border-b last:border-0"
                        >
                            <td class="px-4 py-2">{{ $datetime(settlement.settled_at) }}</td>
                            <td class="px-4 py-2">
                                {{ settlement.description }}
                            </td>
                            <td class="px-4 py-2">
                                {{ settlement.category?.name ?? "—" }}
                            </td>
                            <td class="px-4 py-2">
                                {{ settlement.receipt_number ?? "—" }}
                            </td>
                            <td class="px-4 py-2">{{ settlement.amount }}</td>
                        </tr>
                    </tbody>
                </table>
                <EmptyState
                    v-if="props.custody.settlements.length === 0"
                    :title="$t('custody.no_settlements')"
                />
            </div>

            <div
                v-if="props.canManage && props.custody.status === 'open'"
                class="grid gap-6 md:grid-cols-2"
            >
                <form
                    class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 text-sm shadow-sm"
                    @submit.prevent="submitSettle"
                >
                    <h2 class="font-medium">
                        {{ $t("custody.settle_custody") }}
                    </h2>
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("custody.category")
                        }}</label>
                        <select
                            v-model="settleForm.gl_account_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        >
                            <option value="">—</option>
                            <option
                                v-for="category in props.expenseCategories"
                                :key="category.id"
                                :value="category.id"
                            >
                                {{ category.code }} · {{ category.name }}
                            </option>
                        </select>
                        <p v-if="settleForm.errors.gl_account_id" class="mt-1 text-xs text-red-600">
                            {{ settleForm.errors.gl_account_id }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("custody.amount")
                        }}</label>
                        <input
                            v-model="settleForm.amount"
                            type="number"
                            step="0.0001"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        />
                        <p v-if="settleForm.errors.amount" class="mt-1 text-xs text-red-600">
                            {{ settleForm.errors.amount }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("custody.description")
                        }}</label>
                        <input
                            v-model="settleForm.description"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        />
                        <p v-if="settleForm.errors.description" class="mt-1 text-xs text-red-600">
                            {{ settleForm.errors.description }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("custody.receipt_number")
                        }}</label>
                        <input
                            v-model="settleForm.receipt_number"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        />
                        <p
                            v-if="settleForm.errors.receipt_number"
                            class="mt-1 text-xs text-red-600"
                        >
                            {{ settleForm.errors.receipt_number }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("custody.settled_at")
                        }}</label>
                        <input
                            v-model="settleForm.settled_at"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        />
                        <p v-if="settleForm.errors.settled_at" class="mt-1 text-xs text-red-600">
                            {{ $datetime(settleForm.errors.settled_at) }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("custody.attachment")
                        }}</label>
                        <input
                            type="file"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                            @change="onAttachment"
                        />
                    </div>
                    <button
                        type="submit"
                        :disabled="settleForm.processing"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("custody.settle_custody") }}
                    </button>
                </form>

                <form
                    class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 text-sm shadow-sm"
                    @submit.prevent="submitReturn"
                >
                    <h2 class="font-medium">
                        {{ $t("custody.return_custody") }}
                    </h2>
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("custody.amount")
                        }}</label>
                        <input
                            v-model="returnForm.amount"
                            type="number"
                            step="0.0001"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        />
                        <p v-if="returnForm.errors.amount" class="mt-1 text-xs text-red-600">
                            {{ returnForm.errors.amount }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs text-slate-500">{{
                            $t("custody.returned_at")
                        }}</label>
                        <input
                            v-model="returnForm.returned_at"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                        />
                        <p v-if="returnForm.errors.returned_at" class="mt-1 text-xs text-red-600">
                            {{ $datetime(returnForm.errors.returned_at) }}
                        </p>
                    </div>
                    <button
                        type="submit"
                        :disabled="returnForm.processing"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("custody.return_custody") }}
                    </button>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
