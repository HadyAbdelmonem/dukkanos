<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";
import PrintButton from "../../../Components/PrintButton.vue";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Opening balances CSV import (F12.8), step 2: preview. The rows were
// validated server-side and stored in the session under the token;
// confirming posts them as one opening entry.
interface ParsedRow {
    line: number;
    gl_account_id: number;
    code: string;
    account_name: string;
    side: string;
    amount: string;
}

interface ParsedError {
    line: number;
    message: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    parsed: {
        rows: ParsedRow[];
        errors: ParsedError[];
        debit_total: string;
        credit_total: string;
        plug: string;
        plug_side: string;
    };
    token: string | null;
    existingDocumentNumber: string | null;
}>();

const form = useForm({
    token: props.token ?? "",
});

function confirm(): void {
    form.post(`/businesses/${props.business.id}/accounting/opening-balances/import/confirm`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("opening_import.preview_title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $t("opening_import.preview_intro") }}</p>
                <p
                    v-if="props.existingDocumentNumber"
                    class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800"
                >
                    {{
                        $t("opening_import.existing_warning", {
                            number: props.existingDocumentNumber,
                        })
                    }}
                </p>
            </div>

            <div
                v-if="props.parsed.errors.length > 0"
                class="rounded-xl border border-red-200 bg-red-50 px-4 py-3"
            >
                <ul class="flex flex-col gap-1 text-sm text-red-700">
                    <li
                        v-for="error in props.parsed.errors"
                        :key="`${error.line}-${error.message}`"
                    >
                        #{{ error.line }} — {{ error.message }}
                    </li>
                </ul>
            </div>

            <div
                v-if="props.parsed.rows.length > 0"
                class="overflow-x-auto rounded-xl border border-slate-200 bg-white"
            >
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">#</th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("accounting.chart_account") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("opening_import.side") }}
                            </th>
                            <th class="px-4 py-2 text-end font-medium text-slate-500">
                                {{ $t("opening_import.amount") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in props.parsed.rows"
                            :key="row.line"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">{{ row.line }}</td>
                            <td class="px-4 py-2">{{ row.code }} — {{ row.account_name }}</td>
                            <td class="px-4 py-2">{{ $t(`accounting.${row.side}`) }}</td>
                            <td class="px-4 py-2 text-end">{{ row.amount }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div
                class="flex flex-col gap-1 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm"
            >
                <p>{{ $t("opening_import.debit_total") }}: {{ props.parsed.debit_total }}</p>
                <p>{{ $t("opening_import.credit_total") }}: {{ props.parsed.credit_total }}</p>
                <p>
                    {{ $t("opening_import.plug") }} ({{
                        $t(`accounting.${props.parsed.plug_side}`)
                    }}): {{ props.parsed.plug }}
                </p>
            </div>

            <div class="flex flex-wrap gap-2 print:hidden">
                <PrintButton />
                <Link
                    :href="`/businesses/${props.business.id}/accounting/opening-balances/import`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("opening_import.cancel") }}
                </Link>
            </div>

            <form v-if="props.token" @submit.prevent="confirm">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("opening_import.confirm") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
