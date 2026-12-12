<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import { reactive, ref } from "vue";
import Pagination from "../../../Components/Pagination.vue";
import PrintButton from "../../../Components/PrintButton.vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// The fixed-asset register (F11.5): every asset with its
// book value, plus the monthly depreciation run form with
// a server-computed preview before anything is posted.
interface AssetRow {
    id: number;
    name: string;
    category: string;
    account: string | null;
    acquisition_date: string;
    cost: string;
    salvage_value: string;
    useful_life_months: number;
    status: string;
    book_value: string;
    depreciated: string;
    url: string;
}

interface DepreciationPreview {
    period: string;
    assets_count: number;
    total: string;
    assets: { id: number; name: string; amount: string }[];
}

const props = defineProps<{
    business: { id: number; name: string };
    assets: {
        data: AssetRow[];
        links: { url: string | null; label: string; active: boolean }[];
        current_page: number;
        last_page: number;
        total: number;
    };
    filters: { search: string | null; status: string | null; category: string | null };
    statuses: string[];
    categories: string[];
    depreciationPreview: DepreciationPreview | null;
    canManage: boolean;
    currentMonth: string;
}>();

const filters = reactive({
    search: props.filters.search ?? "",
    status: props.filters.status ?? "",
    category: props.filters.category ?? "",
});

function applyFilters(): void {
    router.get(`/businesses/${props.business.id}/accounting/fixed-assets`, filters, {
        preserveState: true,
        replace: true,
    });
}

const runForm = useForm({
    period: props.depreciationPreview?.period ?? "",
});

const previewPeriod = ref(props.depreciationPreview?.period ?? "");

function previewRun(): void {
    router.get(
        `/businesses/${props.business.id}/accounting/fixed-assets`,
        { ...filters, preview_period: previewPeriod.value },
        { preserveState: true, replace: true },
    );
}

function runDepreciation(): void {
    const preview = props.depreciationPreview;
    if (preview === null || preview.period !== runForm.period) {
        return;
    }
    const message = trans("fixed_assets.run_confirm", {
        period: preview.period,
        count: String(preview.assets_count),
        total: preview.total,
    });
    if (!confirm(message)) {
        return;
    }
    runForm.post(`/businesses/${props.business.id}/accounting/fixed-assets/run-depreciation`);
}

