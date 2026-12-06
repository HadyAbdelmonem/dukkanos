<script setup lang="ts">
import { ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Stock count show page (F6.6): the lines
// with snapshot / counted / variance, and
// the workflow buttons (snapshot / count /
// review / apply).
interface CountLine {
    id: number;
    product_id: number;
    snapshot_quantity: string;
    counted_quantity: string | null;
    variance: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    count: {
        id: number;
        count_number: string;
        status: string;
        lines: CountLine[];
    };
}>();

const counts = ref<Record<number, string>>(
    Object.fromEntries(
        props.count.lines.map((line) => [line.id, line.counted_quantity ?? line.snapshot_quantity]),
    ),
);

function post(action: string): void {
    useForm({}).post(
        `/businesses/${props.business.id}/inventory/counts/${props.count.id}/${action}`,
    );
}

function submitCount(): void {
    useForm({ counts: counts.value }).post(
        `/businesses/${props.business.id}/inventory/counts/${props.count.id}/count`,
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">
                    {{ props.count.count_number }} —
                    {{ $t(`stock.statuses.${props.count.status}`) }}
                </h1>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <ul class="flex flex-col gap-2 text-sm">
                    <li
                        v-for="line in props.count.lines"
                        :key="line.id"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2"
                    >
                        <span class="font-medium">
                            {{ $t("stock.product") }} #{{ line.product_id }} —
                            {{ $t("stock.snapshot") }}: {{ line.snapshot_quantity }} —
                            {{ $t("stock.counted") }}: {{ line.counted_quantity ?? "—" }} —
                            {{ $t("stock.variance") }}: {{ line.variance }}
                        </span>
                        <label
                            v-if="props.count.status === 'counting'"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("stock.counted") }}
                            <input
                                v-model="counts[line.id]"
                                type="text"
                                inputmode="decimal"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm sm:w-48"
                            />
                        </label>
                    </li>
                </ul>
            </div>

            <div class="flex flex-wrap gap-2">
                <button
                    v-if="props.count.status === 'draft'"
                    type="button"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="post('snapshot')"
                >
                    {{ $t("stock.snapshot") }}
                </button>
                <button
                    v-if="props.count.status === 'counting'"
                    type="button"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    @click="submitCount"
                >
                    {{ $t("stock.count") }}
                </button>
                <button
                    v-if="props.count.status === 'counting'"
                    type="button"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="post('review')"
                >
                    {{ $t("app.actions.review") }}
                </button>
                <button
                    v-if="props.count.status === 'reviewed'"
                    type="button"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    @click="post('apply')"
                >
                    {{ $t("app.actions.apply") }}
                </button>
            </div>
        </div>
    </AppLayout>
</template>
