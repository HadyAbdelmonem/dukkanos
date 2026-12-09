<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Approval rules (F2.9, E2.7). One small form per action: the
// threshold at or above which approval is required (empty =
// always), whether the approver must differ from the maker, and
// whether the rule is on at all.
interface RuleRow {
    action: string;
    threshold_amount: string | null;
    maker_checker: boolean;
    enabled: boolean;
}

const props = defineProps<{
    business: { id: number; name: string };
    rules: RuleRow[];
}>();

function formFor(rule: RuleRow) {
    return useForm({
        action: rule.action,
        threshold_amount: rule.threshold_amount ?? "",
        maker_checker: rule.maker_checker,
        enabled: rule.enabled,
    });
}

const forms = new Map(props.rules.map((rule) => [rule.action, formFor(rule)]));

function submit(action: string): void {
    const form = forms.get(action);
    if (form === undefined) {
        return;
    }
    form.transform((data) => ({
        ...data,
        threshold_amount: data.threshold_amount === "" ? null : data.threshold_amount,
    })).patch(`/businesses/${props.business.id}/approval-rules`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-2xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("approval.title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ props.business.name }}</p>
            </div>

            <EmptyState
                v-if="props.rules.length === 0"
                :title="$t('approval.no_rules')"
                message=""
            />

            <form
                v-for="rule in props.rules"
                :key="rule.action"
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="submit(rule.action)"
            >
                <h2 class="text-base font-semibold">
                    {{ $t(`approval.actions.${rule.action}`) }}
                </h2>
                <p v-if="forms.get(rule.action)!.errors.action" class="text-sm text-red-600">
                    {{ forms.get(rule.action)!.errors.action }}
                </p>
                <div>
                    <label
                        :for="`threshold-${rule.action}`"
                        class="mb-1 block text-sm font-medium text-slate-700"
                    >
                        {{ $t("approval.threshold_amount") }}
                    </label>
                    <input
                        :id="`threshold-${rule.action}`"
                        v-model="forms.get(rule.action)!.threshold_amount"
                        type="number"
                        min="0"
                        step="0.01"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p
                        v-if="forms.get(rule.action)!.errors.threshold_amount"
                        class="mt-1 text-sm text-red-600"
                    >
                        {{ forms.get(rule.action)!.errors.threshold_amount }}
                    </p>
                </div>
                <label class="flex items-center gap-2 text-sm">
                    <input
                        v-model="forms.get(rule.action)!.maker_checker"
                        type="checkbox"
                        class="h-4 w-4 rounded border-slate-300"
                    />
                    {{ $t("approval.maker_checker") }}
                </label>
                <p v-if="forms.get(rule.action)!.errors.maker_checker" class="text-sm text-red-600">
                    {{ forms.get(rule.action)!.errors.maker_checker }}
                </p>
                <label class="flex items-center gap-2 text-sm">
                    <input
                        v-model="forms.get(rule.action)!.enabled"
                        type="checkbox"
                        class="h-4 w-4 rounded border-slate-300"
                    />
                    {{ $t("approval.enabled") }}
                </label>
                <p v-if="forms.get(rule.action)!.errors.enabled" class="text-sm text-red-600">
                    {{ forms.get(rule.action)!.errors.enabled }}
                </p>
                <div>
                    <button
                        type="submit"
                        :disabled="forms.get(rule.action)!.processing"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("approval.save") }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
