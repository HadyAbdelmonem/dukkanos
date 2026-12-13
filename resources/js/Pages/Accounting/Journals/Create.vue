<script setup lang="ts">
import { computed } from "vue";
import { money } from "../../../utils/format";
import { useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../../Layouts/AppLayout.vue";
import SearchSelect from "../../../Components/SearchSelect.vue";

// Manual journal (F4.5, Accounting Batch A): live debit/credit
// totals with a balanced indicator (submit blocked while
// unbalanced), account + party live-search pickers, journal and
// line descriptions (بيان), currency select, per-line inline
// errors. Entering one side clears the other. No draft state
// exists in the backend (posted/reversed only) — none invented.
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
    parties: { id: number; name: string; party_type: string }[];
    currencies: { code: string; name_ar: string; name_en: string }[];
    baseCurrency: string;
}>();

type Line = {
    gl_account_id: number | string;
    debit: string;
    credit: string;
    description: string;
    party: string;
};

const emptyLine = (): Line => ({
    gl_account_id: "",
    debit: "",
    credit: "",
    description: "",
    party: "",
});

const form = useForm({
    posted_at: new Date().toISOString().slice(0, 10),
    currency: props.baseCurrency,
    exchange_rate: "1",
    branch_id: "",
    description: "",
    lines: [emptyLine(), emptyLine()] as Line[],
});

const accountOptions = computed(() =>
    props.accounts
        .filter((a) => a.is_active)
        .map((a) => ({ id: a.id, label: `${a.code} — ${a.name_ar}` })),
);

const partyOptions = computed(() =>
    props.parties.map((p) => ({
        id: `${p.party_type}:${p.id}`,
        label: `${trans(`accounting.journal_party_${p.party_type}`)} — ${p.name}`,
    })),
);

function num(value: string): number {
    const parsed = Number(value);
    return Number.isFinite(parsed) && parsed > 0 ? parsed : 0;
}

const debitTotal = computed(() => form.lines.reduce((sum, l) => sum + num(l.debit), 0));
const creditTotal = computed(() => form.lines.reduce((sum, l) => sum + num(l.credit), 0));
const difference = computed(() => Math.abs(debitTotal.value - creditTotal.value));
const balanced = computed(() => debitTotal.value > 0 && difference.value < 0.00005);

function onDebit(line: Line): void {
    if (num(line.debit) > 0) {
        line.credit = "";
    }
}

function onCredit(line: Line): void {
    if (num(line.credit) > 0) {
        line.debit = "";
    }
}

function addLine(): void {
    form.lines.push(emptyLine());
}

function removeLine(index: number): void {
    if (form.lines.length > 2) {
        form.lines.splice(index, 1);
    }
}

function lineError(index: number, field: string): string | undefined {
    return (form.errors as Record<string, string>)[`lines.${index}.${field}`];
}

// The reasons that belong to no single input (a closed period, a locked day,
// the journal as a whole) get their own block at the top of the form.
const SHOWN_INLINE = [
    "posted_at",
    "currency",
    "exchange_rate",
    "branch_id",
    "description",
    "lines",
];

const otherErrors = computed(() =>
    Object.entries(form.errors as Record<string, string | undefined>)
        .filter(([key]) => !SHOWN_INLINE.includes(key) && !key.startsWith("lines."))
        .map(([, message]) => message)
        .filter((message): message is string => Boolean(message)),
);

