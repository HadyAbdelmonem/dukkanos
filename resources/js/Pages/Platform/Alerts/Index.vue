<script setup lang="ts">
import PlatformLayout from "../../../Layouts/PlatformLayout.vue";

// Alerts (18 Dec 2026): every shop with the date its access runs out —
// a subscription's end, or a trial's end for shops that never
// activated — nearest first. Read-only screen: the actions live on the
// subscribers page.
interface Row {
    id: number;
    name: string;
    address: string | null;
    owner_name: string | null;
    owner_email: string | null;
    plan_name: string | null;
    kind: "subscription" | "trial" | "none";
    status: "active" | "ending" | "expired" | "none";
    starts_at: string | null;
    ends_at: string | null;
    days_left: number | null;
    warned_three_days_at: string | null;
    warned_last_day_at: string | null;
    suspended: boolean;
    needs_attention: boolean;
}

const props = defineProps<{ rows: Row[] }>();

function statusClass(status: Row["status"]): string {
    if (status === "expired") return "bg-red-100 text-red-800";
    if (status === "ending") return "bg-amber-100 text-amber-800";
    if (status === "active") return "bg-emerald-100 text-emerald-800";
    return "bg-slate-100 text-slate-600";
}

function daysLabel(row: Row): string {
    if (row.ends_at === null) return "—";
    if (row.status === "expired") return "0";
    return String(row.days_left ?? 0);
}
</script>

<template>
    <PlatformLayout>
        <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
            <h1 class="text-2xl font-bold">{{ $t("subscriptions.alerts_title") }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $t("subscriptions.alerts_subtitle") }}</p>
        </div>

        <!-- Phone layout (18 Dec 2026): one compact card per shop with
             exactly the fields an owner needs, each shown once. The wide
             table below stays for the desk screen and is hidden here, so
             the app's table-to-cards transform never touches it. -->
        <div v-if="props.rows.length > 0" class="flex flex-col gap-3 md:hidden">
            <article
                v-for="row in props.rows"
                :key="`card-${row.id}`"
                class="rounded-xl border border-slate-200 bg-white px-4 py-3"
                :class="row.needs_attention ? 'border-amber-300' : ''"
            >
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h3 class="truncate font-bold text-slate-900">{{ row.name }}</h3>
                        <p class="mt-0.5 truncate text-xs text-slate-500">
                            {{ row.plan_name ?? $t("subscriptions.alerts_plan") + ": —" }}
                            · {{ $t(`subscriptions.alerts_kind_${row.kind}`) }}
                        </p>
                    </div>
                    <span
                        class="shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold"
                        :class="statusClass(row.status)"
                    >
                        {{ $t(`subscriptions.subscription_status_${row.status}`) }}
                    </span>
                </div>

                <div class="mt-2 flex flex-wrap items-baseline gap-x-4 gap-y-1 text-sm">
                    <span class="text-slate-500">
                        {{ $t("subscriptions.alerts_end") }}:
                        <span class="font-semibold text-slate-800">{{ row.ends_at ? $datetime(row.ends_at) : $t("subscriptions.alerts_no_end") }}</span>
                    </span>
                    <span class="text-slate-500">
                        {{ $t("subscriptions.alerts_days_left") }}:
                        <span class="font-semibold text-slate-800">{{ daysLabel(row) }}</span>
                    </span>
                </div>

                <p class="mt-2 text-xs leading-5 text-slate-500">
                    {{ $t("subscriptions.alerts_reminder_three_days") }}:
                    {{ row.warned_three_days_at ? $datetime(row.warned_three_days_at) : $t("subscriptions.alerts_reminder_not_sent") }}
                    <br />
                    {{ $t("subscriptions.alerts_reminder_last_day") }}:
                    {{ row.warned_last_day_at ? $datetime(row.warned_last_day_at) : $t("subscriptions.alerts_reminder_not_sent") }}
                </p>
            </article>
        </div>

        <div
            v-if="props.rows.length > 0"
            class="hidden overflow-x-auto rounded-xl border border-slate-200 bg-white md:block"
        >
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-500">
                        <th class="px-4 py-3 text-start font-medium">{{ $t("subscriptions.alerts_shop") }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ $t("subscriptions.alerts_owner") }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ $t("subscriptions.alerts_plan") }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ $t("subscriptions.alerts_kind") }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ $t("subscriptions.alerts_start") }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ $t("subscriptions.alerts_end") }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ $t("subscriptions.alerts_days_left") }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ $t("subscriptions.alerts_status") }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ $t("subscriptions.alerts_reminders") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in props.rows"
                        :key="row.id"
                        class="border-b border-slate-100 last:border-0"
                        :class="row.needs_attention ? 'bg-amber-50/40' : ''"
                    >
                        <td class="px-4 py-3">
                            <span class="font-semibold">{{ row.name }}</span>
                            <span v-if="row.address" class="block text-xs text-slate-500" dir="ltr">{{ row.address }}</span>
                        </td>
                        <td class="px-4 py-3">
                            <span class="block">{{ row.owner_name ?? "—" }}</span>
                            <span class="block text-xs text-slate-500" dir="ltr">{{ row.owner_email ?? "" }}</span>
                        </td>
                        <td class="px-4 py-3">{{ row.plan_name ?? "—" }}</td>
                        <td class="px-4 py-3">{{ $t(`subscriptions.alerts_kind_${row.kind}`) }}</td>
                        <td class="px-4 py-3">{{ $datetime(row.starts_at) }}</td>
                        <td class="px-4 py-3">
                            {{ row.ends_at ? $datetime(row.ends_at) : $t("subscriptions.alerts_no_end") }}
                        </td>
                        <td class="px-4 py-3 font-semibold">{{ daysLabel(row) }}</td>
                        <td class="px-4 py-3">
                            <span
                                class="rounded-full px-2 py-0.5 text-xs font-semibold"
                                :class="statusClass(row.status)"
                            >
                                {{ $t(`subscriptions.subscription_status_${row.status}`) }}
                            </span>
                            <span
                                v-if="row.suspended"
                                class="ms-1 rounded-full bg-slate-200 px-2 py-0.5 text-xs font-semibold text-slate-700"
                            >
                                {{ $t("subscriptions.plan_suspended") }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-xs text-slate-600">
                            <span class="block">
                                {{ $t("subscriptions.alerts_reminder_three_days") }}:
                                {{ row.warned_three_days_at ? $datetime(row.warned_three_days_at) : $t("subscriptions.alerts_reminder_not_sent") }}
                            </span>
                            <span class="block">
                                {{ $t("subscriptions.alerts_reminder_last_day") }}:
                                {{ row.warned_last_day_at ? $datetime(row.warned_last_day_at) : $t("subscriptions.alerts_reminder_not_sent") }}
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p
            v-if="props.rows.length === 0"
            class="rounded-xl border border-slate-200 bg-white px-4 py-6 text-sm text-slate-500"
        >
            {{ $t("subscriptions.alerts_empty") }}
        </p>
    </PlatformLayout>
</template>
