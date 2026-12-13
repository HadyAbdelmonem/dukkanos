<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import { formatDate, money } from "../../../utils/format";

// Payroll runs (HR, Dec 2026). One row per month: what the run holds,
// whether it is closed, and the totals the owner pays out.
interface RunRow {
    id: number;
    period: string;
    status: string;
    employees_count: number;
    net_total: string;
    insurance_total: string;
    employer_insurance_total: string;
    tax_total: string;
    closed_at: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    runs: RunRow[];
    defaultPeriod: string;
    activeEmployees: number;
    locale: string;
}>();

const form = useForm({ period: props.defaultPeriod });

function submit(): void {
    form.post(`/businesses/${props.business.id}/hr/payroll`);
}

function monthLabel(period: string): string {
    const [year, month] = period.split("-").map(Number);

    return new Intl.DateTimeFormat(props.locale === "ar" ? "ar-EG-u-nu-latn" : "en-GB", {
        month: "long",
        year: "numeric",
        timeZone: "UTC",
    }).format(new Date(Date.UTC(year, month - 1, 1)));
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-4">
            <div
                class="border-line flex flex-wrap items-center justify-between gap-3 border-b pb-3"
            >
                <div>
                    <h1 class="text-ink text-xl font-bold sm:text-2xl">{{ $t("hr.payroll") }}</h1>
                    <p class="text-ink-muted mt-1 text-sm">{{ $t("hr.payroll_subtitle") }}</p>
                </div>
                <a :href="`/businesses/${business.id}/hr/employees`" class="btn-ghost">
                    {{ $t("hr.title") }}
                </a>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div class="stat-tile">
                    <div class="stat-label">{{ $t("hr.active_count") }}</div>
                    <div class="stat-value">{{ activeEmployees }}</div>
                </div>
                <div class="stat-tile">
                    <div class="stat-label">{{ $t("hr.net_total") }}</div>
                    <div class="stat-value">
                        {{ money(runs[0]?.net_total ?? 0, "EGP", locale) }}
                    </div>
                </div>
            </div>

            <form
                class="border-line bg-surface flex flex-wrap items-end gap-3 rounded-xl border px-4 py-3"
                @submit.prevent="submit"
            >
                <label class="text-ink-soft flex flex-col text-sm font-medium">
                    {{ $t("hr.run_period") }}
                    <input
                        v-model="form.period"
                        type="month"
                        class="mt-1 rounded-lg border px-3 py-2 text-sm"
                    />
                </label>
                <button type="submit" class="btn-primary" :disabled="form.processing">
                    {{ $t("hr.new_run") }}
                </button>
                <p v-if="form.errors.period" class="text-sm text-[var(--out)]" role="alert">
                    {{ form.errors.period }}
                </p>
            </form>

            <p class="text-ink-muted text-xs">{{ $t("hr.payroll_rates_hint") }}</p>

            <EmptyState v-if="runs.length === 0" :title="$t('hr.payroll_empty')" />

            <div v-else class="border-line bg-surface overflow-hidden rounded-xl border">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-surface-alt text-start">
                            <th scope="col" class="text-ink-muted px-4 py-2 text-start font-medium">
                                {{ $t("hr.run_period") }}
                            </th>
                            <th scope="col" class="text-ink-muted px-4 py-2 text-start font-medium">
                                {{ $t("hr.run_status") }}
                            </th>
                            <th scope="col" class="text-ink-muted px-4 py-2 text-start font-medium">
                                {{ $t("hr.employees_in_run") }}
                            </th>
                            <th scope="col" class="text-ink-muted px-4 py-2 text-start font-medium">
                                {{ $t("hr.insurance_employee") }}
                            </th>
                            <th scope="col" class="text-ink-muted px-4 py-2 text-start font-medium">
                                {{ $t("hr.tax") }}
                            </th>
                            <th scope="col" class="text-ink-muted px-4 py-2 text-start font-medium">
                                {{ $t("hr.net_total") }}
                            </th>
                            <th
                                scope="col"
                                class="text-ink-muted px-4 py-2 text-start font-medium"
                            ></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="run in runs" :key="run.id" class="border-line border-t">
                            <td class="px-4 py-2 font-medium">
                                <a
                                    :href="`/businesses/${business.id}/hr/payroll/${run.id}`"
                                    class="text-brand-ink font-semibold hover:underline"
                                >
                                    {{ monthLabel(run.period) }}
                                </a>
                                <div v-if="run.closed_at" class="text-ink-muted text-xs">
                                    {{ $t("hr.run_closed_at") }}
                                    {{ formatDate(run.closed_at, locale) }}
                                </div>
                            </td>
                            <td class="px-4 py-2">
                                <span
                                    class="rounded-full px-2 py-0.5 text-xs font-semibold"
                                    :class="
                                        run.status === 'closed'
                                            ? 'bg-[var(--in)]/10 text-[var(--in)]'
                                            : 'bg-surface-alt text-ink-soft'
                                    "
                                >
                                    {{ run.status === "closed" ? $t("hr.closed") : $t("hr.draft") }}
                                </span>
                            </td>
                            <td class="px-4 py-2">{{ run.employees_count }}</td>
                            <td class="px-4 py-2">
                                {{ money(run.insurance_total, "EGP", locale) }}
                            </td>
                            <td class="px-4 py-2">{{ money(run.tax_total, "EGP", locale) }}</td>
                            <td class="px-4 py-2 font-semibold">
                                {{ money(run.net_total, "EGP", locale) }}
                            </td>
                            <td class="px-4 py-2">
                                <a
                                    :href="`/businesses/${business.id}/hr/payroll/${run.id}`"
                                    class="text-brand-ink text-xs font-semibold hover:underline"
                                >
                                    {{ $t("app.actions.show") }}
                                </a>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
