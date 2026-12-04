<script setup lang="ts">
// Alert rules (F10.5): enable/disable each rule, tune its
// thresholds, and toggle the viewer's own subscription.
// A disabled rule fires no new alerts; its open alerts stay
// until their condition clears. Unavailable rules (backup —
// F12.11) are shown greyed and can never fire.
import { reactive } from "vue";
import { Link, router } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

interface RuleItem {
    key: string;
    name: string;
    severity: string;
    permission: string;
    available: boolean;
    unavailable_reason: string | null;
    enabled: boolean;
    thresholds: Record<string, number>;
    default_thresholds: Record<string, number>;
    open_count: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    rules: RuleItem[];
    canManage: boolean;
}>();

const saving = reactive<Record<string, boolean>>({});
const errors = reactive<Record<string, string | null>>({});
const thresholds = reactive<Record<string, Record<string, number>>>({});
const subscriptions = reactive<Record<string, boolean>>({});

for (const rule of props.rules) {
    thresholds[rule.key] = { ...rule.thresholds };
    subscriptions[rule.key] = true;
    errors[rule.key] = null;
    saving[rule.key] = false;
}

function csrfToken(): string {
    const match = document.cookie.split("; ").find((part) => part.startsWith("XSRF-TOKEN="));
    return match !== undefined ? decodeURIComponent(match.slice("XSRF-TOKEN=".length)) : "";
}

async function saveRule(rule: RuleItem): Promise<void> {
    if (!props.canManage) {
        return;
    }
    saving[rule.key] = true;
    errors[rule.key] = null;
    try {
        const response = await fetch(`/businesses/${props.business.id}/alerts/rules/${rule.key}`, {
            method: "PATCH",
            headers: {
                "Content-Type": "application/json",
                Accept: "application/json",
                "X-XSRF-TOKEN": csrfToken(),
            },
            body: JSON.stringify({
                enabled: rule.enabled,
                thresholds: thresholds[rule.key],
            }),
        });
        if (!response.ok) {
            errors[rule.key] = response.statusText;
            saving[rule.key] = false;
            return;
        }
        saving[rule.key] = false;
        router.reload({ only: ["rules"] });
    } catch {
        errors[rule.key] = "failed";
        saving[rule.key] = false;
    }
}

async function toggleSubscription(rule: RuleItem): Promise<void> {
    try {
        const response = await fetch(
            `/businesses/${props.business.id}/alerts/subscriptions/${rule.key}`,
            {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-XSRF-TOKEN": csrfToken(),
                },
                body: JSON.stringify({ enabled: subscriptions[rule.key] }),
            },
        );
        if (!response.ok) {
            errors[rule.key] = response.statusText;
        }
    } catch {
        errors[rule.key] = "failed";
    }
}

const thresholdLabel = (key: string): string =>
    key === "days" ? "threshold_days" : key === "amount" ? "threshold_amount" : "threshold_percent";
</script>

<template>
    <AppLayout>
        <div class="page-head">
            <div>
                <h1>{{ $t("alerts.rules_title") }}</h1>
                <p class="muted">{{ $t("alerts.rules_subtitle") }}</p>
            </div>
            <Link :href="`/businesses/${business.id}/alerts`" class="btn">{{
                $t("alerts.center_title")
            }}</Link>
        </div>

        <ul class="rule-list">
            <li v-for="rule in rules" :key="rule.key" :class="{ unavailable: !rule.available }">
                <div class="rule-head">
                    <strong>{{ rule.name }}</strong>
                    <span
                        :class="[
                            'badge',
                            rule.severity === 'critical' ? 'badge-critical' : 'badge-warning',
                        ]"
                    >
                        {{ rule.severity }}
                    </span>
                    <span v-if="!rule.available" class="badge">{{ $t("alerts.unavailable") }}</span>
                    <span class="muted">{{
                        $t("alerts.open_count", { count: String(rule.open_count) })
                    }}</span>
                </div>
                <p v-if="!rule.available" class="muted">
                    {{ $t("alerts.unavailable_reason", { reason: rule.unavailable_reason ?? "" }) }}
                </p>
                <div v-if="rule.available" class="rule-body">
                    <label v-if="canManage" class="check">
                        <input
                            v-model="rule.enabled"
                            type="checkbox"
                            :disabled="saving[rule.key]"
                            @change="saveRule(rule)"
                        />
                        {{ rule.enabled ? $t("alerts.enabled") : $t("alerts.disabled") }}
                    </label>
                    <span v-else class="muted">{{
                        rule.enabled ? $t("alerts.enabled") : $t("alerts.disabled")
                    }}</span>
                    <template v-for="key in Object.keys(thresholds[rule.key])" :key="key">
                        <label>
                            {{ $t(`alerts.${thresholdLabel(key)}`) }}
                            <input
                                v-model.number="thresholds[rule.key][key]"
                                type="number"
                                min="0"
                                step="1"
                                :disabled="!canManage || saving[rule.key]"
                                @change="saveRule(rule)"
                            />
                        </label>
                    </template>
                    <label class="check">
                        <input
                            v-model="subscriptions[rule.key]"
                            type="checkbox"
                            @change="toggleSubscription(rule)"
                        />
                        {{ $t("alerts.subscription") }}
                    </label>
                    <p v-if="errors[rule.key] !== null" class="error">{{ errors[rule.key] }}</p>
                </div>
            </li>
        </ul>
    </AppLayout>
</template>
