<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import AppLayout from "../../Layouts/AppLayout.vue";

// Data quality (F12.8): possible duplicate customers with the reason.
// Merging keeps the survivor and archives the duplicate — no posted
// document is ever rewritten.
interface CustomerRow {
    id: number;
    code: string;
    name: string;
    phone: string | null;
    status: string;
}

interface Pair {
    a: CustomerRow;
    b: CustomerRow;
    reason: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    pairs: Pair[];
}>();

function merge(duplicateId: number, survivorId: number): void {
    router.post(
        `/businesses/${props.business.id}/parties/customers/${duplicateId}/merge`,
        { survivor_id: survivorId },
        { preserveScroll: true },
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div>
                <h1 class="text-2xl font-bold">{{ $t("data_quality.title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $t("data_quality.intro") }}</p>
                <p class="mt-2">
                    <a
                        :href="`/businesses/${props.business.id}/accounting/opening-balances/import`"
                        class="text-sm font-medium text-cyan-700 hover:underline"
                    >
                        {{ $t("data_quality.opening_import_link") }}
                    </a>
                </p>
            </div>

            <p v-if="props.pairs.length === 0" class="text-sm text-slate-500">
                {{ $t("data_quality.no_pairs") }}
            </p>

            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="(pair, index) in props.pairs"
                    :key="`${pair.a.id}-${pair.b.id}`"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <p class="text-sm font-semibold text-slate-700">
                        {{ $t(`data_quality.reason_${pair.reason}`) }}
                    </p>
                    <div class="mt-2 flex flex-col gap-2">
                        <div class="flex items-center justify-between gap-4">
                            <span
                                >{{ pair.a.name }} · {{ pair.a.code }} ·
                                {{ pair.a.phone ?? "—" }}</span
                            >
                            <button
                                type="button"
                                class="shrink-0 rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="merge(pair.b.id, pair.a.id)"
                            >
                                {{ $t("data_quality.keep_a") }}
                            </button>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <span
                                >{{ pair.b.name }} · {{ pair.b.code }} ·
                                {{ pair.b.phone ?? "—" }}</span
                            >
                            <button
                                type="button"
                                class="shrink-0 rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="merge(pair.a.id, pair.b.id)"
                            >
                                {{ $t("data_quality.keep_b") }}
                            </button>
                        </div>
                    </div>
                    <p class="mt-2 text-xs text-slate-400">#{{ index + 1 }}</p>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
