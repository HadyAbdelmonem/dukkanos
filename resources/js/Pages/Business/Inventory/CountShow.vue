<script setup lang="ts">
import { ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";

// Stock count show page (F6.6): the lines
// with snapshot / counted / variance, and
// the workflow buttons (snapshot / count /
// review / apply).
interface CountLine {
    id: number;
    product_id: number;
    product: { id: number; name_ar: string; sku: string; unit: string | null } | null;
    variant: { id: number; name: string } | null;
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
        warehouse: { id: number; name: string } | null;
        notes: string | null;
        created_at: string | null;
        variance_total: string;
        lines: CountLine[];
    };
}>();

const counts = ref<Record<number, string>>(
    Object.fromEntries(
        props.count.lines.map((line) => [line.id, line.counted_quantity ?? line.snapshot_quantity]),
    ),
);

// Persistent forms so validation errors stay beside their
// fields instead of vanishing with a throwaway useForm (Batch C).
const actionForm = useForm({});
const countForm = useForm({ counts: counts.value });
const confirmApply = ref(false);

function post(action: string): void {
    actionForm.post(
        `/businesses/${props.business.id}/inventory/counts/${props.count.id}/${action}`,
    );
}

function submitCount(): void {
    countForm.counts = counts.value;
    countForm.post(`/businesses/${props.business.id}/inventory/counts/${props.count.id}/count`);
}

function countError(lineId: number): string | undefined {
    return (countForm.errors as Record<string, string>)[`counts.${lineId}`];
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

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm">
                <p>
                    {{ $t("stock.warehouse") }}:
                    <span class="font-medium">{{ props.count.warehouse?.name ?? "—" }}</span> —
                    {{ $t("stock.date") }}: {{ $datetime(props.count.created_at ?? "—") }} —
                    {{ $t("stock.lines_count") }}: {{ props.count.lines.length }} —
                    {{ $t("stock.variance_total") }}: {{ props.count.variance_total }}
                </p>
                <p v-if="props.count.notes" class="mt-2 text-slate-500">
                    {{ $t("stock.notes") }}: {{ props.count.notes }}
                </p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <p v-if="props.count.lines.length === 0" class="text-sm text-slate-500">
                    {{ $t("stock.no_results") }}
                </p>
                <ul v-else class="flex flex-col gap-2 text-sm">
                    <li
                        v-for="line in props.count.lines"
                        :key="line.id"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2"
                    >
                        <span class="font-medium">
                            {{ line.product?.name_ar ?? "—" }}
                            <span v-if="line.variant">— {{ line.variant.name }}</span>
                            ({{ $t("stock.sku") }}: {{ line.product?.sku ?? "—" }} —
                            {{ $t("stock.unit") }}: {{ line.product?.unit ?? "—" }}) —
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
                            <span
                                v-if="countError(line.id)"
                                class="mt-1 block text-sm font-normal text-red-600"
                            >
                                {{ countError(line.id) }}
                            </span>
                        </label>
                    </li>
                </ul>
            </div>

            <p v-for="(message, key) in actionForm.errors" :key="key" class="text-sm text-red-600">
                {{ message }}
            </p>
            <p v-if="countForm.errors.counts" class="text-sm text-red-600">
                {{ countForm.errors.counts }}
            </p>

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
                    @click="confirmApply = true"
                >
                    {{ $t("app.actions.apply") }}
                </button>
            </div>

            <ConfirmDialog
                :open="confirmApply"
                :title="$t('stock.confirm_apply_title')"
                :message="$t('stock.confirm_apply_message')"
                :confirm-label="$t('app.actions.apply')"
                @confirm="
                    confirmApply = false;
                    post('apply');
                "
                @cancel="confirmApply = false"
            />
        </div>
    </AppLayout>
</template>
