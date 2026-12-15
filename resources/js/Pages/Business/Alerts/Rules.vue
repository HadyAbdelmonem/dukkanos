<script setup lang="ts">
// Alert rules (F10.5): enable/disable each rule, tune its
// thresholds, and toggle the viewer's own subscription.
// A disabled rule fires no new alerts; its open alerts stay
// until their condition clears. Unavailable rules (backup —
// F12.11) are shown greyed and can never fire.
import { reactive } from "vue";
import { Link, router } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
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

// Arabic save errors (Settings/rest Batch C): the server's own
// validation message when it sends one, otherwise a translated
// generic message — never a raw English statusText/"failed".
async function errorMessage(response: Response): Promise<string> {
    try {
        const payload = (await response.json()) as {
            message?: string;
            errors?: Record<string, string[]>;
        };
        const first = payload.errors ? Object.values(payload.errors)[0]?.[0] : undefined;
        return first ?? trans("alerts.save_failed");
    } catch {
        return trans("alerts.save_failed");
    }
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
            errors[rule.key] = await errorMessage(response);
            saving[rule.key] = false;
            return;
        }
        saving[rule.key] = false;
        router.reload({ only: ["rules"] });
    } catch {
        errors[rule.key] = trans("alerts.save_failed");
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
            errors[rule.key] = await errorMessage(response);
        }
    } catch {
        errors[rule.key] = trans("alerts.save_failed");
    }
}

const thresholdLabel = (key: string): string =>
    key === "days" ? "threshold_days" : key === "amount" ? "threshold_amount" : "threshold_percent";
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <div>
                    <h1 class="text-2xl font-bold">{{ $t("alerts.rules_title") }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ $t("alerts.rules_subtitle") }}</p>
                </div>
                <Link
                    :href="`/businesses/${business.id}/alerts`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("alerts.center_title") }}
                </Link>
            </div>

            <ul class="flex flex-col gap-3">
                <li
                    v-for="rule in rules"
                    :key="rule.key"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-4"
                    :class="{ 'bg-slate-50 text-slate-400': !rule.available }"
                >
                    <div class="flex flex-wrap items-center gap-2">
                        <strong class="text-base font-semibold text-slate-900">{{
                            rule.name
                        }}</strong>
                        <span
                            :class="
                                rule.severity === 'critical'
                                    ? 'rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800'
                                    : 'rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800'
                            "
                        >
                            {{ rule.severity }}
                        </span>
                        <span
                            v-if="!rule.available"
                            class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                        >
                            {{ $t("alerts.unavailable") }}
                        </span>
                        <span class="text-sm text-slate-500">{{
                            $t("alerts.open_count", { count: String(rule.open_count) })
                        }}</span>
                    </div>
                    <p v-if="!rule.available" class="mt-2 text-sm text-slate-500">
                        {{
                            $t("alerts.unavailable_reason", {
                                reason: rule.unavailable_reason ?? "",
                            })
                        }}
                    </p>
                    <div v-if="rule.available" class="mt-4 flex flex-col gap-4">
                        <label
                            v-if="canManage"
                            class="flex items-center gap-2 text-sm font-medium text-slate-700"
                        >
                            <input
                                v-model="rule.enabled"
                                type="checkbox"
                                :disabled="saving[rule.key]"
                                @change="saveRule(rule)"
                            />
                            {{ rule.enabled ? $t("alerts.enabled") : $t("alerts.disabled") }}
                        </label>
                        <span v-else class="text-sm text-slate-500">{{
                            rule.enabled ? $t("alerts.enabled") : $t("alerts.disabled")
                        }}</span>
                        <template v-for="key in Object.keys(thresholds[rule.key])" :key="key">
                            <div>
                                <label
                                    :for="`threshold-${rule.key}-${key}`"
                                    class="block text-sm font-medium text-slate-700"
                                >
                                    {{ $t(`alerts.${thresholdLabel(key)}`) }}
                                </label>
                                <input
                                    :id="`threshold-${rule.key}-${key}`"
                                    v-model.number="thresholds[rule.key][key]"
                                    type="number"
                                    min="0"
                                    step="1"
                                    :disabled="!canManage || saving[rule.key]"
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:bg-slate-100"
                                    @change="saveRule(rule)"
                                />
                            </div>
                        </template>
                        <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                            <input
                                v-model="subscriptions[rule.key]"
                                type="checkbox"
                                @change="toggleSubscription(rule)"
                            />
                            {{ $t("alerts.subscription") }}
                        </label>
                        <p v-if="errors[rule.key] !== null" class="text-sm text-red-600">
                            {{ errors[rule.key] }}
                        </p>
                    </div>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
