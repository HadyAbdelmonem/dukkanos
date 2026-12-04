<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Open a cash session (F9.2): the float is the cashier's physical
// count at open. The denomination count is optional; when given,
// the server checks it adds up to the float.
const props = defineProps<{
    business: { id: number; name: string };
    account: { id: number; name_ar: string; name_en: string; currency: string; type: string };
    denominations: string[];
}>();

const form = useForm({
    float_amount: "",
    denominations: {} as Record<string, number>,
});

function submit() {
    const denominations: Record<string, number> = {};
    for (const face of props.denominations) {
        const count = form.denominations[face];
        if (count !== undefined && count !== null && Number(count) > 0) {
            denominations[face] = Number(count);
        }
    }
    form.transform((data) => ({
        float_amount: data.float_amount,
        denominations: Object.keys(denominations).length > 0 ? denominations : null,
    })).post(`/businesses/${props.business.id}/cash-accounts/${props.account.id}/sessions`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-xl flex-col gap-6">
            <h1 class="text-2xl font-bold">{{ $t("cash_sessions.open_session") }}</h1>
            <p class="text-sm text-slate-500">
                {{ props.account.name_ar }} · {{ props.account.currency }}
            </p>

            <form
                @submit.prevent="submit"
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <div>
                    <label for="float_amount" class="block text-sm font-medium text-slate-700">
                        {{ $t("cash_sessions.float_amount") }}
                    </label>
                    <input
                        id="float_amount"
                        v-model="form.float_amount"
                        type="number"
                        step="0.0001"
                        min="0"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.float_amount" class="mt-1 text-xs text-red-600">
                        {{ form.errors.float_amount }}
                    </p>
                </div>

                <div>
                    <p class="text-sm font-medium text-slate-700">
                        {{ $t("cash_sessions.denominations") }}
                    </p>
                    <div class="mt-2 grid grid-cols-4 gap-2">
                        <label
                            v-for="face in props.denominations"
                            :key="face"
                            class="flex flex-col gap-1 text-xs text-slate-500"
                        >
                            {{ face }}
                            <input
                                v-model.number="form.denominations[face]"
                                type="number"
                                min="0"
                                step="1"
                                class="w-full rounded-lg border border-slate-300 px-2 py-1 text-sm"
                            />
                        </label>
                    </div>
                    <p v-if="form.errors.denominations" class="mt-1 text-xs text-red-600">
                        {{ form.errors.denominations }}
                    </p>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                >
                    {{ $t("cash_sessions.open_session") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
