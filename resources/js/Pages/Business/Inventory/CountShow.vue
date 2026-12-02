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
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <h1 class="text-2xl font-bold">
                {{ props.count.count_number }} —
                {{ $t(`stock.statuses.${props.count.status}`) }}
            </h1>

            <ul class="flex flex-col gap-2">
                <li
                    v-for="line in props.count.lines"
                    :key="line.id"
                    class="flex items-center gap-2"
                >
                    <span>
                        {{ $t("stock.product") }} #{{ line.product_id }} —
                        {{ $t("stock.snapshot") }}: {{ line.snapshot_quantity }} —
                        {{ $t("stock.counted") }}: {{ line.counted_quantity ?? "—" }} —
                        {{ $t("stock.variance") }}: {{ line.variance }}
                    </span>
                    <input
                        v-if="props.count.status === 'counting'"
                        v-model="counts[line.id]"
                        type="text"
                        inputmode="decimal"
                        :placeholder="$t('stock.counted')"
                        class="rounded border p-2"
                    />
                </li>
            </ul>

            <div class="flex gap-2">
                <button
                    v-if="props.count.status === 'draft'"
                    type="button"
                    class="rounded border px-2 py-1"
                    @click="post('snapshot')"
                >
                    {{ $t("stock.snapshot") }}
                </button>
                <button
                    v-if="props.count.status === 'counting'"
                    type="button"
                    class="rounded bg-cyan-700 px-4 py-2 text-white"
                    @click="submitCount"
                >
                    {{ $t("stock.count") }}
                </button>
                <button
                    v-if="props.count.status === 'counting'"
                    type="button"
                    class="rounded border px-2 py-1"
                    @click="post('review')"
                >
                    {{ $t("app.actions.review") }}
                </button>
                <button
                    v-if="props.count.status === 'reviewed'"
                    type="button"
                    class="rounded bg-cyan-700 px-4 py-2 text-white"
                    @click="post('apply')"
                >
                    {{ $t("app.actions.apply") }}
                </button>
            </div>
        </div>
    </AppLayout>
</template>
