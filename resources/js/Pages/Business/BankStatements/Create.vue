<script setup lang="ts">
import { computed, ref } from "vue";
import { money } from "../../../utils/format";
import { useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Import a bank/wallet statement from CSV
// (F11.4, D1): header date,reference,
// description,amount; the stated closing
// must equal opening + the lines.
const props = defineProps<{
    business: { id: number; name: string };
    account: { id: number; name_ar: string; name_en: string; currency: string };
}>();

const form = useForm({
    period_from: "",
    period_to: "",
    opening_balance: "",
    closing_balance: "",
    file: null as File | null,
});

// Client-side preview before save (Batch C): parse the chosen
// CSV with the same contract the server enforces
// (date,reference,description,amount) and show the lines, the
// total and the computed closing. The server still validates
// everything on import — this never replaces it.
interface PreviewLine {
    date: string;
    reference: string;
    description: string;
    amount: number;
}

const previewLines = ref<PreviewLine[]>([]);
const previewError = ref<string | null>(null);

function splitCsvRow(row: string): string[] {
    const cells: string[] = [];
    let cell = "";
    let quoted = false;

    for (let i = 0; i < row.length; i++) {
        const char = row[i];
        if (quoted) {
            if (char === '"' && row[i + 1] === '"') {
                cell += '"';
                i++;
            } else if (char === '"') {
                quoted = false;
            } else {
                cell += char;
            }
        } else if (char === '"') {
            quoted = true;
        } else if (char === ",") {
            cells.push(cell);
            cell = "";
        } else {
            cell += char;
        }
    }
    cells.push(cell);

    return cells.map((value) => value.trim());
}

async function previewFile(file: File | null): Promise<void> {
    previewLines.value = [];
    previewError.value = null;

    if (file === null) {
        return;
    }

    const text = await file.text();
    const rows = text.split(/\r?\n/).filter((row) => row.trim() !== "");
    const header = rows.length > 0 ? splitCsvRow(rows[0].replace(/^\uFEFF/, "")) : [];

    if (
        header.map((cell) => cell.toLowerCase()).join(",") !== "date,reference,description,amount"
    ) {
        previewError.value = "bad_header";

        return;
    }

    const lines: PreviewLine[] = [];

    for (let i = 1; i < rows.length; i++) {
        const cells = splitCsvRow(rows[i]);
        const rawAmount = (cells[3] ?? "").replace(/,/g, "");
        const amount = /^\(.*\)$/.test(rawAmount)
            ? -Number(rawAmount.slice(1, -1))
            : Number(rawAmount.replace(/^\+/, ""));

        if (cells.length !== 4 || !/^\d{4}-\d{2}-\d{2}$/.test(cells[0]) || Number.isNaN(amount)) {
            previewError.value = `bad_row:${i + 1}`;

            return;
        }

        lines.push({ date: cells[0], reference: cells[1], description: cells[2], amount });
    }

    previewLines.value = lines;
}

const previewTotal = computed(() => previewLines.value.reduce((sum, line) => sum + line.amount, 0));
const previewComputedClosing = computed<number | null>(() =>
    form.opening_balance === "" || Number.isNaN(Number(form.opening_balance))
        ? null
        : Number(form.opening_balance) + previewTotal.value,
);
const previewErrorText = computed<string | null>(() => {
    if (previewError.value === null) {
        return null;
    }

    if (previewError.value === "bad_header") {
        return trans("bank_statements.preview_bad_header");
    }

    return trans("bank_statements.preview_bad_row", {
        row: previewError.value.split(":")[1],
    });
});

function submit(): void {
    form.post(`/businesses/${props.business.id}/cash-accounts/${props.account.id}/statements`, {
        forceFormData: true,
    });
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("bank_statements.import") }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ props.account.name_ar }} / {{ props.account.name_en }}
                </p>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="submit"
            >
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("bank_statements.period_from") }}
                    <input
                        v-model="form.period_from"
                        type="date"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span v-if="form.errors.period_from" class="mt-1 block text-sm text-red-600">
                        {{ form.errors.period_from }}
                    </span>
                </label>

                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("bank_statements.period_to") }}
                    <input
                        v-model="form.period_to"
                        type="date"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span v-if="form.errors.period_to" class="mt-1 block text-sm text-red-600">
                        {{ form.errors.period_to }}
                    </span>
                </label>

                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("bank_statements.opening_balance") }}
                    <input
                        v-model="form.opening_balance"
                        type="number"
                        step="0.0001"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span
                        v-if="form.errors.opening_balance"
                        class="mt-1 block text-sm text-red-600"
                    >
                        {{ form.errors.opening_balance }}
                    </span>
                </label>

                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("bank_statements.closing_balance") }}
                    <input
                        v-model="form.closing_balance"
                        type="number"
                        step="0.0001"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span
                        v-if="form.errors.closing_balance"
                        class="mt-1 block text-sm text-red-600"
                    >
                        {{ form.errors.closing_balance }}
                    </span>
                </label>

                <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm">
                    <p class="font-semibold">{{ $t("bank_statements.file_format_title") }}</p>
                    <p class="mt-1 text-slate-600">{{ $t("bank_statements.file_format_help") }}</p>
                    <p class="mt-1 font-mono text-xs text-slate-500" dir="ltr">
                        date,reference,description,amount
                    </p>
                    <p class="mt-1 font-mono text-xs text-slate-500" dir="ltr">
                        {{ $t("bank_statements.file_format_example") }}
                    </p>
                </div>

                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("bank_statements.file") }}
                    <input
                        type="file"
                        accept=".csv,text/csv,text/plain"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        @change="
                            (event) => {
                                const target = event.target as HTMLInputElement;
                                form.file = target.files?.[0] ?? null;
                                previewFile(form.file);
                            }
                        "
                    />
                    <span v-if="form.errors.file" class="mt-1 block text-sm text-red-600">
                        {{ form.errors.file }}
                    </span>
                </label>

                <div
                    v-if="previewErrorText !== null || previewLines.length > 0"
                    class="rounded-xl border border-slate-200 px-4 py-3 text-sm"
                >
                    <p class="font-semibold">{{ $t("bank_statements.preview_title") }}</p>
                    <p v-if="previewErrorText !== null" class="mt-1 text-red-600">
                        {{ previewErrorText }}
                    </p>
                    <template v-else>
                        <p class="mt-1 text-slate-600">
                            {{ $t("bank_statements.preview_lines") }}: {{ previewLines.length }} ·
                            {{ $t("bank_statements.preview_total") }}:
                            {{ money(previewTotal, props.account.currency) }}
                            <span v-if="previewComputedClosing !== null">
                                · {{ $t("bank_statements.preview_computed_closing") }}:
                                {{ money(previewComputedClosing, props.account.currency) }}
                            </span>
                        </p>
                        <ul class="mt-2 flex flex-col gap-1 text-slate-600">
                            <li v-for="(line, index) in previewLines.slice(0, 10)" :key="index">
                                {{ line.date }} · {{ line.reference || "—" }} ·
                                {{ line.description || "—" }} ·
                                {{ money(line.amount, props.account.currency) }}
                            </li>
                        </ul>
                        <p v-if="previewLines.length > 10" class="mt-1 text-slate-500">
                            {{ $t("bank_statements.preview_more") }}
                        </p>
                    </template>
                </div>

                <button
                    type="submit"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    :disabled="form.processing"
                >
                    {{ $t("bank_statements.upload") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
