<script setup lang="ts">
import { computed } from "vue";
import { trans } from "laravel-vue-i18n";
import { usePage } from "@inertiajs/vue3";

// Trial banner (18 Dec 2026). Reads the one shared `trial` prop, so
// what the owner sees is exactly what the server's read-only gate
// enforces. Nothing renders for a paid shop or a shop with no trial.
interface Trial {
    state: "paid" | "none" | "trial" | "ending" | "expired";
    ends_at: string | null;
    days_left: number | null;
    read_only: boolean;
    warning_days: number;
}

const page = usePage<{ trial: Trial }>();
const trial = computed<Trial>(() => page.props.trial);

const visible = computed(() => ["trial", "ending", "expired"].includes(trial.value.state));

const message = computed(() => {
    const t = trial.value;
    if (t.state === "expired") return trans("subscriptions.trial_banner_expired", { date: t.ends_at ?? "" });
    if (t.state === "ending" && (t.days_left ?? 0) <= 1) return trans("subscriptions.trial_banner_last_day", { date: t.ends_at ?? "" });
    if (t.state === "ending") return trans("subscriptions.trial_banner_ending", { date: t.ends_at ?? "", days: String(t.days_left ?? 0) });
    return trans("subscriptions.trial_banner_days", { days: String(t.days_left ?? 0), date: t.ends_at ?? "" });
});

const tone = computed(() =>
    trial.value.state === "expired"
        ? "border-red-300 bg-red-50 text-red-800"
        : trial.value.state === "ending"
          ? "border-amber-300 bg-amber-50 text-amber-900"
          : "border-sky-200 bg-sky-50 text-sky-900",
);
</script>

<template>
    <div v-if="visible" class="mb-4 rounded-xl border px-4 py-3 text-sm" :class="tone">
        <p class="font-semibold">{{ $t("subscriptions.trial_banner_title") }}</p>
        <p class="mt-1">{{ message }}</p>
        <p class="mt-1 text-xs opacity-80">{{ $t("subscriptions.trial_banner_contact") }}</p>
    </div>
</template>
