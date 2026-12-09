<script setup lang="ts">
import AppLayout from "../../Layouts/AppLayout.vue";

// Setup checklist (F12.7): the steps are computed from live state by
// SetupChecklistService — each row shows done/pending and the page
// that completes the step.
interface ChecklistStep {
    key: string;
    done: boolean;
    url: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    steps: ChecklistStep[];
    doneCount: number;
    totalCount: number;
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("onboarding.setup_title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $t("onboarding.setup_intro") }}</p>
                <p class="mt-2 text-sm font-semibold">
                    {{
                        $t("onboarding.setup_done", {
                            done: String(props.doneCount),
                            total: String(props.totalCount),
                        })
                    }}
                </p>
                <div
                    class="mt-3 h-2 overflow-hidden rounded-full bg-slate-100"
                    role="progressbar"
                    :aria-valuenow="props.doneCount"
                    :aria-valuemax="props.totalCount"
                >
                    <div
                        class="h-full bg-emerald-500"
                        :style="{
                            width:
                                props.totalCount === 0
                                    ? '0%'
                                    : `${(props.doneCount / props.totalCount) * 100}%`,
                        }"
                    ></div>
                </div>
                <p
                    v-if="props.doneCount === props.totalCount"
                    class="mt-1 text-sm font-semibold text-emerald-700"
                >
                    {{ $t("onboarding.setup_complete") }}
                </p>
            </div>

            <ul class="flex flex-col gap-3">
                <li
                    v-for="step in props.steps"
                    :key="step.key"
                    class="flex items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <div class="flex items-center gap-3">
                        <span
                            :class="
                                step.done
                                    ? 'bg-emerald-100 text-emerald-800'
                                    : 'bg-amber-100 text-amber-800'
                            "
                            class="rounded-full px-2 py-0.5 text-xs font-semibold"
                        >
                            {{
                                step.done
                                    ? $t("onboarding.step_done")
                                    : $t("onboarding.step_pending")
                            }}
                        </span>
                        <span class="text-base font-medium text-slate-900">
                            {{ $t(`onboarding.steps.${step.key}`) }}
                        </span>
                    </div>
                    <a
                        v-if="!step.done"
                        :href="step.url"
                        class="shrink-0 rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("onboarding.step_go") }}
                    </a>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