function submit(): void {
    if (!balanced.value) {
        return;
    }
    form.transform((data) => ({
        ...data,
        branch_id: data.branch_id === "" ? null : Number(data.branch_id),
        description: data.description === "" ? null : data.description,
        lines: data.lines.map((line) => {
            const [partyType, partyId] = line.party === "" ? [null, null] : line.party.split(":");
            return {
                gl_account_id: Number(line.gl_account_id),
                debit: line.debit === "" ? "0" : line.debit,
                credit: line.credit === "" ? "0" : line.credit,
                description: line.description === "" ? null : line.description,
                party_id: partyId === null ? null : Number(partyId),
                party_type: partyType,
            };
        }),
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
                novalidate
                @submit.prevent="submit"
            >
                <!-- A refused post says why: a closed period or a locked day used to
                     leave the form blank with no message. -->
                <div
                    v-if="otherErrors.length > 0"
                    data-form-errors
                    class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800"
                    role="alert"
                >
                    <p v-for="message in otherErrors" :key="message">{{ message }}</p>
                </div>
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
                        <select
                            id="currency"
                            v-model="form.currency"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option
                                v-for="currency in props.currencies"
                                :key="currency.code"
                                :value="currency.code"
                            >
                                {{ currency.code }} — {{ currency.name_ar }}
                            </option>
                        </select>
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
                        <div v-if="form.errors.branch_id" class="mt-1 text-sm text-red-600">
                            {{ form.errors.branch_id }}
                        </div>
                    </div>
                </div>

                <div>
                    <label for="description" class="block text-sm font-medium text-slate-700">
                        {{ $t("accounting.journal_description") }}
                    </label>
                    <input
                        id="description"
                        v-model="form.description"
                        type="text"
                        maxlength="512"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <div v-if="form.errors.description" class="mt-1 text-sm text-red-600">
                        {{ form.errors.description }}
                    </div>
                </div>

                <h2 class="text-base font-semibold">{{ $t("accounting.journal_lines") }}</h2>
                <div
                    v-for="(line, index) in form.lines"
                    :key="index"
                    class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 sm:grid-cols-2"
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
                            v-if="lineError(index, 'gl_account_id')"
                            class="mt-1 text-sm text-red-600"
                        >
                            {{ lineError(index, "gl_account_id") }}
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("accounting.journal_party") }}
                        </label>
                        <SearchSelect v-model="line.party" :options="partyOptions" class="mt-1" />
                        <div v-if="lineError(index, 'party_id')" class="mt-1 text-sm text-red-600">
                            {{ lineError(index, "party_id") }}
                        </div>
                        <div
                            v-if="lineError(index, 'party_type')"
                            class="mt-1 text-sm text-red-600"
                        >
                            {{ lineError(index, "party_type") }}
                        </div>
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
                            @input="onDebit(line)"
                        />
                        <div v-if="lineError(index, 'debit')" class="mt-1 text-sm text-red-600">
                            {{ lineError(index, "debit") }}
                        </div>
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
                            @input="onCredit(line)"
                        />
                        <div v-if="lineError(index, 'credit')" class="mt-1 text-sm text-red-600">
                            {{ lineError(index, "credit") }}
                        </div>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("accounting.journal_line_description") }}
                        </label>
                        <input
                            v-model="line.description"
                            type="text"
                            maxlength="512"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <div
                            v-if="lineError(index, 'description')"
                            class="mt-1 text-sm text-red-600"
                        >
                            {{ lineError(index, "description") }}
                        </div>
                    </div>
                    <button
                        type="button"
                        :disabled="form.lines.length <= 2"
                        class="w-fit rounded-lg border border-red-300 px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50 disabled:opacity-50"
                        @click="removeLine(index)"
                    >
                        {{ $t("app.actions.remove") }}
                    </button>
                </div>
                <div v-if="form.errors.lines" class="text-sm text-red-600">
                    {{ form.errors.lines }}
                </div>

                <div
                    class="flex flex-wrap items-center gap-4 rounded-xl border px-4 py-3 text-sm"
                    :class="
                        balanced
                            ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                            : 'border-amber-200 bg-amber-50 text-amber-800'
                    "
                >
                    <span
                        >{{ $t("accounting.journal_total_debit") }}:
                        {{ money(debitTotal, null) }}</span
                    >
                    <span>
                        {{ $t("accounting.journal_total_credit") }}: {{ money(creditTotal, null) }}
                    </span>
                    <span
                        >{{ $t("accounting.journal_difference") }}:
                        {{ money(difference, null) }}</span
                    >
                    <span class="font-semibold">
                        {{
                            balanced
                                ? $t("accounting.journal_balanced")
                                : $t("accounting.journal_unbalanced_short")
                        }}
                    </span>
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
                        :disabled="form.processing || !balanced"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("app.actions.save") }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
