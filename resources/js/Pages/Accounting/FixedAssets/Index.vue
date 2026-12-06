<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// The fixed-asset register (F11.5): every asset with its
// book value, plus the monthly depreciation run form.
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

const props = defineProps<{
    business: { id: number; name: string };
    assets: {
        data: AssetRow[];
        current_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    canManage: boolean;
    currentMonth: string;
}>();

const runForm = useForm({
    period: "",
});
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("fixed_assets.title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t("fixed_assets.run_depreciation_hint") }}
                </p>
                <a
                    v-if="props.canManage"
                    class="mt-3 inline-block rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    :href="`/businesses/${props.business.id}/accounting/fixed-assets/create`"
                >
                    {{ $t("fixed_assets.add_asset") }}
                </a>
            </div>

            <form
                v-if="props.canManage"
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="
                    runForm.post(
                        `/businesses/${props.business.id}/accounting/fixed-assets/run-depreciation`,
                    )
                "
            >
                <div>
                    <label for="period" class="block text-sm font-medium text-slate-700">
                        {{ $t("fixed_assets.run_depreciation") }}
                    </label>
                    <input
                        id="period"
                        v-model="runForm.period"
                        type="month"
                        :max="props.currentMonth"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span v-if="runForm.errors.period" class="mt-1 text-sm text-red-600">
                        {{ runForm.errors.period }}
                    </span>
                </div>
                <button
                    type="submit"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    :disabled="runForm.processing"
                >
                    {{ $t("fixed_assets.run_depreciation") }}
                </button>
            </form>

            <EmptyState
                v-if="props.assets.data.length === 0"
                :title="$t('fixed_assets.register')"
                message=""
            />

            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="asset in props.assets.data"
                    :key="asset.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-4"
                >
                    <a :href="asset.url" class="font-medium text-cyan-700 hover:underline">
                        {{ asset.name }}
                    </a>
                    <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
                        <dt class="text-slate-500">{{ $t("fixed_assets.category") }}</dt>
                        <dd class="font-medium">
                            {{ $t(`fixed_assets.category_${asset.category}`) }}
                        </dd>
                        <dt class="text-slate-500">{{ $t("fixed_assets.cost") }}</dt>
                        <dd class="font-medium">{{ asset.cost }}</dd>
                        <dt class="text-slate-500">{{ $t("fixed_assets.book_value") }}</dt>
                        <dd class="font-medium">{{ asset.book_value }}</dd>
                        <dt class="text-slate-500">{{ $t("fixed_assets.status") }}</dt>
                        <dd class="font-medium">{{ $t(`fixed_assets.status_${asset.status}`) }}</dd>
                    </dl>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
