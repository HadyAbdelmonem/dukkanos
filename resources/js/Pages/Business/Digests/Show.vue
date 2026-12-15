<script setup lang="ts">
// Owner digest detail (F10.7): the frozen payload
// snapshot re-rendered, plus the WhatsApp share-ready
// text with a click-to-share link. The system never
// sends WhatsApp itself — the link only opens the
// owner's own WhatsApp with the text prefilled.
import { Link } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EstimateBadge from "../../../Components/EstimateBadge.vue";
import PrintButton from "../../../Components/PrintButton.vue";

interface MethodRow {
    code: string;
    name_ar: string;
    name_en: string;
    total: string;
}

interface AccountRow {
    id: number;
    name_ar: string;
    name_en: string;
    type: string;
    currency: string;
    branch_id: number | null;
    balance: string | null;
}

interface ExceptionRow {
    user: string;
    score: string;
    events: string;
}

interface DigestPayload {
    business_name: string;
    frequency: string;
    period_from: string;
    period_to: string;
    sales: {
        net_sales: string;
        invoice_count: number;
        average_invoice: string;
        refunds: string;
        basis: string;
    };
    collections: { total: string; by_method: MethodRow[]; basis: string };
    receivables: string;
    payables: string;
    expenses: string;
    gross_profit: string | null;
    accounts: AccountRow[];
    due_cheques: { count: number; total: string; overdue_count: number; overdue_total: string };
    open_alerts: number;
    top_exceptions: ExceptionRow[];
    has_estimates: boolean;
}

interface DeliveryItem {
    id: number;
    user: { id: number; name: string; email: string } | null;
    frequency: string;
    period_from: string;
    period_to: string;
    channel: string;
    status: string;
    sent_at: string | null;
    error: string | null;
    subject: string;
    payload: DigestPayload;
    whatsapp_text: string;
    whatsapp_url: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    delivery: DeliveryItem;
}>();

const visibleAccounts = props.delivery.payload.accounts.filter(
    (account) => typeof account.balance === "string",
);
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <Link
                    :href="`/businesses/${business.id}/digests`"
                    class="text-sm text-sky-700 underline print:hidden"
                >
                    ‹ {{ $t("digest.title") }}
                </Link>
                <h1 class="mt-2 text-2xl font-bold">{{ delivery.subject }}</h1>
                <EstimateBadge
                    v-if="delivery.payload.has_estimates"
                    :reason="$t('estimates.digest_estimates')"
                    class="mt-2"
                />
                <p class="mt-1 text-sm text-slate-500">
                    {{ delivery.user?.name ?? "—" }} · {{ $t(`digest.${delivery.status}`) }} ·
                    {{ $datetime(delivery.sent_at ?? "—") }}
                </p>
                <p class="mt-1 text-sm text-slate-500">{{ $t("digest.sales_basis") }}</p>
                <PrintButton class="mt-3" />
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <table class="w-full text-sm">
                    <tbody>
                        <tr>
                            <td class="px-4 py-2">{{ $t("digest.net_sales") }}</td>
                            <td class="px-4 py-2 text-end">
                                <strong>{{ delivery.payload.sales.net_sales }}</strong>
                                ({{
                                    $t("digest.invoices_count", {
                                        count: String(delivery.payload.sales.invoice_count),
                                    })
                                }})
                            </td>
                        </tr>
                        <tr class="border-t border-slate-200">
                            <td class="px-4 py-2">{{ $t("digest.collections") }}</td>
                            <td class="px-4 py-2 text-end">
                                <strong>{{ delivery.payload.collections.total }}</strong>
                            </td>
                        </tr>
                        <tr
                            v-for="method in delivery.payload.collections.by_method"
                            :key="method.code"
                            class="border-t border-slate-200 text-slate-600"
                        >
                            <td class="px-4 py-2">— {{ method.name_ar }}</td>
                            <td class="px-4 py-2 text-end">{{ method.total }}</td>
                        </tr>
                        <tr class="border-t border-slate-200">
                            <td class="px-4 py-2">{{ $t("digest.expenses") }}</td>
                            <td class="px-4 py-2 text-end">
                                <strong>{{ delivery.payload.expenses }}</strong>
                            </td>
                        </tr>
                        <tr
                            v-if="delivery.payload.gross_profit !== null"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">{{ $t("digest.gross_profit") }}</td>
                            <td class="px-4 py-2 text-end">
                                <strong>{{ delivery.payload.gross_profit }}</strong>
                            </td>
                        </tr>
                        <tr class="border-t border-slate-200">
                            <td class="px-4 py-2">{{ $t("digest.receivables") }}</td>
                            <td class="px-4 py-2 text-end">{{ delivery.payload.receivables }}</td>
                        </tr>
                        <tr class="border-t border-slate-200">
                            <td class="px-4 py-2">{{ $t("digest.payables") }}</td>
                            <td class="px-4 py-2 text-end">{{ delivery.payload.payables }}</td>
                        </tr>
                        <tr
                            v-for="account in visibleAccounts"
                            :key="account.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">{{ account.name_ar }}</td>
                            <td class="px-4 py-2 text-end">
                                {{ account.balance }} {{ account.currency }}
                            </td>
                        </tr>
                        <tr v-if="delivery.payload.due_cheques.count > 0" class="border-b">
                            <td class="px-4 py-2">{{ $t("digest.due_cheques") }}</td>
                            <td class="px-4 py-2 text-end">
                                {{ delivery.payload.due_cheques.count }} ({{
                                    delivery.payload.due_cheques.total
                                }})
                            </td>
                        </tr>
                        <tr v-if="delivery.payload.open_alerts > 0" class="border-b">
                            <td class="px-4 py-2">{{ $t("digest.open_alerts") }}</td>
                            <td class="px-4 py-2 text-end">{{ delivery.payload.open_alerts }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("digest.top_exceptions") }}</h2>
                <p v-if="delivery.payload.top_exceptions.length === 0" class="mt-2 text-sm">
                    {{ $t("digest.no_exceptions") }}
                </p>
                <ul v-else class="mt-2 list-disc ps-5 text-sm">
                    <li v-for="exception in delivery.payload.top_exceptions" :key="exception.user">
                        {{ exception.user }} — {{ exception.score }} {{ $t("digest.points") }}
                    </li>
                </ul>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4 print:hidden">
                <h2 class="text-base font-semibold">{{ $t("digest.whatsapp_text") }}</h2>
                <pre
                    class="mt-2 max-w-2xl rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm whitespace-pre-wrap"
                    >{{ delivery.whatsapp_text }}</pre>
                <p class="mt-2 text-xs text-slate-500">{{ $t("digest.whatsapp_note") }}</p>
                <a
                    :href="delivery.whatsapp_url"
                    target="_blank"
                    rel="noopener"
                    class="mt-3 inline-block rounded bg-emerald-600 px-3 py-1 text-sm text-white"
                >
                    {{ $t("digest.share_on_whatsapp") }}
                </a>
            </section>
        </div>
    </AppLayout>
</template>