function statusBadgeClass(status: string): string {
    if (status === "active") {
        return "bg-emerald-100 text-emerald-800";
    }
    if (status === "disposed") {
        return "bg-red-100 text-red-800";
    }
    return "bg-slate-200 text-slate-700";
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 class="text-2xl font-bold">{{ $t("fixed_assets.title") }}</h1>
                        <p class="mt-1 text-sm text-slate-500">
                            {{ $t("fixed_assets.run_depreciation_hint") }}
                        </p>
                    </div>
                    <PrintButton />
                </div>
                <a
                    v-if="props.canManage"
                    class="mt-3 inline-block rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    :href="`/businesses/${props.business.id}/accounting/fixed-assets/create`"
                >
                    {{ $t("fixed_assets.add_asset") }}
                </a>
            </div>

            <form
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4 print:hidden"
                @submit.prevent="applyFilters"
            >
                <label class="flex min-w-52 flex-1 flex-col gap-1 text-sm">
                    {{ $t("app.actions.search") }}
                    <input
                        v-model="filters.search"
                        type="search"
                        :placeholder="$t('fixed_assets.search_placeholder')"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("fixed_assets.status") }}
                    <select
                        v-model="filters.status"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("fixed_assets.all") }}</option>
                        <option v-for="status in props.statuses" :key="status" :value="status">
                            {{ $t(`fixed_assets.status_${status}`) }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("fixed_assets.category") }}
                    <select
                        v-model="filters.category"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("fixed_assets.all") }}</option>
                        <option
                            v-for="category in props.categories"
                            :key="category"
                            :value="category"
                        >
                            {{ $t(`fixed_assets.category_${category}`) }}
                        </option>
                    </select>
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("fixed_assets.filters") }}
                </button>
                <a
                    :href="`/businesses/${props.business.id}/accounting/fixed-assets`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("fixed_assets.clear_filters") }}
                </a>
            </form>

            <div
                v-if="props.canManage"
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4 print:hidden"
            >
                <div>
                    <label for="period" class="block text-sm font-medium text-slate-700">
                        {{ $t("fixed_assets.run_depreciation") }}
                    </label>
                    <input
                        id="period"
                        v-model="previewPeriod"
                        type="month"
                        :max="props.currentMonth"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        @change="runForm.period = previewPeriod"
                    />
                    <span v-if="runForm.errors.period" class="mt-1 text-sm text-red-600">
                        {{ runForm.errors.period }}
                    </span>
                </div>
                <button
                    type="button"
                    class="self-start rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="previewRun"
                >
                    {{ $t("fixed_assets.preview") }}
                </button>

                <div
                    v-if="props.depreciationPreview"
                    class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm"
                >
                    <h2 class="font-semibold">{{ $t("fixed_assets.preview_title") }}</h2>
                    <p class="mt-1">
                        {{ $t("fixed_assets.period") }}: {{ props.depreciationPreview.period }} ·
                        {{ $t("fixed_assets.preview_assets_count") }}:
                        {{ props.depreciationPreview.assets_count }} ·
                        {{ $t("fixed_assets.preview_total") }}:
                        {{ props.depreciationPreview.total }}
                    </p>
                    <p
                        v-if="props.depreciationPreview.assets_count === 0"
                        class="mt-1 text-slate-500"
                    >
                        {{ $t("fixed_assets.preview_none") }}
                    </p>
                    <ul v-else class="mt-2 flex flex-col gap-1">
                        <li
                            v-for="asset in props.depreciationPreview.assets"
                            :key="asset.id"
                            class="flex justify-between gap-4"
                        >
                            <span>{{ asset.name }}</span>
                            <span class="font-medium">{{ asset.amount }}</span>
                        </li>
                    </ul>
                    <button
                        v-if="props.depreciationPreview.assets_count > 0"
                        type="button"
                        class="mt-3 rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                        :disabled="runForm.processing"
                        @click="runDepreciation"
                    >
                        {{ $t("fixed_assets.run_depreciation") }}
                    </button>
                </div>
            </div>

            <EmptyState
                v-if="props.assets.data.length === 0"
                :title="$t('fixed_assets.register')"
                :message="$t('fixed_assets.empty')"
            />

            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="asset in props.assets.data"
                    :key="asset.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-4"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <a :href="asset.url" class="font-medium text-cyan-700 hover:underline">
                            {{ asset.name }}
                        </a>
                        <span
                            class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                            :class="statusBadgeClass(asset.status)"
                        >
                            {{ $t(`fixed_assets.status_${asset.status}`) }}
                        </span>
                    </div>
                    <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1 text-sm md:grid-cols-4">
                        <dt class="text-slate-500">{{ $t("fixed_assets.category") }}</dt>
                        <dd class="font-medium">
                            {{ $t(`fixed_assets.category_${asset.category}`) }}
                        </dd>
                        <dt class="text-slate-500">{{ $t("fixed_assets.account") }}</dt>
                        <dd class="font-medium">{{ asset.account ?? "—" }}</dd>
                        <dt class="text-slate-500">{{ $t("fixed_assets.acquisition_date") }}</dt>
                        <dd class="font-medium">{{ $date(asset.acquisition_date) }}</dd>
                        <dt class="text-slate-500">{{ $t("fixed_assets.cost") }}</dt>
                        <dd class="font-medium">{{ asset.cost }}</dd>
                        <dt class="text-slate-500">{{ $t("fixed_assets.salvage_value") }}</dt>
                        <dd class="font-medium">{{ asset.salvage_value }}</dd>
                        <dt class="text-slate-500">{{ $t("fixed_assets.useful_life_months") }}</dt>
                        <dd class="font-medium">{{ asset.useful_life_months }}</dd>
                        <dt class="text-slate-500">{{ $t("fixed_assets.depreciated") }}</dt>
                        <dd class="font-medium">{{ asset.depreciated }}</dd>
                        <dt class="text-slate-500">{{ $t("fixed_assets.book_value") }}</dt>
                        <dd class="font-medium">{{ asset.book_value }}</dd>
                    </dl>
                </li>
            </ul>

            <Pagination :links="props.assets.links" />
        </div>
    </AppLayout>
</template>
