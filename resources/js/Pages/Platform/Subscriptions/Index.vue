<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { ref } from "vue";
import { trans } from "laravel-vue-i18n";
import PlatformLayout from "../../../Layouts/PlatformLayout.vue";

// Subscriptions (18 Dec 2026): the paying shops and the trial shops,
// one screen each. Cards rather than a wide table so the whole row —
// including the actions — stays reachable on a phone.
interface Row {
    id: number;
    name: string;
    address: string | null;
    owner_name: string | null;
    owner_email: string | null;
    signed_up_at: string | null;
    trial_ends_at: string | null;
    plan_status: string;
    days_left: number | null;
    plan_activated_at: string | null;
    plan_note: string | null;
    suspended: boolean;
    // Subscription period (18 Dec 2026).
    plan_name: string | null;
    subscription_starts_at: string | null;
    subscription_ends_at: string | null;
    subscription_days_left: number | null;
    subscription_status: string;
}

const props = defineProps<{
    mode: "subscribers" | "trials";
    rows: {
        data: Row[];
        current_page: number;
        last_page: number;
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: { q: string };
}>();

const search = ref(props.filters.q);
// Period chosen per row: one month or twelve (18 Dec 2026). A renewal
// extends from the later of the current end date and today.
const periods = ref<Record<number, string>>(
    Object.fromEntries(props.rows.data.map((row) => [row.id, "monthly"])),
);
const noteDrafts = ref<Record<number, string>>(
    Object.fromEntries(props.rows.data.map((row) => [row.id, row.plan_note ?? ""])),
);

function applyFilters(): void {
    router.get(
        props.mode === "subscribers" ? "/platform/subscribers" : "/platform/trials",
        { q: search.value || undefined },
        { preserveState: true },
    );
}

function activate(row: Row): void {
    const renewal = row.plan_activated_at !== null;
    const hint = trans(renewal ? "subscriptions.activate_period_hint" : "subscriptions.activate_confirm");
    if (!window.confirm(`${row.name}\n\n${hint}`)) return;
    router.post(
        `/platform/subscriptions/${row.id}/activate`,
        { period: periods.value[row.id] ?? "monthly" },
        { preserveScroll: true },
    );
}

function suspend(row: Row): void {
    if (!window.confirm(`${row.name}\n\n${trans("subscriptions.suspend_confirm")}`)) return;
    router.post(`/platform/subscriptions/${row.id}/suspend`, {}, { preserveScroll: true });
}

function reactivate(row: Row): void {
    if (!window.confirm(`${row.name}\n\n${trans("subscriptions.reactivate_confirm")}`)) return;
    router.post(`/platform/subscriptions/${row.id}/reactivate`, {}, { preserveScroll: true });
}

function saveNote(row: Row): void {
    router.post(
        `/platform/subscriptions/${row.id}/note`,
        { plan_note: noteDrafts.value[row.id] ?? "" },
        { preserveScroll: true },
    );
}

function planLabel(row: Row): string {
    if (row.suspended) return trans("subscriptions.plan_suspended");
    switch (row.plan_status) {
        case "paid":
            return trans("subscriptions.plan_paid");
        case "ending":
            return trans("subscriptions.plan_trial_ending");
        case "expired":
            return trans("subscriptions.plan_trial_expired");
        case "trial":
            return trans("subscriptions.plan_trial");
        default:
            return trans("subscriptions.plan_none");
    }
}

function planTone(row: Row): string {
    if (row.suspended) return "bg-red-50 text-red-700 border-red-200";
    switch (row.plan_status) {
        case "paid":
            return "bg-emerald-50 text-emerald-700 border-emerald-200";
        case "ending":
            return "bg-amber-50 text-amber-800 border-amber-200";
        case "expired":
            return "bg-red-50 text-red-700 border-red-200";
        default:
            return "bg-slate-50 text-slate-700 border-slate-200";
    }
}
</script>

<template>
    <PlatformLayout>
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3">
            <div>
                <h1 class="text-2xl font-bold">
                    {{ props.mode === "subscribers" ? $t("subscriptions.subscribers_title") : $t("subscriptions.trials_title") }}
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ props.mode === "subscribers" ? $t("subscriptions.subscribers_subtitle") : $t("subscriptions.trials_subtitle") }}
                </p>
            </div>
            <a
                :href="props.mode === 'subscribers' ? '/platform/trials' : '/platform/subscribers'"
                class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
            >
                {{ props.mode === "subscribers" ? $t("subscriptions.trials_title") : $t("subscriptions.subscribers_title") }}
            </a>
        </div>

        <form class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3" @submit.prevent="applyFilters">
            <div class="min-w-56 flex-1">
                <label for="q" class="block text-sm font-medium text-slate-700">{{ $t("subscriptions.search") }}</label>
                <input
                    id="q"
                    v-model="search"
                    type="search"
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none"
                />
            </div>
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
                {{ $t("subscriptions.search") }}
            </button>
        </form>

        <p v-if="props.rows.data.length === 0" class="rounded-xl border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500">
            {{ $t("subscriptions.empty") }}
        </p>

        <div class="grid gap-3">
            <article
                v-for="row in props.rows.data"
                :key="row.id"
                class="rounded-xl border border-slate-200 bg-white p-4"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="text-lg font-bold text-slate-900">{{ row.name }}</h2>
                        <p class="text-sm text-slate-500">
                            {{ row.owner_name || "—" }} · <span dir="ltr">{{ row.owner_email || "—" }}</span>
                        </p>
                    </div>
                    <span class="rounded-full border px-3 py-1 text-xs font-semibold" :class="planTone(row)">
                        {{ planLabel(row) }}
                    </span>
                </div>

                <dl class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t("subscriptions.signed_up") }}</dt>
                        <dd class="font-medium" dir="ltr">{{ row.signed_up_at || "—" }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t("subscriptions.trial_ends") }}</dt>
                        <dd class="font-medium" dir="ltr">
                            {{ row.trial_ends_at || "—" }}
                            <span v-if="row.days_left !== null && !row.suspended" class="ms-1 text-xs text-slate-500">
                                ({{ $t("subscriptions.days_left", { days: String(row.days_left) }) }})
                            </span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t("subscriptions.plan") }}</dt>
                        <dd class="font-medium">{{ row.plan_activated_at ? $t("subscriptions.plan_paid") : planLabel(row) }}</dd>
                    </div>
                    <div v-if="row.subscription_ends_at">
                        <dt class="text-xs text-slate-500">{{ $t("subscriptions.subscription_ends") }}</dt>
                        <dd class="font-medium">
                            {{ $datetime(row.subscription_ends_at) }}
                            <span class="ms-1 text-xs text-slate-500">
                                ({{ $t(`subscriptions.subscription_status_${row.subscription_status}`) }})
                            </span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t("subscriptions.last_payment") }}</dt>
                        <dd class="font-medium">{{ row.plan_note || $t("subscriptions.no_payment") }}</dd>
                    </div>
                </dl>

                <div class="mt-4 flex flex-wrap items-end gap-2">
                    <div>
                        <label :for="`period-${row.id}`" class="block text-xs text-slate-500">
                            {{ $t("subscriptions.period") }}
                        </label>
                        <select
                            :id="`period-${row.id}`"
                            v-model="periods[row.id]"
                            class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="monthly">{{ $t("subscriptions.period_monthly") }}</option>
                            <option value="yearly">{{ $t("subscriptions.period_yearly") }}</option>
                        </select>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg bg-emerald-600 px-3 py-2 text-sm font-medium text-white hover:bg-emerald-700"
                        @click="activate(row)"
                    >
                        {{ row.plan_activated_at ? $t("subscriptions.renew") : $t("subscriptions.activate") }}
                    </button>
                    <button
                        v-if="!row.suspended"
                        type="button"
                        class="rounded-lg border border-red-300 px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50"
                        @click="suspend(row)"
                    >
                        {{ $t("subscriptions.suspend") }}
                    </button>
                    <button
                        v-else
                        type="button"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="reactivate(row)"
                    >
                        {{ $t("subscriptions.reactivate") }}
                    </button>

                    <div class="flex min-w-56 flex-1 items-end gap-2">
                        <div class="flex-1">
                            <label :for="`note-${row.id}`" class="block text-xs text-slate-500">
                                {{ $t("subscriptions.note_label") }}
                            </label>
                            <input
                                :id="`note-${row.id}`"
                                v-model="noteDrafts[row.id]"
                                type="text"
                                :placeholder="$t('subscriptions.note_help')"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none"
                            />
                        </div>
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="saveNote(row)"
                        >
                            {{ $t("subscriptions.save_note") }}
                        </button>
                    </div>
                </div>
            </article>
        </div>

        <div v-if="props.rows.last_page > 1" class="flex items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm">
            <span class="text-slate-500">{{ props.rows.current_page }} / {{ props.rows.last_page }}</span>
            <div class="flex gap-2">
                <a v-if="props.rows.prev_page_url" :href="props.rows.prev_page_url" class="rounded-lg border border-slate-300 px-3 py-1.5">
                    {{ $t("subscriptions.title") }}
                </a>
                <a v-if="props.rows.next_page_url" :href="props.rows.next_page_url" class="rounded-lg border border-slate-300 px-3 py-1.5">
                    {{ $t("subscriptions.title") }}
                </a>
            </div>
        </div>
    </PlatformLayout>
</template>
