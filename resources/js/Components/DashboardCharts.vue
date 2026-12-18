<script setup lang="ts">
// Dashboard charts (18 Dec 2026): four small hand-drawn charts over
// the numbers the dashboard already computes — no chart library, no
// new dependency, no extra queries beyond the one grouped status
// count the service now returns. Everything is inline SVG or plain
// bars, coloured from the app's CSS variables so night mode and the
// print button work without a second palette.
import { computed } from "vue";
import { formatNumber } from "../utils/format";

type TrendPoint = { date: string; net_sales: string; invoice_count: number };
type TopProduct = {
    product_id: number;
    name_ar: string;
    quantity: string;
    revenue: string;
};
type StatusCounts = { draft: number; posted: number; cancelled: number };
type AccountRow = {
    id: number;
    name_ar: string;
    type: string;
    currency: string;
    balance: string | null;
};

const props = defineProps<{
    locale: string;
    trend: TrendPoint[];
    topProducts: TopProduct[];
    statusCounts: StatusCounts;
    accounts: AccountRow[];
    flows: { account_id: number; inflows: string; outflows: string }[];
}>();

// ---------- 1. sales trend (line) ----------
const W = 320;
const H = 110;
const PAD = 8;

const trendSeries = computed(() =>
    props.trend.map((point) => ({
        date: point.date,
        value: Number(point.net_sales),
    })),
);

const trendMax = computed(() => {
    const max = Math.max(...trendSeries.value.map((point) => point.value), 0);
    return max > 0 ? max : 1;
});

const trendHasData = computed(() =>
    trendSeries.value.some((point) => point.value !== 0),
);

// Time runs right-to-left in Arabic, left-to-right otherwise.
const trendX = (index: number, count: number): number => {
    const step = count <= 1 ? 0 : (W - PAD * 2) / (count - 1);
    const offset = PAD + index * step;
    return props.locale === "ar" ? W - offset : offset;
};

const trendLine = computed(() => {
    const series = trendSeries.value;
    if (series.length === 0) {
        return "";
    }
    return series
        .map((point, index) => {
            const x = trendX(index, series.length);
            const y = H - PAD - (point.value / trendMax.value) * (H - PAD * 2);
            return `${index === 0 ? "M" : "L"}${x.toFixed(1)},${y.toFixed(1)}`;
        })
        .join(" ");
});

const trendArea = computed(() => {
    const series = trendSeries.value;
    if (series.length === 0) {
        return "";
    }
    const first = trendX(0, series.length);
    const last = trendX(series.length - 1, series.length);
    return `${trendLine.value} L${last.toFixed(1)},${H - PAD} L${first.toFixed(1)},${H - PAD} Z`;
});

const trendDots = computed(() =>
    trendSeries.value.map((point, index) => ({
        x: trendX(index, trendSeries.value.length),
        y: H - PAD - (point.value / trendMax.value) * (H - PAD * 2),
    })),
);

const trendFirstDate = computed(() => props.trend[0]?.date ?? "");
const trendLastDate = computed(
    () => props.trend[props.trend.length - 1]?.date ?? "",
);

// ---------- 2. top products (horizontal bars) ----------
const topRows = computed(() => {
    const rows = props.topProducts
        .map((row) => ({ name: row.name_ar, value: Number(row.revenue) }))
        .filter((row) => row.value > 0)
        .slice(0, 5);
    const max = Math.max(...rows.map((row) => row.value), 0);
    return rows.map((row) => ({
        ...row,
        percent: max > 0 ? Math.max(2, (row.value / max) * 100) : 0,
    }));
});

// ---------- 3. invoice status (donut) ----------
const statusRows = computed(() => {
    const counts = props.statusCounts;
    return [
        { key: "posted", label: "sales.posted", value: counts.posted, color: "var(--brand)" },
        { key: "cancelled", label: "sales.cancelled", value: counts.cancelled, color: "#b45309" },
        { key: "draft", label: "sales.draft", value: counts.draft, color: "var(--ink-faint)" },
    ];
});

const statusTotal = computed(() =>
    statusRows.value.reduce((sum, row) => sum + row.value, 0),
);

const RADIUS = 42;
const CIRCUMFERENCE = 2 * Math.PI * RADIUS;

