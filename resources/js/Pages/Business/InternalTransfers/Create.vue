<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Create an internal transfer (F5.8). The
// money moves at dispatch, not here.
interface AccountOption {
    id: number;
    name_ar: string;
    name_en: string;
    type: string;
    currency: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    accounts: AccountOption[];
}>();

const form = useForm({
    from_account_id: props.accounts[0]?.id ?? 0,
    to_account_id: props.accounts[1]?.id ?? 0,
    amount: "",
    fee_amount: "",
    in_transit: false,
    notes: "",
});

function submit(): void {
    form.post(`/businesses/${props.business.id}/internal-transfers`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("internal_transfers.create") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="submit"
            >
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("internal_transfers.from_account") }}
                    <select
                        v-model="form.from_account_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="account in props.accounts"
                            :key="account.id"
                            :value="account.id"
                        >
                            {{ account.name_ar }} ({{ account.currency }})
                        </option>
                    </select>
                </label>

                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("internal_transfers.to_account") }}
                    <select
                        v-model="form.to_account_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="account in props.accounts"
                            :key="account.id"
                            :value="account.id"
                        >
                            {{ account.name_ar }} ({{ account.currency }})
                        </option>
                    </select>
                </label>

                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("internal_transfers.amount") }}
                    <input
                        v-model="form.amount"
                        type="number"
                        step="0.0001"
                        min="0"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>

                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("internal_transfers.fee_amount") }}
                    <input
                        v-model="form.fee_amount"
                        type="number"
                        step="0.0001"
                        min="0"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>

                <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                    <input v-model="form.in_transit" type="checkbox" class="size-4" />
                    {{ $t("internal_transfers.in_transit") }}
                </label>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("internal_transfers.create") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
