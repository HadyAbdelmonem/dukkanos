<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Manual journal (F4.5): date, currency, rate,
// branch, and dynamic lines. The document
// number is assigned by the server (JV-…).
const props = defineProps<{
    business: { id: number; name: string };
    accounts: {
        id: number;
        code: string;
        name_ar: string;
        account_type: string;
        is_active: boolean;
    }[];
    branches: { id: number; name_ar: string }[];
}>();

type Line = { gl_account_id: string; debit: string; credit: string };

const form = useForm({
    posted_at: new Date().toISOString().slice(0, 10),
    currency: "EGP",
    exchange_rate: "1",
    branch_id: "",
    lines: [
        { gl_account_id: "", debit: "", credit: "" },
        { gl_account_id: "", debit: "", credit: "" },
    ] as Line[],
});

function addLine(): void {
    form.lines.push({ gl_account_id: "", debit: "", credit: "" });
}

function removeLine(index: number): void {
    if (form.lines.length > 2) {
        form.lines.splice(index, 1);
    }
}

function submit(): void {
    form.transform((data) => ({
        ...data,
        branch_id: data.branch_id === "" ? null : Number(data.branch_id),
        lines: data.lines.map((line) => ({
            gl_account_id: Number(line.gl_account_id),
            debit: line.debit === "" ? "0" : line.debit,
            credit: line.credit === "" ? "0" : line.credit,
        })),
    })).post(`/businesses/${props.business.id}/accounting/journals`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("accounting.journal_create") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="submit"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="posted_at" class="block text-sm font-medium text-slate-700">
                            {{ $t("accounting.journal_posted_at") }}
                        </label>
                        <input
                            id="posted_at"
                            v-model="form.posted_at"
                            type="date"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <div v-if="form.errors.posted_at" class="mt-1 text-sm text-red-600">
                            {{ form.errors.posted_at }}
                        </div>
                    </div>

                    <div>
                        <label for="currency" class="block text-sm font-medium text-slate-700">
                            {{ $t("app.currency") }}
                        </label>
                        <input
                            id="currency"
                            v-model="form.currency"
                            type="text"
                            required
                            maxlength="3"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <div v-if="form.errors.currency" class="mt-1 text-sm text-red-600">
                            {{ form.errors.currency }}
                        </div>
                    </div>

                    <div>
                        <label for="exchange_rate" class="block text-sm font-medium text-slate-700">
                            {{ $t("accounting.exchange_rate") }}
                        </label>
                        <input
                            id="exchange_rate"
                            v-model="form.exchange_rate"
                            type="number"
                            step="any"
                            min="0"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <div v-if="form.errors.exchange_rate" class="mt-1 text-sm text-red-600">
                            {{ form.errors.exchange_rate }}
                        </div>
                    </div>

                    <div>
                        <label for="branch_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("app.branch") }}
                        </label>
                        <select
                            id="branch_id"
                            v-model="form.branch_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("app.none") }}</option>
                            <option
                                v-for="branch in props.branches"
                                :key="branch.id"
                                :value="branch.id"
                            >
                                {{ branch.name_ar }}
                            </option>
                        </select>
                    </div>
                </div>

                <h2 class="text-base font-semibold">{{ $t("accounting.journal_lines") }}</h2>
                <div
                    v-for="(line, index) in form.lines"
                    :key="index"
                    class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_auto] lg:items-end"
                >
                    <div>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("accounting.chart_account") }}
                        </label>
                        <select
                            v-model="line.gl_account_id"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("accounting.chart_of_accounts") }}</option>
                            <option
                                v-for="account in props.accounts.filter((a) => a.is_active)"
                                :key="account.id"
                                :value="account.id"
                            >
                                {{ account.code }} — {{ account.name_ar }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("accounting.debit") }}
                        </label>
                        <input
                            v-model="line.debit"
                            type="number"
                            step="any"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("accounting.credit") }}
                        </label>
                        <input
                            v-model="line.credit"
                            type="number"
                            step="any"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <button
                        type="button"
                        :disabled="form.lines.length <= 2"
                        class="rounded-lg border border-red-300 px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50 disabled:opacity-50"
                        @click="removeLine(index)"
                    >
                        {{ $t("app.actions.remove") }}
                    </button>
                </div>
                <div v-if="form.errors.lines" class="text-sm text-red-600">
                    {{ form.errors.lines }}
                </div>

                <div class="flex gap-2">
                    <button
                        type="button"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="addLine"
                    >
                        {{ $t("app.actions.add_line") }}
                    </button>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("app.actions.save") }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
