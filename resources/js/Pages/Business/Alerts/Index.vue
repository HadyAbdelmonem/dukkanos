<script setup lang="ts">
// Alert center (F10.5): the in-app list of open conditions.
// Every alert carries its own deep link; read state is per
// user; grouping is by rule. The list only ever shows alerts
// the viewer is a recipient of AND still holds the rule's
// permission for (the server filters the query).
import { ref } from "vue";
import { Link, router, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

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
        ? "badge-critical"
        : severity === "warning"
          ? "badge-warning"
          : "badge-info";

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
            readError.value = response.statusText;
            return;
        }
        router.reload({ only: ["alerts", "unreadCount", "pagination"] });
    } catch {
        readError.value = "failed";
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
            readError.value = response.statusText;
            return;
        }
        router.reload({ only: ["alerts", "unreadCount", "pagination"] });
    } catch {
        readError.value = "failed";
    }
}

async function evaluateNow(): Promise<void> {
    evaluating.value = true;
    evaluateMessage.value = null;
    evaluateError.value = null;
    try {
        const response = await fetch(`/businesses/${props.business.id}/alerts/evaluate`, {
            method: "POST",
            headers: { Accept: "application/json", "X-XSRF-TOKEN": csrfToken() },
        });
        if (!response.ok) {
            evaluateError.value = response.statusText;
            evaluating.value = false;
            return;
        }
        const payload = (await response.json()) as {
            created: number;
            resolved: number;
            recipients: number;
        };
        evaluateMessage.value = `created ${payload.created}, resolved ${payload.resolved}`;
        evaluating.value = false;
        router.reload({ only: ["alerts", "unreadCount", "pagination", "groups"] });
    } catch {
        evaluateError.value = "failed";
        evaluating.value = false;
    }
}
</script>

<template>
    <AppLayout>
        <div class="page-head">
            <div>
                <h1>{{ $t("alerts.center_title") }}</h1>
                <p class="muted">{{ $t("alerts.center_subtitle") }}</p>
            </div>
            <div class="head-actions">
                <span v-if="unreadCount > 0" class="badge badge-warning"
                    >{{ unreadCount }} {{ $t("alerts.unread") }}</span
                >
                <button type="button" class="btn" :disabled="evaluating" @click="evaluateNow">
                    {{ $t("alerts.evaluate") }}
                </button>
                <Link :href="`/businesses/${business.id}/alerts/rules`" class="btn">{{
                    $t("alerts.rules_title")
                }}</Link>
            </div>
        </div>

        <p v-if="evaluateMessage !== null" class="notice">{{ evaluateMessage }}</p>
        <p v-if="evaluateError !== null" class="error">{{ evaluateError }}</p>
        <p v-if="readError !== null" class="error">{{ readError }}</p>

        <form class="filters" @submit.prevent="applyFilter">
            <label>
                {{ $t("alerts.all_rules") }}
                <select v-model="filterForm.rule_key">
                    <option value="">{{ $t("alerts.all_rules") }}</option>
                    <option v-for="rule in rules" :key="rule.key" :value="rule.key">
                        {{ $t(`alerts.rules.${rule.key}`) }}
                    </option>
                </select>
            </label>
            <label>
                {{ $t("alerts.all_statuses") }}
                <select v-model="filterForm.status">
                    <option value="">{{ $t("alerts.all_statuses") }}</option>
                    <option value="open">{{ $t("alerts.open") }}</option>
                    <option value="resolved">{{ $t("alerts.resolved") }}</option>
                </select>
            </label>
            <label class="check">
                <input v-model="unreadChecked" type="checkbox" />
                {{ $t("alerts.unread") }}
            </label>
            <label class="check">
                <input v-model="groupChecked" type="checkbox" />
                {{ $t("alerts.group_by_rule") }}
            </label>
            <button type="submit" class="btn">{{ $t("alerts.filter") }}</button>
            <button v-if="unreadCount > 0" type="button" class="btn" @click="markAllRead">
                {{ $t("alerts.mark_all_read") }}
            </button>
        </form>

        <div v-if="groups !== null">
            <section v-for="group in groups" :key="group.rule_key" class="alert-group">
                <h2>
                    {{ $t(`alerts.rules.${group.rule_key}`) }}
                    <span class="muted">({{ group.count }})</span>
                </h2>
                <ul class="alert-list">
                    <li
                        v-for="alert in group.alerts"
                        :key="alert.id"
                        :class="{ unread: alert.read_at === null }"
                    >
                        <span :class="['badge', severityClass(alert.severity)]">{{
                            alert.severity
                        }}</span>
                        <a :href="alert.url">{{ alert.title }}</a>
                        <span class="muted">{{
                            alert.status === "open" ? $t("alerts.open") : $t("alerts.resolved")
                        }}</span>
                        <button
                            v-if="alert.read_at === null"
                            type="button"
                            class="btn btn-small"
                            @click="markRead(alert.id)"
                        >
                            {{ $t("alerts.mark_read") }}
                        </button>
                    </li>
                </ul>
            </section>
            <p v-if="groups.length === 0" class="muted">{{ $t("alerts.no_alerts") }}</p>
        </div>
        <div v-else>
            <ul class="alert-list">
                <li
                    v-for="alert in alerts"
                    :key="alert.id"
                    :class="{ unread: alert.read_at === null }"
                >
                    <span :class="['badge', severityClass(alert.severity)]">{{
                        alert.severity
                    }}</span>
                    <a :href="alert.url">{{ alert.title }}</a>
                    <span class="muted">{{
                        alert.status === "open" ? $t("alerts.open") : $t("alerts.resolved")
                    }}</span>
                    <button
                        v-if="alert.read_at === null"
                        type="button"
                        class="btn btn-small"
                        @click="markRead(alert.id)"
                    >
                        {{ $t("alerts.mark_read") }}
                    </button>
                </li>
            </ul>
            <p v-if="alerts.length === 0" class="muted">{{ $t("alerts.no_alerts") }}</p>
        </div>

        <div v-if="pagination.last_page > 1" class="pagination">
            <Link
                v-if="pagination.current_page > 1"
                :href="`/businesses/${business.id}/alerts?page=${pagination.current_page - 1}`"
                class="btn btn-small"
            >
                &larr;
            </Link>
            <span class="muted">{{ pagination.current_page }} / {{ pagination.last_page }}</span>
            <Link
                v-if="pagination.current_page < pagination.last_page"
                :href="`/businesses/${business.id}/alerts?page=${pagination.current_page + 1}`"
                class="btn btn-small"
            >
                &rarr;
            </Link>
        </div>
    </AppLayout>
</template>
