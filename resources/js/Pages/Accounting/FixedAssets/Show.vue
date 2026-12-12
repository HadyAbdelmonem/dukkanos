<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import FieldError from "../../../Components/FieldError.vue";
import PrintButton from "../../../Components/PrintButton.vue";
import SearchSelect from "../../../Components/SearchSelect.vue";
import AppLayout from "../../../Layouts/AppLayout.vue";

// One fixed asset (F11.5): its figures, the depreciation
// schedule (posted months link to their journals), and the
// disposal form.
interface AssetRow {
    id: number;
    name: string;
    category: string;
    account: string | null;
    acquisition_date: string;
    cost: string;
    salvage_value: string;
    useful_life_months: number;
    status: string;
    book_value: string;
    depreciated: string;
    acquisition_journal_id: number | null;
    disposed_at: string | null;
    disposal_sale_amount: string | null;
    disposal_journal_id: number | null;
    notes: string | null;
    url: string;
}

interface ScheduleRow {
    period: string;
    status: string;
    amount: string;
    journal_id: number | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    asset: AssetRow;
    schedule: ScheduleRow[];
    canManage: boolean;
    cashAccounts: { id: number; name_ar: string; type: string }[];
    currentMonth: string;
}>();

const disposeForm = useForm({
    disposal_date: "",
    sale_amount: "0",
    cash_account_id: null as number | null,
    notes: "",
});

function dispose(): void {
    if (!confirm(trans("fixed_assets.dispose_confirm"))) {
        return;
    }
    disposeForm.post(
        `/businesses/${props.business.id}/accounting/fixed-assets/${props.asset.id}/dispose`,
    );
}