const donutArcs = computed(() => {
    const total = statusTotal.value;
    if (total === 0) {
        return [];
    }
    let offset = 0;
    return statusRows.value
        .filter((row) => row.value > 0)
        .map((row) => {
            const length = (row.value / total) * CIRCUMFERENCE;
            const arc = {
                key: row.key,
                color: row.color,
                dash: `${Math.max(length - 2, 0.5).toFixed(2)} ${CIRCUMFERENCE.toFixed(2)}`,
                offset: (-offset).toFixed(2),
            };
            offset += length;
            return arc;
        });
});

// ---------- 4. cash and bank balances (bars) ----------
// Money that actually moved through the account in this period, so a
// dormant account with a zero balance is left out instead of being
// drawn as a flat line that looks like a rendering fault.
const movedByAccount = computed(() => {
    const map = new Map<number, number>();
    for (const row of props.flows) {
        map.set(
            row.account_id,
            Math.abs(Number(row.inflows)) + Math.abs(Number(row.outflows)),
        );
    }
    return map;
});

const balanceRows = computed(() => {
    const rows = props.accounts
        .map((account) => ({
            id: account.id,
            name: account.name_ar,
            value: account.balance === null ? null : Number(account.balance),
        }))
        .filter((row) => {
            const moved = (movedByAccount.value.get(row.id) ?? 0) > 0;
            return moved || (row.value !== null && Math.abs(row.value) > 0.00005);
        });
    const max = Math.max(
        ...rows.map((row) => (row.value === null ? 0 : Math.abs(row.value))),
        0,
    );
    return rows.map((row) => ({
        ...row,
        percent:
            row.value === null || max === 0
                ? 0
                : Math.max(6, (Math.abs(row.value) / max) * 100),
        negative: row.value !== null && row.value < 0,
    }));
});

const number = (value: number): string => formatNumber(value, props.locale);

</script>

