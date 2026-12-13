<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { computed, ref, watch } from "vue";
import { trans } from "laravel-vue-i18n";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import { formatDate } from "../../../utils/format";

// Attendance (HR, Dec 2026). The owner picks a day, marks each
// employee and saves. Nothing is derived from it: the month's absent
// count only appears beside the payslip's absence field as a hint.
interface SheetRow {
    employee_id: number;
    name: string | null;
    code: string | null;
    job_title: string | null;
    status: string;
    check_in: string;
    check_out: string;
    notes: string;
}

interface SummaryRow {
    employee_id: number;
    name: string | null;
    code: string | null;
    present: number;
    absent: number;
    leave: number;
    rest: number;
    recorded: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    date: string;
    month: string;
    month_start: string;
    month_end: string;
    prev_date: string;
    next_date: string;
    today: string;
    sheet: SheetRow[];
    summary: SummaryRow[];
    statuses: string[];
    locale: string;
}>();

const rows = ref<SheetRow[]>(props.sheet.map((row) => ({ ...row })));

watch(
    () => props.sheet,
    (value) => {
        rows.value = value.map((row) => ({ ...row }));
    },
);

const form = useForm({
    date: props.date,
    records: [] as {
        employee_id: number;
        status: string;
        check_in: string | null;
        check_out: string | null;
        notes: string | null;
    }[],
});

function save(): void {
    form.date = props.date;
    form.records = rows.value.map((row) => ({
        employee_id: row.employee_id,
        status: row.status,
        check_in: row.check_in || null,
        check_out: row.check_out || null,
        notes: row.notes || null,
    }));
    form.post(`/businesses/${props.business.id}/hr/attendance`, { preserveScroll: true });
}

// Unsaved edits must not vanish silently when the day changes.
const isDirty = computed(() =>
    rows.value.some((row, index) => {
        const saved = props.sheet[index];
        return (
            saved === undefined ||
            row.status !== saved.status ||
            row.check_in !== saved.check_in ||
            row.check_out !== saved.check_out ||
            row.notes !== saved.notes
        );
    }),
);

function goDate(value: string): void {
    if (
        value !== props.date &&
        isDirty.value &&
        !window.confirm(trans("hr.attendance_unsaved_confirm"))
    ) {
        return;
    }
    router.get(
        `/businesses/${props.business.id}/hr/attendance`,
        { date: value },
        { preserveScroll: true, preserveState: false },
    );
}

function markAll(status: string): void {
    if (
        rows.value.some((row) => row.status !== status) &&
        !window.confirm(trans("hr.mark_all_confirm"))
    ) {
        return;
    }
    rows.value.forEach((row) => {
        row.status = status;
    });
}

function statusTone(status: string): string {
    if (status === "present") {
        return "bg-[var(--in-solid)] text-white border-[var(--in-solid)]";
    }
    if (status === "absent") {
        return "bg-[var(--out-solid)] text-white border-[var(--out-solid)]";
    }
    if (status === "leave") {
        return "bg-brand text-white border-brand";
    }
    if (status === "rest") {
        return "bg-surface-alt text-ink border-line";
    }

    return "";
}

