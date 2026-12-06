<script setup lang="ts">
// Report library index (F10.2): every report grouped, with its
// basis badge. Profit reports are absent without
// sales.view_profit (the registry filters them server-side);
// unavailable reports stay visible, greyed, with their reason.
import AppLayout from "../../../Layouts/AppLayout.vue";

interface ReportDefinition {
    id: string;
    group: string;
    basis: string;
    kind: string;
    url?: string;
    unavailable_reason?: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    reports: ReportDefinition[];
}>();

const groups = ["sales", "purchases", "inventory", "aging", "payments", "conditional"];

const reportsIn = (group: string): ReportDefinition[] =>
    props.reports.filter((report) => report.group === group);

const reportUrl = (report: ReportDefinition): string =>
    report.kind === "link"
        ? `/businesses/${props.business.id}${report.url ?? ""}`
        : `/businesses/${props.business.id}/reports/${report.id}`;
</script>

<template>
    <AppLayout :title="$t('reports.library_title')">
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("reports.library_title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $t("reports.library_subtitle") }}</p>
            </div>

            <section
                v-for="group in groups"
                :key="group"
                class="rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">{{ $t(`reports.group_${group}`) }}</h2>
                <ul class="mt-3 grid gap-2 md:grid-cols-2">
                    <li
                        v-for="report in reportsIn(group)"
                        :key="report.id"
                        class="rounded-lg border border-slate-200 px-3 py-2"
                        :class="
                            report.kind === 'unavailable'
                                ? 'bg-slate-50 text-slate-400'
                                : 'hover:bg-slate-50'
                        "
                    >
                        <a
                            v-if="report.kind !== 'unavailable'"
                            :href="reportUrl(report)"
                            class="flex items-center justify-between gap-2"
                        >
                            <span class="font-medium text-slate-900">{{
                                $t(`reports.title_${report.id}`)
                            }}</span>
                            <span
                                class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                            >
                                {{ $t("reports.basis") }}: {{ $t(`reports.basis_${report.basis}`) }}
                            </span>
                        </a>
                        <div v-else class="flex items-center justify-between gap-2">
                            <span class="font-medium">{{ $t(`reports.title_${report.id}`) }}</span>
                            <span class="text-xs"
                                >{{ $t("reports.unavailable") }} —
                                {{ $t(report.unavailable_reason ?? "") }}</span
                            >
                        </div>
                    </li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>
