<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { ref } from "vue";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../components/ui/EmptyState.vue";
import Pagination from "../../Components/Pagination.vue";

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
    pairs: {
        data: Pair[];
        links: { url: string | null; label: string; active: boolean }[];
        from: number | null;
    };
    filters: { search: string };
}>();

const search = ref(props.filters.search);
const pendingMerge = ref<{ duplicate: CustomerRow; survivor: CustomerRow } | null>(null);

function applySearch(): void {
    router.get(
        `/businesses/${props.business.id}/data-quality`,
        { search: search.value || undefined },
        { preserveState: true, preserveScroll: true },
    );
}

function confirmMerge(): void {
    if (pendingMerge.value === null) {
        return;
    }
    router.post(
        `/businesses/${props.business.id}/parties/customers/${pendingMerge.value.duplicate.id}/merge`,
        { survivor_id: pendingMerge.value.survivor.id },
        { preserveScroll: true },
    );
    pendingMerge.value = null;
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

            <form
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="applySearch"
            >
                <div class="min-w-48 flex-1">
                    <label for="pair_search" class="block text-sm font-medium text-slate-700">
                        {{ $t("data_quality.search") }}
                    </label>
                    <input
                        id="pair_search"
                        v-model="search"
                        type="search"
                        :placeholder="$t('data_quality.search_placeholder')"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("data_quality.filter") }}
                </button>
                <a
                    :href="`/businesses/${props.business.id}/data-quality`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("data_quality.clear") }}
                </a>
            </form>

            <EmptyState
                v-if="props.pairs.data.length === 0"
                :title="
                    props.filters.search
                        ? $t('data_quality.no_results')
                        : $t('data_quality.no_pairs')
                "
                message=""
            />

            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="(pair, index) in props.pairs.data"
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
                                @click="pendingMerge = { duplicate: pair.b, survivor: pair.a }"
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
                                @click="pendingMerge = { duplicate: pair.a, survivor: pair.b }"
                            >
                                {{ $t("data_quality.keep_b") }}
                            </button>
                        </div>
                    </div>
                    <p class="mt-2 text-xs text-slate-400">
                        #{{ (props.pairs.from ?? 1) + index }}
                    </p>
                </li>
            </ul>

            <Pagination :links="props.pairs.links" />
        </div>

        <ConfirmDialog
            :open="pendingMerge !== null"
            :title="$t('data_quality.merge_confirm_title')"
            :message="
                pendingMerge
                    ? trans('data_quality.merge_confirm', {
                          duplicate: pendingMerge.duplicate.name,
                          survivor: pendingMerge.survivor.name,
                      })
                    : ''
            "
            :confirm-label="$t('data_quality.merge_confirm_title')"
            @confirm="confirmMerge"
            @cancel="pendingMerge = null"
        />
    </AppLayout>
</template>