const idleClass = "border-line text-ink-soft hover:bg-surface-alt";
const inputClass = "rounded-lg border px-2 py-1.5 text-sm";
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-4">
            <div
                class="border-line flex flex-wrap items-center justify-between gap-3 border-b pb-3"
            >
                <div>
                    <h1 class="text-ink text-xl font-bold sm:text-2xl">
                        {{ $t("hr.attendance") }}
                    </h1>
                    <p class="text-ink-muted mt-1 text-sm">{{ $t("hr.attendance_subtitle") }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a :href="`/businesses/${business.id}/hr/employees`" class="btn-ghost">
                        {{ $t("hr.title") }}
                    </a>
                    <a :href="`/businesses/${business.id}/hr/leaves`" class="btn-ghost">
                        {{ $t("hr.leaves") }}
                    </a>
                </div>
            </div>

            <p class="text-ink-muted text-xs">{{ $t("hr.attendance_hint") }}</p>

            <section class="border-line bg-surface rounded-xl border px-4 py-4">
                <div class="flex flex-wrap items-end gap-2">
                    <button type="button" class="btn-ghost" @click="goDate(prev_date)">
                        {{ $t("hr.previous_day") }}
                    </button>
                    <label class="text-ink-soft flex flex-col text-sm font-medium">
                        {{ $t("hr.day") }}
                        <input
                            :value="date"
                            type="date"
                            :class="inputClass"
                            class="mt-1"
                            @change="goDate(($event.target as HTMLInputElement).value)"
                        />
                    </label>
                    <button type="button" class="btn-ghost" @click="goDate(next_date)">
                        {{ $t("hr.next_day") }}
                    </button>
                    <button
                        v-if="date !== today"
                        type="button"
                        class="text-brand-ink text-sm font-semibold hover:underline"
                        @click="goDate(today)"
                    >
                        {{ $t("hr.today") }}
                    </button>
                    <span class="text-ink-muted text-sm">
                        {{ formatDate(date, locale) }}
                    </span>
                </div>
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <span class="text-ink-muted text-xs">{{ $t("hr.mark_all") }}</span>
                    <button
                        type="button"
                        class="btn-ghost !py-1 text-xs"
                        @click="markAll('present')"
                    >
                        {{ $t("hr.status_present") }}
                    </button>
                    <button type="button" class="btn-ghost !py-1 text-xs" @click="markAll('rest')">
                        {{ $t("hr.status_rest") }}
                    </button>
                    <button type="button" class="btn-ghost !py-1 text-xs" @click="markAll('')">
                        {{ $t("hr.clear_all") }}
                    </button>
                </div>
            </section>

            <section class="border-line bg-surface rounded-xl border px-4 py-4">
                <h2 class="card-title">{{ $t("hr.daily_sheet") }}</h2>
                <SalesFormErrors :errors="form.errors" />
                <EmptyState v-if="rows.length === 0" class="mt-3" :title="$t('hr.no_employees')" />

                <div v-else class="mt-3 flex flex-col gap-3">
                    <div
                        v-for="row in rows"
                        :key="row.employee_id"
                        class="border-line rounded-lg border px-3 py-3"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="min-w-0">
                                <a
                                    :href="`/businesses/${business.id}/hr/employees/${row.employee_id}`"
                                    class="text-brand-ink truncate font-semibold hover:underline"
                                >
                                    {{ row.name }}
                                </a>
                                <div class="text-ink-muted truncate text-xs">
                                    {{ row.code }}
                                    <span v-if="row.job_title"> · {{ row.job_title }}</span>
                                </div>
                            </div>
                            <div
                                class="flex flex-wrap gap-1"
                                role="group"
                                :aria-label="row.name ?? undefined"
                            >
                                <button
                                    v-for="status in statuses"
                                    :key="status"
                                    type="button"
                                    class="min-h-11 rounded-lg border px-2 py-1 text-xs font-semibold"
                                    :aria-pressed="row.status === status"
                                    :class="row.status === status ? statusTone(status) : idleClass"
                                    @click="row.status = row.status === status ? '' : status"
                                >
                                    {{ $t(`hr.status_${status}`) }}
                                </button>
                            </div>
                        </div>

                        <div class="mt-2 grid gap-2 sm:grid-cols-3">
                            <label class="text-ink-muted flex flex-col text-xs">
                                {{ $t("hr.check_in") }}
                                <input
                                    v-model="row.check_in"
                                    type="time"
                                    :class="inputClass"
                                    class="mt-1"
                                    :aria-label="`${$t('hr.check_in')} — ${row.name ?? ''}`"
                                />
                            </label>
                            <label class="text-ink-muted flex flex-col text-xs">
                                {{ $t("hr.check_out") }}
                                <input
                                    v-model="row.check_out"
                                    type="time"
                                    :class="inputClass"
                                    class="mt-1"
                                    :aria-label="`${$t('hr.check_out')} — ${row.name ?? ''}`"
                                />
                            </label>
                            <label class="text-ink-muted flex flex-col text-xs">
                                {{ $t("hr.notes") }}
                                <input
                                    v-model="row.notes"
                                    type="text"
                                    :class="inputClass"
                                    class="mt-1"
                                    :placeholder="$t('hr.optional')"
                                />
                            </label>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <button
                            type="button"
                            class="btn-primary"
                            :disabled="form.processing"
                            @click="save"
                        >
                            {{ $t("hr.save") }}
                        </button>
                        <span class="text-ink-muted text-xs">{{
                            $t("hr.attendance_save_note")
                        }}</span>
                    </div>
                </div>
            </section>

            <section class="border-line bg-surface rounded-xl border px-4 py-4">
                <h2 class="card-title">
                    {{ $t("hr.attendance_summary") }} — {{ formatDate(month_start, locale) }}
                </h2>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <div
                        v-for="row in summary"
                        :key="row.employee_id"
                        class="border-line rounded-lg border px-3 py-3"
                    >
                        <div class="text-ink truncate font-semibold">{{ row.name }}</div>
                        <div class="text-ink-muted text-xs">{{ row.code }}</div>
                        <div class="mt-2 flex flex-wrap gap-2 text-xs">
                            <span
                                class="rounded-full bg-[var(--in)]/10 px-2 py-0.5 font-semibold text-[var(--in)]"
                            >
                                {{ $t("hr.status_present") }} {{ row.present }}
                            </span>
                            <span
                                class="rounded-full bg-[var(--out)]/10 px-2 py-0.5 font-semibold text-[var(--out)]"
                            >
                                {{ $t("hr.status_absent") }} {{ row.absent }}
                            </span>
                            <span
                                class="bg-brand/10 text-brand-ink rounded-full px-2 py-0.5 font-semibold"
                            >
                                {{ $t("hr.status_leave") }} {{ row.leave }}
                            </span>
                            <span
                                class="bg-surface-alt text-ink-soft rounded-full px-2 py-0.5 font-semibold"
                            >
                                {{ $t("hr.status_rest") }} {{ row.rest }}
                            </span>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
