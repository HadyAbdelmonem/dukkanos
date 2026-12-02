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
        <h1>{{ $t("accounting.journal_create") }}</h1>

        <form @submit.prevent="submit">
            <label>
                {{ $t("accounting.journal_posted_at") }}
                <input v-model="form.posted_at" type="date" required />
            </label>
            <div v-if="form.errors.posted_at">{{ form.errors.posted_at }}</div>

            <label>
                {{ $t("app.currency") }}
                <input v-model="form.currency" type="text" required maxlength="3" />
            </label>
            <div v-if="form.errors.currency">{{ form.errors.currency }}</div>

            <label>
                {{ $t("accounting.exchange_rate") }}
                <input v-model="form.exchange_rate" type="number" step="any" min="0" required />
            </label>
            <div v-if="form.errors.exchange_rate">{{ form.errors.exchange_rate }}</div>

            <label>
                {{ $t("app.branch") }}
                <select v-model="form.branch_id">
                    <option value="">{{ $t("app.none") }}</option>
                    <option v-for="branch in props.branches" :key="branch.id" :value="branch.id">
                        {{ branch.name_ar }}
                    </option>
                </select>
            </label>

            <h2>{{ $t("accounting.journal_lines") }}</h2>
            <div v-for="(line, index) in form.lines" :key="index">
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
                <input
                    v-model="line.debit"
                    type="number"
                    step="any"
                    min="0"
                    :placeholder="$t('accounting.debit')"
                />
                <input
                    v-model="line.credit"
                    type="number"
                    step="any"
                    min="0"
                    :placeholder="$t('accounting.credit')"
                />
                <button type="button" :disabled="form.lines.length <= 2" @click="removeLine(index)">
                    {{ $t("app.actions.remove") }}
                </button>
            </div>
            <div v-if="form.errors.lines">{{ form.errors.lines }}</div>

            <button type="button" @click="addLine">{{ $t("app.actions.add_line") }}</button>
            <button type="submit" :disabled="form.processing">{{ $t("app.actions.save") }}</button>
        </form>
    </AppLayout>
</template>
