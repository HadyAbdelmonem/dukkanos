<script setup lang="ts">
import { formatCalendarDate } from "../../../utils/format";
import DateField from "../../../Components/DateField.vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import Pagination from "../../../Components/Pagination.vue";

// Cheques (F9.5): one row per cheque, soonest due first. The
// "due soon" filter is the due-date calendar the shop checks
// each morning: cheques due within 7 days that are still in
// hand, deposited, or issued.
interface ChequeRow {
    id: number;
    direction: string;
    document_number: string;
    bank_name: string;
    cheque_number: string;
    amount: string;
    currency: string;
    status: string;
    due_date: string;
    customer: { id: number; name: string } | null;
    supplier: { id: number; name: string } | null;
    endorsed_supplier: { id: number; name: string } | null;
}

interface Paginator {
    data: ChequeRow[];
    current_page: number;
    last_page: number;
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    cheques: Paginator;
    filters: {
        search?: string;
        direction?: string;
        status?: string;
        party_id?: string;
        due_soon?: string;
        due_from?: string;
        due_to?: string;
    };
    branches: { id: number; name_ar: string }[];
    customers?: { id: number; name: string }[];
    suppliers?: { id: number; name: string }[];
    canManage: boolean;
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex items-center justify-between gap-4">
                    <h1 class="text-2xl font-bold">{{ $t("cheques.title") }}</h1>
                    <a
                        v-if="props.canManage"
                        :href="`/businesses/${props.business.id}/cheques/create`"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white"
                    >
                        {{ $t("cheques.new_cheque") }}
                    </a>
                </div>
            </div>

            <form
                method="get"
                :action="`/businesses/${props.business.id}/cheques`"
                class="grid grid-cols-2 gap-3 rounded-xl border border-slate-200 bg-white p-4 text-sm shadow-sm md:grid-cols-3"
            >
                <div class="col-span-2 md:col-span-3">
                    <label class="block text-xs text-slate-500">
                        {{ $t("app.actions.search") }}
                    </label>
                    <input
                        type="search"
                        name="search"
                        :value="props.filters.search ?? ''"
                        :placeholder="$t('cheques.search_document')"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                    />
                </div>
                <div>
                    <label class="block text-xs text-slate-500">{{ $t("cheques.party") }}</label>
                    <select
                        name="party_id"
                        :value="props.filters.party_id ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                    >
                        <option value="">—</option>
                        <optgroup :label="$t('cheques.customer')">
                            <option
                                v-for="customer in props.customers ?? []"
                                :key="`c-${customer.id}`"
                                :value="customer.id"
                            >
                                {{ customer.name }}
                            </option>
                        </optgroup>
                        <optgroup :label="$t('cheques.supplier')">
                            <option
                                v-for="supplier in props.suppliers ?? []"
                                :key="`s-${supplier.id}`"
                                :value="supplier.id"
                            >
                                {{ supplier.name }}
                            </option>
                        </optgroup>
                    </select>
                </div>
                <div>
                    <label class="block text-xs text-slate-500">{{
                        $t("cheques.direction")
                    }}</label>
                    <select
                        name="direction"
                        :value="props.filters.direction ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                    >
                        <option value="">—</option>
                        <option value="received">{{ $t("cheques.received") }}</option>
                        <option value="issued">{{ $t("cheques.issued") }}</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs text-slate-500">{{ $t("cheques.status") }}</label>
                    <select
                        name="status"
                        :value="props.filters.status ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5"
                    >
                        <option value="">—</option>
                        <option value="in_hand">{{ $t("cheques.in_hand") }}</option>
                        <option value="deposited">{{ $t("cheques.deposited") }}</option>
                        <option value="collected">{{ $t("cheques.collected") }}</option>
                        <option value="bounced">{{ $t("cheques.bounced") }}</option>
                        <option value="returned">{{ $t("cheques.returned") }}</option>
                        <option value="endorsed">{{ $t("cheques.endorsed") }}</option>
                        <option value="cancelled">{{ $t("cheques.cancelled") }}</option>
                        <option value="issued">{{ $t("cheques.issued_status") }}</option>
                        <option value="cleared">{{ $t("cheques.cleared") }}</option>
                    </select>
                </div>
                <div class="flex items-end gap-2">
                    <label class="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            name="due_soon"
                            value="1"
                            :checked="props.filters.due_soon === '1'"
                        />
                        {{ $t("cheques.due_soon") }}
                    </label>
                </div>
                <div>
                    <label class="block text-xs text-slate-500">
                        {{ $t("cheques.from") }}
                    </label>
                    <DateField
                        name="due_from"
                        :model-value="props.filters.due_from ?? ''"
                        :aria-label="$t('cheques.from')"
                    />
                </div>
                <div>
                    <label class="block text-xs text-slate-500">
                        {{ $t("cheques.to") }}
                    </label>
                    <DateField
                        name="due_to"
                        :model-value="props.filters.due_to ?? ''"
                        :aria-label="$t('cheques.to')"
                    />
                </div>
                <div class="flex items-end">
                    <button
                        type="submit"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white"
                    >
                        {{ $t("app.filter") }}
                    </button>
                </div>
            </form>

            <EmptyState v-if="props.cheques.data.length === 0" :title="$t('cheques.no_cheques')" />

            <div v-else class="flex flex-col gap-3">
                <a
                    v-for="cheque in props.cheques.data"
                    :key="cheque.id"
                    :href="`/businesses/${props.business.id}/cheques/${cheque.id}`"
                    class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                >
                    <div class="flex items-center justify-between gap-3">
                        <div class="font-semibold">{{ cheque.document_number }}</div>
                        <span
                            class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                        >
                            {{ $t(`cheques.${cheque.status}`) }}
                        </span>
                    </div>
                    <dl class="mt-3 grid grid-cols-3 gap-3 text-sm">
                        <div>
                            <dt class="text-xs text-slate-500">
                                {{ $t("cheques.direction") }}
                            </dt>
                            <dd class="font-medium">
                                {{ $t(`cheques.${cheque.direction}`) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">
                                {{ $t("cheques.amount") }}
                            </dt>
                            <dd class="font-medium">{{ cheque.amount }} {{ cheque.currency }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">
                                {{ $t("cheques.due_date") }}
                            </dt>
                            <dd class="font-medium">{{ formatCalendarDate(cheque.due_date) }}</dd>
                        </div>
                    </dl>
                    <p class="mt-2 text-xs text-slate-500">
                        {{ cheque.bank_name }} · {{ cheque.cheque_number }} ·
                        {{
                            cheque.customer?.name ??
                            cheque.supplier?.name ??
                            cheque.endorsed_supplier?.name ??
                            "—"
                        }}
                    </p>
                </a>
            </div>

            <Pagination :links="props.cheques.links" />
        </div>
    </AppLayout>
</template>
