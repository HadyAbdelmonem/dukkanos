<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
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
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div>
                <h1 class="text-2xl font-bold">{{ props.asset.name }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t(`fixed_assets.category_${props.asset.category}`) }}
                    · {{ props.asset.account }}
                </p>
            </div>

            <dl class="grid grid-cols-2 gap-x-4 gap-y-1 rounded border p-4 text-sm">
                <dt class="text-slate-500">{{ $t("fixed_assets.acquisition_date") }}</dt>
                <dd>{{ props.asset.acquisition_date }}</dd>
                <dt class="text-slate-500">{{ $t("fixed_assets.cost") }}</dt>
                <dd>{{ props.asset.cost }}</dd>
                <dt class="text-slate-500">{{ $t("fixed_assets.salvage_value") }}</dt>
                <dd>{{ props.asset.salvage_value }}</dd>
                <dt class="text-slate-500">{{ $t("fixed_assets.useful_life_months") }}</dt>
                <dd>{{ props.asset.useful_life_months }}</dd>
                <dt class="text-slate-500">{{ $t("fixed_assets.depreciated") }}</dt>
                <dd>{{ props.asset.depreciated }}</dd>
                <dt class="text-slate-500">{{ $t("fixed_assets.book_value") }}</dt>
                <dd class="font-semibold">{{ props.asset.book_value }}</dd>
                <dt class="text-slate-500">{{ $t("fixed_assets.status") }}</dt>
                <dd>{{ $t(`fixed_assets.status_${props.asset.status}`) }}</dd>
            </dl>

            <div>
                <h2 class="text-lg font-semibold">{{ $t("fixed_assets.schedule") }}</h2>
                <table class="mt-2 w-full text-sm">
                    <thead>
                        <tr class="border-b text-start">
                            <th class="py-1 text-start">{{ $t("fixed_assets.period") }}</th>
                            <th class="py-1 text-start">{{ $t("fixed_assets.amount") }}</th>
                            <th class="py-1 text-start">{{ $t("fixed_assets.status") }}</th>
                            <th class="py-1 text-start">{{ $t("fixed_assets.journal") }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in props.schedule" :key="row.period" class="border-b">
                            <td class="py-1">{{ row.period }}</td>
                            <td class="py-1">{{ row.amount }}</td>
                            <td class="py-1">{{ $t(`fixed_assets.${row.status}`) }}</td>
                            <td class="py-1">
                                <a
                                    v-if="row.journal_id"
                                    class="text-cyan-700"
                                    :href="`/businesses/${props.business.id}/accounting/journals/${row.journal_id}`"
                                >
                                    {{ $t("fixed_assets.journal") }}
                                </a>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <form
                v-if="props.canManage && props.asset.status !== 'disposed'"
                class="flex flex-col gap-4 rounded border p-4"
                @submit.prevent="
                    disposeForm.post(
                        `/businesses/${props.business.id}/accounting/fixed-assets/${props.asset.id}/dispose`,
                    )
                "
            >
                <h2 class="text-lg font-semibold">{{ $t("fixed_assets.dispose") }}</h2>
                <p class="text-sm text-slate-500">
                    {{ $t("fixed_assets.disposal_hint") }}
                </p>

                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("fixed_assets.disposal_date") }}
                    <input
                        v-model="disposeForm.disposal_date"
                        type="date"
                        class="rounded border px-2 py-1"
                    />
                </label>

                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("fixed_assets.sale_amount") }}
                    <input
                        v-model="disposeForm.sale_amount"
                        type="number"
                        step="0.0001"
                        min="0"
                        class="rounded border px-2 py-1"
                    />
                </label>

                <label
                    v-if="Number(disposeForm.sale_amount) > 0"
                    class="flex flex-col gap-1 text-sm"
                >
                    {{ $t("fixed_assets.cash_account") }}
                    <select v-model="disposeForm.cash_account_id" class="rounded border px-2 py-1">
                        <option
                            v-for="account in props.cashAccounts"
                            :key="account.id"
                            :value="account.id"
                        >
                            {{ account.name_ar }}
                        </option>
                    </select>
                </label>

                <button
                    type="submit"
                    class="rounded bg-red-600 px-4 py-2 text-sm font-semibold text-white"
                    :disabled="disposeForm.processing"
                >
                    {{ $t("fixed_assets.dispose") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
