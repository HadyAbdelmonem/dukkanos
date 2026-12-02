<script setup lang="ts">
import { computed } from "vue";
import { useForm } from "@inertiajs/vue3";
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

type OtherLine = { gl_account_id: string; side: string; amount: string };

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
        <h1>{{ $t("accounting.opening_balances") }}</h1>

        <form @submit.prevent="submit">
            <label>
                {{ $t("accounting.journal_posted_at") }}
                <input v-model="form.posted_at" type="date" required />
            </label>
            <div v-if="form.errors.posted_at">{{ form.errors.posted_at }}</div>

            <div v-for="category in categories" :key="category.key">
                <label>
                    {{ $t(category.label) }}
                    <span v-if="mappingFor(category.key)?.account">
                        — {{ mappingFor(category.key)?.account?.code }}
                        {{ mappingFor(category.key)?.account?.name_ar }}
                    </span>
                    <span v-else> — {{ $t("accounting.mapping_unmapped") }}</span>
                    <input v-model="form.balances[category.key]" type="number" step="any" min="0" />
                </label>
            </div>

            <h2>{{ $t("accounting.opening_other") }}</h2>
            <div v-for="(line, index) in form.other_lines" :key="index">
                <select v-model="line.gl_account_id" required>
                    <option value="">{{ $t("accounting.chart_of_accounts") }}</option>
                    <option
                        v-for="account in props.accounts.filter((a) => a.is_active)"
                        :key="account.id"
                        :value="account.id"
                    >
                        {{ account.code }} — {{ account.name_ar }}
                    </option>
                </select>
                <select v-model="line.side">
                    <option value="debit">{{ $t("accounting.debit") }}</option>
                    <option value="credit">{{ $t("accounting.credit") }}</option>
                </select>
                <input v-model="line.amount" type="number" step="any" min="0" />
                <button type="button" @click="removeOtherLine(index)">
                    {{ $t("app.actions.remove") }}
                </button>
            </div>
            <button type="button" @click="addOtherLine">{{ $t("app.actions.add_line") }}</button>

            <p>{{ $t("accounting.debit") }}: {{ debitTotal.toFixed(4) }}</p>
            <p>{{ $t("accounting.credit") }}: {{ creditTotal.toFixed(4) }}</p>
            <p>{{ $t("accounting.opening_equity_plug") }}: {{ plug.toFixed(4) }}</p>
            <div v-if="form.errors.balances">{{ form.errors.balances }}</div>

            <button type="submit" :disabled="form.processing">{{ $t("app.actions.save") }}</button>
        </form>
    </AppLayout>
</template>