<template>
    <div class="grid gap-3 md:grid-cols-2">
        <!-- 1. sales trend -->
        <section
            class="chart-card min-w-0 rounded-xl border border-slate-200 bg-white px-4 py-4 print:break-inside-avoid"
        >
            <h2 class="text-base font-semibold">
                {{ $t("dashboard.sales_trend") }}
            </h2>
            <p v-if="!trendHasData" class="mt-3 text-sm text-slate-500">
                {{ $t("dashboard.chart_no_data") }}
            </p>
            <template v-else>
                <svg
                    :viewBox="`0 0 ${W} ${H}`"
                    class="mt-2 h-28 w-full"
                    role="img"
                    :aria-label="$t('dashboard.sales_trend')"
                    preserveAspectRatio="none"
                >
                    <line
                        :x1="0"
                        :y1="H - PAD"
                        :x2="W"
                        :y2="H - PAD"
                        stroke="var(--line)"
                        stroke-width="1"
                    />
                    <path :d="trendArea" fill="var(--brand-soft)" opacity="0.55" />
                    <path
                        :d="trendLine"
                        fill="none"
                        stroke="var(--brand)"
                        stroke-width="2"
                        stroke-linejoin="round"
                        stroke-linecap="round"
                        vector-effect="non-scaling-stroke"
                    />
                    <circle
                        v-for="(dot, index) in trendDots"
                        :key="index"
                        :cx="dot.x"
                        :cy="dot.y"
                        r="2.5"
                        fill="var(--brand)"
                    />
                </svg>
                <div
                    class="mt-1 flex justify-between text-xs text-slate-500 tabular-nums"
                >
                    <span>{{ trendFirstDate }}</span>
                    <span>{{ trendLastDate }}</span>
                </div>
            </template>
        </section>

        <!-- 2. top products -->
        <section
            class="chart-card min-w-0 rounded-xl border border-slate-200 bg-white px-4 py-4 print:break-inside-avoid"
        >
            <h2 class="text-base font-semibold">
                {{ $t("dashboard.top_products") }}
            </h2>
            <p v-if="topRows.length === 0" class="mt-3 text-sm text-slate-500">
                {{ $t("dashboard.chart_no_data") }}
            </p>
            <ul v-else class="mt-3 space-y-2">
                <li v-for="row in topRows" :key="row.name" class="min-w-0">
                    <div class="flex items-baseline justify-between gap-3">
                        <span class="min-w-0 flex-1 truncate text-sm" :title="row.name">
                            {{ row.name }}
                        </span>
                        <span class="text-xs text-slate-500 tabular-nums">
                            {{ number(row.value) }}
                        </span>
                    </div>
                    <div class="mt-1 h-2 w-full rounded-full bg-slate-100">
                        <div
                            class="h-2 rounded-full"
                            :style="{
                                width: row.percent + '%',
                                background: 'var(--brand)',
                            }"
                        />
                    </div>
                </li>
            </ul>
        </section>

        <!-- 3. invoices by status -->
        <section
            class="chart-card min-w-0 rounded-xl border border-slate-200 bg-white px-4 py-4 print:break-inside-avoid"
        >
            <h2 class="text-base font-semibold">
                {{ $t("dashboard.chart_invoice_status") }}
            </h2>
            <p v-if="statusTotal === 0" class="mt-3 text-sm text-slate-500">
                {{ $t("dashboard.chart_no_data") }}
            </p>
            <div v-else class="mt-2 flex items-center gap-4">
                <svg
                    viewBox="0 0 110 110"
                    class="h-28 w-28 shrink-0"
                    role="img"
                    :aria-label="$t('dashboard.chart_invoice_status')"
                >
                    <circle
                        cx="55"
                        cy="55"
                        :r="RADIUS"
                        fill="none"
                        stroke="var(--surface-sunken)"
                        stroke-width="14"
                    />
                    <circle
                        v-for="arc in donutArcs"
                        :key="arc.key"
                        cx="55"
                        cy="55"
                        :r="RADIUS"
                        fill="none"
                        :stroke="arc.color"
                        stroke-width="14"
                        :stroke-dasharray="arc.dash"
                        :stroke-dashoffset="arc.offset"
                        transform="rotate(-90 55 55)"
                    />
                    <text
                        x="55"
                        y="52"
                        text-anchor="middle"
                        class="fill-current"
                        style="font-size: 17px; font-weight: 700"
                    >
                        {{ statusTotal }}
                    </text>
                    <text
                        x="55"
                        y="68"
                        text-anchor="middle"
                        style="font-size: 9px"
                        fill="var(--ink-muted)"
                    >
                        {{ $t("dashboard.invoice_count") }}
                    </text>
                </svg>
                <ul class="min-w-0 flex-1 space-y-1 text-sm">
                    <li
                        v-for="row in statusRows"
                        :key="row.key"
                        class="flex items-center justify-between gap-2"
                    >
                        <span class="flex min-w-0 items-center gap-2">
                            <span
                                class="inline-block h-2.5 w-2.5 shrink-0 rounded-full"
                                :style="{ background: row.color }"
                            />
                            <span class="truncate">{{ $t(row.label) }}</span>
                        </span>
                        <span class="text-xs text-slate-500 tabular-nums">
                            {{ row.value }}
                        </span>
                    </li>
                </ul>
            </div>
        </section>

        <!-- 4. cash and bank balances -->
        <section
            class="chart-card min-w-0 rounded-xl border border-slate-200 bg-white px-4 py-4 print:break-inside-avoid"
        >
            <h2 class="text-base font-semibold">
                {{ $t("dashboard.chart_cash_balances") }}
            </h2>
            <p v-if="balanceRows.length === 0" class="mt-3 text-sm text-slate-500">
                {{ $t("dashboard.chart_no_data") }}
            </p>
            <div v-else class="mt-3 flex items-end justify-around gap-3">
                <div
                    v-for="row in balanceRows"
                    :key="row.id"
                    class="flex min-w-0 flex-1 flex-col items-center justify-end gap-1"
                >
                    <span class="text-xs tabular-nums text-slate-500">
                        {{ row.value === null ? "\u2014" : number(row.value) }}
                    </span>
                    <div class="flex h-20 w-full items-end">
                        <div
                            class="w-full rounded-t"
                            :style="{
                                height: row.percent + '%',
                                background: row.negative
                                    ? '#b45309'
                                    : 'var(--brand)',
                            }"
                        />
                    </div>
                    <span
                        class="mt-0.5 w-full text-center text-[11px] leading-tight break-words text-slate-500"
                        :title="row.name"
                    >
                        {{ row.name }}
                    </span>
                </div>
            </div>
        </section>
    </div>
</template>

<style scoped>
/* Bars are drawn with background colours, which a browser drops when
   printing unless it is told to keep them. The line and the donut are
   SVG strokes and print either way. */
.chart-card {
    print-color-adjust: exact;
    -webkit-print-color-adjust: exact;
}
</style>
