<script setup lang="ts">
// Alert center (F10.5): the in-app list of open conditions.
// Every alert carries its own deep link; read state is per
// user; grouping is by rule. The list only ever shows alerts
// the viewer is a recipient of AND still holds the rule's
// permission for (the server filters the query).
import { ref } from "vue";
import { Link, router, useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../../Layouts/AppLayout.vue";
import FieldError from "../../../Components/FieldError.vue";

interface AlertItem {
    id: number;
    rule_key: string;
    severity: string;
    title: string;
    status: string;
    url: string;
    meta: Record<string, string>;
    read_at: string | null;
    created_at: string;
    resolved_at: string | null;
}

interface AlertGroup {
    rule_key: string;
    count: number;
    alerts: AlertItem[];
}

interface RuleDefinition {
    key: string;
    severity: string;
    thresholds: Record<string, number>;
    permission: string;
    entity_type: string;
    available: boolean;
    unavailable_reason: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    alerts: AlertItem[];
    groups: AlertGroup[] | null;
    unreadCount: number;
    canEvaluate: boolean;
    rules: RuleDefinition[];
    pagination: { current_page: number; last_page: number; total: number; per_page: number };
    filters: {
        rule_key: string | null;
        status: string | null;
        unread: boolean;
        group: string | null;
    };
}>();

const filterForm = useForm<{
    rule_key: string;
    status: string;
    unread: string;
    group: string;
}>({
    rule_key: props.filters.rule_key ?? "",
    status: props.filters.status ?? "",
    unread: props.filters.unread ? "1" : "",
    group: props.filters.group ?? "",
});

const evaluating = ref(false);
const evaluateMessage = ref<string | null>(null);
const evaluateError = ref<string | null>(null);
const readError = ref<string | null>(null);
const unreadChecked = ref(props.filters.unread);
const groupChecked = ref(props.filters.group === "rule");

const applyFilter = (): void => {
    filterForm.unread = unreadChecked.value ? "1" : "";
    filterForm.group = groupChecked.value ? "rule" : "";
    filterForm.get(`/businesses/${props.business.id}/alerts`, { preserveState: false });
};

const severityClass = (severity: string): string =>
    severity === "critical"
        ? "rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800"
        : severity === "warning"
          ? "rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800"
          : "rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700";

function csrfToken(): string {
    const match = document.cookie.split("; ").find((part) => part.startsWith("XSRF-TOKEN="));
    return match !== undefined ? decodeURIComponent(match.slice("XSRF-TOKEN=".length)) : "";
}

async function markRead(alertId: number): Promise<void> {
    readError.value = null;
    try {
        const response = await fetch(`/businesses/${props.business.id}/alerts/${alertId}/read`, {
            method: "POST",
            headers: { Accept: "application/json", "X-XSRF-TOKEN": csrfToken() },
        });
        if (!response.ok) {
            readError.value = trans("alerts.action_failed");
            return;
        }
        router.reload({ only: ["alerts", "unreadCount", "pagination"] });
    } catch {
        readError.value = trans("alerts.action_failed");
    }
}

async function markAllRead(): Promise<void> {
    readError.value = null;
    try {
        const response = await fetch(`/businesses/${props.business.id}/alerts/read-all`, {
            method: "POST",
            headers: { Accept: "application/json", "X-XSRF-TOKEN": csrfToken() },
        });
        if (!response.ok) {
            readError.value = trans("alerts.action_failed");
            return;
        }
        router.reload({ only: ["alerts", "unreadCount", "pagination"] });
    } catch {
        readError.value = trans("alerts.action_failed");
    }
}

async function evaluateNow(): Promise<void> {
    if (evaluating.value || !props.canEvaluate) {
        return;
    }
    evaluating.value = true;
    evaluateMessage.value = null;
    evaluateError.value = null;
    try {
        const response = await fetch(`/businesses/${props.business.id}/alerts/evaluate`, {
            method: "POST",
            headers: { Accept: "application/json", "X-XSRF-TOKEN": csrfToken() },
        });
        if (!response.ok) {
            evaluateError.value = trans("alerts.action_failed");
            evaluating.value = false;
            return;
        }
        const payload = (await response.json()) as {
            created: number;
            resolved: number;
            recipients: number;
        };
        evaluateMessage.value = trans("alerts.evaluate_done", {
            created: String(payload.created),
            resolved: String(payload.resolved),
        });
        evaluating.value = false;
        router.reload({ only: ["alerts", "unreadCount", "pagination", "groups"] });
    } catch {
        evaluateError.value = trans("alerts.action_failed");
        evaluating.value = false;
    }
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <div>
                    <h1 class="text-2xl font-bold">{{ $t("alerts.center_title") }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ $t("alerts.center_subtitle") }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        v-if="unreadCount > 0"
                        class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800"
                    >
                        {{ unreadCount }} {{ $t("alerts.unread") }}
                    </span>
                    <button
                        v-if="canEvaluate"
                        type="button"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                        :disabled="evaluating"
                        @click="evaluateNow"
                    >
                        {{ $t(evaluating ? "alerts.evaluating" : "alerts.evaluate") }}
                    </button>
                    <Link
                        :href="`/businesses/${business.id}/alerts/rules`"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("alerts.rules_title") }}
                    </Link>
                </div>
            </div>

            <div role="status" aria-live="polite">
                <p
                    v-if="evaluating || evaluateMessage !== null"
                    class="rounded-lg bg-sky-50 px-4 py-3 text-sm font-medium text-sky-900"
                >
                    {{ evaluating ? $t("alerts.evaluating") : evaluateMessage }}
                </p>
            </div>
            <p
                v-if="evaluateError !== null"
                role="alert"
                class="rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-800"
            >
                {{ evaluateError }}
            </p>
            <p v-if="readError !== null" class="text-sm text-red-600">{{ readError }}</p>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="applyFilter"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label
                            for="alerts_rule_key"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("alerts.all_rules") }}
                        </label>
                        <select
                            id="alerts_rule_key"
                            v-model="filterForm.rule_key"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("alerts.all_rules") }}</option>
                            <option v-for="rule in rules" :key="rule.key" :value="rule.key">
                                {{ $t(`alerts.rules.${rule.key}`) }}
                            </option>
                        </select>
                        <FieldError :message="filterForm.errors.rule_key" />
                    </div>
                    <div>
                        <label for="alerts_status" class="block text-sm font-medium text-slate-700">
                            {{ $t("alerts.all_statuses") }}
                        </label>
                        <select
                            id="alerts_status"
                            v-model="filterForm.status"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("alerts.all_statuses") }}</option>
                            <option value="open">{{ $t("alerts.open") }}</option>
                            <option value="resolved">{{ $t("alerts.resolved") }}</option>
                        </select>
                        <FieldError :message="filterForm.errors.status" />
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-4">
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input v-model="unreadChecked" type="checkbox" />
                        {{ $t("alerts.unread") }}
                    </label>
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input v-model="groupChecked" type="checkbox" />
                        {{ $t("alerts.group_by_rule") }}
                    </label>
                </div>
                <FieldError :message="filterForm.errors.unread" />
                <FieldError :message="filterForm.errors.group" />
                <div class="flex flex-wrap gap-2">
                    <button
                        type="submit"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        {{ $t("alerts.filter") }}
                    </button>
                    <button
                        v-if="unreadCount > 0"
                        type="button"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="markAllRead"
                    >
                        {{ $t("alerts.mark_all_read") }}
                    </button>
                </div>
            </form>

            <div v-if="groups !== null" class="flex flex-col gap-6">
                <section
                    v-for="group in groups"
                    :key="group.rule_key"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-4"
                >
                    <h2 class="text-base font-semibold">
                        {{ $t(`alerts.rules.${group.rule_key}`) }}
                        <span class="text-sm font-normal text-slate-500">({{ group.count }})</span>
                    </h2>
                    <ul class="mt-3 flex flex-col gap-2 text-sm">
                        <li
                            v-for="alert in group.alerts"
                            :key="alert.id"
                            class="flex flex-wrap items-center gap-2 rounded-lg bg-slate-50 px-3 py-2"
                        >
                            <span :class="severityClass(alert.severity)">{{ alert.severity }}</span>
                            <a :href="alert.url" class="font-medium text-cyan-700 hover:underline">
                                {{ alert.title }}
                            </a>
                            <span class="text-slate-500">{{
                                alert.status === "open" ? $t("alerts.open") : $t("alerts.resolved")
                            }}</span>
                            <button
                                v-if="alert.read_at === null"
                                type="button"
                                class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="markRead(alert.id)"
                            >
                                {{ $t("alerts.mark_read") }}
                            </button>
                        </li>
                    </ul>
                </section>
                <p v-if="groups.length === 0" class="text-sm text-slate-500">
                    {{ $t("alerts.no_alerts") }}
                </p>
            </div>
            <div v-else class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <ul class="flex flex-col gap-2 text-sm">
                    <li
                        v-for="alert in alerts"
                        :key="alert.id"
                        class="flex flex-wrap items-center gap-2 rounded-lg bg-slate-50 px-3 py-2"
                    >
                        <span :class="severityClass(alert.severity)">{{ alert.severity }}</span>
                        <a :href="alert.url" class="font-medium text-cyan-700 hover:underline">
                            {{ alert.title }}
                        </a>
                        <span class="text-slate-500">{{
                            alert.status === "open" ? $t("alerts.open") : $t("alerts.resolved")
                        }}</span>
                        <button
                            v-if="alert.read_at === null"
                            type="button"
                            class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="markRead(alert.id)"
                        >
                            {{ $t("alerts.mark_read") }}
                        </button>
                    </li>
                </ul>
                <p v-if="alerts.length === 0" class="mt-3 text-sm text-slate-500">
                    {{ $t("alerts.no_alerts") }}
                </p>
            </div>

            <div v-if="pagination.last_page > 1" class="flex items-center justify-between text-sm">
                <Link
                    v-if="pagination.current_page > 1"
                    :href="`/businesses/${business.id}/alerts?page=${pagination.current_page - 1}`"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50"
                >
                    &larr;
                </Link>
                <span v-else class="px-3 py-1.5 text-slate-400">&larr;</span>
                <span class="text-slate-500">
                    {{ pagination.current_page }} / {{ pagination.last_page }}
                </span>
                <Link
                    v-if="pagination.current_page < pagination.last_page"
                    :href="`/businesses/${business.id}/alerts?page=${pagination.current_page + 1}`"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50"
                >
                    &rarr;
                </Link>
                <span v-else class="px-3 py-1.5 text-slate-400">&rarr;</span>
            </div>
        </div>
    </AppLayout>
</template>