function statusBadgeClass(status: string): string {
    if (status === "active") {
        return "bg-emerald-100 text-emerald-800";
    }
    if (status === "disposed") {
        return "bg-red-100 text-red-800";
    }
    return "bg-slate-200 text-slate-700";
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <h1 class="text-2xl font-bold">{{ props.asset.name }}</h1>
                    <PrintButton />
                </div>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t(`fixed_assets.category_${props.asset.category}`) }}
                    · {{ props.asset.account }}
                </p>
            </div>

            <dl
                class="grid grid-cols-2 gap-x-4 gap-y-1 rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm"
            >
                <dt class="text-slate-500">{{ $t("fixed_assets.acquisition_date") }}</dt>
                <dd class="font-medium">{{ $date(props.asset.acquisition_date) }}</dd>
                <dt class="text-slate-500">{{ $t("fixed_assets.cost") }}</dt>
                <dd class="font-medium">{{ props.asset.cost }}</dd>
                <dt class="text-slate-500">{{ $t("fixed_assets.salvage_value") }}</dt>
                <dd class="font-medium">{{ props.asset.salvage_value }}</dd>
                <dt class="text-slate-500">{{ $t("fixed_assets.useful_life_months") }}</dt>
                <dd class="font-medium">{{ props.asset.useful_life_months }}</dd>
                <dt class="text-slate-500">{{ $t("fixed_assets.depreciated") }}</dt>
                <dd class="font-medium">{{ props.asset.depreciated }}</dd>
                <dt class="text-slate-500">{{ $t("fixed_assets.book_value") }}</dt>
                <dd class="font-semibold">{{ props.asset.book_value }}</dd>
                <dt class="text-slate-500">{{ $t("fixed_assets.status") }}</dt>
                <dd>
                    <span
                        class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                        :class="statusBadgeClass(props.asset.status)"
                    >
                        {{ $t(`fixed_assets.status_${props.asset.status}`) }}
                    </span>
                </dd>
                <template v-if="props.asset.notes">
                    <dt class="text-slate-500">{{ $t("fixed_assets.notes") }}</dt>
                    <dd class="font-medium">{{ props.asset.notes }}</dd>
                </template>
                <template v-if="props.asset.disposed_at">
                    <dt class="text-slate-500">{{ $t("fixed_assets.disposed_at") }}</dt>
                    <dd class="font-medium">{{ $datetime(props.asset.disposed_at) }}</dd>
                </template>
                <template v-if="props.asset.disposal_sale_amount !== null">
                    <dt class="text-slate-500">{{ $t("fixed_assets.sale_amount") }}</dt>
                    <dd class="font-medium">{{ props.asset.disposal_sale_amount }}</dd>
                </template>
                <template v-if="props.asset.acquisition_journal_id">
                    <dt class="text-slate-500">{{ $t("fixed_assets.acquisition_journal") }}</dt>
                    <dd>
                        <a
                            class="font-medium text-cyan-700 hover:underline"
                            :href="`/businesses/${props.business.id}/accounting/journals/${props.asset.acquisition_journal_id}`"
                        >
                            {{ $t("fixed_assets.journal") }}
                        </a>
                    </dd>
                </template>
                <template v-if="props.asset.disposal_journal_id">
                    <dt class="text-slate-500">{{ $t("fixed_assets.disposal_journal") }}</dt>
                    <dd>
                        <a
                            class="font-medium text-cyan-700 hover:underline"
                            :href="`/businesses/${props.business.id}/accounting/journals/${props.asset.disposal_journal_id}`"
                        >
                            {{ $t("fixed_assets.journal") }}
                        </a>
                    </dd>
                </template>
            </dl>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("fixed_assets.schedule") }}</h2>
                <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("fixed_assets.period") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("fixed_assets.amount") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("fixed_assets.status") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("fixed_assets.journal") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in props.schedule"
                                :key="row.period"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">{{ row.period }}</td>
                                <td class="px-4 py-2">{{ row.amount }}</td>
                                <td class="px-4 py-2">
                                    <span
                                        class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                                        :class="
                                            row.status === 'posted'
                                                ? 'bg-emerald-100 text-emerald-800'
                                                : 'bg-amber-100 text-amber-800'
                                        "
                                    >
                                        {{ $t(`fixed_assets.${row.status}`) }}
                                    </span>
                                </td>
                                <td class="px-4 py-2">
                                    <a
                                        v-if="row.journal_id"
                                        class="font-medium text-cyan-700 hover:underline"
                                        :href="`/businesses/${props.business.id}/accounting/journals/${row.journal_id}`"
                                    >
                                        {{ $t("fixed_assets.journal") }}
                                    </a>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <form
                v-if="props.canManage && props.asset.status !== 'disposed'"
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="dispose"
            >
                <h2 class="text-base font-semibold">{{ $t("fixed_assets.dispose") }}</h2>
                <p class="text-sm text-slate-500">
                    {{ $t("fixed_assets.disposal_hint") }}
                </p>

                <div>
                    <label for="disposal_date" class="block text-sm font-medium text-slate-700">
                        {{ $t("fixed_assets.disposal_date") }}
                    </label>
                    <input
                        id="disposal_date"
                        v-model="disposeForm.disposal_date"
                        type="date"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <FieldError :message="disposeForm.errors.disposal_date" />
                </div>

                <div>
                    <label for="sale_amount" class="block text-sm font-medium text-slate-700">
                        {{ $t("fixed_assets.sale_amount") }}
                    </label>
                    <input
                        id="sale_amount"
                        v-model="disposeForm.sale_amount"
                        type="number"
                        step="0.0001"
                        min="0"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <FieldError :message="disposeForm.errors.sale_amount" />
                </div>

                <div v-if="Number(disposeForm.sale_amount) > 0">
                    <label for="cash_account_id" class="block text-sm font-medium text-slate-700">
                        {{ $t("fixed_assets.cash_account") }}
                    </label>
                    <SearchSelect
                        id="cash_account_id"
                        v-model="disposeForm.cash_account_id"
                        :options="
                            props.cashAccounts.map((account) => ({
                                id: account.id,
                                label: account.name_ar,
                            }))
                        "
                    />
                    <FieldError :message="disposeForm.errors.cash_account_id" />
                </div>

                <div>
                    <label for="dispose_notes" class="block text-sm font-medium text-slate-700">
                        {{ $t("fixed_assets.notes") }}
                    </label>
                    <textarea
                        id="dispose_notes"
                        v-model="disposeForm.notes"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    ></textarea>
                    <FieldError :message="disposeForm.errors.notes" />
                </div>

                <button
                    type="submit"
                    class="self-start rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50 disabled:opacity-50"
                    :disabled="disposeForm.processing"
                >
                    {{ $t("fixed_assets.dispose") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
