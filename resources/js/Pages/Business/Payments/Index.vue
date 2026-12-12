<script setup lang="ts">
import { computed, ref } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import Pagination from "../../../Components/Pagination.vue";

// Payments list (F5.6): type, party, total,
// allocated, unapplied credit, status.
interface PaymentRow {
    id: number;
    document_number: string;
    payment_type: string;
    party_type: string | null;
    party_id: number | null;
    total_amount: string;
    currency: string;
    status: string;
    has_duplicate_reference: boolean;
    unapplied_amount: string;
    payment_date: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    payments: {
        data: PaymentRow[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    filters?: {
        search: string | null;
        payment_type: string | null;
        status: string | null;
        party_type: string | null;
        party_id: number | null;
        cash_account_id: number | null;
        date_from: string | null;
        date_to: string | null;
    };
    customers?: { id: number; name: string }[];
    suppliers?: { id: number; name: string }[];
    accounts?: { id: number; name_ar: string; name_en: string }[];
    canCreate?: boolean;
}>();

const partyType = ref(props.filters?.party_type ?? "");
const partyOptions = computed(() =>
    partyType.value === "supplier" ? (props.suppliers ?? []) : (props.customers ?? []),
);
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex items-center justify-between gap-4">
                    <div>
                        <h1 class="text-2xl font-bold">{{ $t("payments.title") }}</h1>
                        <p class="mt-1 text-sm text-slate-500">{{ props.business.name }}</p>
                    </div>
                    <a
                        v-if="props.canCreate"
                        :href="`/businesses/${props.business.id}/payments/create`"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white"
                    >
                        {{ $t("payments.create_payment") }}
                    </a>
                </div>
            </div>

            <form
                method="get"
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <label class="flex min-w-52 flex-1 flex-col gap-1 text-sm">
                    {{ $t("app.actions.search") }}
                    <input
                        type="search"
                        name="search"
                        :value="props.filters?.search ?? ''"
                        :placeholder="$t('payments.search_document')"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("payments.payment_type") }}
                    <select
                        name="payment_type"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("app.all") }}</option>
                        <option
                            value="receipt"
                            :selected="props.filters?.payment_type === 'receipt'"
                        >
                            {{ $t("payments.receipt") }}
                        </option>
                        <option
                            value="payment"
                            :selected="props.filters?.payment_type === 'payment'"
                        >
                            {{ $t("payments.payment") }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("payments.status") }}
                    <select
                        name="status"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("app.all") }}</option>
                        <option value="posted" :selected="props.filters?.status === 'posted'">
                            {{ $t("payments.posted") }}
                        </option>
                        <option value="reversed" :selected="props.filters?.status === 'reversed'">
                            {{ $t("payments.reversed") }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("payments.party") }}
                    <select
                        v-model="partyType"
                        name="party_type"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("app.all") }}</option>
                        <option value="customer">{{ $t("parties.customer") }}</option>
                        <option value="supplier">{{ $t("parties.supplier") }}</option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("payments.party") }}
                    <select
                        name="party_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("app.all") }}</option>
                        <option
                            v-for="party in partyOptions"
                            :key="party.id"
                            :value="party.id"
                            :selected="props.filters?.party_id === party.id"
                        >
                            {{ party.name }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("payments.account") }}
                    <select
                        name="cash_account_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("app.all") }}</option>
                        <option
                            v-for="account in props.accounts ?? []"
                            :key="account.id"
                            :value="account.id"
                            :selected="props.filters?.cash_account_id === account.id"
                        >
                            {{ account.name_ar }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("payments.date_from") }}
                    <input
                        type="date"
                        name="date_from"
                        :value="props.filters?.date_from ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("payments.date_to") }}
                    <input
                        type="date"
                        name="date_to"
                        :value="props.filters?.date_to ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("app.filter") }}
                </button>
                <a
                    :href="`/businesses/${props.business.id}/payments`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("payments.clear_filters") }}
                </a>
            </form>

            <EmptyState
                v-if="props.payments.data.length === 0"
                :title="$t('payments.no_payments')"
                message=""
            />

            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="payment in props.payments.data"
                    :key="payment.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <div class="flex items-center justify-between gap-4">
                        <a
                            :href="`/businesses/${props.business.id}/payments/${payment.id}`"
                            class="text-base font-semibold text-slate-900"
                        >
                            {{ payment.document_number }}
                        </a>
                        <span class="text-sm text-slate-500">
                            {{ payment.total_amount }} {{ payment.currency }}
                        </span>
                    </div>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $t(`payments.${payment.payment_type}`) }}
                        ·
                        {{ $t("payments.unapplied_amount") }}: {{ payment.unapplied_amount }}
                        ·
                        {{ $t(`payments.${payment.status}`) }}
                        <template v-if="payment.payment_date">
                            · {{ $date(payment.payment_date) }}
                        </template>
                    </p>
                    <p v-if="payment.has_duplicate_reference" class="mt-1 text-sm text-amber-600">
                        {{ $t("payments.duplicate_reference_warning") }}
                    </p>
                </li>
            </ul>

            <Pagination :links="props.payments.links" />
        </div>
    </AppLayout>
</template>
