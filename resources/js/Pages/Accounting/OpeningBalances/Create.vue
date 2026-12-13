<script setup lang="ts">
import { computed } from "vue";
import { money } from "../../../utils/format";
import { Link, useForm } from "@inertiajs/vue3";
import SearchSelect from "../../../Components/SearchSelect.vue";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Opening balances wizard (F4.6): one amount
// per category, plus optional "other" lines on
// any account. The review shows the computed
// equity plug and the balanced totals.
const props = defineProps<{
    business: { id: number; name: string };
    mappings: {
        role: string;
        name_ar: string;
        account: { id: number; code: string; name_ar: string } | null;
    }[];
    accounts: {
        id: number;
        code: string;
        name_ar: string;
        account_type: string;
        is_active: boolean;
    }[];
}>();

type OtherLine = { gl_account_id: number | string; side: string; amount: string };

const form = useForm({
    posted_at: new Date().toISOString().slice(0, 10),
    balances: { cash: "", bank: "", e_wallet: "", receivables: "", inventory: "", payables: "" },
    other_lines: [] as OtherLine[],
});

const categories = [
    { key: "cash", label: "accounting.opening_cash", side: "debit" },
    { key: "bank", label: "accounting.opening_bank", side: "debit" },
    { key: "e_wallet", label: "accounting.opening_e_wallet", side: "debit" },
    { key: "receivables", label: "accounting.opening_receivables", side: "debit" },
    { key: "inventory", label: "accounting.opening_inventory", side: "debit" },
    { key: "payables", label: "accounting.opening_payables", side: "credit" },
] as const;

function num(value: string): number {
    const parsed = Number(value);
    return Number.isFinite(parsed) && parsed > 0 ? parsed : 0;
}

const debitTotal = computed(() => {
    let total = 0;
    for (const category of categories.filter((c) => c.side === "debit")) {
        total += num(form.balances[category.key]);
    }
    for (const line of form.other_lines.filter((l) => l.side === "debit")) {
        total += num(line.amount);
    }
    return total;
});

const creditTotal = computed(() => {
    let total = 0;
    for (const category of categories.filter((c) => c.side === "credit")) {
        total += num(form.balances[category.key]);
    }
    for (const line of form.other_lines.filter((l) => l.side === "credit")) {
        total += num(line.amount);
    }
    return total;
});

const plug = computed(() => Math.abs(debitTotal.value - creditTotal.value));

function addOtherLine(): void {
    form.other_lines.push({ gl_account_id: "", side: "debit", amount: "" });
}

function removeOtherLine(index: number): void {
    form.other_lines.splice(index, 1);
}

const accountOptions = computed(() =>
    props.accounts
        .filter((a) => a.is_active)
        .map((a) => ({ id: a.id, label: `${a.code} — ${a.name_ar}` })),
);

// A category with an amount but no mapped account (or an
// unmapped equity plug) will be refused by the backend —
// block saving in the UI with the explanation instead.
const unmappedBlocking = computed(() => {
    const plugUnmapped = mappingFor("opening_balance_equity")?.account == null;
    if (plugUnmapped && plug.value > 0) {
        return true;
    }
    return categories.some(
        (category) =>
            num(form.balances[category.key]) > 0 && mappingFor(category.key)?.account == null,
    );
});

function balanceError(key: string): string | undefined {
    return (form.errors as Record<string, string>)[`balances.${key}`];
}

function otherLineError(index: number, field: string): string | undefined {
    return (form.errors as Record<string, string>)[`other_lines.${index}.${field}`];
}

function mappingFor(role: string) {
    return props.mappings.find((m) => m.role === role);
}

function submit(): void {
    form.transform((data) => ({
        ...data,
        other_lines: data.other_lines.map((line) => ({
            gl_account_id: Number(line.gl_account_id),
            side: line.side,
            amount: line.amount === "" ? "0" : line.amount,
        })),
    })).post(`/businesses/${props.business.id}/accounting/opening-balances`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("accounting.opening_balances") }}</h1>
                <Link
                    :href="`/businesses/${props.business.id}/accounting/opening-balances/import`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("accounting.opening_import_link") }}
                </Link>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                novalidate
                @submit.prevent="submit"
            >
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
                        {{ $datetime(form.errors.posted_at) }}
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div v-for="category in categories" :key="category.key">
                        <label
                            :for="`balance-${category.key}`"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t(category.label) }}
                            <span
                                v-if="mappingFor(category.key)?.account"
                                class="font-normal text-slate-500"
                            >
                                — {{ mappingFor(category.key)?.account?.code }}
                                {{ mappingFor(category.key)?.account?.name_ar }}
                            </span>
                            <span v-else class="font-normal text-slate-500">
                                — {{ $t("accounting.mapping_unmapped") }}
                            </span>
                        </label>
                        <input
                            :id="`balance-${category.key}`"
                            v-model="form.balances[category.key]"
                            type="number"
                            step="any"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <div v-if="balanceError(category.key)" class="mt-1 text-sm text-red-600">
                            {{ balanceError(category.key) }}
                        </div>
                    </div>
                </div>

                <h2 class="text-base font-semibold">{{ $t("accounting.opening_other") }}</h2>
                <div
                    v-for="(line, index) in form.other_lines"
                    :key="index"
                    class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_auto] lg:items-end"
                >
                    <div>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("accounting.chart_account") }}
                        </label>
                        <SearchSelect
                            v-model="line.gl_account_id"
                            :options="accountOptions"
                            class="mt-1"
                        />
                        <div
                            v-if="otherLineError(index, 'gl_account_id')"
                            class="mt-1 text-sm text-red-600"
                        >
                            {{ otherLineError(index, "gl_account_id") }}
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("opening_import.side") }}
                        </label>
                        <select
                            v-model="line.side"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="debit">{{ $t("accounting.debit") }}</option>
                            <option value="credit">{{ $t("accounting.credit") }}</option>
                        </select>
                        <div v-if="otherLineError(index, 'side')" class="mt-1 text-sm text-red-600">
                            {{ otherLineError(index, "side") }}
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("opening_import.amount") }}
                        </label>
                        <input
                            v-model="line.amount"
                            type="number"
                            step="any"
                            min="0"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <div
                            v-if="otherLineError(index, 'amount')"
                            class="mt-1 text-sm text-red-600"
                        >
                            {{ otherLineError(index, "amount") }}
                        </div>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg border border-red-300 px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50"
                        @click="removeOtherLine(index)"
                    >
                        {{ $t("app.actions.remove") }}
                    </button>
                </div>
                <button
                    type="button"
                    class="self-start rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="addOtherLine"
                >
                    {{ $t("app.actions.add_line") }}
                </button>

                <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm">
                    <p>{{ $t("accounting.debit") }}: {{ money(debitTotal, null) }}</p>
                    <p class="mt-1">
                        {{ $t("accounting.credit") }}: {{ money(creditTotal, null) }}
                    </p>
                    <p class="mt-1 font-medium">
                        {{ $t("accounting.opening_equity_plug") }}: {{ money(plug, null) }}
                    </p>
                </div>
                <div v-if="form.errors.balances" class="text-sm text-red-600">
                    {{ form.errors.balances }}
                </div>
                <p
                    v-if="unmappedBlocking"
                    class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
                >
                    {{ $t("accounting.opening_unmapped_block") }}
                </p>

                <button
                    type="submit"
                    :disabled="form.processing || unmappedBlocking"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("app.actions.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
